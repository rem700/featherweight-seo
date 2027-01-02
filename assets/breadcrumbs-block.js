/**
 * Editor side of the breadcrumbs block: a sample trail. The real one is
 * rendered on the server for the page being viewed. No build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'fwseo/breadcrumbs', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				[ __( 'Home', 'featherweight-seo' ), __( 'Section', 'featherweight-seo' ), __( 'Current page', 'featherweight-seo' ) ].join( ' / ' )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
