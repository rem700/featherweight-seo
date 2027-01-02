/**
 * Editor side of the SEO Schema block. The visible part is saved as plain
 * HTML; the structured data is built on the server from the attributes.
 * No build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var FORMATS = [ 'core/bold', 'core/italic', 'core/link' ];

	var types = {
		FAQ: { title: __( 'FAQ', 'calmora-seo' ), icon: 'editor-help', description: __( 'Questions that open to show the answer.', 'calmora-seo' ) },
		HowTo: { title: __( 'How-to', 'calmora-seo' ), icon: 'editor-ol', description: __( 'Step-by-step instructions.', 'calmora-seo' ) },
		Event: { title: __( 'Event', 'calmora-seo' ), icon: 'calendar-alt', description: __( 'Date, place and tickets of an event.', 'calmora-seo' ) },
		Person: { title: __( 'Person', 'calmora-seo' ), icon: 'admin-users', description: __( 'A person with a photo, job title and profiles.', 'calmora-seo' ) },
		Organization: { title: __( 'Organization', 'calmora-seo' ), icon: 'building', description: __( 'A company or group with contact details.', 'calmora-seo' ) },
		Article: { title: __( 'Article type', 'calmora-seo' ), icon: 'media-document', description: __( 'Marks this page as an article, news or technical article. Shows nothing on the page.', 'calmora-seo' ) }
	};

	// Field: [ key, label, input type, required ].
	var forms = {
		HowTo: [
			[ 'name', __( 'What the instructions are for', 'calmora-seo' ), 'text', true ],
			[ 'description', __( 'Introduction', 'calmora-seo' ), 'textarea' ],
			[ 'minutes', __( 'Total time in minutes', 'calmora-seo' ), 'number' ]
		],
		Event: [
			[ 'name', __( 'Event name', 'calmora-seo' ), 'text', true ],
			[ 'startDate', __( 'Starts', 'calmora-seo' ), 'datetime-local', true ],
			[ 'endDate', __( 'Ends', 'calmora-seo' ), 'datetime-local' ],
			[ 'location', __( 'Venue name', 'calmora-seo' ), 'text' ],
			[ 'address', __( 'Venue address', 'calmora-seo' ), 'text' ],
			[ 'onlineUrl', __( 'Link to the online event', 'calmora-seo' ), 'url' ],
			[ 'description', __( 'Description', 'calmora-seo' ), 'textarea' ],
			[ 'image', __( 'Image', 'calmora-seo' ), 'image' ],
			[ 'organizer', __( 'Organizer', 'calmora-seo' ), 'text' ],
			[ 'price', __( 'Ticket price (0 if free)', 'calmora-seo' ), 'text' ],
			[ 'currency', __( 'Currency code (e.g. EUR)', 'calmora-seo' ), 'text' ],
			[ 'url', __( 'Link to tickets', 'calmora-seo' ), 'url' ],
			[ 'status', __( 'Status', 'calmora-seo' ), 'select', false, [
				{ value: 'EventScheduled', label: __( 'As planned', 'calmora-seo' ) },
				{ value: 'EventRescheduled', label: __( 'Moved to a new date', 'calmora-seo' ) },
				{ value: 'EventPostponed', label: __( 'Postponed', 'calmora-seo' ) },
				{ value: 'EventMovedOnline', label: __( 'Moved online', 'calmora-seo' ) },
				{ value: 'EventCancelled', label: __( 'Cancelled', 'calmora-seo' ) }
			] ]
		],
		Person: [
			[ 'name', __( 'Name', 'calmora-seo' ), 'text', true ],
			[ 'jobTitle', __( 'Job title', 'calmora-seo' ), 'text' ],
			[ 'description', __( 'About', 'calmora-seo' ), 'textarea' ],
			[ 'image', __( 'Photo', 'calmora-seo' ), 'image' ],
			[ 'url', __( 'Website', 'calmora-seo' ), 'url' ],
			[ 'sameAs', __( 'Profiles on other sites, one link per line', 'calmora-seo' ), 'textarea' ]
		],
		Organization: [
			[ 'name', __( 'Name', 'calmora-seo' ), 'text', true ],
			[ 'description', __( 'About', 'calmora-seo' ), 'textarea' ],
			[ 'image', __( 'Logo', 'calmora-seo' ), 'image' ],
			[ 'address', __( 'Address', 'calmora-seo' ), 'text' ],
			[ 'phone', __( 'Phone', 'calmora-seo' ), 'tel' ],
			[ 'email', __( 'Email', 'calmora-seo' ), 'email' ],
			[ 'url', __( 'Website', 'calmora-seo' ), 'url' ],
			[ 'sameAs', __( 'Profiles on other sites, one link per line', 'calmora-seo' ), 'textarea' ]
		],
		Article: [
			[ 'articleType', __( 'Article type', 'calmora-seo' ), 'select', false, [
				{ value: 'Article', label: __( 'Article', 'calmora-seo' ) },
				{ value: 'BlogPosting', label: __( 'Blog post', 'calmora-seo' ) },
				{ value: 'NewsArticle', label: __( 'News article', 'calmora-seo' ) },
				{ value: 'TechArticle', label: __( 'Technical article', 'calmora-seo' ) }
			] ]
		]
	};

	function isUrl( value ) {
		return /^https?:\/\/[^\s<>"]+$/i.test( value || '' );
	}

	/** Dates are stored as text too: formatting them in save() would depend on the editor's language. */
	function dateText( fields ) {
		var format = wp.date.getSettings().formats.datetime;
		var start = fields.startDate ? wp.date.date( format, fields.startDate ) : '';
		var end = fields.endDate ? wp.date.date( format, fields.endDate ) : '';
		return end ? start + ' – ' + end : start;
	}

	function field( config, fields, set ) {
		var key = config[ 0 ];
		var type = config[ 2 ];
		var props = {
			key: key,
			label: config[ 1 ] + ( config[ 3 ] ? ' *' : '' ),
			value: fields[ key ] || '',
			onChange: function ( value ) {
				set( key, value );
			},
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true
		};
		if ( 'textarea' === type ) {
			delete props.__next40pxDefaultSize;
			props.rows = 3;
			return el( c.TextareaControl, props );
		}
		if ( 'select' === type ) {
			props.options = config[ 4 ];
			return el( c.SelectControl, props );
		}
		if ( 'image' === type ) {
			props.type = 'url';
			return el( 'div', { key: key },
				el( c.TextControl, props ),
				el( be.MediaUploadCheck, null, el( be.MediaUpload, {
					allowedTypes: [ 'image' ],
					onSelect: function ( media ) {
						set( key, media.url );
					},
					render: function ( arg ) {
						return el( c.Button, { variant: 'secondary', onClick: arg.open, style: { marginTop: '8px' } }, __( 'Choose from the Media Library', 'calmora-seo' ) );
					}
				} ) )
			);
		}
		props.type = type;
		return el( c.TextControl, props );
	}

	function itemEditor( isFaq, items, setItems ) {
		function change( index, key, value ) {
			setItems( items.map( function ( item, i ) {
				var copy = Object.assign( {}, item );
				if ( i === index ) {
					copy[ key ] = value;
				}
				return copy;
			} ) );
		}
		function move( index, by ) {
			var copy = items.slice();
			copy.splice( index + by, 0, copy.splice( index, 1 )[ 0 ] );
			setItems( copy );
		}
		return el( 'div', { style: { display: 'grid', gap: '12px' } },
			items.map( function ( item, i ) {
				return el( 'div', { key: i, style: { borderLeft: '3px solid #c3c4c7', paddingLeft: '12px' } },
					el( be.RichText, { tagName: 'div', style: { fontWeight: 600 }, value: item.title || '', allowedFormats: [], placeholder: isFaq ? __( 'Question', 'calmora-seo' ) : __( 'Step name', 'calmora-seo' ), onChange: function ( v ) {
						change( i, 'title', v );
					} } ),
					el( be.RichText, { tagName: 'div', value: item.text || '', allowedFormats: FORMATS, placeholder: isFaq ? __( 'Answer', 'calmora-seo' ) : __( 'What to do in this step', 'calmora-seo' ), onChange: function ( v ) {
						change( i, 'text', v );
					} } ),
					el( 'div', null,
						el( c.Button, { icon: 'arrow-up-alt2', size: 'small', label: __( 'Move up', 'calmora-seo' ), disabled: 0 === i, onClick: function () {
							move( i, -1 );
						} } ),
						el( c.Button, { icon: 'arrow-down-alt2', size: 'small', label: __( 'Move down', 'calmora-seo' ), disabled: i === items.length - 1, onClick: function () {
							move( i, 1 );
						} } ),
						el( c.Button, { icon: 'trash', size: 'small', label: __( 'Remove', 'calmora-seo' ), onClick: function () {
							setItems( items.filter( function ( x, n ) {
								return n !== i;
							} ) );
						} } )
					)
				);
			} ),
			el( 'div', null, el( c.Button, { variant: 'secondary', onClick: function () {
				setItems( items.concat( [ { title: '', text: '' } ] ) );
			} }, isFaq ? __( 'Add question', 'calmora-seo' ) : __( 'Add step', 'calmora-seo' ) ) )
		);
	}

	function Edit( props ) {
		var a = props.attributes;
		var hasItems = 'FAQ' === a.type || 'HowTo' === a.type;
		var items = a.items.length ? a.items : [ { title: '', text: '' } ];

		function set( key, value ) {
			var fields = Object.assign( {}, a.fields );
			fields[ key ] = value;
			if ( 'Event' === a.type ) {
				fields.dateText = dateText( fields );
			}
			props.setAttributes( { fields: fields } );
		}

		return el( 'div', be.useBlockProps( { style: { border: '1px solid #c3c4c7', borderRadius: '4px', padding: '16px' } } ),
			el( 'div', { style: { fontSize: '12px', textTransform: 'uppercase', marginBottom: '12px', opacity: 0.7 } }, types[ a.type ].title ),
			el( 'div', { style: { display: 'grid', gap: '12px', marginBottom: hasItems && forms[ a.type ] ? '16px' : 0 } },
				( forms[ a.type ] || [] ).map( function ( config ) {
					return field( config, a.fields, set );
				} )
			),
			hasItems ? itemEditor( 'FAQ' === a.type, items, function ( next ) {
				props.setAttributes( { items: next } );
			} ) : null,
			'Event' === a.type && ! ( a.fields.name && a.fields.startDate && ( a.fields.location || a.fields.address || a.fields.onlineUrl ) ) ?
				el( 'p', { style: { fontSize: '13px' } }, __( 'Structured data is added once the name, start date and a venue or online link are filled in.', 'calmora-seo' ) ) : null
		);
	}

	function text( tag, value ) {
		return value ? el( tag, null, value ) : null;
	}

	function link( url, label ) {
		return isUrl( url ) ? el( 'p', null, el( 'a', { href: url }, label || url ) ) : null;
	}

	function image( fields ) {
		return isUrl( fields.image ) ? el( 'img', { src: fields.image, alt: fields.name || '', loading: 'lazy', style: { maxWidth: '100%', height: 'auto' } } ) : null;
	}

	function save( props ) {
		var a = props.attributes;
		var f = a.fields;
		var items = a.items.filter( function ( item ) {
			return item.title || item.text;
		} );
		var blockProps = be.useBlockProps.save();
		var Content = be.RichText.Content;

		switch ( a.type ) {
			case 'FAQ':
				return el( 'div', blockProps, items.map( function ( item, i ) {
					return el( 'details', { key: i },
						el( Content, { tagName: 'summary', value: item.title } ),
						el( Content, { tagName: 'p', value: item.text } )
					);
				} ) );
			case 'HowTo':
				return el( 'div', blockProps,
					f.name ? el( 'p', null, el( 'strong', null, f.name ) ) : null,
					text( 'p', f.description ),
					el( 'ol', null, items.map( function ( item, i ) {
						return el( 'li', { key: i },
							item.title ? el( Content, { tagName: 'strong', value: item.title } ) : null,
							item.text ? el( Content, { tagName: 'p', value: item.text } ) : null
						);
					} ) )
				);
			case 'Event':
				return el( 'div', blockProps,
					image( f ),
					f.name ? el( 'p', null, el( 'strong', null, f.name ) ) : null,
					text( 'p', f.dateText ),
					text( 'p', [ f.location, f.address ].filter( Boolean ).join( ', ' ) ),
					text( 'p', f.description ),
					text( 'p', f.organizer ),
					text( 'p', f.price && f.currency ? f.price + ' ' + f.currency : '' ),
					link( f.onlineUrl ),
					link( f.url )
				);
			case 'Person':
			case 'Organization':
				return el( 'div', blockProps,
					image( f ),
					f.name ? el( 'p', null, el( 'strong', null, f.name ) ) : null,
					text( 'p', f.jobTitle ),
					text( 'p', f.description ),
					text( 'p', f.address ),
					f.phone ? el( 'p', null, el( 'a', { href: 'tel:' + f.phone.replace( /[^0-9+]/g, '' ) }, f.phone ) ) : null,
					f.email ? el( 'p', null, el( 'a', { href: 'mailto:' + f.email }, f.email ) ) : null,
					link( f.url ),
					( f.sameAs || '' ).split( /\s+/ ).filter( isUrl ).map( function ( url, i ) {
						return el( 'p', { key: i }, el( 'a', { href: url }, url ) );
					} )
				);
		}
		return null;
	}

	wp.blocks.registerBlockType( 'fwseo/schema', {
		edit: Edit,
		save: save,
		variations: Object.keys( types ).map( function ( type ) {
			return {
				name: type.toLowerCase(),
				title: 'SEO: ' + types[ type ].title,
				description: types[ type ].description,
				icon: types[ type ].icon,
				attributes: { type: type },
				isDefault: 'FAQ' === type,
				isActive: [ 'type' ],
				scope: [ 'inserter', 'transform' ]
			};
		} )
	} );
} )( window.wp );
