<?php
/**
 * Coordinates Site Events WordPress hooks and shared settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Events_Plugin {
	public const VERSION = '0.4.1';
	public const VERSION_OPTION = 'site_events_version';
	public const SETTINGS_OPTION = 'site_events_settings';
	public const REWRITE_SLUG_OPTION = 'site_events_rewrite_slug';
	public const DEFAULT_ARCHIVE_TITLE = 'Events';
	public const DEFAULT_ARCHIVE_SLUG = 'events';
	public const DEFAULT_ARCHIVE_WEEKS = 8;
	public const MIN_ARCHIVE_WEEKS = 1;
	public const MAX_ARCHIVE_WEEKS = 52;
	public const POST_TYPE = 'event';
	public const TAXONOMY = 'event_category';
	public const START_DATE_META_KEY = '_event_start_date';
	public const END_DATE_META_KEY = '_event_end_date';
	public const START_TIME_META_KEY = '_event_start_time';
	public const END_TIME_META_KEY = '_event_end_time';
	public const PRIORITY_META_KEY = '_event_priority';
	public const RECURRENCE_FREQUENCY_META_KEY = '_event_recurrence_frequency';
	public const RECURRENCE_INTERVAL_META_KEY = '_event_recurrence_interval';
	public const RECURRENCE_WEEKDAYS_META_KEY = '_event_recurrence_weekdays';
	public const RECURRENCE_MONTHLY_ORDINAL_META_KEY = '_event_recurrence_monthly_ordinal';
	public const RECURRENCE_MONTHLY_WEEKDAY_META_KEY = '_event_recurrence_monthly_weekday';
	public const RECURRENCE_END_MODE_META_KEY = '_event_recurrence_end_mode';
	public const RECURRENCE_UNTIL_META_KEY = '_event_recurrence_until';
	public const RECURRENCE_COUNT_META_KEY = '_event_recurrence_count';
	public const RECURRENCE_EXCEPTIONS_META_KEY = '_event_recurrence_exceptions';
	public const MAX_RECURRENCE_EXCEPTIONS = 100;
	public const NEXT_START_META_KEY = '_event_next_start';
	public const NEXT_END_META_KEY = '_event_next_end';
	public const REFRESH_HOOK = 'site_events_refresh_occurrences';
	public const LAST_REFRESH_OPTION = 'site_events_last_occurrence_refresh';
	public const LINK_POST_ID_META_KEY = '_event_link_post_id';
	public const LINK_URL_META_KEY = '_event_link_url';
	public const NONCE_ACTION = 'site_events_save_meta';
	public const NONCE_NAME = 'site_events_nonce';

	private Site_Events_Event $events;
	private Site_Events_Archive $archive;

	public function __construct() {
		$this->events  = new Site_Events_Event( $this );
		$this->archive = new Site_Events_Archive( $this, $this->events );

		add_action( 'init', array( $this->events, 'register_post_type' ) );
		add_action( 'init', array( $this->events, 'register_taxonomy' ) );
		add_action( 'init', array( $this->events, 'register_meta' ) );
		add_action( 'init', array( $this->events, 'ensure_refresh_schedule' ), 20 );
		add_action( 'init', array( $this->archive, 'register_archive_view' ), 20 );
		add_action( 'admin_init', array( $this->archive, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade' ), 20 );
		add_action( 'admin_menu', array( $this->archive, 'add_settings_page' ) );
		add_action( 'admin_notices', array( $this->events, 'render_time_validation_notice' ) );
		add_action( 'add_meta_boxes', array( $this->events, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this->events, 'save_event_meta' ) );
		add_action( 'rest_after_insert_' . self::POST_TYPE, array( $this->events, 'refresh_rest_event' ), 10, 2 );
		add_action( self::REFRESH_HOOK, array( $this->events, 'refresh_all_occurrences' ) );
		add_action( 'edit_form_after_title', array( $this->events, 'render_description_heading' ) );
		add_action( 'admin_enqueue_scripts', array( $this->events, 'enqueue_admin_assets' ) );
		add_action( 'template_redirect', array( $this->archive, 'redirect_legacy_event_urls' ), 1 );
		add_filter( 'use_block_editor_for_post_type', array( $this->events, 'use_classic_editor' ), 10, 2 );
		add_filter( 'wp_editor_settings', array( $this->events, 'filter_editor_settings' ), 10, 2 );
		add_filter( 'teeny_mce_buttons', array( $this->events, 'filter_editor_buttons' ), 10, 2 );
		add_filter( 'post_type_archive_title', array( $this->archive, 'filter_archive_title' ), 10, 2 );
		add_filter( 'get_the_archive_title', array( $this->archive, 'filter_event_category_archive_title' ), 10, 3 );
		add_filter( 'post_type_link', array( $this->archive, 'filter_event_permalink' ), 10, 4 );
		add_filter( 'request', array( $this->archive, 'resolve_shared_event_request' ) );
		add_filter( 'render_block_core/post-date', array( $this->archive, 'render_event_date_block' ), 10, 3 );
		add_filter( 'get_block_type_variations', array( $this->archive, 'add_archive_navigation_link_variation' ), 20, 2 );
		add_filter( 'render_block_core/navigation-link', array( $this->archive, 'render_archive_navigation_link' ), 10, 3 );
		add_filter( 'nav_menu_css_class', array( $this->archive, 'filter_archive_menu_item_classes' ), 10, 4 );
		add_action( 'pre_get_posts', array( $this->archive, 'prepare_event_archive_query' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this->events, 'add_admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this->events, 'render_admin_columns' ), 10, 2 );
	}

	public static function activate(): void {
		$plugin = new self();
		$plugin->events->register_post_type();
		$plugin->events->register_taxonomy();
		$plugin->events->register_meta();
		$plugin->events->refresh_all_occurrences();
		$plugin->events->ensure_refresh_schedule();
		flush_rewrite_rules();
		update_option( self::VERSION_OPTION, self::VERSION );
		update_option( self::REWRITE_SLUG_OPTION, $plugin->get_archive_slug() );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
	}

	public function maybe_upgrade(): void {
		$archive_slug = $this->get_archive_slug();
		$needs_refresh = self::VERSION !== get_option( self::VERSION_OPTION );

		if ( ! $needs_refresh && $archive_slug === get_option( self::REWRITE_SLUG_OPTION ) ) {
			return;
		}

		if ( $needs_refresh ) {
			$this->events->refresh_all_occurrences();
		}

		flush_rewrite_rules();
		update_option( self::VERSION_OPTION, self::VERSION );
		update_option( self::REWRITE_SLUG_OPTION, $archive_slug );
	}

	public function get_settings(): array {
		$settings = get_option( Site_Events_Plugin::SETTINGS_OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$title    = isset( $settings['archive_title'] ) && is_string( $settings['archive_title'] ) ? sanitize_text_field( $settings['archive_title'] ) : '';
		$slug     = isset( $settings['archive_slug'] ) && is_string( $settings['archive_slug'] ) ? sanitize_title( $settings['archive_slug'] ) : '';
		$weeks    = isset( $settings['archive_weeks'] ) ? absint( $settings['archive_weeks'] ) : Site_Events_Plugin::DEFAULT_ARCHIVE_WEEKS;
		$previous = isset( $settings['previous_slugs'] ) && is_array( $settings['previous_slugs'] ) ? $settings['previous_slugs'] : array();

		$title    = '' !== $title ? $title : Site_Events_Plugin::DEFAULT_ARCHIVE_TITLE;
		$slug     = '' !== $slug ? $slug : Site_Events_Plugin::DEFAULT_ARCHIVE_SLUG;
		$weeks    = max( Site_Events_Plugin::MIN_ARCHIVE_WEEKS, min( Site_Events_Plugin::MAX_ARCHIVE_WEEKS, $weeks ) );
		$previous = $this->sanitize_slug_list( $previous );
		$previous = array_values( array_diff( $previous, array( $slug ) ) );

		return array(
			'archive_title'   => $title,
			'archive_slug'    => $slug,
			'archive_weeks'   => $weeks,
			'previous_slugs' => $previous,
		);
	}

	public function get_archive_title(): string {
		$settings = $this->get_settings();

		return $settings['archive_title'];
	}

	public function get_archive_slug(): string {
		$settings = $this->get_settings();

		return $settings['archive_slug'];
	}

	public function sanitize_slug_list( array $slugs ): array {
		$sanitized_slugs = array();

		foreach ( $slugs as $slug ) {
			if ( ! is_string( $slug ) ) {
				continue;
			}

			$slug = sanitize_title( $slug );

			if ( '' !== $slug ) {
				$sanitized_slugs[] = $slug;
			}
		}

		return array_values( array_unique( $sanitized_slugs ) );
	}
}
