/**
 * Block editor UI for the Countdown block.
 */

import { useState, useEffect, useRef } from '@wordpress/element';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	Placeholder,
	PanelBody,
	Button,
	TextControl,
	SelectControl,
	ExternalLink,
	Modal,
	Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { extractSlug, aspectRatioFromDimensions } from './extract-slug';

/** Initial poll delay (ms). */
const POLL_INITIAL_MS = 2000;
/** Max poll delay after backoff (ms). */
const POLL_MAX_MS = 15000;
/** Hard stop for polling (ms) — matches ~15 min pending TTL. */
const POLL_HARD_STOP_MS = 15 * 60 * 1000;

/**
 * @return {Object} Editor localization from PHP.
 */
function getBlockData() {
	return window.countingdowntoBlockData || {};
}

/**
 * @return {string} The configured Counting Down To base URL.
 */
function getBaseUrl() {
	return getBlockData().baseUrl || 'https://countingdownto.com';
}

/**
 * @param {string} slug
 * @param {string} baseUrl
 * @return {string} The /w4/ embed URL for the slug.
 */
function embedSrc( slug, baseUrl ) {
	return `${ baseUrl.replace( /\/$/, '' ) }/w4/${ encodeURIComponent(
		slug
	) }`;
}

/**
 * Build the W5 create-countdown URL with WP handoff params.
 *
 * @param {string} state      Pending-connect state.
 * @param {string} [fromSlug] Optional gallery starter slug.
 * @return {string} Absolute create-countdown URL with query params.
 */
function buildCreateUrl( state, fromSlug ) {
	const data = getBlockData();
	const base = getBaseUrl().replace( /\/$/, '' );
	const params = new URLSearchParams( {
		src: 'wp',
		state,
		tz: data.timezone || 'UTC',
		locale: data.locale || 'en_US',
		site: data.site || '',
	} );
	if ( fromSlug ) {
		params.set( 'from', fromSlug );
	}
	return `${ base }/c/create-countdown?${ params.toString() }`;
}

const EXAMPLE_UNITS = [
	[ '12', __( 'days', 'countingdownto' ) ],
	[ '08', __( 'hours', 'countingdownto' ) ],
	[ '45', __( 'minutes', 'countingdownto' ) ],
	[ '30', __( 'seconds', 'countingdownto' ) ],
];

/**
 * Static countdown mock for the block inserter preview, so hovering the block
 * makes no request to countingdownto.com.
 */
function ExamplePreview() {
	const blockProps = useBlockProps( {
		style: {
			aspectRatio: '16/7',
			display: 'flex',
			alignItems: 'center',
			justifyContent: 'center',
			gap: '4%',
			background: '#1e1e1e',
			color: '#fff',
			fontFamily: 'sans-serif',
			borderRadius: '4px',
		},
	} );

	return (
		<div { ...blockProps }>
			{ EXAMPLE_UNITS.map( ( [ value, unit ] ) => (
				<div key={ unit } style={ { textAlign: 'center' } }>
					<div style={ { fontSize: '64px', fontWeight: 700 } }>
						{ value }
					</div>
					<div style={ { fontSize: '18px', opacity: 0.8 } }>
						{ unit }
					</div>
				</div>
			) ) }
		</div>
	);
}

/**
 * @param {import('@wordpress/blocks').BlockEditProps} props
 */
export default function Edit( props ) {
	if ( props.attributes.isExample ) {
		return <ExamplePreview />;
	}
	return <CountdownEdit { ...props } />;
}

/**
 * @param {import('@wordpress/blocks').BlockEditProps} props
 */
function CountdownEdit( { attributes, setAttributes } ) {
	const { slug, url, height, aspectRatio, label } = attributes;
	const baseUrl = getBaseUrl();
	const aspectRatioOptions = [
		{
			label: __( '16:7 (title + date)', 'countingdownto' ),
			value: '16/7',
		},
		{
			label: __( '16:5 (title or date)', 'countingdownto' ),
			value: '16/5',
		},
		{ label: __( '16:4 (minimal)', 'countingdownto' ), value: '16/4' },
	];
	const blockProps = useBlockProps( {
		className: 'wp-block-countingdownto-countdown',
	} );

	const [ pasteValue, setPasteValue ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( false );
	const [ showModal, setShowModal ] = useState( false );
	const [ pickerState, setPickerState ] = useState( {
		status: 'loading',
		countdowns: [],
		settingsUrl: '',
		stale: false,
	} );
	const [ search, setSearch ] = useState( '' );

	const [ createStatus, setCreateStatus ] = useState( 'idle' );
	const [ createMessage, setCreateMessage ] = useState( '' );
	const [ successCard, setSuccessCard ] = useState( null );
	const [ shortcodeCopied, setShortcodeCopied ] = useState( false );
	const [ freePlanNoticeDismissed, setFreePlanNoticeDismissed ] =
		useState( false );

	const pollRef = useRef( null );
	const createGenRef = useRef( 0 );

	const stopPolling = () => {
		if ( pollRef.current ) {
			clearTimeout( pollRef.current );
			pollRef.current = null;
		}
	};

	useEffect( () => {
		return () => {
			createGenRef.current += 1;
			stopPolling();
		};
	}, [] );

	useEffect( () => {
		if ( ! slug ) {
			setFreePlanNoticeDismissed( false );
			return;
		}
		try {
			setFreePlanNoticeDismissed(
				window.localStorage.getItem(
					`countingdownto_free_plan_notice_dismissed_${ slug }`
				) === '1'
			);
		} catch ( e ) {
			setFreePlanNoticeDismissed( false );
		}
	}, [ slug ] );

	const applySlug = ( nextSlug, nextUrl, claimToken ) => {
		setAttributes( {
			slug: nextSlug,
			url: nextUrl,
			aspectRatio: '16/7',
			height: undefined,
		} );
		setPasteValue( '' );
		setError( '' );
		setCreateStatus( 'idle' );
		setCreateMessage( '' );
		setSuccessCard( {
			slug: nextSlug,
			claimToken: claimToken || null,
		} );
		setShortcodeCopied( false );
	};

	const degradeToPaste = ( message ) => {
		stopPolling();
		setCreateStatus( 'degraded' );
		setCreateMessage( message );
	};

	/**
	 * True when a poll/mint error is an upstream rate limit (stop polling).
	 *
	 * @param {Object} e apiFetch rejection.
	 * @return {boolean} Whether the error is a rate limit.
	 */
	const isRateLimitedError = ( e ) => {
		if ( ! e ) {
			return false;
		}
		if ( 429 === e.status || 429 === ( e.data && e.data.status ) ) {
			return true;
		}
		const bodyStatus =
			e.status ||
			e.error ||
			( e.data && ( e.data.status || e.data.error ) );
		return 'rate_limited' === bodyStatus;
	};

	const startPolling = ( state, expiresInSeconds ) => {
		const gen = createGenRef.current;
		const startedAt = Date.now();
		const hardStopAt =
			startedAt +
			Math.min(
				POLL_HARD_STOP_MS,
				Math.max( 30_000, ( expiresInSeconds || 900 ) * 1000 )
			);
		let delay = POLL_INITIAL_MS;

		const tick = async () => {
			if ( gen !== createGenRef.current ) {
				return;
			}
			if ( Date.now() >= hardStopAt ) {
				degradeToPaste(
					__(
						'That create session expired. Paste the countdown URL from countingdownto.com below, or try Create again.',
						'countingdownto'
					)
				);
				return;
			}

			try {
				// Prefer header over query string so the redeemable state is not
				// logged in access/proxy URLs (query still accepted by PHP fallback).
				const data = await apiFetch( {
					path: '/countingdownto/v1/pending',
					headers: {
						'X-CountingDownTo-Pending-State': state,
					},
				} );

				if ( gen !== createGenRef.current ) {
					return;
				}

				if ( data.status === 'complete' && data.slug ) {
					stopPolling();
					const countdownUrl = `${ baseUrl.replace(
						/\/$/,
						''
					) }/w4/${ data.slug }`;
					applySlug( data.slug, countdownUrl, data.claim_token );
					return;
				}

				if (
					data.status === 'expired' ||
					data.status === 'not_found'
				) {
					degradeToPaste(
						__(
							'That create session expired. Paste the countdown URL from countingdownto.com below, or try Create again.',
							'countingdownto'
						)
					);
					return;
				}

				if ( data.status === 'rate_limited' ) {
					degradeToPaste(
						__(
							'Too many create requests right now. Paste the countdown URL from countingdownto.com below, or try Create again later.',
							'countingdownto'
						)
					);
					return;
				}
			} catch ( e ) {
				if ( gen !== createGenRef.current ) {
					return;
				}
				// apiFetch rejects non-2xx; body may be the error object itself.
				if ( isRateLimitedError( e ) ) {
					degradeToPaste(
						__(
							'Too many create requests right now. Paste the countdown URL from countingdownto.com below, or try Create again later.',
							'countingdownto'
						)
					);
					return;
				}
				const bodyStatus =
					( e && e.status ) || ( e && e.data && e.data.status );
				if ( 'not_found' === bodyStatus || 'expired' === bodyStatus ) {
					degradeToPaste(
						__(
							'That create session expired. Paste the countdown URL from countingdownto.com below, or try Create again.',
							'countingdownto'
						)
					);
					return;
				}
				// Transient network errors: keep polling with backoff until hard stop.
			}

			if ( gen !== createGenRef.current ) {
				return;
			}
			delay = Math.min( POLL_MAX_MS, Math.floor( delay * 1.5 ) );
			pollRef.current = setTimeout( tick, delay );
		};

		setCreateStatus( 'polling' );
		setCreateMessage(
			__(
				'Waiting for your countdown… finish it in the CountingDownTo tab, then return here.',
				'countingdownto'
			)
		);
		pollRef.current = setTimeout( tick, delay );
	};

	const startCreate = async ( fromSlug ) => {
		createGenRef.current += 1;
		stopPolling();
		setError( '' );
		setCreateMessage( '' );
		setCreateStatus( 'minting' );

		try {
			const data = await apiFetch( {
				path: '/countingdownto/v1/pending',
				method: 'POST',
			} );

			if ( ! data?.state ) {
				degradeToPaste(
					__(
						"Couldn't start create. Paste a countdown URL below instead.",
						'countingdownto'
					)
				);
				return;
			}

			const createUrl = buildCreateUrl( data.state, fromSlug );
			// Open without the 'noopener' feature string so we can detect a
			// blocked popup (feature-noopener returns null even when opened).
			// Then drop window.opener for the same isolation.
			const popup = window.open( createUrl, '_blank' );

			if ( ! popup || popup.closed ) {
				degradeToPaste(
					__(
						'Your browser blocked the new tab. Open countingdownto.com, create your countdown, then paste the URL below.',
						'countingdownto'
					)
				);
				return;
			}

			try {
				popup.opener = null;
			} catch ( e ) {
				// Cross-origin / browser policy — tab still opened.
			}

			startPolling( data.state, data.expires_in || 900 );
		} catch ( e ) {
			if ( isRateLimitedError( e ) ) {
				degradeToPaste(
					__(
						'Too many create requests right now. Paste the countdown URL from countingdownto.com below, or try Create again later.',
						'countingdownto'
					)
				);
				return;
			}
			degradeToPaste(
				__(
					"Couldn't reach countingdownto.com. Paste a countdown URL below instead.",
					'countingdownto'
				)
			);
		}
	};

	const cancelCreate = () => {
		createGenRef.current += 1;
		stopPolling();
		setCreateStatus( 'idle' );
		setCreateMessage(
			__(
				'Create cancelled. If you already published on countingdownto.com, paste the countdown URL below.',
				'countingdownto'
			)
		);
	};

	const embedFromUrl = async ( countdownUrl ) => {
		setError( '' );
		const extracted = extractSlug( countdownUrl, baseUrl );
		if ( ! extracted ) {
			setError(
				__(
					"We couldn't find a countdown at that link",
					'countingdownto'
				)
			);
			return;
		}

		// Invalidate any in-flight create poll so a late complete cannot
		// overwrite the manually pasted countdown.
		createGenRef.current += 1;
		stopPolling();

		setLoading( true );
		try {
			const oembedUrl = `${ baseUrl.replace(
				/\/$/,
				''
			) }/oembed?url=${ encodeURIComponent( countdownUrl ) }&format=json`;
			const response = await fetch( oembedUrl );
			if ( ! response.ok ) {
				setError(
					__(
						"We couldn't find a countdown at that link",
						'countingdownto'
					)
				);
				return;
			}
			const data = await response.json();
			const ratio = aspectRatioFromDimensions( data.width, data.height );
			setAttributes( {
				slug: extracted,
				url: countdownUrl,
				aspectRatio: ratio || '16/7',
				height: undefined,
			} );
			setPasteValue( '' );
			setCreateStatus( 'idle' );
			setCreateMessage( '' );
			setSuccessCard( null );
		} catch ( e ) {
			setAttributes( {
				slug: extracted,
				url: countdownUrl,
				aspectRatio: '16/7',
				height: undefined,
			} );
			setPasteValue( '' );
			setCreateStatus( 'idle' );
			setCreateMessage( '' );
			setSuccessCard( null );
		} finally {
			setLoading( false );
		}
	};

	const onPasteSubmit = () => {
		const trimmed = pasteValue.trim();
		if ( ! trimmed ) {
			return;
		}
		embedFromUrl( trimmed );
	};

	const onReplace = () => {
		createGenRef.current += 1;
		stopPolling();
		setAttributes( {
			slug: undefined,
			url: undefined,
			height: undefined,
			aspectRatio: undefined,
		} );
		setPasteValue( '' );
		setError( '' );
		setCreateStatus( 'idle' );
		setCreateMessage( '' );
		setSuccessCard( null );
	};

	const onHeightChange = ( value ) => {
		const parsed = parseInt( value, 10 );
		if ( value === '' || Number.isNaN( parsed ) ) {
			setAttributes( { height: undefined } );
			return;
		}
		if ( parsed > 0 ) {
			setAttributes( { height: parsed } );
		}
	};

	const openPicker = async () => {
		setShowModal( true );
		setSearch( '' );
		setPickerState( {
			status: 'loading',
			countdowns: [],
			settingsUrl: '',
			stale: false,
		} );
		try {
			const data = await apiFetch( {
				path: '/countingdownto/v1/countdowns?refresh=1',
			} );
			setPickerState( {
				status: data.status,
				countdowns: data.countdowns || [],
				settingsUrl: data.settings_url || '',
				stale: !! data.stale,
			} );
		} catch ( e ) {
			setPickerState( {
				status: 'upstream_error',
				countdowns: [],
				settingsUrl: '',
				stale: false,
			} );
		}
	};

	const refreshPicker = async () => {
		setPickerState( {
			status: 'loading',
			countdowns: pickerState.countdowns,
			settingsUrl: pickerState.settingsUrl,
			stale: pickerState.stale,
		} );
		try {
			const data = await apiFetch( {
				path: '/countingdownto/v1/countdowns?refresh=1',
			} );
			setPickerState( {
				status: data.status,
				countdowns: data.countdowns || [],
				settingsUrl: data.settings_url || '',
				stale: !! data.stale,
			} );
		} catch ( e ) {
			setPickerState( {
				status: 'upstream_error',
				countdowns: [],
				settingsUrl: '',
				stale: false,
			} );
		}
	};

	const filteredCountdowns = pickerState.countdowns.filter( ( item ) => {
		const term = search.toLowerCase();
		const title = ( item.title || '' ).toLowerCase();
		const slugValue = ( item.slug || '' ).toLowerCase();
		return title.includes( term ) || slugValue.includes( term );
	} );

	const formatDate = ( targetAt ) => {
		if ( null === targetAt || undefined === targetAt ) {
			return __( 'Evergreen', 'countingdownto' );
		}
		try {
			return new Date( targetAt ).toLocaleDateString();
		} catch ( e ) {
			return String( targetAt );
		}
	};

	const embedStyleLabel = ( embedStyle ) => {
		const labels = {
			in_content_iframe: __( 'In content', 'countingdownto' ),
			fixed_top_iframe: __( 'Top bar', 'countingdownto' ),
			fixed_bottom_iframe: __( 'Bottom bar', 'countingdownto' ),
			full_page_iframe: __( 'Full page', 'countingdownto' ),
			counter_page_old_editor: __( 'Classic', 'countingdownto' ),
		};
		return labels[ embedStyle ] || embedStyle;
	};

	const copyShortcode = async ( shortcodeSlug ) => {
		const text = `[countingdownto slug="${ shortcodeSlug }"]`;
		const clipboard = window.navigator && window.navigator.clipboard;
		if ( clipboard && clipboard.writeText ) {
			try {
				await clipboard.writeText( text );
				setShortcodeCopied( true );
				return;
			} catch ( e ) {
				// Fall through to selecting a readonly field below.
			}
		}
		const input = document.createElement( 'input' );
		input.value = text;
		input.setAttribute( 'readonly', '' );
		input.style.position = 'absolute';
		input.style.left = '-9999px';
		document.body.appendChild( input );
		input.select();
		try {
			document.execCommand( 'copy' );
			setShortcodeCopied( true );
		} finally {
			document.body.removeChild( input );
		}
	};

	const renderModalContent = () => {
		if ( 'loading' === pickerState.status ) {
			return <p>{ __( 'Loading…', 'countingdownto' ) }</p>;
		}

		if ( 'not_connected' === pickerState.status ) {
			return (
				<div>
					<p>
						{ __(
							'Connect your CountingDownTo account to choose a countdown.',
							'countingdownto'
						) }
					</p>
					{ pickerState.settingsUrl ? (
						<p>
							<Button
								variant="primary"
								href={ pickerState.settingsUrl }
								target="_blank"
							>
								{ __(
									'Connect your account',
									'countingdownto'
								) }
							</Button>
						</p>
					) : (
						<p>
							{ __(
								'Ask an administrator to connect CountingDownTo under Settings.',
								'countingdownto'
							) }
						</p>
					) }
					<p className="description">
						{ __(
							'Or paste a countdown URL below.',
							'countingdownto'
						) }
					</p>
				</div>
			);
		}

		if ( 'revoked' === pickerState.status ) {
			return (
				<div>
					<p>
						{ __(
							"This site's connection was revoked.",
							'countingdownto'
						) }
					</p>
					{ pickerState.settingsUrl ? (
						<p>
							<Button
								variant="primary"
								href={ pickerState.settingsUrl }
								target="_blank"
							>
								{ __( 'Reconnect', 'countingdownto' ) }
							</Button>
						</p>
					) : (
						<p>
							{ __(
								'Ask an administrator to reconnect CountingDownTo under Settings.',
								'countingdownto'
							) }
						</p>
					) }
				</div>
			);
		}

		if ( 'upstream_error' === pickerState.status ) {
			return (
				<div>
					<p>
						{ __(
							"Couldn't reach countingdownto.com.",
							'countingdownto'
						) }
					</p>
					<p>
						<Button variant="primary" onClick={ refreshPicker }>
							{ __( 'Retry', 'countingdownto' ) }
						</Button>
					</p>
				</div>
			);
		}

		if ( 0 === pickerState.countdowns.length ) {
			return (
				<div>
					<p>
						{ __(
							'No published countdowns yet.',
							'countingdownto'
						) }
					</p>
					<p>
						<Button
							variant="primary"
							onClick={ () => {
								setShowModal( false );
								startCreate();
							} }
						>
							{ __( 'Create a countdown', 'countingdownto' ) }
						</Button>{ ' ' }
						<Button variant="secondary" onClick={ refreshPicker }>
							{ __( 'Refresh list', 'countingdownto' ) }
						</Button>
					</p>
				</div>
			);
		}

		return (
			<div>
				{ pickerState.stale && (
					<p className="description">
						{ __( 'Showing a cached list.', 'countingdownto' ) }{ ' ' }
						<Button variant="link" onClick={ refreshPicker }>
							{ __( 'Refresh', 'countingdownto' ) }
						</Button>
					</p>
				) }
				<TextControl
					__next40pxDefaultSize
					label={ __( 'Search', 'countingdownto' ) }
					value={ search }
					onChange={ setSearch }
					placeholder={ __( 'Search countdowns', 'countingdownto' ) }
				/>
				<p className="description">
					<Button variant="link" onClick={ refreshPicker }>
						{ __( 'Refresh list', 'countingdownto' ) }
					</Button>
				</p>
				<ul style={ { margin: 0, padding: 0, listStyle: 'none' } }>
					{ filteredCountdowns.map( ( item ) => (
						<li key={ item.slug } style={ { marginBottom: '8px' } }>
							<Button
								variant="secondary"
								onClick={ () => {
									embedFromUrl(
										`${ baseUrl.replace( /\/$/, '' ) }/w4/${
											item.slug
										}`
									);
									setShowModal( false );
								} }
								style={ {
									display: 'block',
									width: '100%',
									textAlign: 'left',
									height: 'auto',
								} }
							>
								<strong>
									{ item.title ||
										__( 'Countdown', 'countingdownto' ) }
								</strong>
								<br />
								<span className="description">
									{ formatDate( item.target_at ) }
									{ ' · ' }
									{ embedStyleLabel( item.embed_style ) }
								</span>
								{ item.watermarked && (
									<span
										className="components-badge"
										style={ { marginLeft: '8px' } }
									>
										{ __( 'Free badge', 'countingdownto' ) }
									</span>
								) }
							</Button>
						</li>
					) ) }
				</ul>
			</div>
		);
	};

	const createBusy = 'minting' === createStatus || 'polling' === createStatus;

	if ( ! slug ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon="clock"
					label={ __( 'Countdown', 'countingdownto' ) }
					instructions={ __(
						'Create a countdown, choose from your account, or paste a link.',
						'countingdownto'
					) }
				>
					{ createMessage && (
						<Notice
							status={
								'degraded' === createStatus ? 'warning' : 'info'
							}
							isDismissible={ false }
						>
							{ createMessage }
						</Notice>
					) }
					<form
						className="components-placeholder__fieldset"
						onSubmit={ ( event ) => {
							event.preventDefault();
							onPasteSubmit();
						} }
					>
						<TextControl
							__next40pxDefaultSize
							label={ __( 'Countdown URL', 'countingdownto' ) }
							hideLabelFromVision
							value={ pasteValue }
							onChange={ setPasteValue }
							placeholder={ __(
								'Paste countdown URL',
								'countingdownto'
							) }
							disabled={ loading }
						/>
						<Button
							variant="primary"
							type="submit"
							disabled={ loading || ! pasteValue.trim() }
						>
							{ __( 'Embed', 'countingdownto' ) }
						</Button>
					</form>
					{ error && (
						<p className="components-notice is-error">{ error }</p>
					) }
					<div className="components-placeholder__fieldset">
						{ createBusy ? (
							<>
								<Button variant="secondary" isBusy disabled>
									{ 'minting' === createStatus
										? __(
												'Opening editor…',
												'countingdownto'
										  )
										: __(
												'Waiting for countdown…',
												'countingdownto'
										  ) }
								</Button>
								<Button variant="link" onClick={ cancelCreate }>
									{ __( 'Cancel', 'countingdownto' ) }
								</Button>
							</>
						) : (
							<Button
								variant="secondary"
								onClick={ () => startCreate() }
							>
								{ __( 'Create a countdown', 'countingdownto' ) }
							</Button>
						) }
						<Button
							variant="primary"
							onClick={ openPicker }
							disabled={ createBusy }
						>
							{ __(
								'Choose from your account',
								'countingdownto'
							) }
						</Button>
					</div>
				</Placeholder>
				{ showModal && (
					<Modal
						title={ __( 'Choose a countdown', 'countingdownto' ) }
						onRequestClose={ () => setShowModal( false ) }
						style={ { maxWidth: '480px' } }
					>
						{ renderModalContent() }
						{ pickerState.countdowns &&
							pickerState.countdowns.length > 0 && (
								<p style={ { marginTop: '16px' } }>
									<Button
										variant="link"
										onClick={ () => {
											setShowModal( false );
											startCreate();
										} }
									>
										{ __(
											'Create a countdown',
											'countingdownto'
										) }
									</Button>
								</p>
							) }
					</Modal>
				) }
			</div>
		);
	}

	const src = embedSrc( slug, baseUrl );
	const title = label || __( 'Countdown timer', 'countingdownto' );
	const style =
		height && height > 0
			? { width: '100%', height: `${ height }px` }
			: { width: '100%', aspectRatio: aspectRatio || '16/7' };
	const proPrice =
		getBlockData().proPriceLabel || __( '$28/mo', 'countingdownto' );
	const settingsUrl =
		getBlockData().settingsUrl ||
		'/wp-admin/options-general.php?page=counting-down-to';
	const claimUrl = successCard?.claimToken
		? `${ baseUrl.replace(
				/\/$/,
				''
		  ) }/wp-claim?token=${ encodeURIComponent( successCard.claimToken ) }`
		: null;

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Countdown', 'countingdownto' ) }
					initialOpen={ true }
				>
					<p>
						<strong>{ __( 'Slug', 'countingdownto' ) }</strong>
						<br />
						{ slug }
					</p>
					{ url && (
						<p>
							<strong>{ __( 'URL', 'countingdownto' ) }</strong>
							<br />
							{ url }
						</p>
					) }
					<Button variant="secondary" onClick={ onReplace }>
						{ __( 'Replace', 'countingdownto' ) }
					</Button>
					<p>
						<ExternalLink
							href={ `${ baseUrl.replace(
								/\/$/,
								''
							) }/countdown-pages/${ encodeURIComponent(
								slug
							) }/edit` }
						>
							{ __(
								'Edit on countingdownto.com',
								'countingdownto'
							) }
						</ExternalLink>
					</p>
					<p className="description">
						{ __(
							'Design changes appear on your site automatically.',
							'countingdownto'
						) }
					</p>
				</PanelBody>
				<PanelBody
					title={ __( 'Layout', 'countingdownto' ) }
					initialOpen={ false }
				>
					<SelectControl
						label={ __( 'Aspect ratio', 'countingdownto' ) }
						value={ aspectRatio || '16/7' }
						options={ aspectRatioOptions }
						onChange={ ( value ) =>
							setAttributes( { aspectRatio: value } )
						}
						help={
							height
								? __(
										'Fixed height overrides aspect ratio.',
										'countingdownto'
								  )
								: undefined
						}
					/>
					<TextControl
						label={ __( 'Fixed height (px)', 'countingdownto' ) }
						type="number"
						min={ 1 }
						value={ height || '' }
						onChange={ onHeightChange }
						help={ __(
							'Optional. Overrides aspect ratio when set.',
							'countingdownto'
						) }
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Accessibility', 'countingdownto' ) }
					initialOpen={ false }
				>
					<TextControl
						label={ __( 'Accessibility label', 'countingdownto' ) }
						value={ label || '' }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
						help={ __(
							'Used as the iframe title for screen readers.',
							'countingdownto'
						) }
					/>
				</PanelBody>
				{ ! freePlanNoticeDismissed && (
					<PanelBody
						title={ __( 'Free plan', 'countingdownto' ) }
						initialOpen={ true }
					>
						<Notice
							status="info"
							isDismissible={ true }
							onRemove={ () => {
								try {
									window.localStorage.setItem(
										`countingdownto_free_plan_notice_dismissed_${ slug }`,
										'1'
									);
								} catch ( e ) {
									// Ignore quota / private-mode failures.
								}
								setFreePlanNoticeDismissed( true );
							} }
						>
							{ __(
								'Free countdowns include a small badge. Pro removes it',
								'countingdownto'
							) }{ ' ' }
							({ proPrice }).{ ' ' }
							<ExternalLink
								href={ `${ baseUrl.replace(
									/\/$/,
									''
								) }/pricing?src=wp` }
							>
								{ __( 'View Pro pricing', 'countingdownto' ) }
							</ExternalLink>
						</Notice>
					</PanelBody>
				) }
			</InspectorControls>
			<div
				{ ...blockProps }
				style={ { ...blockProps.style, position: 'relative' } }
			>
				<iframe
					src={ src }
					title={ title }
					style={ style }
					loading="lazy"
					frameBorder="0"
					referrerPolicy="no-referrer-when-downgrade"
					sandbox="allow-scripts allow-same-origin allow-popups"
				/>
				<div
					aria-hidden="true"
					style={ {
						position: 'absolute',
						inset: 0,
						cursor: 'default',
					} }
				/>
			</div>
			{ successCard && (
				<div
					style={ {
						marginTop: '12px',
						padding: '12px',
						border: '1px solid #c3c4c7',
						background: '#fff',
					} }
				>
					<p style={ { marginTop: 0 } }>
						<strong>{ __( 'Live!', 'countingdownto' ) }</strong>{ ' ' }
						{ __(
							'Yours free forever, with a small badge — Pro removes it',
							'countingdownto'
						) }{ ' ' }
						({ proPrice }).
					</p>
					<p>
						<Button
							variant="secondary"
							onClick={ () => copyShortcode( successCard.slug ) }
						>
							{ shortcodeCopied
								? __( 'Copied!', 'countingdownto' )
								: __( 'Copy shortcode', 'countingdownto' ) }
						</Button>{ ' ' }
						<Button variant="link" href={ settingsUrl }>
							{ __( 'Add as site-wide bar', 'countingdownto' ) }
						</Button>{ ' ' }
						<ExternalLink
							href={ `${ baseUrl.replace(
								/\/$/,
								''
							) }/pricing?src=wp` }
						>
							{ __( 'View Pro pricing', 'countingdownto' ) }
						</ExternalLink>
					</p>
					{ claimUrl && (
						<p className="description">
							<ExternalLink href={ claimUrl }>
								{ __(
									'Create a free account to edit this countdown from anywhere',
									'countingdownto'
								) }
							</ExternalLink>
						</p>
					) }
					<p>
						<Button
							variant="link"
							onClick={ () => setSuccessCard( null ) }
						>
							{ __( 'Dismiss', 'countingdownto' ) }
						</Button>
					</p>
				</div>
			) }
		</>
	);
}
