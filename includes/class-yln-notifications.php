<?php
if (!defined('ABSPATH')) exit;

class YLN_Notifications {

    // Notifications expire after 5 days
    const EXPIRE_DAYS = 5;
    const MAX_ITEMS   = 30;

    public static function init(): void {
        // nothing for now
    }

    /**
     * Push a new notification
     * $meta can include: video_id, scheduled_start (ISO), status (upcoming/live/ended), thumbnail
     */
    public static function push(string $type, string $title, string $message, string $url = '', array $meta = []): void {
        $list = get_option('yln_notifications', []);
        if (!is_array($list)) $list = [];

        $item = [
            'id'      => wp_generate_uuid4(),
            'type'    => sanitize_text_field($type), // soon | live | ended | info
            'title'   => sanitize_text_field($title),
            'message' => sanitize_text_field($message),
            'url'     => esc_url_raw($url),
            'ts'      => time(),
            'meta'    => self::sanitize_meta($meta),
        ];

        array_unshift($list, $item);

        // keep last N
        $list = array_slice($list, 0, self::MAX_ITEMS);

        update_option('yln_notifications', $list);

        // mark as latest toast
        update_option('yln_latest_toast', $item);
    }

    private static function sanitize_meta(array $meta): array {
        $out = [];

        if (!empty($meta['video_id'])) {
            $out['video_id'] = sanitize_text_field($meta['video_id']);
        }
        if (!empty($meta['scheduled_start'])) {
            $out['scheduled_start'] = sanitize_text_field($meta['scheduled_start']); // ISO
        }
        if (!empty($meta['status'])) {
            $out['status'] = sanitize_text_field($meta['status']);
        }

        // ✅ thumbnail support
        if (!empty($meta['thumbnail'])) {
            $out['thumbnail'] = esc_url_raw($meta['thumbnail']);
        }

        return $out;
    }

    /**
     * Purge old notifications (older than EXPIRE_DAYS)
     */
    private static function purge_expired(array $list): array {
        $ttl = self::EXPIRE_DAYS * DAY_IN_SECONDS;
        $now = time();

        $new = [];
        foreach ($list as $n) {
            $ts = isset($n['ts']) ? (int)$n['ts'] : 0;
            if ($ts <= 0) continue;
            if (($now - $ts) <= $ttl) $new[] = $n;
        }

        return $new;
    }

    /**
     * Try to enrich upcoming notifications with scheduled start time
     */
    private static function enrich_upcoming_with_schedule(array $list): array {
        $apiKey = (string) get_option('yln_api_key', '');
        if (empty($apiKey)) return $list;

        $changed = false;

        foreach ($list as &$n) {
            $type = (string)($n['type'] ?? '');
            if ($type !== 'soon') continue;

            $meta = $n['meta'] ?? [];
            if (!is_array($meta)) $meta = [];

            // already has schedule
            if (!empty($meta['scheduled_start'])) continue;

            // find video id
            $videoId = $meta['video_id'] ?? '';
            if (empty($videoId) && !empty($n['url'])) {
                $videoId = self::extract_video_id_from_url($n['url']);
            }
            if (empty($videoId)) {
                $videoId = (string) get_option('yln_last_upcoming_video_id', '');
            }
            if (empty($videoId)) continue;

            if (class_exists('YLN_YouTube')) {
                $details = YLN_YouTube::get_video_details($videoId, $apiKey);

                if (!empty($details['scheduledStartTime'])) {
                    $meta['video_id'] = $videoId;
                    $meta['scheduled_start'] = $details['scheduledStartTime'];
                    $meta['status'] = 'upcoming';

                    // optional thumbnail (if your details returns it later)
                    if (!empty($details['thumbnail'])) {
                        $meta['thumbnail'] = esc_url_raw($details['thumbnail']);
                    }

                    $n['meta'] = $meta;
                    $changed = true;
                }
            }
        }
        unset($n);

        if ($changed) {
            update_option('yln_notifications', $list);
        }

        return $list;
    }

    private static function extract_video_id_from_url(string $url): string {
        $parts = wp_parse_url($url);
        if (empty($parts['query'])) return '';
        parse_str($parts['query'], $q);
        return !empty($q['v']) ? sanitize_text_field($q['v']) : '';
    }

    public static function get_all(): array {
        $list = get_option('yln_notifications', []);
        if (!is_array($list)) $list = [];

        // purge old
        $purged = self::purge_expired($list);
        if (count($purged) !== count($list)) {
            update_option('yln_notifications', $purged);
            $list = $purged;
        }

        // enrich upcoming scheduled times
        $list = self::enrich_upcoming_with_schedule($list);

        return $list;
    }

    public static function get_latest_toast(): ?array {
        $toast = get_option('yln_latest_toast', null);
        if (!is_array($toast)) return null;
        return $toast;
    }

    public static function clear_latest_toast(): void {
        delete_option('yln_latest_toast');
    }

    /**
     * Admin: clear all notifications
     */
    public static function clear_all(): void {
        update_option('yln_notifications', []);
        delete_option('yln_latest_toast');
    }

    public static function ajax_get_notifications(): void {
        check_ajax_referer('yln_nonce', 'nonce');
        wp_send_json_success([
            'notifications' => self::get_all(),
            'toast'         => self::get_latest_toast(),
        ]);
    }

     public static function ajax_clear_all(): void {
            check_ajax_referer('yln_nonce', 'nonce');
            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Unauthorized'], 403);
            }
            update_option('yln_notifications', []);
            delete_option('yln_latest_toast');
            wp_send_json_success(['message' => 'Cleared']);
            }


    /**
     * ✅ Alias for your JS action: yln_clear_notifications
     * So your current yln-admin.js will work.
     */
    public static function ajax_clear_notifications(): void {
        self::ajax_clear_all();
    }

    /**
     * Notification list UI (Gallery)
     * - LIVE badge only if running live id matches
     * - Upcoming badge shows Scheduled always (countdown JS will update inside 10 mins if you want)
     */
public static function render_list(): string {
    $items = self::get_all();

    // ✅ currently running LIVE video id (saved by cron)
    $runningLiveId = (string) get_option('yln_last_live_video_id', '');

    ob_start(); ?>
    <div class="yln-gallery-wrap">
        <h3 class="yln-list-title">Live & Recent Streams</h3>

        <?php if (empty($items)): ?>
            <div class="yln-empty">No streams yet.</div>
        <?php else: ?>
            <div class="yln-gallery">
                <?php foreach ($items as $n):

                    $type = (string)($n['type'] ?? 'info');
                    $meta = is_array($n['meta'] ?? null) ? $n['meta'] : [];

                    $videoId = (string)($meta['video_id'] ?? '');

                    // ✅ LIVE badge ONLY if actually running now
                    $isRunningLive = (
                        $type === 'live'
                        && !empty($videoId)
                        && !empty($runningLiveId)
                        && $videoId === $runningLiveId
                    );

                    // ✅ Upcoming schedule
                    $scheduled_iso = (string)($meta['scheduled_start'] ?? '');
                    $scheduled_ts  = $scheduled_iso ? strtotime($scheduled_iso) : 0;
                    $isUpcoming    = ($type === 'soon' && $scheduled_ts > 0);

                    // ✅ Thumbnail (YouTube default)
                    $thumb = !empty($meta['thumbnail'])
                        ? $meta['thumbnail']
                        : (!empty($videoId)
                            ? 'https://i.ytimg.com/vi/' . rawurlencode($videoId) . '/hqdefault.jpg'
                            : '');

                    // fallback image
                    if (empty($thumb)) {
                        $thumb = plugins_url('assets/fallback.jpg', dirname(__FILE__));
                    }

                    // ✅ Watch URL
                    $watchUrl = !empty($n['url'])
                        ? $n['url']
                        : (!empty($videoId)
                            ? 'https://www.youtube.com/watch?v=' . rawurlencode($videoId)
                            : '');
                    ?>

                    <div class="yln-card yln-type-<?php echo esc_attr($type); ?> <?php echo ($type === 'live' && !$isRunningLive) ? 'yln-live-not-running' : ''; ?>">

                        <div class="yln-thumb">
                            <img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy">

                            <?php if ($isRunningLive): ?>
                                <span class="yln-live-badge">LIVE</span>

                            <?php elseif ($isUpcoming): ?>
                                <span class="yln-badge yln-badge-upcoming"
                                      data-yln-countdown="1"
                                      data-start="<?php echo esc_attr($scheduled_ts); ?>"
                                      data-scheduled-text="<?php echo esc_attr(date_i18n('Y-m-d H:i', $scheduled_ts)); ?>"
                                      data-window="600">
                                    Scheduled: <?php echo esc_html(date_i18n('Y-m-d H:i', $scheduled_ts)); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="yln-card-body">
                            <h4 class="yln-card-title">
                                <?php echo esc_html($n['title'] ?? ''); ?>
                            </h4>

                            <div class="yln-card-time">
                                <?php echo esc_html(date_i18n('Y-m-d H:i', (int)($n['ts'] ?? time()))); ?>
                            </div>

                            <?php if (!empty($watchUrl)): ?>
                                <a class="yln-view-btn"
                                   href="<?php echo esc_url($watchUrl); ?>"
                                   target="_blank"
                                   rel="noopener">
                                    Watch
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}


    /**
     * Video only embed (no chat)
     * Shortcode: [yln_live_embed]
     */
    public static function render_live_embed($atts = []): string {
        $atts = shortcode_atts([
            'offline_text'  => 'No live stream right now.',
            'show_upcoming_if_offline' => '1',
        ], $atts);

        $videoId = self::get_current_video_id_for_embed($atts['show_upcoming_if_offline'] === '1');

        if (!$videoId) {
            return '<div class="yln-live-offline">' . esc_html($atts['offline_text']) . '</div>';
        }

        $playerSrc = 'https://www.youtube.com/embed/' . rawurlencode($videoId) . '?rel=0';

        ob_start(); ?>
        <div class="yln-embed-card">
            <div class="yln-embed">
                <iframe
                    src="<?php echo esc_url($playerSrc); ?>"
                    title="YouTube Player"
                    frameborder="0"
                    allow="autoplay; encrypted-media; picture-in-picture"
                    allowfullscreen
                    loading="lazy"
                ></iframe>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Helper: liveId priority first, then upcoming
     */
    private static function get_current_video_id_for_embed(bool $allowUpcoming = true): string {
        $liveId = (string) get_option('yln_last_live_video_id', '');
        if (!empty($liveId)) return $liveId;

        if ($allowUpcoming) {
            $upcomingId = (string) get_option('yln_last_upcoming_video_id', '');
            if (!empty($upcomingId)) return $upcomingId;
        }
        return '';
    }
}
