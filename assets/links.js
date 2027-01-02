/**
 * Internal link suggestions in the block editor sidebar. Plain script, no build step.
 */
( function ( wp ) {
	const { createElement: el, useEffect, useState } = wp.element;
	const { ExternalLink, Spinner, TextControl } = wp.components;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;
	const Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;

	function Suggestions() {
		const { id, modified } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return { id: editor.getCurrentPostId(), modified: editor.getCurrentPostAttribute( 'modified' ) };
		}, [] );
		const [ items, setItems ] = useState( null );

		// Suggestions follow the saved version, so load them again after each save.
		useEffect( () => {
			let current = true;
			wp.apiFetch( { path: '/fwseo/v1/link-suggestions/' + id } )
				.then( ( result ) => current && setItems( result ) )
				.catch( () => current && setItems( [] ) );
			return () => {
				current = false;
			};
		}, [ id, modified ] );

		if ( null === items ) {
			return el( Spinner );
		}
		if ( ! items.length ) {
			return el( 'p', null, __( 'No related posts found yet.', 'featherweight-seo' ) );
		}
		return el(
			'div',
			{ style: { display: 'grid', gap: '16px' } },
			el( 'p', null, __( 'Related posts this one does not link to yet. Based on the last saved version.', 'featherweight-seo' ) ),
			items.map( ( item ) =>
				el(
					'div',
					{ key: item.id },
					el( ExternalLink, { href: item.url }, item.title ),
					el( TextControl, {
						label: __( 'URL to copy', 'featherweight-seo' ),
						hideLabelFromVision: true,
						help: item.matched.join( ', ' ),
						value: item.url,
						readOnly: true,
						onChange: () => {},
						onFocus: ( event ) => event.target.select(),
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
					} )
				)
			)
		);
	}

	wp.plugins.registerPlugin( 'fwseo-links', {
		icon: null,
		render: () =>
			el( Panel, { name: 'fwseo-links', title: __( 'Internal link suggestions', 'featherweight-seo' ) }, el( Suggestions ) ),
	} );
} )( window.wp );
