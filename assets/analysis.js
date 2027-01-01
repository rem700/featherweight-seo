/**
 * Page analysis in the SEO panel of the block editor. Plain script, no build step.
 */
( function ( wp ) {
	const { createElement: el, useEffect, useRef, useState } = wp.element;
	const { TextControl } = wp.components;
	const { useDispatch, useSelect } = wp.data;
	const { __, sprintf } = wp.i18n;
	const KEY = '_fwseo';
	const MARKS = {
		good: [ '✓', '#007017', __( 'Good', 'featherweight-seo' ) ],
		warn: [ '!', '#8a5a00', __( 'Could be better', 'featherweight-seo' ) ],
		bad: [ '✕', '#b32d2e', __( 'Needs work', 'featherweight-seo' ) ],
	};

	function Preview( { title, url, description } ) {
		return el(
			'div',
			{ style: { padding: '10px 12px', border: '1px solid #dcdcde', borderRadius: '4px', background: '#fff' } },
			el( 'div', { style: { color: '#4d5156', fontSize: '12px', overflowWrap: 'anywhere' } }, url ),
			el( 'div', { style: { color: '#1a0dab', fontSize: '16px', lineHeight: 1.3 } }, title ),
			el( 'div', { style: { color: '#4d5156' } }, description )
		);
	}

	function Check( { status, text } ) {
		const [ mark, color, label ] = MARKS[ status ] || MARKS.warn;
		return el(
			'li',
			{ style: { display: 'flex', gap: '8px', margin: '4px 0' } },
			el( 'span', { 'aria-hidden': true, style: { flex: '0 0 1em', textAlign: 'center', fontWeight: 700, color } }, mark ),
			el( 'span', null, el( 'span', { className: 'screen-reader-text' }, label + ': ' ), text )
		);
	}

	function Analysis() {
		const page = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				title: editor.getEditedPostAttribute( 'title' ) || '',
				excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
				slug: editor.getEditedPostSlug() || '',
				meta: editor.getEditedPostAttribute( 'meta' ),
				// Changes with every edit, unlike the serialized content it is much cheaper to read.
				blocks: select( 'core/block-editor' ).getBlocks(),
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const [ result, setResult ] = useState( null );
		const latest = useRef( 0 );
		const fields = ( page.meta && page.meta[ KEY ] ) || {};

		useEffect( () => {
			const timer = setTimeout( () => {
				const request = ++latest.current;
				wp.apiFetch( {
					path: '/fwseo/v1/analyze',
					method: 'POST',
					data: {
						id: page.id,
						title: page.title,
						excerpt: page.excerpt,
						slug: page.slug,
						content: wp.data.select( 'core/editor' ).getEditedPostContent(),
						seo_title: fields.title || '',
						description: fields.description || '',
						keyword: fields.focus_keyword || '',
					},
				} )
					.then( ( response ) => request === latest.current && setResult( response ) )
					.catch( () => {} ); // The previous result stays visible until the next change.
			}, 1000 );
			return () => clearTimeout( timer );
		}, [ page.id, page.title, page.excerpt, page.slug, page.blocks, fields.title, fields.description, fields.focus_keyword ] );

		return el(
			'div',
			{ style: { display: 'grid', gap: '16px' } },
			el( TextControl, {
				label: __( 'Focus keyword', 'featherweight-seo' ),
				help: __( 'The search phrase this page should be found for. Used only for the page analysis; separate additional keywords with commas.', 'featherweight-seo' ),
				value: fields.focus_keyword || '',
				onChange: ( value ) => editPost( { meta: { [ KEY ]: { ...fields, focus_keyword: value } } } ),
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
			} ),
			result && el( Preview, result.preview ),
			result &&
				el(
					'div',
					null,
					/* translators: 1: passed checks, 2: all checks. */
					el( 'strong', null, sprintf( __( 'Checks passed: %1$d of %2$d', 'featherweight-seo' ), result.summary.good, result.summary.total ) ),
					el( 'ul', null, result.checks.map( ( check ) => el( Check, { key: check.id, ...check } ) ) )
				)
		);
	}

	wp.hooks.addFilter( 'fwseo.panel', 'fwseo/analysis', ( items ) => [ ...items, el( Analysis, { key: 'analysis' } ) ] );
} )( window.wp );
