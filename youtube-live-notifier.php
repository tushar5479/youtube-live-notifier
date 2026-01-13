<?php
/**
 * Plugin Name: YouTube Live Notifier
 * Description: Shows website notifications before YouTube live starts, when it starts, and when it ends.
 * Version: 1.3.0
 * Author: Dev
 */

if (!defined('ABSPATH')) exit;

define('YLN_PATH', plugin_dir_path(__FILE__));
define('YLN_URL', plugin_dir_url(__FILE__));
define('YLN_VERSION', '1.0.0');

require_once YLN_PATH . 'includes/class-yln-youtube.php';
require_once YLN_PATH . 'includes/class-yln-notifications.php';
require_once YLN_PATH . 'includes/class-yln-cron.php';
require_once YLN_PATH . 'admin/class-yln-admin.php';

register_activation_hook(__FILE__, function () {
    if (get_option('yln_api_key') === false) update_option('yln_api_key', '');
    if (get_option('yln_channel_id') === false) update_option('yln_channel_id', '');
    if (get_option('yln_notify_before_minutes') === false) update_option('yln_notify_before_minutes', 10);

    // state tracking
    if (get_option('yln_last_upcoming_video_id') === false) update_option('yln_last_upcoming_video_id', '');
    if (get_option('yln_last_live_video_id') === false) update_option('yln_last_live_video_id', '');
    if (get_option('yln_last_soon_notified_video_id') === false) update_option('yln_last_soon_notified_video_id', '');
    if (get_option('yln_last_started_notified_video_id') === false) update_option('yln_last_started_notified_video_id', '');
    if (get_option('yln_last_end_notified_video_id') === false) update_option('yln_last_end_notified_video_id', '');

    if (get_option('yln_notifications') === false) update_option('yln_notifications', []);

    YLN_Cron::activate();
});

register_deactivation_hook(__FILE__, function () {
    YLN_Cron::deactivate();
});

add_action('plugins_loaded', function () {
    YLN_Admin::init();
    YLN_Cron::init();
    YLN_Notifications::init();
});

// frontend assets
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('yln-css', YLN_URL . 'assets/yln.css', [], YLN_VERSION);
    wp_enqueue_script('yln-js', YLN_URL . 'assets/yln.js', ['jquery'], YLN_VERSION, true);

    wp_localize_script('yln-js', 'YLN', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('yln_nonce'),
    ]);
});

// AJAX (frontend)
add_action('wp_ajax_yln_get_notifications', ['YLN_Notifications', 'ajax_get_notifications']);
add_action('wp_ajax_nopriv_yln_get_notifications', ['YLN_Notifications', 'ajax_get_notifications']);


// AJAX (admin - check now)
add_action('wp_ajax_yln_check_now', ['YLN_Cron', 'ajax_check_now']);



// AJAX (admin - clear notifications)
add_action('wp_ajax_yln_clear_notifications', ['YLN_Notifications', 'ajax_clear_all']);



// shortcode
add_shortcode('yln_notifications', function () {
    return YLN_Notifications::render_list();
});


add_shortcode('yln_live_embed', function ($atts) {
    return YLN_Notifications::render_live_embed($atts);
});

