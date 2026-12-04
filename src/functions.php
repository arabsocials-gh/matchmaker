<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// =============================================================================
// Global helper functions — always loaded before class autoloading
// =============================================================================

if (!function_exists('mm_enqueue_user_matching_job')) {
    /**
     * Enqueue an async matching job for a user via Action Scheduler.
     *
     * Preferred: as_schedule_single_action (fires once at scheduled time, survives
     * deduplication) with stale-action clearing so a profile update always triggers
     * a fresh run.
     *
     * Fallback: as_enqueue_async_action (fires ASAP).
     * Last resort: run synchronously in-process.
     *
     * @param int    $user_id The user to run matching for.
     * @param string $trigger Context label: form_submit | form_update | tier_upgrade |
     *                        admin_manual_trigger | idle_recurring.
     * @return void
     */
    function mm_enqueue_user_matching_job(int $user_id, string $trigger): void
    {
        if ($user_id <= 0) {
            return;
        }

        $hook  = \Matchmaker\Core\MatchingEngine::AS_MATCH_ACTION;
        $args  = [$user_id, $trigger];
        $group = 'matchmaker';

        if (function_exists('as_schedule_single_action')) {
            // Clear any stale pending action for this user+trigger so we never
            // hit Action Scheduler's deduplication block.
            if (function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions($hook, $args, $group);
            }

            as_schedule_single_action(time(), $hook, $args, $group);
            error_log("[Matchmaker] Scheduled Action Scheduler job for user #{$user_id} (trigger={$trigger}).");
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::info("Scheduled Action Scheduler matching job for user #{$user_id} (trigger={$trigger}).", ['user_id' => $user_id, 'trigger' => $trigger], 'match_engine');
            }

        } elseif (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action($hook, $args, $group);
            error_log("[Matchmaker] Enqueued async AS job for user #{$user_id} (trigger={$trigger}).");
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::info("Enqueued async Action Scheduler job for user #{$user_id} (trigger={$trigger}).", ['user_id' => $user_id, 'trigger' => $trigger], 'match_engine');
            }

        } else {
            // Action Scheduler not available — run synchronously.
            error_log("[Matchmaker] Action Scheduler unavailable. Running matching synchronously for user #{$user_id} (trigger={$trigger}).");
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::info("Action Scheduler unavailable. Running matching synchronously for user #{$user_id} (trigger={$trigger}).", ['user_id' => $user_id, 'trigger' => $trigger], 'match_engine');
            }
            \Matchmaker\Core\MatchingEngine::instance()->run_matching_for_user($user_id, $trigger);
        }
    }
}

// =============================================================================
// Public Twilio SMS Gateway API Functions
// =============================================================================

if (!function_exists('mm_is_sms_configured')) {
    /**
     * Check whether the Twilio SMS gateway is enabled and has credentials configured.
     *
     * @return bool
     */
    function mm_is_sms_configured(): bool
    {
        return \Matchmaker\Service\TwilioSmsService::instance()->is_configured();
    }
}

if (!function_exists('mm_send_sms')) {
    /**
     * Public API: Send a single SMS via Twilio.
     *
     * @param string               $to      Recipient phone number (auto-normalized to E.164).
     * @param string               $message SMS text (supports {first_name}, {name}, etc. when vars/user_id passed).
     * @param array<string, mixed> $args    Optional: user_id, message_type, campaign_id, vars, async.
     * @return array{success: bool, sid: ?string, log_id: ?int, error: ?string}
     */
    function mm_send_sms(string $to, string $message, array $args = []): array
    {
        return \Matchmaker\Service\TwilioSmsService::instance()->send($to, $message, $args);
    }
}

if (!function_exists('mm_send_bulk_sms')) {
    /**
     * Public API: Queue bulk SMS messages via Action Scheduler.
     *
     * @param array<int, mixed>    $recipients Phone strings, WP user IDs, or ['to' => ..., 'user_id' => ..., 'vars' => ...].
     * @param string               $message    SMS text / template.
     * @param array<string, mixed> $args       Optional: message_type.
     * @return array<string, mixed>
     */
    function mm_send_bulk_sms(array $recipients, string $message, array $args = []): array
    {
        return \Matchmaker\Service\TwilioSmsService::instance()->queue_bulk($recipients, $message, $args);
    }
}
