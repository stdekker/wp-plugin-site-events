<?php
/**
 * Event archive settings and public output.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Events_Archive {
	private Site_Events_Plugin $plugin;
	private Site_Events_Event $events;

	public function __construct( Site_Events_Plugin $plugin, Site_Events_Event $events ) {
		$this->plugin = $plugin;
		$this->events = $events;
	}

	public function register_archive_view(): void {
		wp_register_script(
			'site-events-grouped-events-editor',
			plugins_url( 'assets/grouped-events-editor.js', dirname( __DIR__ ) . '/site-events.php' ),
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			Site_Events_Plugin::VERSION,
			true
		);

		register_block_type(
			dirname( __DIR__ ) . '/blocks/grouped-events',
			array(
				'render_callback' => array( $this, 'render_grouped_events_block' ),
			)
		);

		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		$template_content = file_get_contents( dirname( __DIR__ ) . '/templates/archive-event.html' );

		if ( false === $template_content ) {
			return;
		}

		register_block_template(
			'site-events//archive-event',
			array(
				'title'       => __( 'Event Archive', 'site-events' ),
				'description' => __( 'Displays Events grouped by month and week.', 'site-events' ),
				'content'     => $template_content,
				'plugin'      => 'site-events',
			)
		);

		register_block_template(
			'site-events//taxonomy-event_category',
			array(
				'title'       => __( 'Event Category Archive', 'site-events' ),
				'description' => __( 'Displays Events in a category grouped by month and week.', 'site-events' ),
				'content'     => $template_content,
				'plugin'      => 'site-events',
			)
		);
	}

	public function register_settings(): void {
		register_setting(
			'site_events_settings',
			Site_Events_Plugin::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'archive_title'   => Site_Events_Plugin::DEFAULT_ARCHIVE_TITLE,
					'archive_slug'    => Site_Events_Plugin::DEFAULT_ARCHIVE_SLUG,
					'archive_weeks'   => Site_Events_Plugin::DEFAULT_ARCHIVE_WEEKS,
					'previous_slugs' => array(),
				),
			)
		);

		add_settings_section(
			'site-events-archive',
			__( 'Events Page', 'site-events' ),
			array( $this, 'render_settings_section' ),
			'site-events-settings'
		);

		add_settings_field(
			'site-events-archive-title',
			__( 'Page title', 'site-events' ),
			array( $this, 'render_archive_title_field' ),
			'site-events-settings',
			'site-events-archive'
		);

		add_settings_field(
			'site-events-archive-slug',
			__( 'URL slug', 'site-events' ),
			array( $this, 'render_archive_slug_field' ),
			'site-events-settings',
			'site-events-archive'
		);

		add_settings_field(
			'site-events-archive-weeks',
			__( 'Weeks to show', 'site-events' ),
			array( $this, 'render_archive_weeks_field' ),
			'site-events-settings',
			'site-events-archive'
		);
	}

	public function add_settings_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Site_Events_Plugin::POST_TYPE,
			__( 'Event Settings', 'site-events' ),
			__( 'Settings', 'site-events' ),
			'manage_options',
			'site-events-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Event settings.', 'site-events' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event Settings', 'site-events' ); ?></h1>
			<?php settings_errors(); ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'site_events_settings' );
				do_settings_sections( 'site-events-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	public function render_settings_section(): void {
		echo '<p>' . esc_html__( 'Configure the public Events listing and Event URL base.', 'site-events' ) . '</p>';
	}

	public function render_archive_title_field(): void {
		$settings = $this->plugin->get_settings();
		?>
		<input type="text" class="regular-text" name="<?php echo esc_attr( Site_Events_Plugin::SETTINGS_OPTION ); ?>[archive_title]" value="<?php echo esc_attr( $settings['archive_title'] ); ?>" required />
		<p class="description"><?php esc_html_e( 'Shown as the Events archive heading and browser title.', 'site-events' ); ?></p>
		<?php
	}

	public function render_archive_slug_field(): void {
		$settings = $this->plugin->get_settings();
		?>
		<input type="text" class="regular-text code" name="<?php echo esc_attr( Site_Events_Plugin::SETTINGS_OPTION ); ?>[archive_slug]" value="<?php echo esc_attr( $settings['archive_slug'] ); ?>" required />
		<p class="description">
			<?php
			printf(
				/* translators: %s: Current Events archive URL. */
				esc_html__( 'Current URL: %s. Changing this also changes individual Event URLs.', 'site-events' ),
				esc_url( home_url( '/' . $settings['archive_slug'] . '/' ) )
			);
			?>
		</p>
		<?php if ( $settings['previous_slugs'] ) : ?>
			<p class="description">
				<?php esc_html_e( 'Previous URLs redirect permanently:', 'site-events' ); ?>
				<?php foreach ( $settings['previous_slugs'] as $index => $previous_slug ) : ?>
					<?php if ( 0 < $index ) : ?>, <?php endif; ?><code>/<?php echo esc_html( $previous_slug ); ?>/</code>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php
	}

	public function render_archive_weeks_field(): void {
		$settings = $this->plugin->get_settings();
		?>
		<input type="number" class="small-text" name="<?php echo esc_attr( Site_Events_Plugin::SETTINGS_OPTION ); ?>[archive_weeks]" value="<?php echo esc_attr( (string) $settings['archive_weeks'] ); ?>" min="<?php echo esc_attr( (string) Site_Events_Plugin::MIN_ARCHIVE_WEEKS ); ?>" max="<?php echo esc_attr( (string) Site_Events_Plugin::MAX_ARCHIVE_WEEKS ); ?>" required />
		<p class="description"><?php esc_html_e( 'Shows events from today through this many weeks from today.', 'site-events' ); ?></p>
		<?php
	}

	public function sanitize_settings( $input ): array {
		$current  = $this->plugin->get_settings();
		$input    = is_array( $input ) ? $input : array();
		$title    = isset( $input['archive_title'] ) && is_string( $input['archive_title'] ) ? sanitize_text_field( $input['archive_title'] ) : '';
		$slug     = isset( $input['archive_slug'] ) && is_string( $input['archive_slug'] ) ? sanitize_title( $input['archive_slug'] ) : '';
		$weeks    = isset( $input['archive_weeks'] ) ? absint( $input['archive_weeks'] ) : Site_Events_Plugin::DEFAULT_ARCHIVE_WEEKS;
		$previous = $current['previous_slugs'];

		$title = '' !== $title ? $title : Site_Events_Plugin::DEFAULT_ARCHIVE_TITLE;
		$slug  = '' !== $slug ? $slug : Site_Events_Plugin::DEFAULT_ARCHIVE_SLUG;
		$weeks = max( Site_Events_Plugin::MIN_ARCHIVE_WEEKS, min( Site_Events_Plugin::MAX_ARCHIVE_WEEKS, $weeks ) );

		if ( $slug !== $current['archive_slug'] ) {
			$previous[] = $current['archive_slug'];
		}

		$previous = $this->plugin->sanitize_slug_list( $previous );
		$previous = array_values( array_diff( $previous, array( $slug ) ) );

		return array(
			'archive_title'   => $title,
			'archive_slug'    => $slug,
			'archive_weeks'   => $weeks,
			'previous_slugs' => $previous,
		);
	}

	public function prepare_event_archive_query( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ( ! $query->is_post_type_archive( Site_Events_Plugin::POST_TYPE ) && ! $query->is_tax( Site_Events_Plugin::TAXONOMY ) ) ) {
			return;
		}

		$today = wp_date( 'Y-m-d', null, wp_timezone() );

		if ( $today !== get_option( Site_Events_Plugin::LAST_REFRESH_OPTION ) ) {
			$this->events->refresh_all_occurrences();
		}

		$query->set( 'meta_key', Site_Events_Plugin::NEXT_START_META_KEY );
		$query->set( 'meta_type', 'DATE' );
		$query->set( 'orderby', 'meta_value' );
		$query->set( 'order', 'ASC' );
		$query->set(
			'meta_query',
			array(
				array(
					'key'     => Site_Events_Plugin::NEXT_END_META_KEY,
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			)
		);
	}

	public function render_grouped_events_block(): string {
		$timezone    = wp_timezone();
		$today       = new DateTimeImmutable( 'today', $timezone );
		$settings    = $this->plugin->get_settings();
		$range_end   = $today->modify( '+' . $settings['archive_weeks'] . ' weeks' );
		$occurrences = $this->get_occurrences_for_range( $today, $range_end );
		$wrapper     = get_block_wrapper_attributes( array( 'class' => 'site-events-calendar' ) );

		if ( ! $occurrences ) {
			return '<div ' . $wrapper . '><p class="site-events-calendar__empty">' . esc_html__( 'No events in this period.', 'site-events' ) . '</p></div>';
		}

		$months = array();

		foreach ( $occurrences as $occurrence ) {
			$group_date = new DateTimeImmutable( $occurrence['group_date'], $timezone );
			$month_key  = $group_date->format( 'Y-m' );
			$week_key   = $group_date->format( 'o-W' );

			if ( ! isset( $months[ $month_key ] ) ) {
				$months[ $month_key ] = array(
					'label' => wp_date( 'F Y', $group_date->getTimestamp(), $timezone ),
					'weeks' => array(),
				);
			}

			if ( ! isset( $months[ $month_key ]['weeks'][ $week_key ] ) ) {
				$week_start = $group_date->modify( '-' . ( (int) $group_date->format( 'N' ) - 1 ) . ' days' );
				$week_end   = $week_start->modify( '+6 days' );
				$months[ $month_key ]['weeks'][ $week_key ] = array(
					'label'       => sprintf(
						/* translators: 1: ISO week number, 2: localized Monday-to-Sunday date range. */
						__( 'Week %1$d · %2$s', 'site-events' ),
						(int) $group_date->format( 'W' ),
						$this->format_week_range( $week_start, $week_end )
					),
					'days'        => array(),
				);
			}

			$day_key = $group_date->format( 'Y-m-d' );

			if ( ! isset( $months[ $month_key ]['weeks'][ $week_key ]['days'][ $day_key ] ) ) {
				$months[ $month_key ]['weeks'][ $week_key ]['days'][ $day_key ] = array(
					'label'       => wp_date( 'l j', $group_date->getTimestamp(), $timezone ),
					'occurrences' => array(),
				);
			}

			$months[ $month_key ]['weeks'][ $week_key ]['days'][ $day_key ]['occurrences'][] = $occurrence;
		}

		ob_start();
		?>
		<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated by get_block_wrapper_attributes(). ?>>
			<?php foreach ( $months as $month_key => $month ) : ?>
				<?php $month_heading_id = 'site-events-month-' . sanitize_html_class( $month_key ); ?>
				<section class="site-events-month" aria-labelledby="<?php echo esc_attr( $month_heading_id ); ?>">
					<h2 id="<?php echo esc_attr( $month_heading_id ); ?>" class="site-events-month__title"><?php echo esc_html( $month['label'] ); ?></h2>
					<?php foreach ( $month['weeks'] as $week_key => $week ) : ?>
						<?php $week_heading_id = 'site-events-week-' . sanitize_html_class( $month_key . '-' . $week_key ); ?>
						<section class="site-events-week" aria-labelledby="<?php echo esc_attr( $week_heading_id ); ?>">
							<h3 id="<?php echo esc_attr( $week_heading_id ); ?>" class="site-events-week__title"><?php echo esc_html( $week['label'] ); ?></h3>
							<?php foreach ( $week['days'] as $day_key => $day ) : ?>
								<?php $day_heading_id = 'site-events-day-' . sanitize_html_class( $day_key ); ?>
								<section class="site-events-day" aria-labelledby="<?php echo esc_attr( $day_heading_id ); ?>">
									<h4 id="<?php echo esc_attr( $day_heading_id ); ?>" class="site-events-day__title"><?php echo esc_html( $day['label'] ); ?></h4>
									<ol class="site-events-day__occurrences">
										<?php foreach ( $day['occurrences'] as $occurrence ) : ?>
											<?php
											$event       = $occurrence['event'];
											$event_link  = get_permalink( $event );
											$time_markup = $this->events->get_time_markup(
												(string) get_post_meta( $event->ID, Site_Events_Plugin::START_TIME_META_KEY, true ),
												(string) get_post_meta( $event->ID, Site_Events_Plugin::END_TIME_META_KEY, true )
											);
											$content_class = 'site-events-occurrence__content' . ( '' !== $time_markup ? ' site-events-occurrence__content--has-time' : '' );
											?>
											<li class="site-events-occurrence">
												<article class="<?php echo esc_attr( $content_class ); ?>">
													<?php if ( '' !== $time_markup ) : ?>
														<p class="site-events-occurrence__time"><?php echo wp_kses_post( $time_markup ); ?></p>
													<?php endif; ?>
													<h5 class="site-events-occurrence__title">
														<?php if ( $event_link ) : ?>
															<a href="<?php echo esc_url( $event_link ); ?>"><?php echo esc_html( get_the_title( $event ) ); ?></a>
														<?php else : ?>
															<?php echo esc_html( get_the_title( $event ) ); ?>
														<?php endif; ?>
													</h5>
													<?php echo $this->get_event_categories_markup( $event->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in helper. ?>
												</article>
											</li>
										<?php endforeach; ?>
									</ol>
								</section>
							<?php endforeach; ?>
						</section>
					<?php endforeach; ?>
				</section>
			<?php endforeach; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * @return array<int, array{event:WP_Post,start:string,end:string,group_date:string,priority:bool,sort_title:string}>
	 */
	private function get_occurrences_for_range( DateTimeImmutable $range_start, DateTimeImmutable $range_end ): array {
		$today = $range_start->format( 'Y-m-d' );

		if ( $today !== get_option( Site_Events_Plugin::LAST_REFRESH_OPTION ) ) {
			$this->events->refresh_all_occurrences();
		}

		$args = array(
			'post_type'              => Site_Events_Plugin::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
			'suppress_filters'       => false,
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'     => Site_Events_Plugin::NEXT_END_META_KEY,
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'key'     => Site_Events_Plugin::NEXT_START_META_KEY,
					'value'   => $range_end->format( 'Y-m-d' ),
					'compare' => '<=',
					'type'    => 'DATE',
				),
			),
		);

		$queried_term = get_queried_object();

		if ( is_tax( Site_Events_Plugin::TAXONOMY ) && $queried_term instanceof WP_Term && Site_Events_Plugin::TAXONOMY === $queried_term->taxonomy ) {
			$args['tax_query'] = array(
				array(
					'taxonomy'         => Site_Events_Plugin::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => array( $queried_term->term_id ),
					'include_children' => true,
				),
			);
		}

		$events      = get_posts( $args );
		$occurrences = array();

		foreach ( $events as $event ) {
			$event_occurrences = Site_Events_Recurrence::calculate_range(
				$this->events->get_recurrence_rule( $event->ID ),
				(string) get_post_meta( $event->ID, Site_Events_Plugin::START_DATE_META_KEY, true ),
				(string) get_post_meta( $event->ID, Site_Events_Plugin::END_DATE_META_KEY, true ),
				$range_start,
				$range_end,
				wp_timezone()
			);

			foreach ( $event_occurrences as $event_occurrence ) {
				$occurrences[] = array(
					'event'      => $event,
					'start'      => $event_occurrence['start'],
					'end'        => $event_occurrence['end'],
					'group_date' => max( $today, $event_occurrence['start'] ),
					'priority'   => (bool) get_post_meta( $event->ID, Site_Events_Plugin::PRIORITY_META_KEY, true ),
					'sort_title' => wp_strip_all_tags( get_the_title( $event ) ),
				);
			}
		}

		usort(
			$occurrences,
			static function ( array $left, array $right ): int {
				$date_comparison = strcmp( $left['group_date'], $right['group_date'] );

				if ( 0 !== $date_comparison ) {
					return $date_comparison;
				}

				if ( $left['priority'] !== $right['priority'] ) {
					return $left['priority'] ? -1 : 1;
				}

				$title_comparison = strnatcasecmp( $left['sort_title'], $right['sort_title'] );

				return 0 !== $title_comparison ? $title_comparison : $left['event']->ID <=> $right['event']->ID;
			}
		);

		return $occurrences;
	}

	private function format_week_range( DateTimeImmutable $week_start, DateTimeImmutable $week_end ): string {
		$timezone = wp_timezone();

		if ( $week_start->format( 'Y-m' ) === $week_end->format( 'Y-m' ) ) {
			return sprintf(
				'%1$s–%2$s %3$s',
				wp_date( 'j', $week_start->getTimestamp(), $timezone ),
				wp_date( 'j', $week_end->getTimestamp(), $timezone ),
				wp_date( 'F Y', $week_end->getTimestamp(), $timezone )
			);
		}

		if ( $week_start->format( 'Y' ) === $week_end->format( 'Y' ) ) {
			return sprintf(
				'%1$s %2$s–%3$s %4$s %5$s',
				wp_date( 'j', $week_start->getTimestamp(), $timezone ),
				wp_date( 'F', $week_start->getTimestamp(), $timezone ),
				wp_date( 'j', $week_end->getTimestamp(), $timezone ),
				wp_date( 'F', $week_end->getTimestamp(), $timezone ),
				wp_date( 'Y', $week_end->getTimestamp(), $timezone )
			);
		}

		return sprintf(
			'%1$s–%2$s',
			wp_date( 'j F Y', $week_start->getTimestamp(), $timezone ),
			wp_date( 'j F Y', $week_end->getTimestamp(), $timezone )
		);
	}

	private function get_event_categories_markup( int $post_id ): string {
		$terms = get_the_terms( $post_id, Site_Events_Plugin::TAXONOMY );

		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}

		$links = array();

		foreach ( $terms as $term ) {
			$term_link = get_term_link( $term );

			if ( is_wp_error( $term_link ) ) {
				continue;
			}

			$links[] = '<li><a href="' . esc_url( $term_link ) . '">' . esc_html( $term->name ) . '</a></li>';
		}

		if ( ! $links ) {
			return '';
		}

		return '<ul class="site-events-occurrence__categories" aria-label="' . esc_attr__( 'Event categories', 'site-events' ) . '">' . implode( '', $links ) . '</ul>';
	}

	public function render_event_date_block( string $block_content, array $parsed_block, WP_Block $block ): string {
		$post_id = isset( $block->context['postId'] ) ? absint( $block->context['postId'] ) : 0;

		if ( ! $post_id || Site_Events_Plugin::POST_TYPE !== get_post_type( $post_id ) ) {
			return $block_content;
		}

		$occurrence = $this->events->get_next_occurrence( $post_id );

		if ( ! $occurrence ) {
			$start = (string) get_post_meta( $post_id, Site_Events_Plugin::START_DATE_META_KEY, true );
			$end   = (string) get_post_meta( $post_id, Site_Events_Plugin::END_DATE_META_KEY, true );

			if ( '' === $this->events->sanitize_date( $start ) ) {
				return $block_content;
			}

			$occurrence = array(
				'start' => $start,
				'end'   => '' !== $this->events->sanitize_date( $end ) && $end >= $start ? $end : $start,
			);
		}

		$format      = isset( $parsed_block['attrs']['format'] ) && is_string( $parsed_block['attrs']['format'] ) ? $parsed_block['attrs']['format'] : get_option( 'date_format' );
		$date_markup = $this->events->get_date_markup(
			$occurrence['start'],
			$occurrence['end'],
			$format,
			(string) get_post_meta( $post_id, Site_Events_Plugin::START_TIME_META_KEY, true ),
			(string) get_post_meta( $post_id, Site_Events_Plugin::END_TIME_META_KEY, true )
		);

		if ( '' === $date_markup ) {
			return $block_content;
		}

		$filtered = preg_replace_callback(
			'~<time\b[^>]*>.*?</time>~s',
			static function () use ( $date_markup ): string {
				return $date_markup;
			},
			$block_content,
			1
		);

		return is_string( $filtered ) ? $filtered : $block_content;
	}

	public function filter_archive_title( string $title, string $post_type ): string {
		if ( Site_Events_Plugin::POST_TYPE === $post_type ) {
			return $this->plugin->get_archive_title();
		}

		return $title;
	}

	public function filter_event_category_archive_title( string $title, string $original_title, string $prefix ): string {
		if ( ! is_tax( Site_Events_Plugin::TAXONOMY ) ) {
			return $title;
		}

		$term = get_queried_object();

		if ( ! $term instanceof WP_Term ) {
			return $title;
		}

		return sprintf(
			/* translators: 1: Events page title, 2: Event category name. */
			__( '%1$s: %2$s', 'site-events' ),
			$this->plugin->get_archive_title(),
			$term->name
		);
	}

	public function add_archive_navigation_link_variation( array $variations, WP_Block_Type $block_type ): array {
		if ( 'core/navigation-link' !== $block_type->name ) {
			return $variations;
		}

		$archive_url = get_post_type_archive_link( Site_Events_Plugin::POST_TYPE );

		if ( ! $archive_url ) {
			return $variations;
		}

		$variations[] = array(
			'name'        => 'site-events-archive',
			'title'       => $this->plugin->get_archive_title(),
			'description' => __( 'Links to the Events page.', 'site-events' ),
			'attributes'  => array(
				'label' => $this->plugin->get_archive_title(),
				'type'  => Site_Events_Plugin::POST_TYPE,
				'kind'  => 'post-type-archive',
				'url'   => $archive_url,
			),
			'scope'       => array( 'inserter' ),
			'isActive'    => array( 'type', 'kind' ),
		);

		return $variations;
	}

	public function render_archive_navigation_link( string $block_content, array $parsed_block, WP_Block $block ): string {
		$attributes = isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ? $parsed_block['attrs'] : array();

		if ( ! $this->is_archive_navigation_link( $attributes ) ) {
			return $block_content;
		}

		$archive_url = get_post_type_archive_link( Site_Events_Plugin::POST_TYPE );

		if ( ! $archive_url ) {
			return $block_content;
		}

		$is_current = is_post_type_archive( Site_Events_Plugin::POST_TYPE ) || is_tax( Site_Events_Plugin::TAXONOMY );
		$processor  = new WP_HTML_Tag_Processor( $block_content );

		if ( $processor->next_tag( 'li' ) && $is_current ) {
			$processor->add_class( 'current-menu-item' );
		}

		if ( $processor->next_tag( 'a' ) ) {
			$processor->set_attribute( 'href', $archive_url );

			if ( $is_current ) {
				$processor->set_attribute( 'aria-current', 'page' );
			}
		}

		return $processor->get_updated_html();
	}

	public function filter_archive_menu_item_classes( array $classes, WP_Post $menu_item, stdClass $args, int $depth ): array {
		if (
			! is_tax( Site_Events_Plugin::TAXONOMY )
			|| 'post_type_archive' !== $menu_item->type
			|| Site_Events_Plugin::POST_TYPE !== $menu_item->object
		) {
			return $classes;
		}

		$menu_item->current = true;

		if ( ! in_array( 'current-menu-item', $classes, true ) ) {
			$classes[] = 'current-menu-item';
		}

		return $classes;
	}

	public function filter_event_permalink( string $permalink, WP_Post $post, bool $leavename, bool $sample ): string {
		if ( Site_Events_Plugin::POST_TYPE !== $post->post_type || $sample ) {
			return $permalink;
		}

		$link_post_id = absint( get_post_meta( $post->ID, Site_Events_Plugin::LINK_POST_ID_META_KEY, true ) );
		$target_post  = $link_post_id ? get_post( $link_post_id ) : null;

		if ( $target_post && 'publish' === $target_post->post_status && in_array( $target_post->post_type, array( 'post', 'page' ), true ) ) {
			$target_permalink = get_permalink( $target_post );

			if ( $target_permalink ) {
				return $target_permalink;
			}
		}

		$link_url = $this->events->sanitize_external_url( get_post_meta( $post->ID, Site_Events_Plugin::LINK_URL_META_KEY, true ) );

		return '' !== $link_url ? $link_url : $permalink;
	}

	public function resolve_shared_event_request( array $query_vars ): array {
		if ( isset( $query_vars[ Site_Events_Plugin::POST_TYPE ] ) && is_string( $query_vars[ Site_Events_Plugin::POST_TYPE ] ) ) {
			$slug = sanitize_title( $query_vars[ Site_Events_Plugin::POST_TYPE ] );
			$term = '' !== $slug ? get_term_by( 'slug', $slug, Site_Events_Plugin::TAXONOMY ) : false;

			if ( $term instanceof WP_Term ) {
				unset(
					$query_vars[ Site_Events_Plugin::POST_TYPE ],
					$query_vars['post_type'],
					$query_vars['name'],
					$query_vars['page']
				);
				$query_vars[ Site_Events_Plugin::TAXONOMY ] = $slug;
			}

			return $query_vars;
		}

		if ( ! isset( $query_vars[ Site_Events_Plugin::TAXONOMY ] ) || ! is_string( $query_vars[ Site_Events_Plugin::TAXONOMY ] ) ) {
			return $query_vars;
		}

		$slug = sanitize_title( $query_vars[ Site_Events_Plugin::TAXONOMY ] );

		if ( '' === $slug || get_term_by( 'slug', $slug, Site_Events_Plugin::TAXONOMY ) ) {
			return $query_vars;
		}

		$event = get_page_by_path( $slug, OBJECT, Site_Events_Plugin::POST_TYPE );

		if ( ! $event instanceof WP_Post || 'publish' !== $event->post_status ) {
			return $query_vars;
		}

		unset( $query_vars[ Site_Events_Plugin::TAXONOMY ] );
		$query_vars[ Site_Events_Plugin::POST_TYPE ] = $slug;

		return $query_vars;
	}

	public function redirect_legacy_event_urls(): void {
		$is_404 = is_404();
		$is_feed = is_feed();

		if ( ! $is_404 && ! $is_feed ) {
			return;
		}

		global $wp;

		$request = isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';

		if ( $is_404 && preg_match( '~^event-category/([^/]+)$~', $request, $matches ) ) {
			$this->redirect_event_category( $matches[1] );
		}

		$settings = $this->plugin->get_settings();

		if ( ! $settings['previous_slugs'] ) {
			return;
		}

		foreach ( $settings['previous_slugs'] as $previous_slug ) {
			$quoted_slug = preg_quote( $previous_slug, '~' );
			$feed_match  = preg_match( '~^' . $quoted_slug . '/feed(?:/(feed|rdf|rss|rss2|atom))?$~', $request, $matches );

			if ( $is_feed && $feed_match ) {
				$feed = $matches[1] ?? get_default_feed();
				$this->redirect_to( get_post_type_archive_feed_link( Site_Events_Plugin::POST_TYPE, $feed ) );
			}

			if ( ! $is_404 ) {
				continue;
			}

			if ( $request === $previous_slug ) {
				$this->redirect_to( get_post_type_archive_link( Site_Events_Plugin::POST_TYPE ) );
			}

			if ( preg_match( '~^' . $quoted_slug . '/page/([1-9][0-9]*)$~', $request, $matches ) ) {
				$archive_link = get_post_type_archive_link( Site_Events_Plugin::POST_TYPE );

				if ( $archive_link ) {
					$this->redirect_to( trailingslashit( $archive_link ) . user_trailingslashit( 'page/' . $matches[1], 'paged' ) );
				}
			}

			if ( $feed_match ) {
				$feed = $matches[1] ?? get_default_feed();
				$this->redirect_to( get_post_type_archive_feed_link( Site_Events_Plugin::POST_TYPE, $feed ) );
			}

			if ( preg_match( '~^' . $quoted_slug . '/([^/]+)$~', $request, $matches ) ) {
				$this->redirect_event_category( $matches[1] );

				$event = get_page_by_path( $matches[1], OBJECT, Site_Events_Plugin::POST_TYPE );

				if ( $event instanceof WP_Post && 'publish' === $event->post_status ) {
					$this->redirect_to( $this->get_event_canonical_permalink( $event ) );
				}
			}
		}
	}

	private function redirect_event_category( string $slug ): void {
		$term = get_term_by( 'slug', sanitize_title( $slug ), Site_Events_Plugin::TAXONOMY );

		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$term_link = get_term_link( $term );

		if ( ! is_wp_error( $term_link ) ) {
			$this->redirect_to( $term_link );
		}
	}

	private function get_event_canonical_permalink( WP_Post $event ): string {
		remove_filter( 'post_type_link', array( $this, 'filter_event_permalink' ), 10 );
		$permalink = get_permalink( $event );
		add_filter( 'post_type_link', array( $this, 'filter_event_permalink' ), 10, 4 );

		return $permalink ? $permalink : '';
	}

	private function is_archive_navigation_link( array $attributes ): bool {
		$type = isset( $attributes['type'] ) && is_string( $attributes['type'] ) ? $attributes['type'] : '';
		$kind = isset( $attributes['kind'] ) && is_string( $attributes['kind'] ) ? $attributes['kind'] : '';

		if ( Site_Events_Plugin::POST_TYPE === $type && 'post-type-archive' === $kind ) {
			return true;
		}

		$url = isset( $attributes['url'] ) && is_string( $attributes['url'] ) ? $attributes['url'] : '';

		if ( '' === $url || ! $this->is_local_url( $url ) ) {
			return false;
		}

		$url_path = $this->normalize_url_path( $url );

		if ( '' === $url_path ) {
			return false;
		}

		$archive_url = get_post_type_archive_link( Site_Events_Plugin::POST_TYPE );

		if ( $archive_url && $url_path === $this->normalize_url_path( $archive_url ) ) {
			return true;
		}

		foreach ( $this->plugin->get_settings()['previous_slugs'] as $previous_slug ) {
			if ( $url_path === $this->normalize_url_path( home_url( '/' . $previous_slug . '/' ) ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_local_url( string $url ): bool {
		$url_host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $url_host ) || '' === $url_host ) {
			return true;
		}

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );

		return is_string( $home_host ) && strtolower( $url_host ) === strtolower( $home_host );
	}

	private function normalize_url_path( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) ) {
			return '';
		}

		return untrailingslashit( '/' . ltrim( $path, '/' ) );
	}

	private function redirect_to( $location ): void {
		if ( ! is_string( $location ) || '' === $location ) {
			return;
		}

		wp_safe_redirect( $location, 301, 'Site Events' );
		exit;
	}
}
