import { createRoot } from '@wordpress/element';

import App from './App';

const root = document.getElementById( 'upgeoseo-kl-settings' );

if ( root ) {
	createRoot( root ).render( <App /> );
}
