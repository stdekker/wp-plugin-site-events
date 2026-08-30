<?php
/**
 * Event registration, editing, recurrence, and administration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Events_Event {
	private Site_Events_Plugin $plugin;

	public function __construct( Site_Events_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function render_time_validation_notice(): void {
		if ( ! isset( $_GET['site_events_time_error'] ) ) {
			return;
		}

		$error = sanitize_key( wp_unslash( $_GET['site_events_time_error'] ) );
		$messages = array(
			'missing_date'  => __( 'Event times were cleared because a start date is required.', 'site-events' ),
			'missing_start' => __( 'The end time was cleared because a start time is required.', 'site-events' ),
			'invalid_range' => __( 'The end time was cleared because it cannot be earlier than the start time on the same day.', 'site-events' ),
		);

		if ( ! isset( $messages[ $error ] ) ) {
			return;
		}
		?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $messages[ $error ] ); ?></p></div>
		<?php
	}

	public function register_post_type(): void {
		$archive_slug = $this->plugin->get_archive_slug();
		$labels = array(
			'name'               => __( 'Events', 'site-events' ),
			'singular_name'      => __( 'Event', 'site-events' ),
			'menu_name'          => __( 'Events', 'site-events' ),
			'name_admin_bar'     => __( 'Event', 'site-events' ),
			'add_new'            => __( 'Add New', 'site-events' ),
			'add_new_item'       => __( 'Add New Event', 'site-events' ),
			'new_item'           => __( 'New Event', 'site-events' ),
			'edit_item'          => __( 'Edit Event', 'site-events' ),
			'view_item'          => __( 'View Event', 'site-events' ),
			'all_items'          => __( 'All Events', 'site-events' ),
			'archives'           => $this->plugin->get_archive_title(),
			'search_items'       => __( 'Search Events', 'site-events' ),
			'not_found'          => __( 'No events found.', 'site-events' ),
			'not_found_in_trash' => __( 'No events found in Trash.', 'site-events' ),
		);

		register_post_type(
			Site_Events_Plugin::POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => true,
				'show_in_rest'       => true,
				'show_in_nav_menus'  => true,
				'has_archive'        => $archive_slug,
				'menu_icon'          => 'dashicons-calendar-alt',
				'supports'           => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'rewrite'            => array(
					'slug'       => $archive_slug,
					'with_front' => false,
				),
			)
		);
	}

	public function register_taxonomy(): void {
		$archive_slug = $this->plugin->get_archive_slug();
		$labels = array(
			'name'              => __( 'Event Categories', 'site-events' ),
			'singular_name'     => __( 'Event Category', 'site-events' ),
			'search_items'      => __( 'Search Event Categories', 'site-events' ),
			'all_items'         => __( 'All Event Categories', 'site-events' ),
			'parent_item'       => __( 'Parent Event Category', 'site-events' ),
			'parent_item_colon' => __( 'Parent Event Category:', 'site-events' ),
			'edit_item'         => __( 'Edit Event Category', 'site-events' ),
			'update_item'       => __( 'Update Event Category', 'site-events' ),
			'add_new_item'      => __( 'Add New Event Category', 'site-events' ),
			'new_item_name'     => __( 'New Event Category Name', 'site-events' ),
			'menu_name'         => __( 'Event Categories', 'site-events' ),
		);

		register_taxonomy(
			Site_Events_Plugin::TAXONOMY,
			array( Site_Events_Plugin::POST_TYPE ),
			array(
				'labels'            => $labels,
				'hierarchical'      => true,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => $archive_slug,
					'with_front' => false,
				),
			)
		);
	}

	public function register_meta(): void {
		$meta_args = array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => array( $this, 'sanitize_date' ),
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		);

		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::START_DATE_META_KEY, $meta_args );
		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::END_DATE_META_KEY, $meta_args );

		$time_meta_args = array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => array( $this, 'sanitize_time' ),
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		);

		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::START_TIME_META_KEY, $time_meta_args );
		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::END_TIME_META_KEY, $time_meta_args );
		register_post_meta(
			Site_Events_Plugin::POST_TYPE,
			Site_Events_Plugin::PRIORITY_META_KEY,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'show_in_rest'      => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		register_post_meta(
			Site_Events_Plugin::POST_TYPE,
			Site_Events_Plugin::LINK_POST_ID_META_KEY,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		register_post_meta(
			Site_Events_Plugin::POST_TYPE,
			Site_Events_Plugin::LINK_URL_META_KEY,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( $this, 'sanitize_external_url' ),
				'auth_callback'     => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		$recurrence_meta = array(
			Site_Events_Plugin::RECURRENCE_FREQUENCY_META_KEY => array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_frequency' ),
			),
			Site_Events_Plugin::RECURRENCE_INTERVAL_META_KEY => array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_interval' ),
			),
			Site_Events_Plugin::RECURRENCE_WEEKDAYS_META_KEY => array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_weekdays' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			),
			Site_Events_Plugin::RECURRENCE_MONTHLY_ORDINAL_META_KEY => array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_monthly_ordinal' ),
			),
			Site_Events_Plugin::RECURRENCE_MONTHLY_WEEKDAY_META_KEY => array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_monthly_weekday' ),
			),
			Site_Events_Plugin::RECURRENCE_END_MODE_META_KEY => array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_end_mode' ),
			),
			Site_Events_Plugin::RECURRENCE_UNTIL_META_KEY => array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_date' ),
			),
			Site_Events_Plugin::RECURRENCE_COUNT_META_KEY => array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_count' ),
			),
			Site_Events_Plugin::RECURRENCE_EXCEPTIONS_META_KEY => array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_recurrence_exceptions' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'     => 'array',
						'maxItems' => Site_Events_Plugin::MAX_RECURRENCE_EXCEPTIONS,
						'items'    => array(
							'type'   => 'string',
							'format' => 'date',
						),
					),
				),
			),
		);

		foreach ( $recurrence_meta as $meta_key => $args ) {
			register_post_meta(
				Site_Events_Plugin::POST_TYPE,
				$meta_key,
				array_merge(
					array(
						'single'        => true,
						'show_in_rest'  => true,
						'auth_callback' => static function (): bool {
							return current_user_can( 'edit_posts' );
						},
					),
					$args
				)
			);
		}

		$internal_meta_args = array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => array( $this, 'sanitize_date' ),
			'auth_callback'     => static function (): bool {
				return false;
			},
		);

		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::NEXT_START_META_KEY, $internal_meta_args );
		register_post_meta( Site_Events_Plugin::POST_TYPE, Site_Events_Plugin::NEXT_END_META_KEY, $internal_meta_args );
	}

	public function add_meta_boxes(): void {
		remove_meta_box( 'postcustom', Site_Events_Plugin::POST_TYPE, 'normal' );

		add_meta_box(
			'site-events-dates',
			__( 'Event Dates', 'site-events' ),
			array( $this, 'render_dates_meta_box' ),
			Site_Events_Plugin::POST_TYPE,
			'normal',
			'default'
		);

		add_meta_box(
			'site-events-link',
			__( 'Event Link', 'site-events' ),
			array( $this, 'render_link_meta_box' ),
			Site_Events_Plugin::POST_TYPE,
			'normal',
			'default'
		);
	}

	public function render_dates_meta_box( WP_Post $post ): void {
		$start_date = get_post_meta( $post->ID, Site_Events_Plugin::START_DATE_META_KEY, true );
		$end_date   = get_post_meta( $post->ID, Site_Events_Plugin::END_DATE_META_KEY, true );
		$start_time = get_post_meta( $post->ID, Site_Events_Plugin::START_TIME_META_KEY, true );
		$end_time   = get_post_meta( $post->ID, Site_Events_Plugin::END_TIME_META_KEY, true );
		$rule       = $this->get_recurrence_rule( $post->ID, (string) $start_date );
		$weekdays   = $this->get_weekday_labels();

		wp_nonce_field( Site_Events_Plugin::NONCE_ACTION, Site_Events_Plugin::NONCE_NAME );
		?>
		<div class="site-events-date-fields">
			<p>
				<label for="site-events-start-date"><strong><?php esc_html_e( 'Start date', 'site-events' ); ?></strong></label><br />
				<input type="date" id="site-events-start-date" name="site_events_start_date" value="<?php echo esc_attr( $start_date ); ?>" data-event-start-date />
			</p>
			<p>
				<label for="site-events-start-time"><strong><?php esc_html_e( 'Start time', 'site-events' ); ?></strong></label><br />
				<input type="time" id="site-events-start-time" name="site_events_start_time" value="<?php echo esc_attr( $start_time ); ?>" step="60" data-event-start-time />
			</p>
			<p>
				<label for="site-events-end-date"><strong><?php esc_html_e( 'End date', 'site-events' ); ?></strong></label><br />
				<input type="date" id="site-events-end-date" name="site_events_end_date" value="<?php echo esc_attr( $end_date ); ?>" data-event-end-date />
			</p>
			<p>
				<label for="site-events-end-time"><strong><?php esc_html_e( 'End time', 'site-events' ); ?></strong></label><br />
				<input type="time" id="site-events-end-time" name="site_events_end_time" value="<?php echo esc_attr( $end_time ); ?>" step="60" data-event-end-time />
			</p>
		</div>
		<p>
			<label for="site-events-priority">
				<input type="checkbox" id="site-events-priority" name="site_events_priority" value="1" <?php checked( '1', get_post_meta( $post->ID, Site_Events_Plugin::PRIORITY_META_KEY, true ) ); ?> />
				<?php esc_html_e( 'Priority', 'site-events' ); ?>
			</label>
		</p>

		<fieldset class="site-events-recurrence" data-site-events-recurrence>
			<legend><strong><?php esc_html_e( 'Recurrence', 'site-events' ); ?></strong></legend>

			<p>
				<label for="site-events-recurrence-frequency"><?php esc_html_e( 'Repeat', 'site-events' ); ?></label><br />
				<select id="site-events-recurrence-frequency" name="site_events_recurrence_frequency" data-recurrence-frequency>
					<option value="none" <?php selected( 'none', $rule['frequency'] ); ?>><?php esc_html_e( 'Does not repeat', 'site-events' ); ?></option>
					<option value="daily" <?php selected( 'daily', $rule['frequency'] ); ?>><?php esc_html_e( 'Daily', 'site-events' ); ?></option>
					<option value="weekly" <?php selected( 'weekly', $rule['frequency'] ); ?>><?php esc_html_e( 'Weekly', 'site-events' ); ?></option>
					<option value="monthly_date" <?php selected( 'monthly_date', $rule['frequency'] ); ?>><?php esc_html_e( 'Monthly on the start-date day', 'site-events' ); ?></option>
					<option value="monthly_weekday" <?php selected( 'monthly_weekday', $rule['frequency'] ); ?>><?php esc_html_e( 'Monthly on a weekday', 'site-events' ); ?></option>
					<option value="yearly" <?php selected( 'yearly', $rule['frequency'] ); ?>><?php esc_html_e( 'Yearly', 'site-events' ); ?></option>
				</select>
			</p>

			<div class="site-events-recurrence__panel" data-recurrence-panel="interval" <?php echo 'none' === $rule['frequency'] ? 'hidden' : ''; ?>>
				<label for="site-events-recurrence-interval"><?php esc_html_e( 'Repeat every', 'site-events' ); ?></label>
				<input type="number" id="site-events-recurrence-interval" class="small-text" name="site_events_recurrence_interval" value="<?php echo esc_attr( (string) $rule['interval'] ); ?>" min="1" max="99" data-recurrence-interval />
				<span data-recurrence-interval-unit></span>
			</div>

			<div class="site-events-recurrence__panel" data-recurrence-panel="weekly" <?php echo 'weekly' === $rule['frequency'] ? '' : 'hidden'; ?>>
				<span><?php esc_html_e( 'On', 'site-events' ); ?></span>
				<div class="site-events-recurrence__weekdays">
					<?php foreach ( $weekdays as $weekday_number => $weekday_label ) : ?>
						<label>
							<input type="checkbox" name="site_events_recurrence_weekdays[]" value="<?php echo esc_attr( (string) $weekday_number ); ?>" <?php checked( in_array( $weekday_number, $rule['weekdays'], true ) ); ?> />
							<?php echo esc_html( $weekday_label ); ?>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="site-events-recurrence__panel" data-recurrence-panel="monthly_date" <?php echo 'monthly_date' === $rule['frequency'] ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'Uses the day number from the start date. Months without that date are skipped.', 'site-events' ); ?>
			</div>

			<div class="site-events-recurrence__panel" data-recurrence-panel="monthly_weekday" <?php echo 'monthly_weekday' === $rule['frequency'] ? '' : 'hidden'; ?>>
				<label for="site-events-recurrence-ordinal"><?php esc_html_e( 'On the', 'site-events' ); ?></label>
				<select id="site-events-recurrence-ordinal" name="site_events_recurrence_monthly_ordinal">
					<option value="1" <?php selected( '1', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'first', 'site-events' ); ?></option>
					<option value="2" <?php selected( '2', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'second', 'site-events' ); ?></option>
					<option value="3" <?php selected( '3', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'third', 'site-events' ); ?></option>
					<option value="4" <?php selected( '4', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'fourth', 'site-events' ); ?></option>
					<option value="5" <?php selected( '5', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'fifth', 'site-events' ); ?></option>
					<option value="last" <?php selected( 'last', $rule['monthly_ordinal'] ); ?>><?php esc_html_e( 'last', 'site-events' ); ?></option>
				</select>
				<select name="site_events_recurrence_monthly_weekday" aria-label="<?php esc_attr_e( 'Weekday', 'site-events' ); ?>">
					<?php foreach ( $weekdays as $weekday_number => $weekday_label ) : ?>
						<option value="<?php echo esc_attr( (string) $weekday_number ); ?>" <?php selected( $weekday_number, $rule['monthly_weekday'] ); ?>><?php echo esc_html( $weekday_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="site-events-recurrence__panel" data-recurrence-panel="yearly" <?php echo 'yearly' === $rule['frequency'] ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'Uses the month and day from the start date. Invalid leap dates are skipped.', 'site-events' ); ?>
			</div>

			<div class="site-events-recurrence__panel" data-recurrence-panel="ending" <?php echo 'none' === $rule['frequency'] ? 'hidden' : ''; ?>>
				<label for="site-events-recurrence-end-mode"><?php esc_html_e( 'Ends', 'site-events' ); ?></label>
				<select id="site-events-recurrence-end-mode" name="site_events_recurrence_end_mode" data-recurrence-end-mode>
					<option value="never" <?php selected( 'never', $rule['end_mode'] ); ?>><?php esc_html_e( 'Never', 'site-events' ); ?></option>
					<option value="until" <?php selected( 'until', $rule['end_mode'] ); ?>><?php esc_html_e( 'On date', 'site-events' ); ?></option>
					<option value="count" <?php selected( 'count', $rule['end_mode'] ); ?>><?php esc_html_e( 'After number of occurrences', 'site-events' ); ?></option>
				</select>
				<span data-recurrence-end-panel="until" <?php echo 'until' === $rule['end_mode'] ? '' : 'hidden'; ?>>
					<label class="screen-reader-text" for="site-events-recurrence-until"><?php esc_html_e( 'Last occurrence start date', 'site-events' ); ?></label>
					<input type="date" id="site-events-recurrence-until" name="site_events_recurrence_until" value="<?php echo esc_attr( $rule['until'] ); ?>" />
				</span>
				<span data-recurrence-end-panel="count" <?php echo 'count' === $rule['end_mode'] ? '' : 'hidden'; ?>>
					<label class="screen-reader-text" for="site-events-recurrence-count"><?php esc_html_e( 'Number of occurrences', 'site-events' ); ?></label>
					<input type="number" id="site-events-recurrence-count" class="small-text" name="site_events_recurrence_count" value="<?php echo esc_attr( (string) $rule['count'] ); ?>" min="1" max="9999" />
				</span>
			</div>

			<div class="site-events-recurrence__panel site-events-recurrence__exceptions" data-recurrence-panel="exceptions" <?php echo 'none' === $rule['frequency'] ? 'hidden' : ''; ?> data-recurrence-exceptions data-exception-limit="<?php echo esc_attr( (string) Site_Events_Plugin::MAX_RECURRENCE_EXCEPTIONS ); ?>">
				<p><strong><?php esc_html_e( 'Exception dates', 'site-events' ); ?></strong></p>
				<p><?php esc_html_e( 'Skip complete occurrences that start on these dates.', 'site-events' ); ?></p>
				<div class="site-events-recurrence__exception-list" data-exception-list>
					<?php foreach ( $rule['exceptions'] as $exception_date ) : ?>
						<div class="site-events-recurrence__exception" data-exception-row>
							<input type="date" name="site_events_recurrence_exceptions[]" value="<?php echo esc_attr( $exception_date ); ?>" aria-label="<?php esc_attr_e( 'Exception date', 'site-events' ); ?>" data-exception-date />
							<button type="button" class="button-link-delete" data-exception-remove><?php esc_html_e( 'Remove', 'site-events' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" data-exception-add><?php esc_html_e( 'Add exception date', 'site-events' ); ?></button></p>
				<p class="site-events-recurrence__exception-status" aria-live="polite" data-exception-status></p>
				<template data-exception-template>
					<div class="site-events-recurrence__exception" data-exception-row>
						<input type="date" name="site_events_recurrence_exceptions[]" value="" aria-label="<?php esc_attr_e( 'Exception date', 'site-events' ); ?>" data-exception-date />
						<button type="button" class="button-link-delete" data-exception-remove><?php esc_html_e( 'Remove', 'site-events' ); ?></button>
					</div>
				</template>
			</div>

			<p class="site-events-recurrence__summary" aria-live="polite" data-recurrence-summary><?php echo esc_html( $this->get_recurrence_summary( $rule ) ); ?></p>
		</fieldset>
		<?php
	}

	public function render_link_meta_box( WP_Post $post ): void {
		$link_post_id = absint( get_post_meta( $post->ID, Site_Events_Plugin::LINK_POST_ID_META_KEY, true ) );
		$link_url     = (string) get_post_meta( $post->ID, Site_Events_Plugin::LINK_URL_META_KEY, true );
		$link_type    = 'none';
		$target_post  = null;

		if ( $link_post_id ) {
			$target_post = get_post( $link_post_id );
			$link_type   = $target_post ? 'internal' : 'none';
		} elseif ( '' !== $link_url ) {
			$link_type = 'external';
		}
		?>
		<fieldset class="site-events-link-picker" data-site-events-link-picker>
			<legend class="screen-reader-text"><?php esc_html_e( 'Event destination', 'site-events' ); ?></legend>
			<div class="site-events-link-picker__options">
				<label>
					<input type="radio" name="site_events_link_type" value="none" <?php checked( 'none', $link_type ); ?> />
					<?php esc_html_e( 'No destination', 'site-events' ); ?>
				</label>
				<label>
					<input type="radio" name="site_events_link_type" value="internal" <?php checked( 'internal', $link_type ); ?> />
					<?php esc_html_e( 'Post or page', 'site-events' ); ?>
				</label>
				<label>
					<input type="radio" name="site_events_link_type" value="external" <?php checked( 'external', $link_type ); ?> />
					<?php esc_html_e( 'External URL', 'site-events' ); ?>
				</label>
			</div>

			<div class="site-events-link-picker__panel" data-link-panel="internal" <?php echo 'internal' === $link_type ? '' : 'hidden'; ?>>
				<input type="hidden" name="site_events_link_post_id" value="<?php echo esc_attr( (string) $link_post_id ); ?>" data-link-post-id />
				<div class="site-events-link-picker__selection" data-link-selection <?php echo $target_post ? '' : 'hidden'; ?>>
					<strong data-link-selection-title><?php echo $target_post ? esc_html( get_the_title( $target_post ) ) : ''; ?></strong>
					<span data-link-selection-type><?php echo $target_post ? esc_html( get_post_type_object( $target_post->post_type )->labels->singular_name ) : ''; ?></span>
					<button type="button" class="button-link-delete" data-link-clear><?php esc_html_e( 'Clear selection', 'site-events' ); ?></button>
				</div>
				<p>
					<label for="site-events-link-search"><strong><?php esc_html_e( 'Search published posts and pages', 'site-events' ); ?></strong></label>
					<input type="search" id="site-events-link-search" class="widefat" autocomplete="off" data-link-search />
				</p>
				<div class="site-events-link-picker__status" aria-live="polite" data-link-status></div>
				<ul class="site-events-link-picker__results" data-link-results></ul>
			</div>

			<div class="site-events-link-picker__panel" data-link-panel="external" <?php echo 'external' === $link_type ? '' : 'hidden'; ?>>
				<p>
					<label for="site-events-link-url"><strong><?php esc_html_e( 'External URL', 'site-events' ); ?></strong></label>
					<input type="url" id="site-events-link-url" class="widefat" name="site_events_link_url" value="<?php echo esc_attr( $link_url ); ?>" placeholder="https://example.com/" data-link-url />
				</p>
			</div>
		</fieldset>
		<?php
	}

	public function save_event_meta( int $post_id ): void {
		if ( ! isset( $_POST[ Site_Events_Plugin::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ Site_Events_Plugin::NONCE_NAME ] ) ), Site_Events_Plugin::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$start_date = isset( $_POST['site_events_start_date'] ) ? $this->sanitize_date( wp_unslash( $_POST['site_events_start_date'] ) ) : '';
		$end_date   = isset( $_POST['site_events_end_date'] ) ? $this->sanitize_date( wp_unslash( $_POST['site_events_end_date'] ) ) : '';
		$start_time = isset( $_POST['site_events_start_time'] ) ? $this->sanitize_time( wp_unslash( $_POST['site_events_start_time'] ) ) : '';
		$end_time   = isset( $_POST['site_events_end_time'] ) ? $this->sanitize_time( wp_unslash( $_POST['site_events_end_time'] ) ) : '';
		$link_type  = isset( $_POST['site_events_link_type'] ) ? sanitize_key( wp_unslash( $_POST['site_events_link_type'] ) ) : 'none';
		$priority   = isset( $_POST['site_events_priority'] ) && '1' === wp_unslash( $_POST['site_events_priority'] );

		if ( '' !== $start_date && '' !== $end_date && $end_date < $start_date ) {
			$end_date = $start_date;
		}

		if ( '' === $start_date ) {
			delete_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY );
		} else {
			update_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY, $start_date );
		}

		if ( '' === $end_date ) {
			delete_post_meta( $post_id, Site_Events_Plugin::END_DATE_META_KEY );
		} else {
			update_post_meta( $post_id, Site_Events_Plugin::END_DATE_META_KEY, $end_date );
		}

		$normalized_times = $this->normalize_event_times( $start_date, $end_date, $start_time, $end_time );
		$this->save_event_times( $post_id, $normalized_times['start'], $normalized_times['end'] );

		if ( $priority ) {
			update_post_meta( $post_id, Site_Events_Plugin::PRIORITY_META_KEY, true );
		} else {
			delete_post_meta( $post_id, Site_Events_Plugin::PRIORITY_META_KEY );
		}

		if ( '' !== $normalized_times['error'] ) {
			$this->queue_time_validation_notice( $normalized_times['error'] );
		}

		$recurrence_rule = $this->get_recurrence_rule_from_request( $start_date );
		$this->save_recurrence_rule( $post_id, $recurrence_rule );

		delete_post_meta( $post_id, Site_Events_Plugin::LINK_POST_ID_META_KEY );
		delete_post_meta( $post_id, Site_Events_Plugin::LINK_URL_META_KEY );

		if ( 'internal' === $link_type ) {
			$link_post_id = isset( $_POST['site_events_link_post_id'] ) ? absint( wp_unslash( $_POST['site_events_link_post_id'] ) ) : 0;
			$target_post  = get_post( $link_post_id );

			if ( $target_post && 'publish' === $target_post->post_status && in_array( $target_post->post_type, array( 'post', 'page' ), true ) ) {
				update_post_meta( $post_id, Site_Events_Plugin::LINK_POST_ID_META_KEY, $link_post_id );
			}
		}

		if ( 'external' === $link_type ) {
			$link_url = isset( $_POST['site_events_link_url'] ) ? $this->sanitize_external_url( wp_unslash( $_POST['site_events_link_url'] ) ) : '';

			if ( '' !== $link_url ) {
				update_post_meta( $post_id, Site_Events_Plugin::LINK_URL_META_KEY, $link_url );
			}
		}

		$this->refresh_event_occurrence( $post_id );
	}

	public function sanitize_recurrence_frequency( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : 'none';

		return in_array( $value, array( 'none', 'daily', 'weekly', 'monthly_date', 'monthly_weekday', 'yearly' ), true ) ? $value : 'none';
	}

	public function sanitize_recurrence_interval( $value ): int {
		return max( 1, min( 99, absint( $value ) ) );
	}

	public function sanitize_recurrence_weekdays( $value ): array {
		$value    = is_array( $value ) ? $value : array();
		$weekdays = array();

		foreach ( $value as $weekday ) {
			$weekday = absint( $weekday );

			if ( 1 <= $weekday && 7 >= $weekday ) {
				$weekdays[] = $weekday;
			}
		}

		$weekdays = array_values( array_unique( $weekdays ) );
		sort( $weekdays );

		return $weekdays;
	}

	public function sanitize_recurrence_exceptions( $value ): array {
		$value      = is_array( $value ) ? $value : array();
		$exceptions = array();

		foreach ( $value as $exception ) {
			$exception = $this->sanitize_date( $exception );

			if ( '' === $exception || in_array( $exception, $exceptions, true ) ) {
				continue;
			}

			$exceptions[] = $exception;

			if ( Site_Events_Plugin::MAX_RECURRENCE_EXCEPTIONS === count( $exceptions ) ) {
				break;
			}
		}

		sort( $exceptions );

		return $exceptions;
	}

	public function sanitize_monthly_ordinal( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : '1';

		return in_array( $value, array( '1', '2', '3', '4', '5', 'last' ), true ) ? $value : '1';
	}

	public function sanitize_monthly_weekday( $value ): int {
		return max( 1, min( 7, absint( $value ) ) );
	}

	public function sanitize_recurrence_end_mode( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : 'never';

		return in_array( $value, array( 'never', 'until', 'count' ), true ) ? $value : 'never';
	}

	public function sanitize_recurrence_count( $value ): int {
		return max( 1, min( 9999, absint( $value ) ) );
	}

	public function refresh_rest_event( WP_Post $post, WP_REST_Request $request ): void {
		$normalized_times = $this->normalize_event_times(
			(string) get_post_meta( $post->ID, Site_Events_Plugin::START_DATE_META_KEY, true ),
			(string) get_post_meta( $post->ID, Site_Events_Plugin::END_DATE_META_KEY, true ),
			(string) get_post_meta( $post->ID, Site_Events_Plugin::START_TIME_META_KEY, true ),
			(string) get_post_meta( $post->ID, Site_Events_Plugin::END_TIME_META_KEY, true )
		);
		$this->save_event_times( $post->ID, $normalized_times['start'], $normalized_times['end'] );
		$this->refresh_event_occurrence( $post->ID );
	}

	public function ensure_refresh_schedule(): void {
		if ( wp_next_scheduled( Site_Events_Plugin::REFRESH_HOOK ) ) {
			return;
		}

		$next_run = new DateTimeImmutable( 'tomorrow 00:05', wp_timezone() );
		wp_schedule_event( $next_run->getTimestamp(), 'daily', Site_Events_Plugin::REFRESH_HOOK );
	}

	public function refresh_all_occurrences(): void {
		$event_ids = get_posts(
			array(
				'post_type'              => Site_Events_Plugin::POST_TYPE,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$reference = new DateTimeImmutable( 'today', wp_timezone() );

		foreach ( $event_ids as $event_id ) {
			$this->refresh_event_occurrence( (int) $event_id, $reference );
		}

		update_option( Site_Events_Plugin::LAST_REFRESH_OPTION, $reference->format( 'Y-m-d' ), false );
	}

	public function refresh_event_occurrence( int $post_id, ?DateTimeImmutable $reference = null ): void {
		$occurrence = $this->get_next_occurrence( $post_id, $reference );

		if ( ! $occurrence ) {
			delete_post_meta( $post_id, Site_Events_Plugin::NEXT_START_META_KEY );
			delete_post_meta( $post_id, Site_Events_Plugin::NEXT_END_META_KEY );
			return;
		}

		update_post_meta( $post_id, Site_Events_Plugin::NEXT_START_META_KEY, $occurrence['start'] );
		update_post_meta( $post_id, Site_Events_Plugin::NEXT_END_META_KEY, $occurrence['end'] );
	}

	public function render_description_heading( WP_Post $post ): void {
		if ( Site_Events_Plugin::POST_TYPE !== $post->post_type ) {
			return;
		}
		?>
		<section class="site-events-description-heading" aria-labelledby="site-events-description-title">
			<h2 id="site-events-description-title"><?php esc_html_e( 'Short description', 'site-events' ); ?></h2>
			<p><?php esc_html_e( 'Add the short text shown for this event.', 'site-events' ); ?></p>
		</section>
		<?php
	}

	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || Site_Events_Plugin::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			'site-events-admin',
			plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/site-events.php' ),
			array(),
			Site_Events_Plugin::VERSION
		);
		wp_enqueue_script(
			'site-events-link-picker',
			plugins_url( 'assets/admin-link-picker.js', dirname( __DIR__ ) . '/site-events.php' ),
			array( 'wp-api-fetch', 'wp-html-entities', 'wp-i18n' ),
			Site_Events_Plugin::VERSION,
			true
		);
		wp_enqueue_script(
			'site-events-recurrence',
			plugins_url( 'assets/admin-recurrence.js', dirname( __DIR__ ) . '/site-events.php' ),
			array( 'wp-i18n' ),
			Site_Events_Plugin::VERSION,
			true
		);
	}

	public function use_classic_editor( bool $use_block_editor, string $post_type ): bool {
		if ( Site_Events_Plugin::POST_TYPE === $post_type ) {
			return false;
		}

		return $use_block_editor;
	}

	public function filter_editor_settings( array $settings, string $editor_id ): array {
		if ( 'content' !== $editor_id || ! $this->is_event_editor_screen() ) {
			return $settings;
		}

		$settings['media_buttons'] = false;
		$settings['quicktags']     = false;
		$settings['teeny']         = true;

		return $settings;
	}

	public function filter_editor_buttons( array $buttons, string $editor_id ): array {
		if ( 'content' !== $editor_id || ! $this->is_event_editor_screen() ) {
			return $buttons;
		}

		return array( 'bold', 'italic', 'bullist', 'numlist', 'link', 'unlink', 'removeformat', 'undo', 'redo' );
	}

	public function add_admin_columns( array $columns ): array {
		$title = $columns['title'] ?? __( 'Title', 'site-events' );
		$date  = $columns['date'] ?? __( 'Date', 'site-events' );

		return array(
			'cb'              => $columns['cb'] ?? '',
			'title'           => $title,
			'start_date'      => __( 'Start Date', 'site-events' ),
			'end_date'        => __( 'End Date', 'site-events' ),
			'recurrence'      => __( 'Recurrence', 'site-events' ),
			'next_occurrence' => __( 'Next Occurrence', 'site-events' ),
			'date'            => $date,
		);
	}

	public function render_admin_columns( string $column, int $post_id ): void {
		if ( 'start_date' === $column ) {
			$start_date = (string) get_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY, true );

			echo '' !== $start_date
				? wp_kses_post( $this->get_date_markup( $start_date, $start_date, get_option( 'date_format' ), (string) get_post_meta( $post_id, Site_Events_Plugin::START_TIME_META_KEY, true ) ) )
				: '&mdash;';
		}

		if ( 'end_date' === $column ) {
			$end_date = (string) get_post_meta( $post_id, Site_Events_Plugin::END_DATE_META_KEY, true );

			echo '' !== $end_date
				? wp_kses_post( $this->get_date_markup( $end_date, $end_date, get_option( 'date_format' ), (string) get_post_meta( $post_id, Site_Events_Plugin::END_TIME_META_KEY, true ) ) )
				: '&mdash;';
		}

		if ( 'recurrence' === $column ) {
			echo esc_html( $this->get_recurrence_summary( $this->get_recurrence_rule( $post_id ) ) );
		}

		if ( 'next_occurrence' === $column ) {
			$start = (string) get_post_meta( $post_id, Site_Events_Plugin::NEXT_START_META_KEY, true );
			$end   = (string) get_post_meta( $post_id, Site_Events_Plugin::NEXT_END_META_KEY, true );

			if ( '' === $start ) {
				echo '&mdash;';
			} else {
				echo wp_kses_post(
					$this->get_date_markup(
						$start,
						'' !== $end ? $end : $start,
						get_option( 'date_format' ),
						(string) get_post_meta( $post_id, Site_Events_Plugin::START_TIME_META_KEY, true ),
						(string) get_post_meta( $post_id, Site_Events_Plugin::END_TIME_META_KEY, true )
					)
				);
			}
		}
	}

	public function sanitize_date( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value ) {
			return '';
		}

		$date = DateTime::createFromFormat( 'Y-m-d', $value );

		if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
			return '';
		}

		return $value;
	}

	public function sanitize_time( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';

		return preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $value ) ? $value : '';
	}

	public function sanitize_external_url( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		$url   = esc_url_raw( $value, array( 'http', 'https' ) );

		if ( '' === $url ) {
			return '';
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! is_string( $host ) || '' === $host ) {
			return '';
		}

		return $url;
	}

	private function get_recurrence_rule_from_request( string $start_date ): array {
		$frequency  = isset( $_POST['site_events_recurrence_frequency'] ) ? $this->sanitize_recurrence_frequency( wp_unslash( $_POST['site_events_recurrence_frequency'] ) ) : 'none';
		$interval   = isset( $_POST['site_events_recurrence_interval'] ) ? $this->sanitize_recurrence_interval( wp_unslash( $_POST['site_events_recurrence_interval'] ) ) : 1;
		$weekdays   = isset( $_POST['site_events_recurrence_weekdays'] ) && is_array( $_POST['site_events_recurrence_weekdays'] ) ? $this->sanitize_recurrence_weekdays( wp_unslash( $_POST['site_events_recurrence_weekdays'] ) ) : array();
		$ordinal    = isset( $_POST['site_events_recurrence_monthly_ordinal'] ) ? $this->sanitize_monthly_ordinal( wp_unslash( $_POST['site_events_recurrence_monthly_ordinal'] ) ) : $this->get_default_monthly_ordinal( $start_date );
		$weekday    = isset( $_POST['site_events_recurrence_monthly_weekday'] ) ? $this->sanitize_monthly_weekday( wp_unslash( $_POST['site_events_recurrence_monthly_weekday'] ) ) : $this->get_start_weekday( $start_date );
		$end_mode   = isset( $_POST['site_events_recurrence_end_mode'] ) ? $this->sanitize_recurrence_end_mode( wp_unslash( $_POST['site_events_recurrence_end_mode'] ) ) : 'never';
		$until      = isset( $_POST['site_events_recurrence_until'] ) ? $this->sanitize_date( wp_unslash( $_POST['site_events_recurrence_until'] ) ) : '';
		$count      = isset( $_POST['site_events_recurrence_count'] ) ? $this->sanitize_recurrence_count( wp_unslash( $_POST['site_events_recurrence_count'] ) ) : 1;
		$exceptions = isset( $_POST['site_events_recurrence_exceptions'] ) && is_array( $_POST['site_events_recurrence_exceptions'] )
			? $this->sanitize_recurrence_exceptions( wp_unslash( $_POST['site_events_recurrence_exceptions'] ) )
			: array();

		if ( 'none' !== $frequency && '' === $start_date ) {
			$frequency = 'none';
		}

		if ( 'weekly' === $frequency && ! $weekdays ) {
			$weekdays = array( $this->get_start_weekday( $start_date ) );
		}

		if ( 'until' === $end_mode && ( '' === $until || $until < $start_date ) ) {
			$frequency = 'none';
			$end_mode  = 'never';
			$until     = '';
		}

		return array(
			'frequency'       => $frequency,
			'interval'        => $interval,
			'weekdays'        => $weekdays,
			'monthly_ordinal' => $ordinal,
			'monthly_weekday' => $weekday,
			'end_mode'        => $end_mode,
			'until'           => $until,
			'count'           => $count,
			'exceptions'      => $exceptions,
			'start_date'      => $start_date,
		);
	}

	private function save_recurrence_rule( int $post_id, array $rule ): void {
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_FREQUENCY_META_KEY, $rule['frequency'] );

		if ( 'none' === $rule['frequency'] ) {
			foreach ( $this->get_recurrence_detail_meta_keys() as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}
			return;
		}

		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_INTERVAL_META_KEY, $rule['interval'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_WEEKDAYS_META_KEY, $rule['weekdays'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_MONTHLY_ORDINAL_META_KEY, $rule['monthly_ordinal'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_MONTHLY_WEEKDAY_META_KEY, $rule['monthly_weekday'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_END_MODE_META_KEY, $rule['end_mode'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_COUNT_META_KEY, $rule['count'] );
		update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_EXCEPTIONS_META_KEY, $rule['exceptions'] );

		if ( 'until' === $rule['end_mode'] ) {
			update_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_UNTIL_META_KEY, $rule['until'] );
		} else {
			delete_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_UNTIL_META_KEY );
		}
	}

	public function get_recurrence_rule( int $post_id, string $start_date = '' ): array {
		$start_date = '' !== $start_date ? $start_date : (string) get_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY, true );
		$frequency  = $this->sanitize_recurrence_frequency( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_FREQUENCY_META_KEY, true ) );
		$end_mode   = $this->sanitize_recurrence_end_mode( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_END_MODE_META_KEY, true ) );
		$until      = $this->sanitize_date( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_UNTIL_META_KEY, true ) );
		$weekdays   = $this->sanitize_recurrence_weekdays( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_WEEKDAYS_META_KEY, true ) );
		$exceptions = $this->sanitize_recurrence_exceptions( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_EXCEPTIONS_META_KEY, true ) );

		if ( 'weekly' === $frequency && ! $weekdays && '' !== $start_date ) {
			$weekdays = array( $this->get_start_weekday( $start_date ) );
		}

		if ( 'none' !== $frequency && '' === $this->sanitize_date( $start_date ) ) {
			$frequency = 'none';
		}

		if ( 'until' === $end_mode && ( '' === $until || $until < $start_date ) ) {
			$frequency = 'none';
			$end_mode  = 'never';
			$until     = '';
		}

		return array(
			'frequency'       => $frequency,
			'interval'        => $this->sanitize_recurrence_interval( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_INTERVAL_META_KEY, true ) ),
			'weekdays'        => $weekdays,
			'monthly_ordinal' => $this->sanitize_monthly_ordinal( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_MONTHLY_ORDINAL_META_KEY, true ) ?: $this->get_default_monthly_ordinal( $start_date ) ),
			'monthly_weekday' => $this->sanitize_monthly_weekday( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_MONTHLY_WEEKDAY_META_KEY, true ) ?: $this->get_start_weekday( $start_date ) ),
			'end_mode'        => $end_mode,
			'until'           => $until,
			'count'           => $this->sanitize_recurrence_count( get_post_meta( $post_id, Site_Events_Plugin::RECURRENCE_COUNT_META_KEY, true ) ),
			'exceptions'      => $exceptions,
			'start_date'      => $start_date,
		);
	}

	private function get_recurrence_detail_meta_keys(): array {
		return array(
			Site_Events_Plugin::RECURRENCE_INTERVAL_META_KEY,
			Site_Events_Plugin::RECURRENCE_WEEKDAYS_META_KEY,
			Site_Events_Plugin::RECURRENCE_MONTHLY_ORDINAL_META_KEY,
			Site_Events_Plugin::RECURRENCE_MONTHLY_WEEKDAY_META_KEY,
			Site_Events_Plugin::RECURRENCE_END_MODE_META_KEY,
			Site_Events_Plugin::RECURRENCE_UNTIL_META_KEY,
			Site_Events_Plugin::RECURRENCE_COUNT_META_KEY,
			Site_Events_Plugin::RECURRENCE_EXCEPTIONS_META_KEY,
		);
	}

	public function get_next_occurrence( int $post_id, ?DateTimeImmutable $reference = null ): ?array {
		$start = (string) get_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY, true );
		$end   = (string) get_post_meta( $post_id, Site_Events_Plugin::END_DATE_META_KEY, true );

		return Site_Events_Recurrence::calculate_next(
			$this->get_recurrence_rule( $post_id, $start ),
			$start,
			$end,
			$reference,
			wp_timezone()
		);
	}

	private function get_recurrence_summary( array $rule ): string {
		$frequency = $rule['frequency'] ?? 'none';
		$interval  = isset( $rule['interval'] ) ? absint( $rule['interval'] ) : 1;

		if ( 'none' === $frequency ) {
			return __( 'Does not repeat', 'site-events' );
		}

		if ( 'daily' === $frequency ) {
			$summary = 1 === $interval ? __( 'Every day', 'site-events' ) : sprintf( __( 'Every %d days', 'site-events' ), $interval );
		} elseif ( 'weekly' === $frequency ) {
			$labels        = $this->get_weekday_labels();
			$weekday_names = array();

			foreach ( $rule['weekdays'] as $weekday ) {
				if ( isset( $labels[ $weekday ] ) ) {
					$weekday_names[] = $labels[ $weekday ];
				}
			}

			$summary = 1 === $interval ? __( 'Every week', 'site-events' ) : sprintf( __( 'Every %d weeks', 'site-events' ), $interval );
			$summary .= $weekday_names ? ' — ' . implode( ', ', $weekday_names ) : '';
		} elseif ( 'monthly_date' === $frequency ) {
			$day     = $this->get_start_day( $rule['start_date'] ?? '' );
			$summary = 1 === $interval ? sprintf( __( 'Every month on day %d', 'site-events' ), $day ) : sprintf( __( 'Every %1$d months on day %2$d', 'site-events' ), $interval, $day );
		} elseif ( 'monthly_weekday' === $frequency ) {
			$ordinals = array(
				'1'    => __( 'first', 'site-events' ),
				'2'    => __( 'second', 'site-events' ),
				'3'    => __( 'third', 'site-events' ),
				'4'    => __( 'fourth', 'site-events' ),
				'5'    => __( 'fifth', 'site-events' ),
				'last' => __( 'last', 'site-events' ),
			);
			$labels   = $this->get_weekday_labels();
			$ordinal = $ordinals[ $rule['monthly_ordinal'] ] ?? $ordinals['1'];
			$weekday = $labels[ $rule['monthly_weekday'] ] ?? $labels[1];
			$summary = 1 === $interval ? sprintf( __( 'Every month on the %1$s %2$s', 'site-events' ), $ordinal, $weekday ) : sprintf( __( 'Every %1$d months on the %2$s %3$s', 'site-events' ), $interval, $ordinal, $weekday );
		} else {
			$annual_date = $this->format_rule_start_date( $rule['start_date'] ?? '', 'F j' );
			$summary     = 1 === $interval ? sprintf( __( 'Every year on %s', 'site-events' ), $annual_date ) : sprintf( __( 'Every %1$d years on %2$s', 'site-events' ), $interval, $annual_date );
		}

		if ( 'until' === ( $rule['end_mode'] ?? 'never' ) ) {
			$summary .= ' — ' . sprintf( __( 'until %s', 'site-events' ), $this->format_rule_start_date( $rule['until'] ?? '', get_option( 'date_format' ) ) );
		} elseif ( 'count' === ( $rule['end_mode'] ?? 'never' ) ) {
			$summary .= ' — ' . sprintf( __( '%d occurrences', 'site-events' ), absint( $rule['count'] ?? 1 ) );
		}

		$exception_count = count( $this->sanitize_recurrence_exceptions( $rule['exceptions'] ?? array() ) );

		if ( 0 < $exception_count ) {
			$summary .= ' — ' . sprintf(
				_n( '%d exception date', '%d exception dates', $exception_count, 'site-events' ),
				$exception_count
			);
		}

		return $summary;
	}

	private function get_weekday_labels(): array {
		global $wp_locale;

		$labels = array();

		for ( $weekday = 1; $weekday <= 7; ++$weekday ) {
			$labels[ $weekday ] = $wp_locale->get_weekday( 7 === $weekday ? 0 : $weekday );
		}

		return $labels;
	}

	private function get_start_weekday( string $start_date ): int {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $start_date, wp_timezone() );

		return $date && $date->format( 'Y-m-d' ) === $start_date ? (int) $date->format( 'N' ) : 1;
	}

	private function get_start_day( string $start_date ): int {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $start_date, wp_timezone() );

		return $date && $date->format( 'Y-m-d' ) === $start_date ? (int) $date->format( 'j' ) : 1;
	}

	private function get_default_monthly_ordinal( string $start_date ): string {
		return (string) min( 5, (int) ceil( $this->get_start_day( $start_date ) / 7 ) );
	}

	private function format_rule_start_date( string $date, $format ): string {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return $date;
		}

		return wp_date( is_string( $format ) ? $format : 'Y-m-d', $parsed->getTimestamp(), wp_timezone() );
	}

	/**
	 * @return array{start:string,end:string,error:string}
	 */
	private function normalize_event_times( string $start_date, string $end_date, string $start_time, string $end_time ): array {
		$start_time = $this->sanitize_time( $start_time );
		$end_time   = $this->sanitize_time( $end_time );

		if ( '' === $start_date ) {
			return array(
				'start' => '',
				'end'   => '',
				'error' => '' !== $start_time || '' !== $end_time ? 'missing_date' : '',
			);
		}

		if ( '' === $start_time ) {
			return array(
				'start' => '',
				'end'   => '',
				'error' => '' !== $end_time ? 'missing_start' : '',
			);
		}

		$effective_end_date = '' !== $end_date && $end_date >= $start_date ? $end_date : $start_date;

		if ( '' !== $end_time && $effective_end_date === $start_date && $end_time < $start_time ) {
			return array(
				'start' => $start_time,
				'end'   => '',
				'error' => 'invalid_range',
			);
		}

		return array(
			'start' => $start_time,
			'end'   => $end_time,
			'error' => '',
		);
	}

	private function save_event_times( int $post_id, string $start_time, string $end_time ): void {
		if ( '' === $start_time ) {
			delete_post_meta( $post_id, Site_Events_Plugin::START_TIME_META_KEY );
		} else {
			update_post_meta( $post_id, Site_Events_Plugin::START_TIME_META_KEY, $start_time );
		}

		if ( '' === $end_time ) {
			delete_post_meta( $post_id, Site_Events_Plugin::END_TIME_META_KEY );
		} else {
			update_post_meta( $post_id, Site_Events_Plugin::END_TIME_META_KEY, $end_time );
		}
	}

	private function queue_time_validation_notice( string $error ): void {
		add_filter(
			'redirect_post_location',
			static function ( string $location ) use ( $error ): string {
				return add_query_arg( 'site_events_time_error', $error, $location );
			},
			99
		);
	}

	private function format_time( string $time ): string {
		$parsed = DateTimeImmutable::createFromFormat( '!H:i', $time, wp_timezone() );

		if ( ! $parsed || $parsed->format( 'H:i' ) !== $time ) {
			return '';
		}

		return wp_date( (string) get_option( 'time_format', 'H:i' ), $parsed->getTimestamp(), wp_timezone() );
	}

	public function get_time_markup( string $start_time, string $end_time ): string {
		$start_label = $this->format_time( $start_time );

		if ( '' === $start_label ) {
			return '';
		}

		$markup    = '<time datetime="' . esc_attr( $start_time ) . '">' . esc_html( $start_label ) . '</time>';
		$end_label = $this->format_time( $end_time );

		if ( '' !== $end_label ) {
			$markup .= '<span aria-hidden="true">–</span><time datetime="' . esc_attr( $end_time ) . '">' . esc_html( $end_label ) . '</time>';
		}

		return $markup;
	}

	public function get_date_markup( string $start, string $end, $format, string $start_time = '', string $end_time = '' ): string {
		$start_label      = $this->format_rule_start_date( $start, $format );
		$end_label        = $this->format_rule_start_date( $end, $format );
		$start_time_label = $this->format_time( $start_time );
		$end_time_label   = $this->format_time( $end_time );

		if ( '' === $start_label ) {
			return '';
		}

		$start_datetime = $start . ( '' !== $start_time_label ? 'T' . $start_time : '' );
		$start_text     = $start_label . ( '' !== $start_time_label ? ', ' . $start_time_label : '' );
		$markup         = '<time datetime="' . esc_attr( $start_datetime ) . '">' . esc_html( $start_text ) . '</time>';

		if ( $end !== $start && '' !== $end_label ) {
			$end_datetime = $end . ( '' !== $end_time_label ? 'T' . $end_time : '' );
			$end_text     = $end_label . ( '' !== $end_time_label ? ', ' . $end_time_label : '' );
			$markup      .= '<span aria-hidden="true"> – </span><time datetime="' . esc_attr( $end_datetime ) . '">' . esc_html( $end_text ) . '</time>';
		} elseif ( '' !== $end_time_label ) {
			$markup .= '<span aria-hidden="true">–</span><time datetime="' . esc_attr( $end . 'T' . $end_time ) . '">' . esc_html( $end_time_label ) . '</time>';
		}

		return $markup;
	}

	private function is_event_editor_screen(): bool {
		$screen = get_current_screen();

		return $screen && Site_Events_Plugin::POST_TYPE === $screen->post_type;
	}

}
