/**
 * Transform core/embed blocks into countingdownto/countdown when URL matches.
 */

import { createBlock } from '@wordpress/blocks';
import { extractSlug } from './extract-slug';

/**
 * @param {string} baseUrl
 * @return {import('@wordpress/blocks').TransformBlock} transform
 */
export function createEmbedTransform( baseUrl ) {
	return {
		type: 'block',
		blocks: [ 'core/embed' ],
		isMatch: ( attributes ) => {
			const url = attributes?.url;
			return (
				typeof url === 'string' && extractSlug( url, baseUrl ) !== null
			);
		},
		transform: ( attributes ) => {
			const slug = extractSlug( attributes.url, baseUrl );
			return createBlock( 'countingdownto/countdown', {
				slug,
				url: attributes.url,
			} );
		},
	};
}
