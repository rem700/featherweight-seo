/**
 * Editor side of the locations block. The list is rendered on the server. No build step.
 */
( function ( wp ) {
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { Disabled, PanelBody, SelectControl, ToggleControl } = wp.components;
	const { __ } = wp.i18n;
	const locations = window.fwseoLocations || [];

	wp.blocks.registerBlockType( 'fwseo/locations', {
		edit: ( { attributes, setAttributes } ) =>
			el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Locations', 'calmora-seo' ) },
						el( SelectControl, {
							label: __( 'Show', 'calmora-seo' ),
							value: attributes.location,
							options: [ { value: 0, label: __( 'All locations', 'calmora-seo' ) }, ...locations ],
							onChange: ( value ) => setAttributes( { location: parseInt( value, 10 ) } ),
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
						} ),
						el( ToggleControl, {
							label: __( 'Map', 'calmora-seo' ),
							help: __( 'Loads a map from openstreetmap.org.', 'calmora-seo' ),
							checked: attributes.map,
							onChange: ( map ) => setAttributes( { map } ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					locations.length
						? el( Disabled, null, el( wp.serverSideRender, { block: 'fwseo/locations', attributes } ) )
						: __( 'Add your locations under Settings → Locations first.', 'calmora-seo' )
				)
			),
		save: () => null,
	} );
} )( window.wp );
