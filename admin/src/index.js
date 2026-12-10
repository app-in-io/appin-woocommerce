/**
 * Entry of the Appinio Search admin app (WooCommerce → Appinio Search).
 */
import { createElement, createRoot } from '@wordpress/element';
import App from './App';
import { bootData } from './boot';
import './admin.css';

const root = document.getElementById( 'appinio-admin-root' );

if ( root ) {
	// `createRoot` is in `wp.element` since WordPress 6.2; `render` is gone with React 19.
	createRoot( root ).render( <App boot={ bootData() } /> );
}
