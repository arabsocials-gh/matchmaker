<?php
declare(strict_types=1);

namespace Matchmaker\Service;

use Matchmaker\Repository\MatchRepository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class TwilioSmsService
 *
 * Standalone Twilio SMS Gateway with AES-256-CBC encrypted credentials,
 * UI masking, Action Scheduler bulk batching, delivery logging, StatusCallback
 * webhook handling, and admin failure notifications.
 *
 * @package Matchmaker\Service
 * @since   2.19.0
 */
class TwilioSmsService
{
    private static ?self $instance = null;

    public const HOOK_PROCESS_BATCH = 'mm_process_sms_batch';
    public const MASK_MARKER        = '••••';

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
        add_action('wp_ajax_nopriv_mm_twilio_status_callback', [$this, 'handle_status_callback']);
        add_action('wp_ajax_mm_twilio_status_callback',        [$this, 'handle_status_callback']);
        add_action('mm_match_approved',                        [$this, 'handle_match_approved_sms'], 20, 2);
    }

    // =========================================================================
    // ENCRYPTION & MASKING
    // =========================================================================

    /**
     * Derive a 32-byte encryption key from WordPress auth salt.
     */
    private function get_encryption_key(): string
    {
        $salt = function_exists('wp_salt') ? wp_salt('auth') : (defined('AUTH_KEY') ? AUTH_KEY : 'mm_twilio_fallback_salt');
        return hash('sha256', 'mm_twilio_sms_' . $salt, true);
    }

    /**
     * Encrypt a plaintext credential using AES-256-CBC.
     */
    public function encrypt_value(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '';
        }

        if (function_exists('openssl_encrypt')) {
            $iv_len = openssl_cipher_iv_length('aes-256-cbc');
            $iv     = random_bytes($iv_len > 0 ? $iv_len : 16);
            $cipher = openssl_encrypt($plain, 'aes-256-cbc', $this->get_encryption_key(), OPENSSL_RAW_DATA, $iv);
            if ($cipher !== false) {
                return 'enc:v1:' . base64_encode($iv . $cipher);
            }
        }

        return 'b64:v1:' . base64_encode($plain);
    }

    /**
     * Decrypt a stored credential.
     */
    public function decrypt_value(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }

        if (str_starts_with($stored, 'enc:v1:') && function_exists('openssl_decrypt')) {
            $raw = base64_decode(substr($stored, 7), true);
            if ($raw === false) {
                return '';
            }
            $iv_len = openssl_cipher_iv_length('aes-256-cbc');
            if (strlen($raw) <= $iv_len) {
                return '';
            }
            $iv     = substr($raw, 0, $iv_len);
            $cipher = substr($raw, $iv_len);
            $plain  = openssl_decrypt($cipher, 'aes-256-cbc', $this->get_encryption_key(), OPENSSL_RAW_DATA, $iv);
            return $plain !== false ? $plain : '';
        }

        if (str_starts_with($stored, 'b64:v1:')) {
            $decoded = base64_decode(substr($stored, 7), true);
            return $decoded !== false ? $decoded : '';
        }

        // Legacy plaintext fallback
        return $stored;
    }

    /**
     * Return a masked display string for a credential (e.g. AC••••••••1a2b).
     */
    public function mask_value(string $plain): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '';
        }
        $len = strlen($plain);
        if ($len <= 6) {
            return str_repeat('•', $len);
        }
        $prefix = substr($plain, 0, 2);
        $suffix = substr($plain, -4);
        return $prefix . str_repeat('•', 16) . $suffix;
    }

    /**
     * Detect whether a submitted input value is an unchanged masked placeholder.
     */
    public function is_masked_placeholder(string $value): bool
    {
        return str_contains($value, self::MASK_MARKER) || str_contains($value, '••••');
    }

    // =========================================================================
    // CONFIGURATION & CREDENTIALS
    // =========================================================================

    public function is_enabled(): bool
    {
        return (bool) get_option('mm_sms_enabled', false);
    }

    /**
     * Return decrypted Twilio credentials.
     *
     * @return array{account_sid: string, auth_token: string, from_number: string, messaging_service_sid: string}
     */
    public function get_credentials(): array
    {
        return [
            'account_sid'           => $this->decrypt_value((string) get_option('mm_twilio_account_sid_enc', '')),
            'auth_token'            => $this->decrypt_value((string) get_option('mm_twilio_auth_token_enc', '')),
            'from_number'           => trim((string) get_option('mm_twilio_from_number', '')),
            'messaging_service_sid' => trim((string) get_option('mm_twilio_messaging_service_sid', '')),
        ];
    }

    /**
     * Return masked credentials safe for rendering in admin UI inputs.
     *
     * @return array{account_sid_masked: string, auth_token_masked: string, from_number: string, messaging_service_sid: string}
     */
    public function get_masked_credentials(): array
    {
        $creds = $this->get_credentials();
        return [
            'account_sid_masked'    => $this->mask_value($creds['account_sid']),
            'auth_token_masked'     => $this->mask_value($creds['auth_token']),
            'from_number'           => $creds['from_number'],
            'messaging_service_sid' => $creds['messaging_service_sid'],
        ];
    }

    /**
     * Save encrypted Twilio credentials (skipping masked placeholders so existing secrets stay intact).
     *
     * @param array<string, mixed> $input
     * @return void
     */
    public function save_credentials(array $input): void
    {
        update_option('mm_sms_enabled', !empty($input['mm_sms_enabled']) ? 1 : 0);

        $sid = trim((string) ($input['account_sid'] ?? ''));
        if ($sid === '') {
            delete_option('mm_twilio_account_sid_enc');
        } elseif (!$this->is_masked_placeholder($sid)) {
            update_option('mm_twilio_account_sid_enc', $this->encrypt_value($sid));
        }

        $token = trim((string) ($input['auth_token'] ?? ''));
        if ($token === '') {
            delete_option('mm_twilio_auth_token_enc');
        } elseif (!$this->is_masked_placeholder($token)) {
            update_option('mm_twilio_auth_token_enc', $this->encrypt_value($token));
        }

        update_option('mm_twilio_from_number', sanitize_text_field(trim((string) ($input['from_number'] ?? ''))));
        update_option('mm_twilio_messaging_service_sid', sanitize_text_field(trim((string) ($input['messaging_service_sid'] ?? ''))));
        update_option('mm_sms_failure_alerts_enabled', !empty($input['failure_alerts_enabled']) ? 1 : 0);
        update_option('mm_sms_failure_alert_email', sanitize_email(trim((string) ($input['failure_alert_email'] ?? ''))));
    }

    /**
     * Whether Twilio gateway is enabled and has required credentials.
     */
    public function is_configured(): bool
    {
        if (!$this->is_enabled()) {
            return false;
        }
        $creds = $this->get_credentials();
        if ($creds['account_sid'] === '' || $creds['auth_token'] === '') {
            return false;
        }
        return $creds['from_number'] !== '' || $creds['messaging_service_sid'] !== '';
    }

    public function get_status_callback_url(): string
    {
        return add_query_arg('action', 'mm_twilio_status_callback', admin_url('admin-ajax.php'));
    }

    // =========================================================================
    // PHONE NORMALIZATION & PLACEHOLDERS
    // =========================================================================

    /**
     * Normalize a phone number to E.164 format (e.g. +14155551234).
     */
    public function normalize_e164(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }

        $has_plus = str_starts_with($phone, '+');
        $digits   = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '' || strlen($digits) < 7) {
            return '';
        }

        if ($has_plus) {
            return '+' . $digits;
        }

        $default_cc = trim((string) get_option('mm_sms_default_country_code', '+1'));
        $cc_digits  = preg_replace('/\D+/', '', $default_cc) ?? '1';
        if ($cc_digits === '') {
            $cc_digits = '1';
        }

        if (strlen($digits) === 11 && str_starts_with($digits, $cc_digits)) {
            return '+' . $digits;
        }

        return '+' . $cc_digits . $digits;
    }

    /**
     * Interpolate SMS template placeholders.
     *
     * @param string               $template
     * @param array<string, mixed> $vars
     * @return string
     */
    public function interpolate(string $template, array $vars = []): string
    {
        $user_id = (int) ($vars['user_id'] ?? 0);
        $user    = $user_id > 0 ? get_userdata($user_id) : null;

        $first_name = (string) ($vars['first_name'] ?? ($user ? ($user->first_name ?: $user->display_name) : ''));
        $full_name  = (string) ($vars['name'] ?? ($user ? $user->display_name : $first_name));

        $replacements = [
            '{first_name}'     => $first_name !== '' ? $first_name : __('Member', 'matchmaker'),
            '{name}'           => $full_name !== '' ? $full_name : __('Member', 'matchmaker'),
            '{user_name}'      => $full_name !== '' ? $full_name : __('Member', 'matchmaker'),
            '{candidate_name}' => (string) ($vars['candidate_name'] ?? ''),
            '{dashboard_url}'  => (string) ($vars['dashboard_url'] ?? ProfileService::instance()->get_dashboard_url()),
            '{site_name}'      => (string) get_bloginfo('name'),
            '{site_url}'       => home_url('/'),
        ];

        foreach ($vars as $k => $v) {
            if (is_scalar($v)) {
                $replacements['{' . $k . '}'] = (string) $v;
            }
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    // =========================================================================
    // TEMPLATES & SETTINGS GETTERS
    // =========================================================================

    public function get_match_approval_template(): string
    {
        $default = 'Assalamu Alaikum {user_name}, great news! You have a new approved match ({candidate_name}) on {site_name}. Log in to review: {dashboard_url}';
        return (string) get_option('mm_sms_match_approval_template', $default);
    }

    public function get_manual_template(): string
    {
        $default = 'Assalamu Alaikum {first_name}, you have a new update from the {site_name} matchmaking team. Visit {dashboard_url}';
        return (string) get_option('mm_sms_manual_template', $default);
    }

    public function get_bulk_template(): string
    {
        $default = 'Assalamu Alaikum {first_name}, important update from {site_name}. Please check your portal: {dashboard_url}';
        return (string) get_option('mm_sms_bulk_template', $default);
    }

    // =========================================================================
    // SINGLE & BULK SMS SENDING
    // =========================================================================

    /**
     * Send a single SMS via Twilio REST API.
     *
     * @param string               $to
     * @param string               $message
     * @param array<string, mixed> $args Optional: user_id, message_type, campaign_id, vars, async.
     * @return array{success: bool, sid: ?string, log_id: ?int, error: ?string}
     */
    public function send(string $to, string $message, array $args = []): array
    {
        if (!empty($args['async'])) {
            $bulk = $this->queue_bulk([['to' => $to, 'user_id' => (int) ($args['user_id'] ?? 0), 'vars' => (array) ($args['vars'] ?? [])]], $message, $args);
            return [
                'success' => !empty($bulk['success']),
                'sid'     => null,
                'log_id'  => null,
                'error'   => !empty($bulk['success']) ? null : ($bulk['message'] ?? 'Failed to queue SMS.'),
            ];
        }

        $repo         = MatchRepository::instance();
        $user_id      = !empty($args['user_id']) ? (int) $args['user_id'] : null;
        $message_type = sanitize_key((string) ($args['message_type'] ?? 'custom'));
        $campaign_id  = !empty($args['campaign_id']) ? (string) $args['campaign_id'] : null;
        $vars         = (array) ($args['vars'] ?? []);
        if ($user_id) {
            $vars['user_id'] = $user_id;
        }

        $rendered_body = $this->interpolate($message, $vars);
        $e164_to       = $this->normalize_e164($to);

        if (!$this->is_configured()) {
            $err = __('Twilio SMS gateway is disabled or missing credentials.', 'matchmaker');
            $log_id = $repo->insert_sms_log([
                'campaign_id'   => $campaign_id,
                'user_id'       => $user_id,
                'to_number'     => $e164_to ?: $to,
                'message_type'  => $message_type,
                'body'          => $rendered_body,
                'status'        => 'failed',
                'error_code'    => 'NOT_CONFIGURED',
                'error_message' => $err,
            ]);
            $this->notify_failure($err, ['to' => $to, 'log_id' => $log_id, 'message_type' => $message_type]);
            return ['success' => false, 'sid' => null, 'log_id' => $log_id ?: null, 'error' => $err];
        }

        if ($e164_to === '') {
            $err = sprintf(__('Invalid recipient phone number: %s', 'matchmaker'), $to);
            $log_id = $repo->insert_sms_log([
                'campaign_id'   => $campaign_id,
                'user_id'       => $user_id,
                'to_number'     => $to,
                'message_type'  => $message_type,
                'body'          => $rendered_body,
                'status'        => 'failed',
                'error_code'    => 'INVALID_PHONE',
                'error_message' => $err,
            ]);
            $this->notify_failure($err, ['to' => $to, 'log_id' => $log_id, 'message_type' => $message_type]);
            return ['success' => false, 'sid' => null, 'log_id' => $log_id ?: null, 'error' => $err];
        }

        if (trim($rendered_body) === '') {
            return ['success' => false, 'sid' => null, 'log_id' => null, 'error' => __('SMS body cannot be empty.', 'matchmaker')];
        }

        $creds       = $this->get_credentials();
        $from_label  = $creds['messaging_service_sid'] !== '' ? $creds['messaging_service_sid'] : $creds['from_number'];
        $log_id      = $repo->insert_sms_log([
            'campaign_id'  => $campaign_id,
            'user_id'      => $user_id,
            'to_number'    => $e164_to,
            'from_number'  => $from_label,
            'message_type' => $message_type,
            'body'         => $rendered_body,
            'status'       => 'queued',
        ]);

        $endpoint = sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', rawurlencode($creds['account_sid']));
        $payload  = [
            'To'             => $e164_to,
            'Body'           => $rendered_body,
            'StatusCallback' => $this->get_status_callback_url(),
        ];
        if ($creds['messaging_service_sid'] !== '') {
            $payload['MessagingServiceSid'] = $creds['messaging_service_sid'];
        } else {
            $payload['From'] = $creds['from_number'];
        }

        $response = wp_remote_post($endpoint, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($creds['account_sid'] . ':' . $creds['auth_token']),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body' => $payload,
        ]);

        if (is_wp_error($response)) {
            $err = $response->get_error_message();
            if ($log_id) {
                $repo->update_sms_log((int) $log_id, [
                    'status'        => 'failed',
                    'error_code'    => (string) $response->get_error_code(),
                    'error_message' => $err,
                ]);
            }
            $this->notify_failure($err, ['to' => $e164_to, 'log_id' => $log_id, 'message_type' => $message_type]);
            return ['success' => false, 'sid' => null, 'log_id' => $log_id ?: null, 'error' => $err];
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $raw_body  = (string) wp_remote_retrieve_body($response);
        $decoded   = json_decode($raw_body, true);

        if ($http_code >= 200 && $http_code < 300 && is_array($decoded) && !empty($decoded['sid'])) {
            $sid = (string) $decoded['sid'];
            if ($log_id) {
                $repo->update_sms_log((int) $log_id, [
                    'twilio_sid' => $sid,
                    'status'     => 'sent',
                ]);
            }
            if (class_exists(FileLoggerService::class)) {
                FileLoggerService::info("Twilio SMS sent to {$e164_to} (SID: {$sid}).", ['log_id' => $log_id, 'sid' => $sid], 'sms');
            }
            do_action('mm_sms_sent', $sid, $e164_to, $rendered_body, $args);
            return ['success' => true, 'sid' => $sid, 'log_id' => $log_id ?: null, 'error' => null];
        }

        $err_code = is_array($decoded) && isset($decoded['code']) ? (string) $decoded['code'] : (string) $http_code;
        $err_msg  = is_array($decoded) && !empty($decoded['message']) ? (string) $decoded['message'] : sprintf('Twilio HTTP %d error', $http_code);

        if ($log_id) {
            $repo->update_sms_log((int) $log_id, [
                'status'        => 'failed',
                'error_code'    => $err_code,
                'error_message' => $err_msg,
            ]);
        }

        $this->notify_failure($err_msg, ['to' => $e164_to, 'log_id' => $log_id, 'error_code' => $err_code, 'message_type' => $message_type]);
        return ['success' => false, 'sid' => null, 'log_id' => $log_id ?: null, 'error' => $err_msg];
    }

    /**
     * Queue bulk SMS via Action Scheduler in staggered batches.
     *
     * @param array<int, mixed>    $recipients Phone strings, WP user IDs, or ['to' => ..., 'user_id' => ..., 'vars' => ...].
     * @param string               $message
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function queue_bulk(array $recipients, string $message, array $args = []): array
    {
        if (trim($message) === '') {
            return ['success' => false, 'message' => __('SMS message cannot be empty.', 'matchmaker')];
        }

        $normalized = [];
        foreach ($recipients as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit(trim($item)))) {
                $uid   = (int) $item;
                $phone = (string) get_user_meta($uid, 'phone_number', true);
                if ($phone !== '') {
                    $normalized[] = ['to' => $phone, 'user_id' => $uid, 'vars' => ['user_id' => $uid]];
                }
            } elseif (is_string($item) && trim($item) !== '') {
                $normalized[] = ['to' => trim($item), 'user_id' => 0, 'vars' => []];
            } elseif (is_array($item) && !empty($item['to'])) {
                $normalized[] = [
                    'to'      => (string) $item['to'],
                    'user_id' => (int) ($item['user_id'] ?? 0),
                    'vars'    => (array) ($item['vars'] ?? []),
                ];
            }
        }

        if (empty($normalized)) {
            return ['success' => false, 'message' => __('No valid SMS recipients found.', 'matchmaker')];
        }

        $batch_size    = max(1, (int) get_option('mm_sms_batch_size', 20));
        $batch_delay   = max(0, (int) get_option('mm_sms_batch_delay', 20));
        $rand_suffix   = function_exists('wp_generate_password') ? wp_generate_password(6, false) : substr(md5((string) mt_rand()), 0, 6);
        $campaign_id   = 'sms_' . time() . '_' . $rand_suffix;
        $chunks        = array_chunk($normalized, $batch_size);
        $total_batches = count($chunks);
        $message_type  = sanitize_key((string) ($args['message_type'] ?? 'bulk'));

        foreach ($chunks as $index => $chunk) {
            $batch_args = [
                'campaign_id'   => $campaign_id,
                'recipients'    => $chunk,
                'message'       => $message,
                'message_type'  => $message_type,
                'batch_index'   => $index + 1,
                'total_batches' => $total_batches,
            ];

            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + ($index * $batch_delay), self::HOOK_PROCESS_BATCH, [$batch_args], 'matchmaker-sms');
            } else {
                $this->process_batch($batch_args);
            }
        }

        return [
            'success'          => true,
            'campaign_id'      => $campaign_id,
            'total_recipients' => count($normalized),
            'total_batches'    => $total_batches,
            'message'          => sprintf(__('Bulk SMS queued for %d recipient(s) across %d batch(es).', 'matchmaker'), count($normalized), $total_batches),
        ];
    }

    /**
     * Action Scheduler worker: process a single SMS batch.
     *
     * @param array<string, mixed> $args
     * @return void
     */
    public function process_batch(array $args): void
    {
        $campaign_id  = (string) ($args['campaign_id'] ?? '');
        $recipients   = (array) ($args['recipients'] ?? []);
        $message      = (string) ($args['message'] ?? '');
        $message_type = (string) ($args['message_type'] ?? 'bulk');

        foreach ($recipients as $recipient) {
            if (!is_array($recipient) || empty($recipient['to'])) {
                continue;
            }
            $this->send((string) $recipient['to'], $message, [
                'user_id'      => (int) ($recipient['user_id'] ?? 0),
                'vars'         => (array) ($recipient['vars'] ?? []),
                'message_type' => $message_type,
                'campaign_id'  => $campaign_id,
            ]);
        }
    }

    // =========================================================================
    // FAILURE NOTIFICATIONS & WEBHOOKS
    // =========================================================================

    /**
     * Notify admin on SMS sending or Twilio connection failure.
     *
     * @param string               $error
     * @param array<string, mixed> $context
     * @return void
     */
    public function notify_failure(string $error, array $context = []): void
    {
        if (class_exists(FileLoggerService::class)) {
            FileLoggerService::error('Twilio SMS Failure: ' . $error, $context, 'sms');
        }

        do_action('mm_sms_failed', $error, $context);

        if (!get_option('mm_sms_failure_alerts_enabled', 1)) {
            return;
        }

        // Throttle failure alert emails to at most once every 5 minutes to prevent inbox flooding
        if (function_exists('get_transient') && get_transient('mm_sms_failure_alert_cooldown')) {
            return;
        }
        if (function_exists('set_transient')) {
            set_transient('mm_sms_failure_alert_cooldown', 1, 300);
        }

        $to_email = trim((string) get_option('mm_sms_failure_alert_email', ''));
        if ($to_email === '' || !is_email($to_email)) {
            $to_email = (string) get_option('admin_email', '');
        }
        if ($to_email === '' || !is_email($to_email)) {
            return;
        }

        $site_name = (string) get_bloginfo('name');
        $subject   = sprintf(__('[%s] Twilio SMS Delivery / Connection Failure Alert', 'matchmaker'), $site_name);
        $body      = sprintf(
            "<p><strong>Twilio SMS Failure Detected</strong></p><p><strong>Error:</strong> %s</p><p><strong>Recipient:</strong> %s<br><strong>Type:</strong> %s<br><strong>Log ID:</strong> #%s</p><p><a href=\"%s\">View SMS Logs &rarr;</a></p>",
            esc_html($error),
            esc_html((string) ($context['to'] ?? 'N/A')),
            esc_html((string) ($context['message_type'] ?? 'custom')),
            esc_html((string) ($context['log_id'] ?? '0')),
            esc_url(admin_url('admin.php?page=matchmaking-sms&tab=logs'))
        );

        wp_mail($to_email, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
    }

    /**
     * Twilio StatusCallback webhook handler.
     */
    public function handle_status_callback(): void
    {
        $sid        = sanitize_text_field((string) ($_POST['MessageSid'] ?? $_REQUEST['MessageSid'] ?? ''));
        $raw_status = sanitize_key((string) ($_POST['MessageStatus'] ?? $_REQUEST['MessageStatus'] ?? ''));
        $err_code   = isset($_POST['ErrorCode']) ? sanitize_text_field((string) $_POST['ErrorCode']) : null;

        $map = [
            'queued'      => 'queued',
            'sending'     => 'queued',
            'sent'        => 'sent',
            'delivered'   => 'delivered',
            'undelivered' => 'failed',
            'failed'      => 'failed',
        ];

        if ($sid !== '' && isset($map[$raw_status])) {
            MatchRepository::instance()->update_sms_log_by_sid($sid, $map[$raw_status], $err_code);
        }

        if (function_exists('wp_send_json_success')) {
            wp_send_json_success(['updated' => true]);
        }
    }

    /**
     * Automatically send match approval SMS when enabled.
     *
     * @param int                  $match_id
     * @param array<string, mixed> $match
     * @return void
     */
    public function handle_match_approved_sms(int $match_id, array $match = []): void
    {
        if (!get_option('mm_sms_auto_match_approval_enabled', 0) || !$this->is_configured()) {
            return;
        }

        if (empty($match)) {
            $match = MatchRepository::instance()->find_match_by_id($match_id) ?: [];
        }
        $u1_id = (int) ($match['user_one_id'] ?? 0);
        $u2_id = (int) ($match['user_two_id'] ?? 0);
        if ($u1_id <= 0 || $u2_id <= 0) {
            return;
        }

        $tpl   = $this->get_match_approval_template();
        $u1    = get_userdata($u1_id);
        $u2    = get_userdata($u2_id);
        $p1    = (string) get_user_meta($u1_id, 'phone_number', true);
        $p2    = (string) get_user_meta($u2_id, 'phone_number', true);

        if ($p1 !== '' && $u1 && $u2) {
            $this->send($p1, $tpl, [
                'user_id'      => $u1_id,
                'message_type' => 'match_approved',
                'vars'         => ['user_name' => $u1->display_name, 'candidate_name' => $u2->display_name],
            ]);
        }
        if ($p2 !== '' && $u1 && $u2) {
            $this->send($p2, $tpl, [
                'user_id'      => $u2_id,
                'message_type' => 'match_approved',
                'vars'         => ['user_name' => $u2->display_name, 'candidate_name' => $u1->display_name],
            ]);
        }
    }
}
