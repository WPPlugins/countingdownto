import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import Edit from './edit';
import { createEmbedTransform } from './transform';

function getBaseUrl() {
	return (
		window.countingdowntoBlockData?.baseUrl || 'https://countingdownto.com'
	);
}

registerBlockType( metadata.name, {
	...metadata,
	edit: Edit,
	save: () => null,
	transforms: {
		from: [ createEmbedTransform( getBaseUrl() ) ],
	},
} );
