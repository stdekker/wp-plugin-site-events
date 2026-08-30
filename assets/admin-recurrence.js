( function ( i18n ) {
	'use strict';

	const { __, _n, sprintf } = i18n;

	document.querySelectorAll( '[data-site-events-recurrence]' ).forEach( ( recurrence ) => {
		const frequency = recurrence.querySelector( '[data-recurrence-frequency]' );
		const interval = recurrence.querySelector( '[data-recurrence-interval]' );
		const intervalUnit = recurrence.querySelector( '[data-recurrence-interval-unit]' );
		const endMode = recurrence.querySelector( '[data-recurrence-end-mode]' );
		const summary = recurrence.querySelector( '[data-recurrence-summary]' );
		const startDate = document.querySelector( '[data-event-start-date]' );
		const endDate = document.querySelector( '[data-event-end-date]' );
		const startTime = document.querySelector( '[data-event-start-time]' );
		const endTime = document.querySelector( '[data-event-end-time]' );
		const panels = Array.from( recurrence.querySelectorAll( '[data-recurrence-panel]' ) );
		const endPanels = Array.from( recurrence.querySelectorAll( '[data-recurrence-end-panel]' ) );
		const exceptions = recurrence.querySelector( '[data-recurrence-exceptions]' );
		const exceptionList = exceptions.querySelector( '[data-exception-list]' );
		const exceptionTemplate = exceptions.querySelector( '[data-exception-template]' );
		const exceptionAdd = exceptions.querySelector( '[data-exception-add]' );
		const exceptionStatus = exceptions.querySelector( '[data-exception-status]' );
		const exceptionLimit = Number( exceptions.dataset.exceptionLimit ) || 100;

		const setPanelState = ( panel, visible ) => {
			panel.hidden = ! visible;
			panel.querySelectorAll( 'input, select, button' ).forEach( ( field ) => {
				field.disabled = ! visible;
			} );
		};

		const getExceptionRows = () => Array.from( exceptionList.querySelectorAll( '[data-exception-row]' ) );
		const getExceptionDates = () => Array.from( exceptionList.querySelectorAll( '[data-exception-date]' ) );

		const validateExceptionDates = () => {
			const dates = getExceptionDates();
			const occurrences = new Map();

			dates.forEach( ( field ) => {
				field.setCustomValidity( '' );

				if ( field.value ) {
					occurrences.set( field.value, ( occurrences.get( field.value ) || 0 ) + 1 );
				}
			} );

			const hasDuplicates = Array.from( occurrences.values() ).some( ( count ) => count > 1 );

			if ( hasDuplicates ) {
				dates.forEach( ( field ) => {
					if ( field.value && occurrences.get( field.value ) > 1 ) {
						field.setCustomValidity( __( 'Exception dates must be unique.', 'site-events' ) );
					}
				} );
			}

			exceptionAdd.disabled = frequency.value === 'none' || dates.length >= exceptionLimit;
			exceptionStatus.textContent = hasDuplicates
				? __( 'Exception dates must be unique.', 'site-events' )
				: dates.length >= exceptionLimit
					? sprintf( __( 'A maximum of %d exception dates is allowed.', 'site-events' ), exceptionLimit )
					: '';
		};

		const getStartDate = () => {
			if ( ! /^\d{4}-\d{2}-\d{2}$/.test( startDate.value ) ) {
				return null;
			}

			return new Date( startDate.value + 'T00:00:00Z' );
		};

		const ensureWeeklyDay = () => {
			const checkboxes = Array.from( recurrence.querySelectorAll( 'input[name="site_events_recurrence_weekdays[]"]' ) );

			if ( frequency.value !== 'weekly' || checkboxes.some( ( checkbox ) => checkbox.checked ) ) {
				return;
			}

			const date = getStartDate();
			const weekday = date ? date.getUTCDay() || 7 : 1;
			const matchingCheckbox = checkboxes.find( ( checkbox ) => Number( checkbox.value ) === weekday );

			if ( matchingCheckbox ) {
				matchingCheckbox.checked = true;
			}
		};

		const updateIntervalUnit = () => {
			const units = {
				daily: [ __( 'day', 'site-events' ), __( 'days', 'site-events' ) ],
				weekly: [ __( 'week', 'site-events' ), __( 'weeks', 'site-events' ) ],
				monthly_date: [ __( 'month', 'site-events' ), __( 'months', 'site-events' ) ],
				monthly_weekday: [ __( 'month', 'site-events' ), __( 'months', 'site-events' ) ],
				yearly: [ __( 'year', 'site-events' ), __( 'years', 'site-events' ) ],
			};
			const labels = units[ frequency.value ];

			intervalUnit.textContent = labels ? labels[ Number( interval.value ) === 1 ? 0 : 1 ] : '';
		};

		const buildSummary = () => {
			const amount = Math.max( 1, Number( interval.value ) || 1 );
			const date = getStartDate();
			let text = __( 'Does not repeat', 'site-events' );

			if ( frequency.value === 'daily' ) {
				text = amount === 1 ? __( 'Every day', 'site-events' ) : sprintf( __( 'Every %d days', 'site-events' ), amount );
			} else if ( frequency.value === 'weekly' ) {
				const days = Array.from( recurrence.querySelectorAll( 'input[name="site_events_recurrence_weekdays[]"]:checked' ) )
					.map( ( checkbox ) => checkbox.closest( 'label' ).textContent.trim() );
				text = amount === 1 ? __( 'Every week', 'site-events' ) : sprintf( __( 'Every %d weeks', 'site-events' ), amount );
				text += days.length ? ' — ' + days.join( ', ' ) : '';
			} else if ( frequency.value === 'monthly_date' ) {
				const day = date ? date.getUTCDate() : 1;
				text = amount === 1
					? sprintf( __( 'Every month on day %d', 'site-events' ), day )
					: sprintf( __( 'Every %1$d months on day %2$d', 'site-events' ), amount, day );
			} else if ( frequency.value === 'monthly_weekday' ) {
				const ordinal = recurrence.querySelector( '[name="site_events_recurrence_monthly_ordinal"]' ).selectedOptions[ 0 ].textContent;
				const weekday = recurrence.querySelector( '[name="site_events_recurrence_monthly_weekday"]' ).selectedOptions[ 0 ].textContent;
				text = amount === 1
					? sprintf( __( 'Every month on the %1$s %2$s', 'site-events' ), ordinal, weekday )
					: sprintf( __( 'Every %1$d months on the %2$s %3$s', 'site-events' ), amount, ordinal, weekday );
			} else if ( frequency.value === 'yearly' ) {
				const annualDate = date ? date.toLocaleDateString( document.documentElement.lang || undefined, { month: 'long', day: 'numeric', timeZone: 'UTC' } ) : '';
				text = amount === 1
					? sprintf( __( 'Every year on %s', 'site-events' ), annualDate )
					: sprintf( __( 'Every %1$d years on %2$s', 'site-events' ), amount, annualDate );
			}

			if ( frequency.value !== 'none' && endMode.value === 'until' ) {
				const until = recurrence.querySelector( '[name="site_events_recurrence_until"]' ).value;
				text += until ? ' — ' + sprintf( __( 'until %s', 'site-events' ), until ) : '';
			} else if ( frequency.value !== 'none' && endMode.value === 'count' ) {
				const count = Math.max( 1, Number( recurrence.querySelector( '[name="site_events_recurrence_count"]' ).value ) || 1 );
				text += ' — ' + sprintf( __( '%d occurrences', 'site-events' ), count );
			}

			if ( frequency.value !== 'none' ) {
				const exceptionCount = getExceptionDates().filter( ( field ) => field.value ).length;

				if ( exceptionCount ) {
					text += ' — ' + sprintf(
						_n( '%d exception date', '%d exception dates', exceptionCount, 'site-events' ),
						exceptionCount
					);
				}
			}

			summary.textContent = text;
		};

		const validateTimes = () => {
			const sameDay = ! endDate.value || endDate.value <= startDate.value;

			startTime.setCustomValidity( '' );
			endTime.setCustomValidity( '' );
			endTime.min = sameDay ? startTime.value : '';

			if ( startTime.value && ! startDate.value ) {
				startTime.setCustomValidity( __( 'Enter a start date before adding a time.', 'site-events' ) );
			}

			if ( endTime.value && ! startTime.value ) {
				endTime.setCustomValidity( __( 'Enter a start time before adding an end time.', 'site-events' ) );
			} else if ( endTime.value && sameDay && endTime.value < startTime.value ) {
				endTime.setCustomValidity( __( 'The end time cannot be earlier than the start time on the same day.', 'site-events' ) );
			}
		};

		const update = () => {
			const currentFrequency = frequency.value;

			panels.forEach( ( panel ) => {
				const panelName = panel.dataset.recurrencePanel;
				const visible = [ 'interval', 'ending', 'exceptions' ].includes( panelName )
					? currentFrequency !== 'none'
					: panelName === currentFrequency;

				setPanelState( panel, visible );
			} );

			endPanels.forEach( ( panel ) => {
				setPanelState( panel, currentFrequency !== 'none' && panel.dataset.recurrenceEndPanel === endMode.value );
			} );

			ensureWeeklyDay();
			updateIntervalUnit();
			validateExceptionDates();
			buildSummary();

			endDate.min = startDate.value;
			recurrence.querySelector( '[name="site_events_recurrence_until"]' ).min = startDate.value;
			validateTimes();
		};

		recurrence.addEventListener( 'change', update );
		recurrence.addEventListener( 'input', update );
		startDate.addEventListener( 'change', update );
		startDate.addEventListener( 'input', update );
		endDate.addEventListener( 'change', update );
		endDate.addEventListener( 'input', update );
		startTime.addEventListener( 'change', update );
		startTime.addEventListener( 'input', update );
		endTime.addEventListener( 'change', update );
		endTime.addEventListener( 'input', update );
		exceptionAdd.addEventListener( 'click', () => {
			if ( getExceptionRows().length >= exceptionLimit ) {
				return;
			}

			const row = exceptionTemplate.content.firstElementChild.cloneNode( true );
			exceptionList.appendChild( row );
			update();
			row.querySelector( '[data-exception-date]' ).focus();
		} );
		exceptionList.addEventListener( 'click', ( event ) => {
			const removeButton = event.target.closest( '[data-exception-remove]' );

			if ( ! removeButton ) {
				return;
			}

			removeButton.closest( '[data-exception-row]' ).remove();
			update();
			exceptionAdd.focus();
		} );
		update();
	} );
} )( window.wp.i18n );
