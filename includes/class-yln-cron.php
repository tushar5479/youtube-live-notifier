<?php
if (!defined('ABSPATH')) exit;

class YLN_Cron {

    const HOOK = 'yln_check_youtube_live';

    public static function init(): void {
        add_filter('cron_schedules', [__CLASS__, 'add_schedule']);
        add_action(self::HOOK, [__CLASS__, 'run_check']);
    }

    public static function add_schedule(array $schedules): array {
        if (!isset($schedules['yln_2min'])) {
            $schedules['yln_2min'] = [
                'interval' => 120,
                'display'  => 'Every 2 Minutes (YLN)',
            ];
        }
        return $schedules;
    }

    public static function activate(): void {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + 60, 'yln_2min', self::HOOK);
        }
    }

    public static function deactivate(): void {
        $ts = wp_next_scheduled(self::HOOK);
        if ($ts) wp_unschedule_event($ts, self::HOOK);
    }

    public static function run_check(): void {
        $apiKey   = trim((string) get_option('yln_api_key', ''));
        $channelId= trim((string) get_option('yln_channel_id', ''));
        $beforeMin= (int) get_option('yln_notify_before_minutes', 10);

        if ($apiKey === '' || $channelId === '') return;

        /**
         * 1) UPCOMING detect (scheduled live)
         */
        $upcomingId = YLN_YouTube::get_upcoming_video_id($channelId, $apiKey);
        if ($upcomingId) {
            update_option('yln_last_upcoming_video_id', $upcomingId);

            $details = YLN_YouTube::get_video_details($upcomingId, $apiKey);
            if ($details && !empty($details['scheduledStartTime'])) {
                $startTs = strtotime($details['scheduledStartTime']);
                $now = time();
                $diffMin = (int) floor(($startTs - $now) / 60);

                $alreadySoon = (string) get_option('yln_last_soon_notified_video_id', '');

                if ($diffMin <= $beforeMin && $diffMin >= 0 && $alreadySoon !== $upcomingId) {
                    YLN_Notifications::push(
                        'soon',
                        'YouTube Live Starting Soon',
                        'Live will start in about ' . max(0, $diffMin) . ' minute(s).',
                        $details['url'] ?? ''
                    );
                    update_option('yln_last_soon_notified_video_id', $upcomingId);
                }
            }
        }

        /**
         * 2) LIVE detect
         * First try eventType=live
         * Then fallback to latest feed detection
         */
        $liveId = YLN_YouTube::get_live_video_id($channelId, $apiKey);
        if (!$liveId) {
            $liveId = YLN_YouTube::get_latest_broadcast_video_id($channelId, $apiKey);
        }

        if ($liveId) {
            update_option('yln_last_live_video_id', $liveId);

            // ✅ Live started notification (instant live হলেও আসবে)
            $alreadyStarted = (string) get_option('yln_last_started_notified_video_id', '');
            if ($alreadyStarted !== $liveId) {
                $d = YLN_YouTube::get_video_details($liveId, $apiKey);
                $title = $d['title'] ?? 'YouTube Live';
                $url   = $d['url'] ?? ('https://www.youtube.com/watch?v=' . $liveId);

                YLN_Notifications::push(
                    'live',
                    'YouTube Live Started',
                    $title . ' is live now.',
                    $url
                );
                update_option('yln_last_started_notified_video_id', $liveId);
            }

            // If currently live, no need to mark ended now
            return;
        }

        /**
         * 3) ENDED detect
         * No current live found, so check last known live video for actualEndTime
         */
        $candidateId = (string) get_option('yln_last_live_video_id', '');
        if ($candidateId === '') {
            // fallback to last upcoming if we never caught live
            $candidateId = (string) get_option('yln_last_upcoming_video_id', '');
        }
        if ($candidateId === '') return;

        $details = YLN_YouTube::get_video_details($candidateId, $apiKey);
        if (!$details) return;

        $ended = !empty($details['actualEndTime']);
        $alreadyEnd = (string) get_option('yln_last_end_notified_video_id', '');

        if ($ended && $alreadyEnd !== $candidateId) {
            YLN_Notifications::push(
                'ended',
                'YouTube Live Ended',
                'The live stream has ended.',
                $details['url'] ?? ''
            );
            update_option('yln_last_end_notified_video_id', $candidateId);
        }
    }

    // ✅ Admin: Check Now AJAX
 

public static function ajax_check_now(): void {
    check_ajax_referer('yln_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }

    try {
        $result = self::run_check(true); // or whatever function you call
        wp_send_json_success($result);
    } catch (\Throwable $e) {
        wp_send_json_error([
            'message' => $e->getMessage()
        ]);
    }
}



}
