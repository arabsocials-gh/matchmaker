<?php
declare(strict_types=1);

namespace Matchmaker\Service;

use Matchmaker\Repository\MatchRepository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WaitingListService
 *
 * Manages Waiting List settings, level resolution, and asynchronous
 * customizable bulk email notifications via Action Scheduler.
 *
 * @package Matchmaker\Service
 * @since   2.18.0
 */
class WaitingListService
{
    private static ?self $instance = null;

    public const HOOK_PROCESS_BATCH = 'mm_process_waiting_list_email_batch';
    public const BATCH_SIZE         = 20;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action(self::HOOK_PROCESS_BATCH, [$this, 'process_batch'], 10, 1);
    }

    /**
     * Whether Waiting List mode is currently enabled.
     *
     * @return bool
     */
    public function is_enabled(): bool
    {
        return (bool) get_option('mm_waiting_list_enabled', false);
    }

    /**
     * Return PMPro level IDs excluded from waiting list redirect.
     *
     * @return array<int, int>
     */
    public function get_excluded_level_ids(): array
    {
        $raw = get_option('mm_waiting_list_excluded_levels', []);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $raw), static fn(int $id): bool => $id > 0)));
    }

    /**
     * Check whether a given PMPro level ID should be redirected when Waiting List is enabled.
     *
     * @param int $level_id
     * @return bool
     */
    public function should_redirect_level(int $level_id): bool
    {
        if (!$this->is_enabled()) {
            return false;
        }
        if ($level_id > 0 && in_array($level_id, $this->get_excluded_level_ids(), true)) {
            return false;
        }
        return true;
    }

    /**
     * Resolve a PMPro level name by ID.
     *
     * @param int $level_id
     * @return string
     */
    public function get_level_name(int $level_id): string
    {
        if ($level_id <= 0) {
            return __('General Membership', 'matchmaker');
        }
        if (function_exists('pmpro_getLevel')) {
            $level = pmpro_getLevel($level_id);
            if ($level && !empty($level->name)) {
                return (string) $level->name;
            }
        }
        if (function_exists('pmpro_getAllLevels')) {
            $levels = pmpro_getAllLevels(true, true);
            if (is_array($levels) && isset($levels[$level_id]->name)) {
                return (string) $levels[$level_id]->name;
            }
        }
        return sprintf(__('Membership Level #%d', 'matchmaker'), $level_id);
    }

    /**
     * Supported email placeholders for the Waiting List bulk email composer.
     *
     * @return array<string, string>
     */
    public function get_placeholders_guide(): array
    {
        return [
            '{first_name}'   => __('Recipient first name', 'matchmaker'),
            '{last_name}'    => __('Recipient last name', 'matchmaker'),
            '{name}'         => __('Recipient full name', 'matchmaker'),
            '{email}'        => __('Recipient email address', 'matchmaker'),
            '{level_name}'   => __('Requested membership plan name', 'matchmaker'),
            '{checkout_url}' => __('Direct link to the specific checkout page they requested', 'matchmaker'),
            '{site_name}'    => __('Website title', 'matchmaker'),
            '{site_url}'     => __('Website home URL', 'matchmaker'),
        ];
    }

    /**
     * Default bulk email subject for waiting list notifications.
     *
     * @return string
     */
    public function get_default_subject(): string
    {
        $default = 'Good News! Space is Now Open on {site_name}';
        return (string) get_option('mm_waiting_list_email_subject', $default);
    }

    /**
     * Default bulk email HTML body for waiting list notifications.
     *
     * @return string
     */
    public function get_default_template(): string
    {
        $default = "<p>Assalamu Alaikum {first_name},</p>\n\n"
            . "<p>Thank you for your patience! We are excited to let you know that space is now available for <strong>{level_name}</strong> on <strong>{site_name}</strong>.</p>\n\n"
            . "<p>You can complete your registration directly using your checkout link below:</p>\n"
            . "<p><a href=\"{checkout_url}\" style=\"background:#CC723F; color:#ffffff; padding:10px 22px; text-decoration:none; border-radius:6px; font-weight:bold; display:inline-block;\">Complete Checkout &rarr;</a></p>\n\n"
            . "<p>Warm regards,<br>\n"
            . "The {site_name} Team</p>";

        return (string) get_option('mm_waiting_list_email_template', $default);
    }

    /**
     * Save persistent default subject & template for waiting list emails.
     *
     * @param string $subject
     * @param string $template
     * @return bool
     */
    public function save_default_template(string $subject, string $template): bool
    {
        update_option('mm_waiting_list_email_subject', sanitize_text_field($subject));
        update_option('mm_waiting_list_email_template', wp_kses_post($template));
        return true;
    }

    /**
     * Interpolate placeholders for a single waiting list entry.
     *
     * @param string               $text
     * @param array<string, mixed> $entry
     * @return string
     */
    public function interpolate(string $text, array $entry): string
    {
        $first = trim((string) ($entry['first_name'] ?? ''));
        $last  = trim((string) ($entry['last_name'] ?? ''));
        $full  = trim($first . ' ' . $last);
        if ($full === '') {
            $full = (string) ($entry['email'] ?? __('Member', 'matchmaker'));
        }

        $level_id     = (int) ($entry['level_id'] ?? 0);
        $level_name   = trim((string) ($entry['level_name'] ?? ''));
        if ($level_name === '') {
            $level_name = $this->get_level_name($level_id);
        }

        $checkout_url = trim((string) ($entry['checkout_url'] ?? ''));
        if ($checkout_url === '') {
            $checkout_url = ProfileService::instance()->get_membership_checkout_url($level_id > 0 ? $level_id : null);
        }

        $replacements = [
            '{first_name}'   => esc_html($first !== '' ? $first : $full),
            '{last_name}'    => esc_html($last),
            '{name}'         => esc_html($full),
            '{email}'        => esc_html((string) ($entry['email'] ?? '')),
            '{level_name}'   => esc_html($level_name),
            '{checkout_url}' => esc_url($checkout_url),
            '{site_name}'    => esc_html((string) get_bloginfo('name')),
            '{site_url}'     => esc_url(home_url('/')),
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $text);
    }

    /**
     * Queue bulk email for selected waiting list entry IDs (or filtered entries).
     *
     * @param array<int, int|string> $entry_ids
     * @param string                 $subject
     * @param string                 $template
     * @return array<string, mixed>
     */
    public function queue_bulk_email(array $entry_ids, string $subject, string $template): array
    {
        $clean_ids = array_values(array_unique(array_filter(array_map('intval', $entry_ids), static fn(int $id): bool => $id > 0)));
        if (empty($clean_ids)) {
            return ['success' => false, 'message' => __('No waiting list recipients selected.', 'matchmaker')];
        }
        if (trim($subject) === '') {
            return ['success' => false, 'message' => __('Email subject line cannot be empty.', 'matchmaker')];
        }
        if (trim($template) === '') {
            return ['success' => false, 'message' => __('Email body cannot be empty.', 'matchmaker')];
        }

        $rand_suffix   = function_exists('wp_generate_password') ? wp_generate_password(6, false) : substr(md5((string) mt_rand()), 0, 6);
        $campaign_id   = 'wl_' . time() . '_' . $rand_suffix;
        $chunks        = array_chunk($clean_ids, self::BATCH_SIZE);
        $total_batches = count($chunks);

        MatchRepository::instance()->log_event(
            'email',
            'waiting_list_bulk_email_started',
            sprintf(__('Waiting List email campaign "%s" started', 'matchmaker'), $campaign_id),
            sprintf(__('Queued waiting list email to %d recipients across %d batches.', 'matchmaker'), count($clean_ids), $total_batches),
            ['campaign_id' => $campaign_id, 'total_recipients' => count($clean_ids), 'subject' => $subject],
            null,
            null,
            null,
            'info'
        );

        foreach ($chunks as $index => $chunk) {
            $batch_args = [
                'campaign_id'   => $campaign_id,
                'entry_ids'     => $chunk,
                'subject'       => $subject,
                'template'      => $template,
                'batch_index'   => $index + 1,
                'total_batches' => $total_batches,
            ];

            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + ($index * 20), self::HOOK_PROCESS_BATCH, [$batch_args], 'matchmaker-waiting-list');
            } else {
                $this->process_batch($batch_args);
            }
        }

        return [
            'success'          => true,
            'campaign_id'      => $campaign_id,
            'total_recipients' => count($clean_ids),
            'total_batches'    => $total_batches,
            'message'          => sprintf(
                __('Waiting List email queued for %d recipients across %d batch(es).', 'matchmaker'),
                count($clean_ids),
                $total_batches
            ),
        ];
    }

    /**
     * Action Scheduler worker: sends a batch of waiting list emails and marks entries notified.
     *
     * @param array<string, mixed> $args
     * @return void
     */
    public function process_batch(array $args): void
    {
        $campaign_id = (string) ($args['campaign_id'] ?? 'unknown');
        $entry_ids   = (array) ($args['entry_ids'] ?? []);
        $raw_subject = (string) ($args['subject'] ?? '');
        $raw_tpl     = (string) ($args['template'] ?? '');
        $batch_idx   = (int) ($args['batch_index'] ?? 1);
        $total_b     = (int) ($args['total_batches'] ?? 1);

        $repo    = MatchRepository::instance();
        $entries = $repo->get_waiting_list_entries_by_ids($entry_ids);

        $headers      = ['Content-Type: text/html; charset=UTF-8'];
        $sent_ids     = [];
        $failed_count = 0;

        foreach ($entries as $entry) {
            $email = trim((string) ($entry['email'] ?? ''));
            if ($email === '' || !is_email($email)) {
                $failed_count++;
                continue;
            }

            $subject = $this->interpolate($raw_subject, $entry);
            $message = $this->interpolate($raw_tpl, $entry);

            if (wp_mail($email, $subject, wpautop($message), $headers)) {
                $sent_ids[] = (int) $entry['id'];
            } else {
                $failed_count++;
            }
        }

        if (!empty($sent_ids)) {
            $repo->mark_waiting_list_notified($sent_ids);
        }

        if (class_exists(FileLoggerService::class)) {
            FileLoggerService::info(
                sprintf('Waiting List batch %d/%d (%s): %d sent, %d failed.', $batch_idx, $total_b, $campaign_id, count($sent_ids), $failed_count),
                ['campaign_id' => $campaign_id, 'sent' => count($sent_ids), 'failed' => $failed_count],
                'email'
            );
        }

        $repo->log_event(
            'email',
            'waiting_list_bulk_email_batch',
            sprintf(__('Waiting List Batch %d/%d (%s)', 'matchmaker'), $batch_idx, $total_b, $campaign_id),
            sprintf(__('Sent: %d, Failed: %d', 'matchmaker'), count($sent_ids), $failed_count),
            ['campaign_id' => $campaign_id, 'sent' => count($sent_ids), 'failed' => $failed_count],
            null,
            null,
            null,
            ($failed_count > 0 && empty($sent_ids)) ? 'error' : 'success'
        );
    }
}
