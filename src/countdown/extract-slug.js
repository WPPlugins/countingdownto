/**
 * URL slug extraction — JS mirror of includes/countingdownto-slug.php.
 */

const PRODUCTION_HOSTS = [ 'countingdownto.com', 'www.countingdownto.com' ];

/**
 * @param {string} baseUrl
 * @return {string[]} Lowercase hostnames accepted for countdown URLs.
 */
export function getAllowedHosts( baseUrl ) {
	const hosts = [ ...PRODUCTION_HOSTS ];
	try {
		// Use hostname (no port) to match parse_url()/parsed.hostname on both
		// sides — the PHP mirror validates host and port separately.
		const host = new URL( baseUrl ).hostname.toLowerCase();
		if ( host && ! hosts.includes( host ) ) {
			hosts.push( host );
		}
	} catch ( e ) {
		// ignore invalid base URL
	}
	return hosts;
}

/**
 * @param {string} path
 * @return {string|null} The slug, or null when the path shape is unrecognized.
 */
export function extractSlugFromPath( path ) {
	const patterns = [
		/^\/countdown-pages\/([^/]+)$/,
		/^\/w4\/display\/([^/]+)$/,
		/^\/w4\/([^/]+)$/,
		/^\/[^/]+\/countdown-pages\/([^/]+)$/,
	];

	for ( const pattern of patterns ) {
		const match = path.match( pattern );
		if ( match ) {
			return match[ 1 ];
		}
	}
	return null;
}

/**
 * Homepage share link: `/?c=<slug>` or `/<locale>/?c=<slug>`. All-digit values
 * are legacy widget ids, which the plugin does not embed.
 *
 * @param {string} path
 * @param {string} search
 * @return {string|null} The slug, or null when the URL is not a share link.
 */
export function extractSlugFromShareQuery( path, search ) {
	if ( ! /^(\/[^/]+)?\/?$/.test( path ) ) {
		return null;
	}

	// PHP's parse_str keeps the last value of a repeated parameter.
	const slug = new URLSearchParams( search ).getAll( 'c' ).pop();
	if ( ! slug || ! isValidSlug( slug ) || /^[0-9]+$/.test( slug ) ) {
		return null;
	}
	return slug;
}

/**
 * @param {string} slug
 * @return {boolean} Whether the slug matches the strict allowlist.
 */
export function isValidSlug( slug ) {
	return /^[A-Za-z0-9_-]{1,128}$/.test( slug );
}

/**
 * @param {number|null} port
 * @param {number|null} baseUrlPort
 * @return {boolean} Whether the port is acceptable.
 */
function acceptedPort( port, baseUrlPort ) {
	if ( port === null || port === undefined ) {
		return true;
	}
	if ( port === 80 || port === 443 ) {
		return true;
	}
	if ( baseUrlPort !== null && port === baseUrlPort ) {
		return true;
	}
	return false;
}

/**
 * @param {string} url
 * @param {string} baseUrl
 * @return {string|null} The validated slug, or null when the URL is not accepted.
 */
export function extractSlug( url, baseUrl ) {
	let parsed;
	try {
		parsed = new URL( url );
	} catch ( e ) {
		return null;
	}

	if ( parsed.protocol !== 'http:' && parsed.protocol !== 'https:' ) {
		return null;
	}

	if ( parsed.username || parsed.password ) {
		return null;
	}

	const allowedHosts = getAllowedHosts( baseUrl );
	const host = parsed.hostname.toLowerCase();
	if ( ! allowedHosts.includes( host ) ) {
		return null;
	}

	let baseUrlPort = null;
	try {
		const baseParsed = new URL( baseUrl );
		if ( baseParsed.port ) {
			baseUrlPort = parseInt( baseParsed.port, 10 );
		}
	} catch ( e ) {
		// ignore
	}

	const port = parsed.port ? parseInt( parsed.port, 10 ) : null;
	if ( ! acceptedPort( port, baseUrlPort ) ) {
		return null;
	}

	const slug =
		extractSlugFromPath( parsed.pathname ) ??
		extractSlugFromShareQuery( parsed.pathname, parsed.search );
	if ( ! slug || ! isValidSlug( slug ) ) {
		return null;
	}

	return slug;
}

/**
 * @param {string} url
 * @param {string} baseUrl
 * @return {boolean} Whether the URL resolves to a valid countdown slug.
 */
export function isCountdownUrl( url, baseUrl ) {
	return extractSlug( url, baseUrl ) !== null;
}

/**
 * Reduce width/height to a simplified aspect ratio string.
 *
 * @param {number} width
 * @param {number} height
 * @return {string|null} The reduced "w/h" ratio, or null for invalid dimensions.
 */
export function aspectRatioFromDimensions( width, height ) {
	if ( ! width || ! height || width <= 0 || height <= 0 ) {
		return null;
	}

	const gcd = ( a, b ) => ( b === 0 ? a : gcd( b, a % b ) );
	const divisor = gcd( width, height );
	return `${ width / divisor }/${ height / divisor }`;
}
