<?php
if (!defined('ABSPATH')) exit;

class YLN_Admin {

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);
    }



public static function enqueue_admin_assets($hook): void {
    if ($hook !== 'settings_page_youtube-live-notifier') return;

    wp_enqueue_script('yln-admin-js', YLN_URL . 'admin/yln-admin.js', ['jquery'], YLN_VERSION, true);

    wp_localize_script('yln-admin-js', 'YLN_ADMIN', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('yln_nonce'), // ✅ FIX: must match check_ajax_referer('yln_nonce','nonce')
    ]);
}

    public static function menu(): void {
        add_options_page(
            'YouTube Live Notifier',
            'YouTube Live Notifier',
            'manage_options',
            'youtube-live-notifier',
            [__CLASS__, 'page']
        );
    }

    public static function register_settings(): void {
        register_setting('yln_settings', 'yln_api_key', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '',
        ]);

        register_setting('yln_settings', 'yln_channel_id', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '',
        ]);

        register_setting('yln_settings', 'yln_notify_before_minutes', [
            'type' => 'integer',
            'sanitize_callback' => function ($v) {
                $n = (int) $v;
                if ($n < 1) $n = 1;
                if ($n > 120) $n = 120;
                return $n;
            },
            'default' => 10,
        ]);
    }

    public static function page(): void {
        if (!current_user_can('manage_options')) return;

        $apiKey    = esc_attr(get_option('yln_api_key', ''));
        $channelId = esc_attr(get_option('yln_channel_id', ''));
        $mins      = (int) get_option('yln_notify_before_minutes', 10);
        ?>
        <div class="wrap">
            <h1>YouTube Live Notifier</h1>
            <p>Set your API Key, Channel ID and notification window.</p>

            <form method="post" action="options.php">
                <?php
                settings_fields('yln_settings');
                do_settings_sections('yln_settings');
                ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="yln_api_key">YouTube API Key</label></th>
                        <td>
                            <input type="password" id="yln_api_key" name="yln_api_key" value="<?php echo $apiKey; ?>" class="regular-text" autocomplete="off" />
                            <p class="description">Keep this key private. Stored in WP options.</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="yln_channel_id">YouTube Channel ID</label></th>
                        <td>
                            <input type="text" id="yln_channel_id" name="yln_channel_id" value="<?php echo $channelId; ?>" class="regular-text" />
                            <p class="description">Example: UCxxxxxxxxxxxxxxxx</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><label for="yln_notify_before_minutes">Notify before (minutes)</label></th>
                        <td>
                            <input type="number" id="yln_notify_before_minutes" name="yln_notify_before_minutes" value="<?php echo esc_attr($mins); ?>" min="1" max="120" />
                            <p class="description">Example: 10 means notify when scheduled live is within 10 minutes.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button('Save Settings'); ?>
            </form>

            <hr />

            <h2>Manual Check</h2>
            <p>Click the button to check YouTube status instantly (no cron wait).</p>

            <button type="button" class="button button-primary" id="yln-check-now">Check Now</button>
            <span id="yln-check-status" style="margin-left:10px;"></span>
            <div id="yln-check-result" style="margin-top:12px;"></div>

            <hr />

            <h2>Maintenance</h2>
            <p>Remove all stored notifications (video embed will not be affected).</p>

            <button type="button" class="button" id="yln-clear-notifications">Clear All Notifications</button>
            <span id="yln-clear-status" style="margin-left:10px;"></span>

            <hr />

            <h2>Shortcodes</h2>
            <p><code>[yln_notifications]</code> — show notifications list</p>
            <p><code>[yln_live_embed height="520"]</code> — show live/upcoming video (video-only)</p>

            <h2>How it works</h2>
            <ul>
                <li>Checks every 2 minutes via WP-Cron.</li>
                <li>Upcoming live: triggers "Starting Soon" within your minutes window.</li>
                <li>Ended: triggers when YouTube provides actualEndTime.</li>
                <li>Notifications auto-remove after 5 days.</li>
                <li>Badge shows on upcoming video: scheduled time always, countdown only in last 10 minutes.</li>
            </ul>
        </div>
        <?php
    }
}
