<?php
/**
 * Plugin Name:       ogCover Generator
 * Plugin URI:        https://ogcover.io
 * Description:       Automatically generate Open Graph images for WordPress posts and pages via ogCover API.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Tested up to:      6.7
 * Author:            ogCover Team
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ogcover-generator
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-ogcover-plugin.php';

new OgCoverPlugin();