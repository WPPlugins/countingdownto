import { registerBlockType } from '@wordpress/blocks';
import { SVG, Path } from '@wordpress/primitives';
import metadata from './block.json';
import Edit from './edit';
import { createEmbedTransform } from './transform';

const icon = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="6.65 4 126.3 126.3">
		<Path d="M79.917 130.26c13.201 0 23.898-10.941 23.898-24.139l.004-.004H32.904c-13.19 0-23.895 10.94-23.895 24.139v.004z" />
		<Path d="M50.748 28.153c-13.202 0-23.903-10.937-23.903-24.138V4.011h67.072c13.201 0 23.898 10.94 23.898 24.138v.004z" />
		<Path d="M8.755 74.638h-.023v.004c0 .138.019.271.023.409v.39h.022c.424 12.837 10.926 19.504 23.857 19.504h93.276V94.94c0-13.201-10.697-20.299-23.898-20.303h-80.3" />
		<Path d="M26.712 59.633h80.3c13.201 0 23.906-7.101 23.902-20.303v-.004h-93.28c-12.891 0-23.366 6.603-23.85 19.385h-.029v.543c-.004.123-.019.25-.019.375v.003h.019" />
	</SVG>
);

function getBaseUrl() {
	return (
		window.countingdowntoBlockData?.baseUrl || 'https://countingdownto.com'
	);
}

registerBlockType( metadata.name, {
	...metadata,
	icon: { src: icon, foreground: '#1391A0' },
	edit: Edit,
	save: () => null,
	transforms: {
		from: [ createEmbedTransform( getBaseUrl() ) ],
	},
} );
