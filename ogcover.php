<?php
/**
 * Plugin Name: ogCover Generator
 * Plugin URI: https://ogcover.io
 * Description: Automatically generate Open Graph images for WordPress posts and pages via ogCover API.
 * Version: 1.0.0
 * Author: ogCover Team
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-ogcover-plugin.php';

new OgCoverPlugin();