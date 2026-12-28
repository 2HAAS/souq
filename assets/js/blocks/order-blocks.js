/**
 * Editor UI for the souq/order-* blocks. Plain JavaScript: the theme has no
 * build step. Titles, icons and attributes come from the PHP registration.
 */
( function ( blocks, element, blockEditor, components, i18n, ServerSideRender ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var actions = ( window.souqOrderBlocks && window.souqOrderBlocks.actions ) || [];

	// Disabled keeps links in the preview from navigating away from the editor.
	function preview( name, attributes ) {
		return el(
			'div',
			blockEditor.useBlockProps(),
			el( components.Disabled, {}, el( ServerSideRender, { block: name, attributes: attributes } ) )
		);
	}

	function save() {
		return null;
	}

	[ 'souq/order-summary', 'souq/order-details', 'souq/order-message' ].forEach( function ( name ) {
		blocks.registerBlockType( name, {
			edit: function ( props ) {
				return preview( name, props.attributes );
			},
			save: save,
		} );
	} );

	blocks.registerBlockType( 'souq/order-button', {
		edit: function ( props ) {
			var attributes = props.attributes;

			return el(
				element.Fragment,
				{},
				el(
					blockEditor.InspectorControls,
					{},
					el(
						components.PanelBody,
						{ title: __( 'Button settings', 'souq' ), initialOpen: true },
						el( components.TextControl, {
							label: __( 'Text', 'souq' ),
							value: attributes.label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							},
						} ),
						el( components.SelectControl, {
							label: __( 'Leads to', 'souq' ),
							help: __( 'Payment appears only while the order can still be paid, and My account only to signed-in shoppers.', 'souq' ),
							value: attributes.action,
							options: actions,
							onChange: function ( value ) {
								props.setAttributes( { action: value } );
							},
						} ),
						el( components.SelectControl, {
							label: __( 'Style', 'souq' ),
							value: attributes.look,
							options: [
								{ label: __( 'Solid', 'souq' ), value: 'primary' },
								{ label: __( 'Outline', 'souq' ), value: 'outline' },
							],
							onChange: function ( value ) {
								props.setAttributes( { look: value } );
							},
						} )
					)
				),
				preview( 'souq/order-button', attributes )
			);
		},
		save: save,
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n,
	window.wp.serverSideRender
);
