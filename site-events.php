<?php
/**
 * Plugin Name: Site Events
 * Description: Adds an Event content type with recurring dates, descriptions, images, categories, and destination links.
 * Version: 0.4.1
 * Author: OpenAI
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-site-events-recurrence.php';
require_once __DIR__ . '/includes/class-site-events-event.php';
require_once __DIR__ . '/includes/class-site-events-archive.php';
require_once __DIR__ . '/includes/class-site-events-plugin.php';

new Site_Events_Plugin();

register_activation_hook( __FILE__, array( 'Site_Events_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Site_Events_Plugin', 'deactivate' ) );
