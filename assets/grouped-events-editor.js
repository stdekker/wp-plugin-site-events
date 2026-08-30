( function ( blocks, element, i18n, ServerSideRender ) {
	'use strict';

	blocks.registerBlockType( 'site-events/grouped-events', {
		title: i18n.__( 'Grouped Events', 'site-events' ),
		icon: 'calendar-alt',
		category: 'widgets',
		edit: function () {
			return element.createElement( ServerSideRender, {
				block: 'site-events/grouped-events'
			} );
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.serverSideRender );
