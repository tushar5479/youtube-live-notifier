<?php
if (!defined('ABSPATH')) exit;

class YLN_YouTube {

    /**
     * Small wrapper for YouTube API requests
     */
    private static function request(string $url): array {
        $resp = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($resp)) {
            return ['ok' => false, 'error' => $resp->get_error_message(), 'data' => null];
        }

        $code = (int) wp_remote_retrieve_response_code($resp);
        $body = (string) wp_remote_retrieve_body($resp);
        $json = json_decode($body, true);

        if ($code >= 400) {
            $msg = $json['error']['message'] ?? 'YouTube API error';
            return ['ok' => false, 'error' => $msg, 'data' => $json];
        }

        return ['ok' => true, 'error' => null, 'data' => is_array($json) ? $json : []];
    }

    /**
     * Returns first matching video item for eventType = live|upcoming from search endpoint.
     * We return: [videoId, title, thumbnail, broadcastContent]
     */
    private static function get_first_event_item(string $channelId, string $apiKey, string $eventType): ?array {
        $url = add_query_arg([
            'part'       => 'snippet',
            'channelId'  => $channelId,
            'eventType'  => $eventType,   // live | upcoming
            'type'       => 'video',
            'maxResults' => 1,
            'key'        => $apiKey
        ], 'https://www.googleapis.com/youtube/v3/search');

        $res = self::request($url);
        if (!$res['ok']) return null;

        $items = $res['data']['items'] ?? [];
        if (empty($items) || !is_array($items[0])) return null;

        $it = $items[0];
        $videoId = $it['id']['videoId'] ?? null;
        if (!$videoId) return null;

        $snippet = $it['snippet'] ?? [];
        $thumb   = $snippet['thumbnails']['high']['url']
            ?? $snippet['thumbnails']['medium']['url']
            ?? $snippet['thumbnails']['default']['url']
            ?? '';

        return [
            'videoId'           => (string) $videoId,
            'title'             => (string) ($snippet['title'] ?? ''),
            'thumbnail'         => (string) $thumb,
            'broadcastContent'  => (string) ($snippet['liveBroadcastContent'] ?? ''), // live|upcoming|none
        ];
    }

    /**
     * Backward compatible: only ID
     */
    public static function get_upcoming_video_id(string $channelId, string $apiKey): ?string {
        $it = self::get_first_event_item($channelId, $apiKey, 'upcoming');
        return $it ? $it['videoId'] : null;
    }

    public static function get_live_video_id(string $channelId, string $apiKey): ?string {
        $it = self::get_first_event_item($channelId, $apiKey, 'live');
        return $it ? $it['videoId'] : null;
    }

    /**
     * ✅ Better: get full info (id + thumbnail + title) for upcoming/live
     */
    public static function get_upcoming_video(string $channelId, string $apiKey): ?array {
        return self::get_first_event_item($channelId, $apiKey, 'upcoming');
    }

    public static function get_live_video(string $channelId, string $apiKey): ?array {
        return self::get_first_event_item($channelId, $apiKey, 'live');
    }

    /**
     * SHORTCODE:
     * [yln_live_embed height="520" show_chat="0" show_upcoming_if_offline="1" offline_text="No live stream right now."]
     *
     * ✅ Default: chat OFF (because you said live chat lagbe na)
     */
    public static function render_live_embed($atts = []): string {
        $atts = shortcode_atts([
            'width'                  => '100%',
            'height'                 => '520',
            'show_chat'              => '0', // ✅ default OFF
            'show_upcoming_if_offline' => '1',
            'offline_text'           => 'No live stream right now.',
        ], $atts);

        $videoId = self::get_current_video_id_for_embed($atts['show_upcoming_if_offline'] === '1');

        // No live/upcoming video found
        if (!$videoId) {
            return '<div class="yln-live-offline">' . esc_html($atts['offline_text']) . '</div>';
        }

        $host = parse_url(home_url(), PHP_URL_HOST);
        if (!$host) $host = '';

        // ✅ Better embed params: modest branding + plays inline
        $playerSrc = 'https://www.youtube.com/embed/' . rawurlencode($videoId)
            . '?autoplay=0&mute=0&rel=0&modestbranding=1&playsinline=1';

        // Chat URL (only if enabled)
        $chatSrc = 'https://www.youtube.com/live_chat?v=' . rawurlencode($videoId)
            . '&embed_domain=' . rawurlencode($host);

        ob_start(); ?>
        <div class="yln-live-wrap yln-video-only">
            <div class="yln-live-player">
                <iframe
                    width="<?php echo esc_attr($atts['width']); ?>"
                    height="<?php echo esc_attr($atts['height']); ?>"
                    src="<?php echo esc_url($playerSrc); ?>"
                    title="YouTube Player"
                    frameborder="0"
                    allow="autoplay; encrypted-media; picture-in-picture"
                    allowfullscreen
                    loading="lazy"
                ></iframe>
            </div>

            <?php if ((string)$atts['show_chat'] === '1'): ?>
                <div class="yln-live-chat">
                    <iframe
                        width="100%"
                        height="<?php echo esc_attr($atts['height']); ?>"
                        src="<?php echo esc_url($chatSrc); ?>"
                        frameborder="0"
                        loading="lazy"
                    ></iframe>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Priority:
     * 1) current live video id (saved by cron)
     * 2) last upcoming video id (optional)
     */
    private static function get_current_video_id_for_embed(bool $allowUpcoming = true): string {
        $liveId = (string) get_option('yln_last_live_video_id', '');
        if (!empty($liveId)) return $liveId;

        if ($allowUpcoming) {
            $upcoming = (string) get_option('yln_last_upcoming_video_id', '');
            if (!empty($upcoming)) return $upcoming;
        }

        return '';
    }

    /**
     * Fallback: latest videos list (both live and upcoming)
     * Returns first videoId with liveBroadcastContent live/upcoming
     */
    public static function get_latest_broadcast_video_id(string $channelId, string $apiKey): ?string {
        $url = add_query_arg([
            'part'       => 'snippet',
            'channelId'  => $channelId,
            'type'       => 'video',
            'order'      => 'date',
            'maxResults' => 5,
            'key'        => $apiKey
        ], 'https://www.googleapis.com/youtube/v3/search');

        $res = self::request($url);
        if (!$res['ok']) return null;

        $items = $res['data']['items'] ?? [];
        if (empty($items)) return null;

        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $bc = $it['snippet']['liveBroadcastContent'] ?? '';
            if ($bc === 'live' || $bc === 'upcoming') {
                return $it['id']['videoId'] ?? null;
            }
        }
        return null;
    }

    /**
     * Video details: title + schedule/end + thumbnail + url
     * (Used for scheduled time badge, thumbnail gallery, etc.)
     */
    public static function get_video_details(string $videoId, string $apiKey): ?array {
        $url = add_query_arg([
            'part' => 'snippet,liveStreamingDetails',
            'id'   => $videoId,
            'key'  => $apiKey
        ], 'https://www.googleapis.com/youtube/v3/videos');

        $res = self::request($url);
        if (!$res['ok']) return null;

        $items = $res['data']['items'] ?? [];
        if (empty($items) || !is_array($items[0])) return null;

        $v = $items[0];

        $snippet = $v['snippet'] ?? [];
        $thumb   = $snippet['thumbnails']['high']['url']
            ?? $snippet['thumbnails']['medium']['url']
            ?? $snippet['thumbnails']['default']['url']
            ?? '';

        return [
            'title'              => (string) ($snippet['title'] ?? ''),
            'thumbnail'          => (string) $thumb,
            'scheduledStartTime' => $v['liveStreamingDetails']['scheduledStartTime'] ?? null,
            'actualEndTime'      => $v['liveStreamingDetails']['actualEndTime'] ?? null,
            'url'                => 'https://www.youtube.com/watch?v=' . $videoId,
        ];
    }
}
