/**
 * Editor script for the commonsbooking/items block.
 *
 * Plain JS using the wp.* globals, no build step required.
 * The frontend output is rendered in PHP, see CommonsBooking\Wordpress\Block\Items.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, Disabled } = wp.components;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;

	const QUERY = { per_page: -1, orderby: 'title', order: 'asc', _fields: 'id,title' };

	function toOptions( records, emptyLabel ) {
		const options = [ { value: 0, label: emptyLabel } ];
		( records || [] ).forEach( function ( r ) {
			options.push( { value: r.id, label: ( r.title && r.title.rendered ) || '#' + r.id } );
		} );
		return options;
	}

	registerBlockType( 'commonsbooking/items', {
		edit: function ( props ) {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();

			const data = useSelect( function ( select ) {
				const core = select( 'core' );
				return {
					items: core.getEntityRecords( 'postType', 'cb_item', QUERY ),
					locations: core.getEntityRecords( 'postType', 'cb_location', QUERY ),
					categories: core.getEntityRecords( 'taxonomy', 'cb_items_category', {
						per_page: -1,
						_fields: 'id,slug,name',
					} ),
				};
			}, [] );

			const categoryOptions = [ { value: '', label: __( 'All categories', 'commonsbooking' ) } ].concat(
				( data.categories || [] ).map( function ( c ) {
					return { value: c.slug, label: c.name };
				} )
			);

			// The shortcode ignores all other filters when a location is set.
			const locationSet = attributes.locationId > 0;

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Filter', 'commonsbooking' ) },
						el( SelectControl, {
							label: __( 'Location', 'commonsbooking' ),
							help: __( 'Only items available at this location. Overrides the other filters.', 'commonsbooking' ),
							value: attributes.locationId,
							options: toOptions( data.locations, __( 'Any location', 'commonsbooking' ) ),
							onChange: function ( v ) {
								setAttributes( { locationId: parseInt( v, 10 ) || 0 } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Item', 'commonsbooking' ),
							value: attributes.itemId,
							disabled: locationSet,
							options: toOptions( data.items, __( 'All items', 'commonsbooking' ) ),
							onChange: function ( v ) {
								setAttributes( { itemId: parseInt( v, 10 ) || 0 } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Category', 'commonsbooking' ),
							value: attributes.categorySlug,
							disabled: locationSet,
							options: categoryOptions,
							onChange: function ( v ) {
								setAttributes( { categorySlug: v } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					el(
						Disabled,
						null,
						el( ServerSideRender, {
							block: 'commonsbooking/items',
							attributes: attributes,
						} )
					)
				)
			);
		},
		// Dynamic block: markup comes from PHP.
		save: function () {
			return null;
		},
	} );
} )( window.wp );
