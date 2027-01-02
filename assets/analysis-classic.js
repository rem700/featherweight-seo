/**
 * Keeps the SEO page analysis box of the classic editor up to date while the
 * author types. The block editor uses analysis.js. No build step.
 */
( function ( wp ) {
	'use strict';

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var timer = 0;
	var last = '';
	var request = 0;

	function byId( id ) {
		return document.getElementById( id );
	}

	function value( id ) {
		var el = byId( id );
		return el ? el.value : '';
	}

	function classicContent() {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		return editor && ! editor.isHidden() ? editor.getContent() : value( 'content' );
	}

	function collect( box ) {
		return {
			id: parseInt( box.getAttribute( 'data-post' ), 10 ),
			title: value( 'title' ),
			content: classicContent(),
			excerpt: value( 'excerpt' ),
			slug: value( 'post_name' ),
			seo_title: value( 'fwseo-seo-title' ),
			description: value( 'fwseo-description' ),
			keyword: value( 'fwseo-focus-keyword' )
		};
	}

	function element( tag, css, text ) {
		var el = document.createElement( tag );
		el.style.cssText = css;
		if ( text ) {
			el.textContent = text;
		}
		return el;
	}

	function render( box, result ) {
		var marks = {
			good: [ '✓', '#007017', __( 'Good', 'featherweight-seo' ) ],
			warn: [ '!', '#8a5a00', __( 'Could be better', 'featherweight-seo' ) ],
			bad: [ '✕', '#b32d2e', __( 'Needs work', 'featherweight-seo' ) ]
		};
		var preview = element( 'div', 'max-width:600px;margin:0 0 12px;padding:10px 12px;border:1px solid #dcdcde;border-radius:4px;background:#fff' );
		var summary = document.createElement( 'p' );
		var list = document.createElement( 'ul' );

		preview.appendChild( element( 'div', 'color:#4d5156;font-size:12px;overflow-wrap:anywhere', result.preview.url ) );
		preview.appendChild( element( 'div', 'color:#1a0dab;font-size:18px;line-height:1.3', result.preview.title ) );
		preview.appendChild( element( 'div', 'color:#4d5156', result.preview.description ) );

		/* translators: 1: passed checks, 2: all checks. */
		summary.appendChild( element( 'strong', '', sprintf( __( 'Checks passed: %1$d of %2$d', 'featherweight-seo' ), result.summary.good, result.summary.total ) ) );

		result.checks.forEach( function ( check ) {
			var mark = marks[ check.status ] || marks.warn;
			var item = element( 'li', 'display:flex;gap:8px;margin:4px 0' );
			var icon = element( 'span', 'flex:0 0 1em;text-align:center;font-weight:700;color:' + mark[ 1 ], mark[ 0 ] );
			var text = document.createElement( 'span' );
			var label = element( 'span', '', mark[ 2 ] + ': ' );
			icon.setAttribute( 'aria-hidden', 'true' );
			label.className = 'screen-reader-text';
			text.appendChild( label );
			text.appendChild( document.createTextNode( check.text ) );
			item.appendChild( icon );
			item.appendChild( text );
			list.appendChild( item );
		} );

		box.replaceChildren( preview, summary, list );
	}

	function update() {
		var box = byId( 'fwseo-analysis-result' );
		if ( ! box ) {
			return;
		}
		var data = collect( box );
		var key = JSON.stringify( data );
		if ( key === last ) {
			return;
		}
		last = key;
		var current = ++request;
		wp.apiFetch( { path: '/fwseo/v1/analyze', method: 'POST', data: data } ).then(
			function ( result ) {
				if ( current === request ) {
					render( box, result );
				}
			},
			function () {
				last = ''; // Try again on the next change; the previous result stays visible.
			}
		);
	}

	function schedule() {
		window.clearTimeout( timer );
		timer = window.setTimeout( update, 1000 );
	}

	function start() {
		if ( ! byId( 'fwseo-analysis-result' ) ) {
			return;
		}
		document.addEventListener( 'input', schedule );
		if ( window.jQuery ) {
			window.jQuery( document ).on( 'tinymce-editor-init', function ( event, editor ) {
				if ( 'content' === editor.id ) {
					editor.on( 'input change undo redo SetContent', schedule );
				}
			} );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )( window.wp );
