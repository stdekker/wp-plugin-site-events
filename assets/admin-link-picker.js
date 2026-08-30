( function ( apiFetch, htmlEntities, i18n ) {
	'use strict';

	const { decodeEntities } = htmlEntities;
	const { __ } = i18n;

	document.querySelectorAll( '[data-site-events-link-picker]' ).forEach( ( picker ) => {
		const modeInputs = Array.from( picker.querySelectorAll( 'input[name="site_events_link_type"]' ) );
		const panels = Array.from( picker.querySelectorAll( '[data-link-panel]' ) );
		const postIdInput = picker.querySelector( '[data-link-post-id]' );
		const searchInput = picker.querySelector( '[data-link-search]' );
		const status = picker.querySelector( '[data-link-status]' );
		const results = picker.querySelector( '[data-link-results]' );
		const selection = picker.querySelector( '[data-link-selection]' );
		const selectionTitle = picker.querySelector( '[data-link-selection-title]' );
		const selectionType = picker.querySelector( '[data-link-selection-type]' );
		const clearButton = picker.querySelector( '[data-link-clear]' );
		let searchTimer;
		let requestNumber = 0;

		const clearResults = () => {
			results.replaceChildren();
		};

		const updatePanels = () => {
			const selectedMode = modeInputs.find( ( input ) => input.checked )?.value || 'none';

			panels.forEach( ( panel ) => {
				panel.hidden = panel.dataset.linkPanel !== selectedMode;
			} );
		};

		const selectResult = ( result ) => {
			postIdInput.value = String( result.id );
			selectionTitle.textContent = decodeEntities( result.title );
			selectionType.textContent = result.subtype === 'page'
				? __( 'Page', 'site-events' )
				: __( 'Post', 'site-events' );
			selection.hidden = false;
			searchInput.value = '';
			status.textContent = '';
			clearResults();
		};

		const renderResults = ( items ) => {
			clearResults();

			if ( ! items.length ) {
				status.textContent = __( 'No matching posts or pages found.', 'site-events' );
				return;
			}

			status.textContent = '';

			items.forEach( ( item ) => {
				const listItem = document.createElement( 'li' );
				const button = document.createElement( 'button' );
				const title = document.createElement( 'strong' );
				const type = document.createElement( 'span' );

				button.type = 'button';
				button.className = 'site-events-link-picker__result';
				title.textContent = decodeEntities( item.title );
				type.textContent = item.subtype === 'page'
					? __( 'Page', 'site-events' )
					: __( 'Post', 'site-events' );
				button.append( title, type );
				button.addEventListener( 'click', () => selectResult( item ) );
				listItem.append( button );
				results.append( listItem );
			} );
		};

		const search = async () => {
			const term = searchInput.value.trim();
			const currentRequest = ++requestNumber;

			if ( term.length < 2 ) {
				clearResults();
				status.textContent = term.length
					? __( 'Type at least two characters.', 'site-events' )
					: '';
				return;
			}

			status.textContent = __( 'Searching…', 'site-events' );

			try {
				const items = await apiFetch( {
					path: '/wp/v2/search?type=post&subtype%5B%5D=post&subtype%5B%5D=page&per_page=20&_fields=id,title,subtype&search=' + encodeURIComponent( term ),
				} );

				if ( currentRequest === requestNumber ) {
					renderResults( items );
				}
			} catch ( error ) {
				if ( currentRequest === requestNumber ) {
					clearResults();
					status.textContent = __( 'The search could not be completed.', 'site-events' );
				}
			}
		};

		modeInputs.forEach( ( input ) => input.addEventListener( 'change', updatePanels ) );
		searchInput.addEventListener( 'input', () => {
			window.clearTimeout( searchTimer );
			searchTimer = window.setTimeout( search, 300 );
		} );
		clearButton.addEventListener( 'click', () => {
			postIdInput.value = '0';
			selection.hidden = true;
			selectionTitle.textContent = '';
			selectionType.textContent = '';
			searchInput.focus();
		} );

		updatePanels();
	} );
} )( window.wp.apiFetch, window.wp.htmlEntities, window.wp.i18n );
