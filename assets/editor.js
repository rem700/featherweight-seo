/**
 * SEO panel in the block editor sidebar.
 *
 * Plain script on purpose: it uses the packages WordPress already loads in
 * the editor, so the plugin needs no build step. Never loaded on the front end.
 */
( function ( wp ) {
	const { createElement: el, Fragment } = wp.element;
	const { CheckboxControl, TextControl, TextareaControl } = wp.components;
	const { useDispatch, useSelect } = wp.data;
	const { applyFilters } = wp.hooks;
	const { __ } = wp.i18n;
	// The panel moved from edit-post to editor in WordPress 6.6.
	const Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	const KEY = '_fwseo';

	function useFields() {
		const meta = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ), [] );
		const { editPost } = useDispatch( 'core/editor' );
		const fields = ( meta && meta[ KEY ] ) || {};
		return {
			ready: !! meta,
			fields,
			set: ( name, value ) => editPost( { meta: { [ KEY ]: { ...fields, [ name ]: value } } } ),
		};
	}

	function SeoPanel() {
		const { ready, fields, set } = useFields();
		const link = useSelect( ( select ) => select( 'core/editor' ).getPermalink(), [] );
		if ( ! ready ) {
			return null;
		}

		const input = ( Control, name, label, props ) =>
			el( Control, {
				key: name,
				label,
				value: fields[ name ] || '',
				onChange: ( value ) => set( name, value ),
				__nextHasNoMarginBottom: true,
				...( Control === TextControl ? { __next40pxDefaultSize: true } : { rows: 3 } ),
				...props,
			} );
		const checkbox = ( name, label, help ) =>
			el( CheckboxControl, {
				key: name,
				label,
				help,
				checked: !! fields[ name ],
				onChange: ( value ) => set( name, value ),
				__nextHasNoMarginBottom: true,
			} );

		/**
		 * Filters extra elements shown in the SEO panel, below the search fields.
		 *
		 * @param {Array} items React elements, each with a key.
		 */
		const extra = applyFilters( 'fwseo.panel', [] );

		return el(
			Fragment,
			null,
			el(
				Panel,
				{ name: 'fwseo', title: __( 'SEO', 'featherweight-seo' ) },
				el(
					'div',
					{ style: { display: 'grid', gap: '16px' } },
					input( TextControl, 'title', __( 'SEO title', 'featherweight-seo' ), {
						help: __( 'Leave empty to use the template from settings', 'featherweight-seo' ),
					} ),
					input( TextareaControl, 'description', __( 'Meta description', 'featherweight-seo' ), {
						placeholder: __( 'Leave empty to use the excerpt', 'featherweight-seo' ),
						help: __( 'Around 120–155 characters works best.', 'featherweight-seo' ),
					} ),
					input( TextControl, 'canonical', __( 'Canonical URL', 'featherweight-seo' ), {
						type: 'url',
						placeholder: link || '',
					} ),
					checkbox(
						'noindex',
						__( 'Hide from search engines (noindex)', 'featherweight-seo' ),
						__( 'Also removes it from sitemaps and llms.txt', 'featherweight-seo' )
					),
					checkbox( 'nofollow', __( 'Ask search engines not to follow links on this page (nofollow)', 'featherweight-seo' ) ),
					...extra
				)
			),
			el(
				Panel,
				{ name: 'fwseo-social', title: __( 'Social sharing (Open Graph)', 'featherweight-seo' ) },
				el(
					'div',
					{ style: { display: 'grid', gap: '16px' } },
					input( TextControl, 'og_title', __( 'Title for Facebook, Telegram, Viber and others', 'featherweight-seo' ), {
						placeholder: __( 'Leave empty to use the SEO title', 'featherweight-seo' ),
					} ),
					input( TextareaControl, 'og_description', __( 'Description for sharing', 'featherweight-seo' ), {
						placeholder: __( 'Leave empty to use the meta description', 'featherweight-seo' ),
					} ),
					input( TextControl, 'og_image', __( 'Image URL for sharing', 'featherweight-seo' ), {
						type: 'url',
						placeholder: __( 'Leave empty to use the featured image', 'featherweight-seo' ),
						help: __( 'Copy the file URL from the Media Library. 1200×630 pixels works best.', 'featherweight-seo' ),
					} )
				)
			)
		);
	}

	wp.plugins.registerPlugin( 'fwseo', { render: SeoPanel, icon: null } );
} )( window.wp );
