<?php
declare(strict_types=1);
namespace Matchmaker\Repository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class MatchRepository
 *
 * The ONLY class permitted to call `global $wpdb` in the Matchmaker plugin.
 *
 * Responsibilities:
 *   - All CRUD operations on `wp_matchmaking_pool` (candidate criteria).
 *   - All CRUD operations on `wp_matches` (bidirectional match records).
 *   - All CRUD operations on `wp_matchmaker_notifications`.
 *   - All `wp_usermeta` read/write for matchmaking-specific meta keys.
 *   - Data normalization helpers: calc_age(), cm_to_feet(), etc.
 *
 * Canonical Pair Rule (enforced in write methods):
 *   user_one_id = min(id_a, id_b), user_two_id = max(id_a, id_b)
 *
 * @package Matchmaker\Repository
 * @since   1.0.0
 */
class MatchRepository
{
    private static ?self $instance = null;

    /**
     * All usermeta keys managed by this plugin.
     */
    public const META_KEYS = [
        'phone_number', 'user_citizenship', 'pref_citizenship',
        'user_social_links', 'pref_social_links',
        'user_marital_status', 'pref_marital_status',
        'user_children', 'pref_children',
        'user_prayer', 'pref_prayer',
        'user_education', 'pref_education',
        'user_income', 'pref_income',
        'user_about_me', 'pref_additional_info',
        'user_photo1', 'user_photo2', 'user_photo3',
        'cycle_matches_count', 'mm_last_match_run',
        'user_type', 'mm_has_one_on_one', 'is_parent_applying',
        'mm_admin_notes',
    ];

    /**
     * @return static
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    // =========================================================================
    // HELPER / NORMALIZE METHODS
    // =========================================================================

    public static function responses_are_mutual(string $first, string $second): bool
    {
        return in_array(strtolower(trim($first)), ['accepted', 'accept'], true)
            && in_array(strtolower(trim($second)), ['accepted', 'accept'], true);
    }

    /**
     * Format a raw phone number into standard display/storage format.
     * - 10-digit US/CA: (XXX) XXX-XXXX
     * - 11-digit starting with 1 (or +1): +1 (XXX) XXX-XXXX
     * - Other international (+...): +CCC XXX XXX XXXX
     *
     * @param string|null $raw
     * @return string
     */
    public function format_phone_number(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        $has_plus = str_starts_with($raw, '+');
        $digits   = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if ($has_plus) {
            if (str_starts_with($digits, '1') && strlen($digits) >= 11) {
                $rest = substr($digits, 1, 10);
                return sprintf('+1 (%s) %s-%s', substr($rest, 0, 3), substr($rest, 3, 3), substr($rest, 6, 4));
            }
            $intl = substr($digits, 0, 15);
            $cc   = substr($intl, 0, 3);
            $body = substr($intl, 3);
            if ($body === '') {
                return '+' . $cc;
            }
            $groups = str_split($body, 3);
            if (count($groups) > 3) {
                $groups[2] .= implode('', array_slice($groups, 3));
                $groups     = array_slice($groups, 0, 3);
            }
            return '+' . $cc . ' ' . implode(' ', $groups);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return sprintf('+1 (%s) %s-%s', substr($digits, 1, 3), substr($digits, 4, 3), substr($digits, 7, 4));
        }

        if (strlen($digits) === 10) {
            return sprintf('(%s) %s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 4));
        }

        return $digits;
    }

    /**
     * Calculate age in years from a birth date string.
     *
     * @param string|null $birth_date Date string in Y-m-d format.
     * @return string Age in years, or '—' on invalid input.
     */
    public function calc_age(?string $birth_date): string
    {
        if (empty($birth_date) || $birth_date === '0000-00-00') {
            return '—';
        }
        try {
            return (string) (new \DateTime($birth_date))->diff(new \DateTime())->y;
        } catch (\Exception $e) {
            return '—';
        }
    }

    /**
     * Convert centimetres to a human-readable feet+inches string.
     *
     * @param int|null $cm Height in centimetres.
     * @return string e.g. "5'10" (178 cm)" or '—' for zero/null input.
     */
    public function cm_to_feet(?int $cm): string
    {
        if (empty($cm) || $cm <= 0) {
            return '—';
        }
        $inches = $cm / 2.54;
        $feet   = (int) floor($inches / 12);
        $rem    = (int) round($inches - ($feet * 12));
        if ($rem === 12) {
            $feet++;
            $rem = 0;
        }
        return "{$feet}'{$rem}\" ({$cm} cm)";
    }

    /**
     * Format raw social media links or handles into clickable HTML anchor tags opening in a new tab.
     *
     * @param string|null $raw_links Raw text from user_social_links / social_links.
     * @return string Sanitized HTML string of clickable link(s) or '—' if empty.
     */
    public function format_social_links_html(?string $raw_links): string
    {
        if ($raw_links === null || trim($raw_links) === '' || trim($raw_links) === '—') {
            return '—';
        }

        // Split by newlines, commas, or semicolons
        $tokens = preg_split('/[\r\n,;]+/', trim($raw_links));
        if (!is_array($tokens) || empty($tokens)) {
            $tokens = [trim($raw_links)];
        }

        $formatted_links = [];

        foreach ($tokens as $token) {
            $token = trim((string) $token);
            if ($token === '') {
                continue;
            }

            $url   = '';
            $label = $token;

            // 1. Check if platform prefix is present (e.g. "Instagram: @user", "IG: user", "Snapchat: user", "LinkedIn: https://...")
            if (preg_match('/^(instagram|ig|facebook|fb|linkedin|tiktok|twitter|x|snapchat|telegram|tg|youtube|whatsapp)[\s:\-]+(.*)$/i', $token, $m)) {
                $platform = strtolower(trim($m[1]));
                $rest     = trim($m[2]);

                if (preg_match('/^https?:\/\//i', $rest)) {
                    $url   = $rest;
                    $label = $token;
                } else {
                    $clean_handle = ltrim($rest, '@');
                    $base_url = match ($platform) {
                        'instagram', 'ig' => 'https://instagram.com/',
                        'facebook', 'fb'  => 'https://facebook.com/',
                        'linkedin'        => 'https://linkedin.com/in/',
                        'tiktok'          => 'https://tiktok.com/@',
                        'twitter', 'x'    => 'https://x.com/',
                        'snapchat'        => 'https://snapchat.com/add/',
                        'telegram', 'tg'  => 'https://t.me/',
                        'youtube'         => 'https://youtube.com/@',
                        'whatsapp'        => 'https://wa.me/',
                        default           => 'https://instagram.com/',
                    };
                    $url = $base_url . $clean_handle;
                    $label = $token;
                }
            } elseif (preg_match('/^https?:\/\//i', $token)) {
                // 2. Full URL (e.g. https://instagram.com/user)
                $url = $token;
                $label = $token;
            } elseif (preg_match('/^(?:www\.)?(instagram\.com|facebook\.com|fb\.com|linkedin\.com|twitter\.com|x\.com|tiktok\.com|snapchat\.com|t\.me|telegram\.me|youtube\.com|wa\.me)\b/i', $token)) {
                // 3. Known social domain without http(s)
                $url = 'https://' . ltrim($token, '/');
                $label = $token;
            } elseif (str_starts_with($token, '@')) {
                // 4. Handle starting with @ -> default to Instagram profile
                $clean_handle = ltrim($token, '@');
                $url = 'https://instagram.com/' . $clean_handle;
                $label = $token;
            } elseif (preg_match('/^[a-zA-Z0-9_.]+\.[a-zA-Z]{2,}(\/.*)?$/', $token)) {
                // 5. Generic domain (e.g. "mysite.com/profile")
                $url = 'https://' . $token;
                $label = $token;
            } else {
                // 6. Plain alphanumeric handle
                if (preg_match('/^[a-zA-Z0-9._]+$/', $token)) {
                    $url = 'https://instagram.com/' . $token;
                    $label = '@' . $token;
                } else {
                    $formatted_links[] = esc_html($token);
                    continue;
                }
            }

            $safe_url   = esc_url($url);
            $safe_label = esc_html($label);

            if (!empty($safe_url)) {
                $formatted_links[] = sprintf(
                    '<a href="%s" target="_blank" rel="noopener noreferrer" class="mm-social-link" style="color:#CC723F;text-decoration:underline;font-weight:600;display:inline-flex;align-items:center;gap:4px;word-break:break-all;">%s <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;opacity:0.8;"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg></a>',
                    $safe_url,
                    $safe_label
                );
            } else {
                $formatted_links[] = $safe_label;
            }
        }

        if (empty($formatted_links)) {
            return '—';
        }

        return implode(', ', $formatted_links);
    }

    /**
     * Format a membership tier slug into a human-readable label.
     *
     * @param string $user_type e.g. 'monthly', 'one_on_one', 'free', 'event'.
     * @return string Translated label.
     */
    public function format_tier_label(string $user_type): string
    {
        return match ($user_type) {
            'monthly'    => __('Monthly Member', 'matchmaker'),
            'one_on_one' => __('1-on-1 VIP Member', 'matchmaker'),
            'event'      => __('Event Member', 'matchmaker'),
            default      => __('Free Member', 'matchmaker'),
        };
    }

    /**
     * Determine whether a user_type slug is premium (eligible for matches).
     *
     * @param string $user_type Membership tier slug.
     * @return bool True if monthly or one_on_one.
     */
    public function is_premium_tier(string $user_type): bool
    {
        return in_array($user_type, ['monthly', 'one_on_one'], true);
    }

    /**
     * Get maximum matches allowed per billing cycle from settings.
     *
     * @return int
     */
    public function get_max_cycle_matches(): int
    {
        $quota = (int) get_option('mm_max_cycle_matches', 10);
        return $quota > 0 ? $quota : 10;
    }

    /**
     * Get match review expiry duration in days from settings.
     *
     * @return int
     */
    public function get_match_expiry_days(): int
    {
        $days = (int) get_option('mm_match_expiry_days', 7);
        return $days > 0 ? $days : 7;
    }

    /**
     * Parse a height option string and extract the centimetre value.
     *
     * Supports formats like "5'10" (178 cm)" or plain "178".
     *
     * @param string|null $raw Raw height string.
     * @return int|null Parsed cm value, or null if not parseable.
     */
    public function parse_height_to_cm(?string $raw): ?int
    {
        if (empty($raw)) {
            return null;
        }
        if (preg_match('/\((\d{3})\s*cm\)/', $raw, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\d{3}/', $raw, $m)) {
            return (int) $m[0];
        }
        return null;
    }

    /**
     * Normalize a comma-or-array list of values into a clean CSV string.
     *
     * @param mixed $raw Array or comma-separated string.
     * @return string Cleaned, comma-separated list.
     */
    public function normalize_list(mixed $raw): string
    {
        if (empty($raw)) {
            return '';
        }
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $clean = [];
        foreach ($items as $item) {
            $val = $this->sanitize_select((string) $item);
            if ($val !== '') {
                $clean[] = $val;
            }
        }
        return implode(',', $clean);
    }

    /**
     * Sanitize a dropdown/select value, returning '' for placeholder values.
     *
     * @param string|null $raw Raw select value.
     * @return string Cleaned value or empty string.
     */
    public function sanitize_select(?string $raw): string
    {
        if (empty($raw)) {
            return '';
        }
        $clean = sanitize_text_field(trim($raw));
        if (preg_match('/^select\b/i', $clean) === 1) {
            return '';
        }
        return $clean;
    }

    // =========================================================================
    // USERMETA METHODS
    // =========================================================================

    /**
     * Get all matchmaking-related usermeta for a given user.
     *
     * @param int $user_id WordPress user ID.
     * @return array<string, mixed> Keyed by meta key.
     */
    public function get_meta_block(int $user_id): array
    {
        $out = [];
        foreach (self::META_KEYS as $k) {
            $out[$k] = get_user_meta($user_id, $k, true);
        }
        return $out;
    }

    /**
     * Save a map of meta key => value pairs for a user.
     *
     * @param int                  $user_id  WordPress user ID.
     * @param array<string, mixed> $meta_map Associative array of meta key => value.
     * @return void
     */
    public function save_meta_block(int $user_id, array $meta_map): void
    {
        foreach ($meta_map as $key => $value) {
            update_user_meta($user_id, $key, $value);
        }
    }

    /**
     * Save a single usermeta value.
     *
     * @param int    $user_id WordPress user ID.
     * @param string $key     Meta key.
     * @param mixed  $value   Meta value.
     * @return void
     */
    public function save_meta(int $user_id, string $key, mixed $value): void
    {
        update_user_meta($user_id, $key, $value);
    }

    /**
     * Get a single usermeta value.
     *
     * @param int    $user_id WordPress user ID.
     * @param string $key     Meta key.
     * @return mixed Meta value or empty string.
     */
    public function get_meta(int $user_id, string $key): mixed
    {
        return get_user_meta($user_id, $key, true);
    }

    /**
     * Get profile photo URLs for a user (up to 3).
     *
     * @param int $user_id WordPress user ID.
     * @return array<string, string> Keys: user_photo1, user_photo2, user_photo3.
     */
    public function get_user_photos(int $user_id): array
    {
        return [
            'user_photo1' => (string) get_user_meta($user_id, 'user_photo1', true),
            'user_photo2' => (string) get_user_meta($user_id, 'user_photo2', true),
            'user_photo3' => (string) get_user_meta($user_id, 'user_photo3', true),
        ];
    }

    /**
     * Get private admin notes for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return string Sanitized HTML string of notes.
     */
    public function get_admin_notes(int $user_id): string
    {
        return (string) get_user_meta($user_id, 'mm_admin_notes', true);
    }

    /**
     * Save private admin notes for a user.
     *
     * @param int    $user_id WordPress user ID.
     * @param string $notes   HTML/text content of notes.
     * @return bool
     */
    public function save_admin_notes(int $user_id, string $notes): bool
    {
        $sanitized = wp_kses_post($notes);
        return update_user_meta($user_id, 'mm_admin_notes', $sanitized) !== false;
    }

    /**
     * Get candidate subscription start date formatted as MM/DD/YYYY.
     * Resolves PMPro current level startdate, falling back to account registration date.
     *
     * @param int $user_id WordPress user ID.
     * @return string Formatted date string (m/d/Y).
     */
    public function get_subscription_start_date(int $user_id): string
    {
        if (function_exists('pmpro_getMembershipLevelForUser')) {
            $level = pmpro_getMembershipLevelForUser($user_id);
            if (!empty($level) && !empty($level->startdate)) {
                $ts = is_numeric($level->startdate) ? (int) $level->startdate : strtotime((string) $level->startdate);
                if ($ts > 0) {
                    return date('m/d/Y', $ts);
                }
            }
        }

        // Fallback to user registration date
        $user = get_userdata($user_id);
        if ($user && !empty($user->user_registered)) {
            $ts = strtotime((string) $user->user_registered);
            if ($ts > 0) {
                return date('m/d/Y', $ts);
            }
        }

        return date('m/d/Y');
    }

    /**
     * Increment the cycle_matches_count counter for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function increment_quota(int $user_id): void
    {
        $current_val = $this->maybe_reset_monthly_quota($user_id);
        update_user_meta($user_id, 'cycle_matches_count', $current_val + 1);
    }

    /**
     * Decrement the cycle_matches_count counter for a user (e.g. when an approved match is cancelled).
     *
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function decrement_quota(int $user_id): void
    {
        $current_val = $this->maybe_reset_monthly_quota($user_id);
        if ($current_val > 0) {
            update_user_meta($user_id, 'cycle_matches_count', $current_val - 1);
        }
    }

    /**
     * Resolves the start and end timestamps of a user's active subscription billing cycle.
     * Anchored to PMPro subscription next payment date / level startdate, with fallback to 30-day recurring periods.
     *
     * @param int $user_id WordPress user ID.
     * @return array{start_ts: int, end_ts: int, start_date: string, end_date: string}
     */
    public function get_user_subscription_cycle(int $user_id): array
    {
        if ($user_id <= 0) {
            $now = current_time('timestamp');
            return [
                'start_ts'   => $now,
                'end_ts'     => $now + (30 * DAY_IN_SECONDS),
                'start_date' => date('Y-m-d H:i:s', $now),
                'end_date'   => date('Y-m-d H:i:s', $now + (30 * DAY_IN_SECONDS)),
            ];
        }

        $now = current_time('timestamp');

        // 1. Check if user has explicitly stored cycle boundaries
        $stored_start_ts = (int) get_user_meta($user_id, 'mm_subscription_cycle_start', true);
        $stored_end_ts   = (int) get_user_meta($user_id, 'mm_subscription_cycle_end', true);

        if ($stored_start_ts > 0 && $stored_end_ts > $stored_start_ts) {
            // If current time is within this stored cycle
            if ($now >= $stored_start_ts && $now < $stored_end_ts) {
                return [
                    'start_ts'   => $stored_start_ts,
                    'end_ts'     => $stored_end_ts,
                    'start_date' => date('Y-m-d H:i:s', $stored_start_ts),
                    'end_date'   => date('Y-m-d H:i:s', $stored_end_ts),
                ];
            }
        }

        // 2. Resolve anchor timestamp from PMPro level or subscription
        $anchor_ts = 0;
        $monthly_levels = \Matchmaker\Core\PMProSync::instance()->get_levels_for_tier('monthly');
        $primary_level_id = !empty($monthly_levels) ? reset($monthly_levels) : 3;

        // Check PMPro_Subscription for next payment date
        if (class_exists('PMPro_Subscription') && method_exists('PMPro_Subscription', 'get_subscriptions_for_user')) {
            $subs = \PMPro_Subscription::get_subscriptions_for_user($user_id, $primary_level_id);
            if (!empty($subs) && is_object($subs[0]) && method_exists($subs[0], 'get_next_payment_date')) {
                $next_date_str = $subs[0]->get_next_payment_date('Y-m-d H:i:s');
                if (!empty($next_date_str) && $next_date_str !== '—') {
                    $next_ts = strtotime($next_date_str);
                    if ($next_ts > 0) {
                        $cycle_start = $next_ts - (30 * DAY_IN_SECONDS);
                        while ($next_ts <= $now) {
                            $cycle_start = $next_ts;
                            $next_ts += (30 * DAY_IN_SECONDS);
                        }
                        return [
                            'start_ts'   => $cycle_start,
                            'end_ts'     => $next_ts,
                            'start_date' => date('Y-m-d H:i:s', $cycle_start),
                            'end_date'   => date('Y-m-d H:i:s', $next_ts),
                        ];
                    }
                }
            }
        }

        // Check PMPro level startdate
        if (function_exists('pmpro_getMembershipLevelForUser')) {
            $level = pmpro_getMembershipLevelForUser($user_id);
            if (is_object($level) && !empty($level->startdate)) {
                $anchor_ts = is_numeric($level->startdate) ? (int) $level->startdate : strtotime((string) $level->startdate);
            }
        }

        // Fallback to user registration date if anchor is not yet set
        if ($anchor_ts <= 0) {
            $user_obj = get_userdata($user_id);
            if ($user_obj && !empty($user_obj->user_registered)) {
                $anchor_ts = strtotime($user_obj->user_registered);
            }
        }

        if ($anchor_ts <= 0) {
            $anchor_ts = $now;
        }

        // Calculate 30-day recurring window containing $now based on $anchor_ts
        $cycle_len = 30 * DAY_IN_SECONDS;
        if ($anchor_ts > $now) {
            $start_ts = $anchor_ts;
            $end_ts   = $anchor_ts + $cycle_len;
        } else {
            $elapsed_cycles = (int) floor(($now - $anchor_ts) / $cycle_len);
            $start_ts = $anchor_ts + ($elapsed_cycles * $cycle_len);
            $end_ts   = $start_ts + $cycle_len;
        }

        return [
            'start_ts'   => $start_ts,
            'end_ts'     => $end_ts,
            'start_date' => date('Y-m-d H:i:s', $start_ts),
            'end_date'   => date('Y-m-d H:i:s', $end_ts),
        ];
    }

    /**
     * Check and reset subscription cycle quota if user has entered a new subscription billing cycle.
     * Automatically archives previous cycle mutual matches so they appear in Match History.
     *
     * @param int $user_id WordPress user ID.
     * @return int Current quota count for the term.
     */
    public function maybe_reset_monthly_quota(int $user_id): int
    {
        if ($user_id <= 0) {
            return 0;
        }

        $now   = current_time('timestamp');
        $cycle = $this->get_user_subscription_cycle($user_id);

        $stored_cycle_start = (int) get_user_meta($user_id, 'mm_subscription_cycle_start', true);

        // If cycle metadata was not stamped yet, initialize it without resetting existing counter
        if ($stored_cycle_start <= 0) {
            update_user_meta($user_id, 'mm_subscription_cycle_start', $cycle['start_ts']);
            update_user_meta($user_id, 'mm_subscription_cycle_end', $cycle['end_ts']);
            update_user_meta($user_id, 'mm_cycle_month', date('Y-m', $cycle['start_ts']));
            return (int) get_user_meta($user_id, 'cycle_matches_count', true);
        }

        // If stored cycle start is strictly before the current active cycle start, a new cycle has started!
        if ($stored_cycle_start < $cycle['start_ts']) {
            // 1. Archive any mutual match from previous cycles so it moves to match history
            $this->archive_previous_cycle_mutual_matches($user_id, $cycle['start_date']);

            // 2. Reset match counter to 0 for the new cycle
            update_user_meta($user_id, 'cycle_matches_count', 0);
            update_user_meta($user_id, 'mm_subscription_cycle_start', $cycle['start_ts']);
            update_user_meta($user_id, 'mm_subscription_cycle_end', $cycle['end_ts']);
            update_user_meta($user_id, 'mm_cycle_month', date('Y-m', $cycle['start_ts']));

            return 0;
        }

        return (int) get_user_meta($user_id, 'cycle_matches_count', true);
    }

    /**
     * Archives any previous cycle's mutual match for a user so that the active match slot
     * is cleared for the new subscription cycle, while preserving the mutual match in Match History.
     *
     * @param int    $user_id
     * @param string $cycle_start_date
     * @return int Number of matches archived.
     */
    public function archive_previous_cycle_mutual_matches(int $user_id, string $cycle_start_date): int
    {
        if ($user_id <= 0) {
            return 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        // Find mutual matches updated before current cycle start date
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND status = 'matched'
                   AND (updated_at < %s OR (updated_at IS NULL AND created_at < %s))",
                $user_id,
                $user_id,
                $cycle_start_date,
                $cycle_start_date
            ),
            ARRAY_A
        );

        if (empty($rows)) {
            return 0;
        }

        $archived = 0;
        foreach ($rows as $r) {
            $mid = (int) ($r['id'] ?? 0);
            if ($mid > 0) {
                $wpdb->update(
                    $table,
                    [
                        'status'           => 'archived',
                        'contact_revealed' => 1,
                        'updated_at'       => current_time('mysql'),
                    ],
                    ['id' => $mid]
                );
                $archived++;
            }
        }

        return $archived;
    }

    /**
     * Recalculate and update the active subscription cycle match count for a user based on actual matches.
     *
     * @param int $user_id WordPress user ID.
     * @return int Recalculated match count.
     */
    public function recalculate_user_quota(int $user_id): int
    {
        global $wpdb;
        $pool_table    = $wpdb->prefix . 'matchmaking_pool';
        $matches_table = $wpdb->prefix . 'matches';

        // Check user type
        $pool = $this->get_user_pool($user_id);
        $user_type = is_array($pool) ? ($pool['user_type'] ?? '') : '';
        if (empty($user_type)) {
            $user_type = (string) $wpdb->get_var($wpdb->prepare("SELECT user_type FROM {$pool_table} WHERE user_id = %d", $user_id));
        }
        if (empty($user_type)) {
            $user_type = (string) get_user_meta($user_id, 'user_type', true);
        }

        // Free and Event users have no monthly quota restriction
        if (in_array($user_type, ['free', 'event'], true)) {
            delete_user_meta($user_id, 'cycle_matches_count');
            return 0;
        }

        $cycle = $this->get_user_subscription_cycle($user_id);

        // Count all matches that consume the active quota:
        // (a) Currently active approved or mutual matches (status IN ('approved', 'matched'))
        // (b) Matches completed/archived/rejected/expired in this active subscription cycle
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$matches_table}
             WHERE (user_one_id = %d OR user_two_id = %d)
               AND (
                   status IN ('approved', 'matched')
                   OR (
                       status IN ('archived', 'rejected', 'expired')
                       AND COALESCE(NULLIF(approved_at, '0000-00-00 00:00:00'), NULLIF(created_at, '0000-00-00 00:00:00'), updated_at) >= %s
                       AND COALESCE(NULLIF(approved_at, '0000-00-00 00:00:00'), NULLIF(created_at, '0000-00-00 00:00:00'), updated_at) < %s
                   )
               )",
            $user_id,
            $user_id,
            $cycle['start_date'],
            $cycle['end_date']
        ));

        update_user_meta($user_id, 'cycle_matches_count', $count);
        update_user_meta($user_id, 'mm_subscription_cycle_start', $cycle['start_ts']);
        update_user_meta($user_id, 'mm_subscription_cycle_end', $cycle['end_ts']);
        update_user_meta($user_id, 'mm_cycle_month', date('Y-m', $cycle['start_ts']));

        return $count;
    }

    /**
     * Recalculate monthly cycle quota counters for all active monthly members.
     *
     * @return array<string, mixed> Summary of updated members and counts.
     */
    public function recalculate_all_user_quotas(): array
    {
        global $wpdb;
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $monthly_user_ids = $wpdb->get_col("SELECT user_id FROM {$pool_table} WHERE user_type = 'monthly'");
        if (empty($monthly_user_ids)) {
            $usermeta_table   = $wpdb->usermeta;
            $monthly_user_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT user_id FROM {$usermeta_table} WHERE meta_key = 'user_type' AND meta_value = %s",
                'monthly'
            ));
        }

        $results = [];
        $updated = 0;
        if (!empty($monthly_user_ids)) {
            $monthly_user_ids = array_unique(array_map('intval', (array) $monthly_user_ids));
            foreach ($monthly_user_ids as $uid) {
                $count = $this->recalculate_user_quota($uid);
                $results[$uid] = $count;
                $updated++;
            }
        }

        return [
            'updated_count' => $updated,
            'user_quotas'   => $results,
        ];
    }

    // =========================================================================
    // POOL METHODS (wp_matchmaking_pool)
    // =========================================================================

    /**
     * Get a user's pool record by user ID.
     *
     * @param int $user_id WordPress user ID.
     * @return array<string, mixed>|null Pool row or null if not found.
     */
    public function get_user_pool(int $user_id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE user_id = %d", $user_id),
            ARRAY_A
        );
        return $row ?: null;
    }

    /**
     * Upsert (INSERT or REPLACE) a pool record.
     *
     * @param array<string, mixed> $payload Assoc array of column => value.
     * @return int|false Number of rows affected or false on failure.
     */
    public function upsert_pool(array $payload): int|false
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $result = $wpdb->replace($table, $payload);
        if ($result === false && !empty($wpdb->last_error)) {
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::error('DB error in upsert_pool: ' . $wpdb->last_error, [
                    'user_id' => $payload['user_id'] ?? 0,
                    'db_error' => $wpdb->last_error,
                ], 'repository');
            }
        }
        return $result;
    }

    /**
     * Search and filter the candidate pool with optional filters and pagination.
     *
     * @param array<string, string> $filters Assoc of filter key => value (search, user_type, gender, etc.).
     * @param int                  $limit   Optional limit for pagination (0 = no limit).
     * @param int                  $offset  Optional offset for pagination.
     * @return array<int, array<string, mixed>> Array of pool rows with joined user data.
     */
    public function search_pool(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        global $wpdb;
        $pool_table    = $wpdb->prefix . 'matchmaking_pool';
        $matches_table = $wpdb->prefix . 'matches';

        $where = ['1=1'];
        $args  = [];

        if (!empty($filters['user_type'])) {
            $where[] = 'p.user_type = %s';
            $args[]  = $filters['user_type'];
        }
        if (isset($filters['has_one_on_one']) && $filters['has_one_on_one'] !== '') {
            $is_one_on_one_filter = (int) $filters['has_one_on_one'];
            if ($is_one_on_one_filter === 1) {
                $where[] = '(p.has_one_on_one = 1 OR p.user_type = \'one_on_one\')';
            } else {
                $where[] = '(p.has_one_on_one = 0 AND p.user_type != \'one_on_one\')';
            }
        }
        if (!empty($filters['gender'])) {
            $where[] = 'p.gender = %s';
            $args[]  = $filters['gender'];
        }
        if (isset($filters['is_parent_applying']) && $filters['is_parent_applying'] !== '') {
            $where[] = 'p.is_parent_applying = %d';
            $args[]  = (int) $filters['is_parent_applying'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(u.user_email LIKE %s OR u.display_name LIKE %s OR p.country LIKE %s OR p.city LIKE %s)';
            $wc      = '%' . $wpdb->esc_like($filters['search']) . '%';
            $args[]  = $wc;
            $args[]  = $wc;
            $args[]  = $wc;
            $args[]  = $wc;
        }

        $where_sql = implode(' AND ', $where);

        $query = "
            SELECT p.*, u.user_email, u.display_name,
                (SELECT COUNT(*) FROM {$matches_table} m
                    WHERE (m.user_one_id = p.user_id OR m.user_two_id = p.user_id) AND m.status = 'approved') AS approved_matches,
                (SELECT COUNT(*) FROM {$matches_table} m
                    WHERE (m.user_one_id = p.user_id OR m.user_two_id = p.user_id) AND m.status = 'pending_review') AS pending_matches
            FROM {$pool_table} p
            INNER JOIN {$wpdb->users} u ON p.user_id = u.ID
            WHERE {$where_sql}
            ORDER BY p.updated_at DESC
        ";

        if ($limit > 0) {
            $query .= " LIMIT %d OFFSET %d";
            $args[] = $limit;
            $args[] = max(0, $offset);
        }

        $results = !empty($args)
            ? $wpdb->get_results($wpdb->prepare($query, ...$args), ARRAY_A)
            : $wpdb->get_results($query, ARRAY_A);

        return $results ?: [];
    }

    /**
     * Get the active PMPro membership levels for a set of users in one query.
     *
     * @param array<int, int> $user_ids User IDs (e.g. the current pool page).
     * @return array<int, array<int, array{id: int, name: string}>> user_id => list of active levels.
     */
    public function get_active_pmpro_levels_for_users(array $user_ids): array
    {
        global $wpdb;

        $user_ids = array_values(array_unique(array_filter(array_map('intval', $user_ids), static function (int $id): bool {
            return $id > 0;
        })));
        if (empty($user_ids)) {
            return [];
        }

        $mu_table     = $wpdb->prefix . 'pmpro_memberships_users';
        $levels_table = $wpdb->prefix . 'pmpro_membership_levels';
        $placeholders = implode(', ', array_fill(0, count($user_ids), '%d'));

        $query = "
            SELECT mu.user_id, mu.membership_id, l.name
            FROM {$mu_table} mu
            INNER JOIN {$levels_table} l ON l.id = mu.membership_id
            WHERE mu.status = 'active' AND mu.user_id IN ({$placeholders})
            ORDER BY mu.user_id ASC, mu.id DESC
        ";

        $rows   = $wpdb->get_results($wpdb->prepare($query, ...$user_ids), ARRAY_A) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $lid = (int) ($row['membership_id'] ?? 0);
            if ($uid <= 0 || $lid <= 0) {
                continue;
            }
            $result[$uid][$lid] = ['id' => $lid, 'name' => (string) ($row['name'] ?? '')];
        }

        return array_map('array_values', $result);
    }

    /**
     * Get total count of candidate pool records matching filters for pagination.
     *
     * @param array<string, string> $filters Assoc of filter key => value.
     * @return int Total matching records count.
     */
    public function search_pool_count(array $filters = []): int
    {
        global $wpdb;
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $where = ['1=1'];
        $args  = [];

        if (!empty($filters['user_type'])) {
            $where[] = 'p.user_type = %s';
            $args[]  = $filters['user_type'];
        }
        if (isset($filters['has_one_on_one']) && $filters['has_one_on_one'] !== '') {
            $is_one_on_one_filter = (int) $filters['has_one_on_one'];
            if ($is_one_on_one_filter === 1) {
                $where[] = '(p.has_one_on_one = 1 OR p.user_type = \'one_on_one\')';
            } else {
                $where[] = '(p.has_one_on_one = 0 AND p.user_type != \'one_on_one\')';
            }
        }
        if (!empty($filters['gender'])) {
            $where[] = 'p.gender = %s';
            $args[]  = $filters['gender'];
        }
        if (isset($filters['is_parent_applying']) && $filters['is_parent_applying'] !== '') {
            $where[] = 'p.is_parent_applying = %d';
            $args[]  = (int) $filters['is_parent_applying'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(u.user_email LIKE %s OR u.display_name LIKE %s OR p.country LIKE %s OR p.city LIKE %s)';
            $wc      = '%' . $wpdb->esc_like($filters['search']) . '%';
            $args[]  = $wc;
            $args[]  = $wc;
            $args[]  = $wc;
            $args[]  = $wc;
        }

        $where_sql = implode(' AND ', $where);

        $query = "
            SELECT COUNT(*)
            FROM {$pool_table} p
            INNER JOIN {$wpdb->users} u ON p.user_id = u.ID
            WHERE {$where_sql}
        ";

        return (int) (!empty($args) ? $wpdb->get_var($wpdb->prepare($query, ...$args)) : $wpdb->get_var($query));
    }

    /**
     * Get eligible candidate pool records for the async matching algorithm.
     *
     * Returns active pool members of opposite gender to the target user,
     * excluding candidates already matched with this user.
     *
     * @param array<string, mixed> $target_pool The pool record of the user we are matching for.
     * @return array<int, array<string, mixed>> Array of candidate pool rows.
     */
    public function get_candidates_for_matching(array $target_pool): array
    {
        global $wpdb;
        $pool_table    = $wpdb->prefix . 'matchmaking_pool';
        $matches_table = $wpdb->prefix . 'matches';

        $target_user_id = (int) $target_pool['user_id'];
        $opp_gender     = ($target_pool['gender'] === 'male') ? 'female' : 'male';

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.* FROM {$pool_table} c
                 WHERE c.user_id != %d
                   AND c.is_active = 1
                   AND c.gender = %s
                   AND NOT EXISTS (
                       SELECT 1 FROM {$matches_table} m
                       WHERE m.user_one_id = LEAST(%d, c.user_id)
                         AND m.user_two_id = GREATEST(%d, c.user_id)
                   )",
                $target_user_id,
                $opp_gender,
                $target_user_id,
                $target_user_id
            ),
            ARRAY_A
        );

        return $results ?: [];
    }

    /**
     * Get candidates for the manual match page with advanced filters.
     *
     * @param int                   $user_id   The target user.
     * @param array<string, mixed>  $pool      The target user's pool record.
     * @param array<string, mixed>  $filters   Filter key => value (f_gender, f_age_min, etc.).
     * @return array<int, array<string, mixed>> Candidate rows.
     */
    public function get_manual_match_candidates(int $user_id, array $pool, array $filters): array
    {
        global $wpdb;
        $pool_table      = $wpdb->prefix . 'matchmaking_pool';
        $matches_table   = $wpdb->prefix . 'matches';
        $usermeta_table  = !empty($wpdb->usermeta) ? $wpdb->usermeta : ($wpdb->prefix . 'usermeta');

        $where = ['(c.user_id != %d AND (c.is_active = 1 OR c.is_active IS NULL))'];
        $args  = [$user_id];

        // 1. Gender Filter
        if (!empty($filters['f_gender']) && strtolower($filters['f_gender']) !== 'any') {
            $gender_val = strtolower(trim($filters['f_gender']));
            $where[] = '(LOWER(TRIM(c.gender)) = %s OR FIND_IN_SET(%s, REPLACE(LOWER(c.gender), \', \', \',\')) > 0)';
            $args[]  = $gender_val;
            $args[]  = $gender_val;
        }

        // 2. Age Range Filter (DATE column must not be compared to empty string '')
        $f_age_min = (int) ($filters['f_age_min'] ?? 18);
        $f_age_max = (int) ($filters['f_age_max'] ?? 80);
        $where[]   = '(c.birth_date IS NULL OR c.birth_date = \'0000-00-00\' OR TIMESTAMPDIFF(YEAR, c.birth_date, CURDATE()) BETWEEN %d AND %d)';
        $args[]    = $f_age_min;
        $args[]    = $f_age_max;

        // Helper to extract non-empty, non-any terms from array or comma-separated string
        $extract_terms = static function ($val, array $any_terms = ['any', '']): array {
            $items = is_array($val) ? $val : explode(',', (string) $val);
            $clean = [];
            foreach ($items as $item) {
                $t = trim((string) $item);
                if ($t === '') {
                    continue;
                }
                $is_any = false;
                foreach ($any_terms as $any_term) {
                    if (strcasecmp($t, $any_term) === 0) {
                        $is_any = true;
                        break;
                    }
                }
                if (!$is_any) {
                    $clean[] = $t;
                }
            }
            return array_values(array_unique($clean));
        };

        // 3. Country / State / City Location Filters
        $country_terms = !empty($filters['f_country']) ? $extract_terms($filters['f_country'], ['any', 'any country', 'select country', 'no preference', '']) : [];
        if (!empty($country_terms)) {
            $c_clauses = [];
            foreach ($country_terms as $c_val) {
                $like = '%' . $wpdb->esc_like(strtolower($c_val)) . '%';
                $c_clauses[] = "(c.country = %s OR LOWER(c.country) LIKE %s OR FIND_IN_SET(LOWER(c.country), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $c_val;
                $args[] = $like;
                $args[] = $c_val;
            }
            $where[] = '(' . implode(' OR ', $c_clauses) . ')';
        }

        $state_terms = !empty($filters['f_state']) ? $extract_terms($filters['f_state'], ['any', 'any state', 'select state', 'no preference', '']) : [];
        if (!empty($state_terms)) {
            $s_clauses = [];
            foreach ($state_terms as $s_val) {
                $like = '%' . $wpdb->esc_like(strtolower($s_val)) . '%';
                $s_clauses[] = "(c.state = %s OR LOWER(c.state) LIKE %s OR FIND_IN_SET(LOWER(c.state), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $s_val;
                $args[] = $like;
                $args[] = $s_val;
            }
            $where[] = '(' . implode(' OR ', $s_clauses) . ')';
        }

        $city_terms = !empty($filters['f_city']) ? $extract_terms($filters['f_city'], ['any', 'any city', 'select city', 'no preference', '']) : [];
        if (!empty($city_terms)) {
            $city_clauses = [];
            foreach ($city_terms as $city_val) {
                $like = '%' . $wpdb->esc_like(strtolower($city_val)) . '%';
                $city_clauses[] = "(c.city = %s OR LOWER(c.city) LIKE %s OR FIND_IN_SET(LOWER(c.city), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $city_val;
                $args[] = $like;
                $args[] = $city_val;
            }
            $where[] = '(' . implode(' OR ', $city_clauses) . ')';
        }

        // 3b. Keyword location filter fallback (f_location) searching across country, state, or city
        if (!empty($filters['f_location']) && strtolower(trim((string)$filters['f_location'])) !== 'any') {
            $loc_val = trim((string)$filters['f_location']);
            $like = '%' . $wpdb->esc_like(strtolower($loc_val)) . '%';
            $where[] = "((c.country IS NOT NULL AND LOWER(c.country) LIKE %s) OR (c.state IS NOT NULL AND LOWER(c.state) LIKE %s) OR (c.city IS NOT NULL AND LOWER(c.city) LIKE %s))";
            $args[]  = $like;
            $args[]  = $like;
            $args[]  = $like;
        }

        // 3c. Citizenship Filter (f_citizenship)
        $cit_terms = !empty($filters['f_citizenship']) ? $extract_terms($filters['f_citizenship'], ['any', 'any citizenship', 'select citizenship', 'no preference', '']) : [];
        if (!empty($cit_terms)) {
            $cit_clauses = [];
            foreach ($cit_terms as $cit_val) {
                $like = '%' . $wpdb->esc_like(strtolower($cit_val)) . '%';
                $cit_clauses[] = "(LOWER(um_cit.meta_value) = %s OR LOWER(um_cit.meta_value) LIKE %s OR FIND_IN_SET(LOWER(um_cit.meta_value), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = strtolower($cit_val);
                $args[] = $like;
                $args[] = strtolower($cit_val);
            }
            $where[] = "EXISTS (
                SELECT 1 FROM {$usermeta_table} um_cit 
                WHERE um_cit.user_id = c.user_id 
                  AND um_cit.meta_key = 'user_citizenship' 
                  AND (" . implode(' OR ', $cit_clauses) . ")
            )";
        }

        // 3d. Pool Profile Text Criteria (Religion, Modesty, Origin)
        $origin_terms = !empty($filters['f_origin']) ? $extract_terms($filters['f_origin'], ['any', 'any origin', 'select origin', 'no preference', '']) : [];
        if (!empty($origin_terms)) {
            $orig_clauses = [];
            foreach ($origin_terms as $val) {
                $like = '%' . $wpdb->esc_like(strtolower($val)) . '%';
                $orig_clauses[] = "(LOWER(c.origin) LIKE %s OR %s LIKE CONCAT('%%', LOWER(c.origin), '%%') OR FIND_IN_SET(LOWER(c.origin), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $like;
                $args[] = strtolower($val);
                $args[] = $val;
            }
            $where[] = "(c.origin IS NOT NULL AND c.origin != '' AND (" . implode(' OR ', $orig_clauses) . "))";
        }

        $religion_terms = !empty($filters['f_religion']) ? $extract_terms($filters['f_religion'], ['any', 'any religion', 'select religion', 'no preference', '']) : [];
        if (!empty($religion_terms)) {
            $rel_clauses = [];
            foreach ($religion_terms as $val) {
                $like = '%' . $wpdb->esc_like(strtolower($val)) . '%';
                $rel_clauses[] = "(LOWER(c.religion) LIKE %s OR %s LIKE CONCAT('%%', LOWER(c.religion), '%%') OR FIND_IN_SET(LOWER(c.religion), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $like;
                $args[] = strtolower($val);
                $args[] = $val;
            }
            $where[] = "(c.religion IS NOT NULL AND c.religion != '' AND (" . implode(' OR ', $rel_clauses) . "))";
        }

        $modesty_terms = !empty($filters['f_modesty']) ? $extract_terms($filters['f_modesty'], ['any', 'any modesty', 'select modesty', 'no preference', '']) : [];
        if (!empty($modesty_terms)) {
            $mod_clauses = [];
            foreach ($modesty_terms as $val) {
                $like = '%' . $wpdb->esc_like(strtolower($val)) . '%';
                $mod_clauses[] = "(LOWER(c.modesty) LIKE %s OR %s LIKE CONCAT('%%', LOWER(c.modesty), '%%') OR FIND_IN_SET(LOWER(c.modesty), REPLACE(LOWER(%s), ', ', ',')) > 0)";
                $args[] = $like;
                $args[] = strtolower($val);
                $args[] = $val;
            }
            $where[] = "(c.modesty IS NOT NULL AND c.modesty != '' AND (" . implode(' OR ', $mod_clauses) . "))";
        }

        // 4. Exclude Existing Match Pairs with this user
        $where[] = "NOT EXISTS (
            SELECT 1 FROM {$matches_table} m
            WHERE m.user_one_id = LEAST(%d, c.user_id)
              AND m.user_two_id = GREATEST(%d, c.user_id)
        )";
        $args[] = $user_id;
        $args[] = $user_id;

        $where_sql = implode(' AND ', $where);
        $users_table = !empty($wpdb->users) ? $wpdb->users : ($wpdb->prefix . 'users');

        $sql = "
            SELECT c.*, u.user_email, u.display_name
            FROM {$pool_table} c
            INNER JOIN {$users_table} u ON c.user_id = u.ID
            WHERE {$where_sql}
            ORDER BY c.updated_at DESC
        ";

        $results = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A) ?: [];

        // 6. Compute compatibility scores and sort by score descending
        $scoring_profile = $pool;
        if (!empty($filters['f_gender']) && strtolower($filters['f_gender']) !== 'any') {
            $scoring_profile['pref_gender'] = $filters['f_gender'];
        }
        if (!empty($country_terms)) {
            $scoring_profile['pref_country'] = implode(', ', $country_terms);
        }
        if (!empty($state_terms)) {
            $scoring_profile['pref_state'] = implode(', ', $state_terms);
        }
        if (!empty($city_terms)) {
            $scoring_profile['pref_city'] = implode(', ', $city_terms);
        }
        if (!empty($filters['f_location']) && strtolower(trim((string)$filters['f_location'])) !== 'any') {
            $scoring_profile['pref_location'] = trim((string)$filters['f_location']);
        }
        if (!empty($origin_terms)) {
            $scoring_profile['pref_origin'] = implode(', ', $origin_terms);
        }
        if (!empty($religion_terms)) {
            $scoring_profile['pref_religion'] = implode(', ', $religion_terms);
        }
        if (!empty($modesty_terms)) {
            $scoring_profile['pref_modesty'] = implode(', ', $modesty_terms);
        }
        $scoring_profile['preferred_age_min'] = $f_age_min;
        $scoring_profile['preferred_age_max'] = $f_age_max;

        $match_service = \Matchmaker\Service\MatchService::instance();
        foreach ($results as &$cand) {
            $cand['compatibility_score'] = $match_service->compute_flexible_score($scoring_profile, $cand);
        }
        unset($cand);

        usort($results, static function (array $a, array $b): int {
            return ($b['compatibility_score'] ?? 0) <=> ($a['compatibility_score'] ?? 0);
        });

        // 7. Structured Activity Log for Manual Match Search
        $this->log_event(
            'match_lifecycle',
            'manual_match_search',
            sprintf(__('Manual Match Search for User #%d', 'matchmaker'), $user_id),
            sprintf(__('Admin searched candidate pool with filters for User #%d. Found %d matching candidates.', 'matchmaker'), $user_id, count($results)),
            [
                'target_user_id' => $user_id,
                'filters'        => $filters,
                'results_count'  => count($results),
                'admin_id'       => get_current_user_id(),
            ],
            null,
            $user_id,
            null,
            'info'
        );

        return $results;
    }

    /**
     * Check whether a user is present and active in the pool.
     *
     * @param int $user_id WordPress user ID.
     * @return bool True if active pool record exists.
     */
    public function is_user_in_pool(int $user_id): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_active = 1", $user_id)
        ) > 0;
    }

    /**
     * Get user_type from the pool for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return string User type slug or empty string.
     */
    public function get_pool_user_type(int $user_id): string
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        return (string) $wpdb->get_var(
            $wpdb->prepare("SELECT user_type FROM {$table} WHERE user_id = %d", $user_id)
        );
    }

    /**
     * Update the user_type column in the pool.
     *
     * @param int    $user_id   WordPress user ID.
     * @param string $user_type New user type slug.
     * @return void
     */
    public function update_pool_user_type(int $user_id, string $user_type): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $wpdb->update($table, ['user_type' => $user_type], ['user_id' => $user_id], ['%s'], ['%d']);
    }

    /**
     * Update the has_one_on_one column in the pool.
     *
     * @param int  $user_id        WordPress user ID.
     * @param bool $has_one_on_one Whether user holds 1-on-1 VIP service.
     * @return void
     */
    public function update_pool_one_on_one(int $user_id, bool $has_one_on_one): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $wpdb->update($table, ['has_one_on_one' => $has_one_on_one ? 1 : 0], ['user_id' => $user_id], ['%d'], ['%d']);
    }

    /**
     * Check if a user has 1-on-1 VIP service active.
     *
     * @param int $user_id WordPress user ID.
     * @return bool
     */
    public function has_one_on_one(int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        if (class_exists('\\Matchmaker\\Core\\PMProSync')) {
            $is_active = \Matchmaker\Core\PMProSync::instance()->has_active_one_on_one_service($user_id);
            if ($is_active) {
                return true;
            }
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT has_one_on_one, user_type FROM {$table} WHERE user_id = %d", $user_id),
            ARRAY_A
        );
        if ($row !== null) {
            if (!empty($row['has_one_on_one']) || ($row['user_type'] ?? '') === 'one_on_one') {
                return true;
            }
        }

        return (bool) get_user_meta($user_id, 'mm_has_one_on_one', true)
            || (string) get_user_meta($user_id, 'user_type', true) === 'one_on_one';
    }

    /**
     * Delete a candidate from wp_matchmaking_pool and cleanup any associated match pairs.
     *
     * @param int $user_id
     * @return void
     */
    public function delete_pool_user(int $user_id): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $wpdb->delete($table, ['user_id' => $user_id], ['%d']);

        $matches_table = $wpdb->prefix . 'matches';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$matches_table} WHERE user_one_id = %d OR user_two_id = %d",
            $user_id,
            $user_id
        ));
    }

    /**
     * Get all active pool records (used for idle-user cron sweeps).
     *
     * @param string $user_type Membership tier slug to filter by.
     * @return array<int, array<string, mixed>> Active pool rows.
     */
    public function get_active_pool_by_type(string $user_type): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaking_pool';
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE user_type = %s AND is_active = 1",
                $user_type
            ),
            ARRAY_A
        );
        return $rows ?: [];
    }

    // =========================================================================
    // MATCH METHODS (wp_matches)
    // =========================================================================

    /**
     * Find a single match record by its primary key.
     *
     * @param int $match_id Match row ID.
     * @return array<string, mixed>|null Match row or null if not found.
     */
    public function find_match_by_id(int $match_id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $match_id),
            ARRAY_A
        );
        if ($row) {
            $u1_r = strtolower(trim((string) ($row['user_one_response'] ?? '')));
            $u2_r = strtolower(trim((string) ($row['user_two_response'] ?? '')));
            if (in_array($u1_r, ['accepted', 'accept'], true) && in_array($u2_r, ['accepted', 'accept'], true) && !in_array(($row['status'] ?? ''), ['matched', 'archived'], true)) {
                $wpdb->update(
                    $table,
                    [
                        'status'           => 'matched',
                        'contact_revealed' => 1,
                        'updated_at'       => current_time('mysql'),
                    ],
                    ['id' => (int) $row['id']]
                );
                $row['status']           = 'matched';
                $row['contact_revealed'] = 1;
            }
        }
        return $row ?: null;
    }

    /**
     * Alias for find_match_by_id.
     *
     * @param int $match_id Match row ID.
     * @return array<string, mixed>|null Match row or null if not found.
     */
    public function get_match(int $match_id): ?array
    {
        return $this->find_match_by_id($match_id);
    }

    /**
     * Get all approved or matched records for a user, enriched with candidate data.
     *
     * @param int $user_id            WordPress user ID.
     * @param int $requested_match_id Optional specific match ID to place first as active.
     * @return array<int, array<string, mixed>> Enriched match rows.
     */
    public function find_approved_matches_for_user(int $user_id, int $requested_match_id = 0): array
    {
        global $wpdb;
        $table      = $wpdb->prefix . 'matches';
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $this->maybe_reset_monthly_quota($user_id);

        if ($requested_match_id > 0) {
            $sql = "SELECT * FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND (status IN ('approved', 'matched') OR (id = %d AND status = 'archived'))
                 ORDER BY 
                   CASE 
                     WHEN id = %d THEN 0
                     WHEN status = 'approved' AND (
                       (user_one_id = %d AND user_one_response = 'pending') OR 
                       (user_two_id = %d AND user_two_response = 'pending')
                     ) THEN 1
                     WHEN status = 'approved' THEN 2
                     WHEN status = 'matched' THEN 3
                     ELSE 4
                   END ASC,
                   COALESCE(approved_at, updated_at, created_at) DESC,
                   id DESC";
            $prepared = $wpdb->prepare(
                $sql,
                $user_id,
                $user_id,
                $requested_match_id,
                $requested_match_id,
                $user_id,
                $user_id
            );
        } else {
            $sql = "SELECT * FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND status IN ('approved', 'matched')
                 ORDER BY 
                   CASE 
                     WHEN status = 'approved' AND (
                       (user_one_id = %d AND user_one_response = 'pending') OR 
                       (user_two_id = %d AND user_two_response = 'pending')
                     ) THEN 1
                     WHEN status = 'approved' THEN 2
                     WHEN status = 'matched' THEN 3
                     ELSE 4
                   END ASC,
                   COALESCE(approved_at, updated_at, created_at) DESC,
                   id DESC";
            $prepared = $wpdb->prepare(
                $sql,
                $user_id,
                $user_id,
                $user_id,
                $user_id
            );
        }

        $rows = $wpdb->get_results($prepared, ARRAY_A);

        if (empty($rows)) {
            return [];
        }

        $expiry_days = $this->get_match_expiry_days();
        $out = [];
        foreach ((array) $rows as $row) {
            $is_user_one    = ((int) $row['user_one_id'] === $user_id);
            $other_id       = $is_user_one ? (int) $row['user_two_id'] : (int) $row['user_one_id'];
            $my_response    = strtolower(trim((string) ($is_user_one ? ($row['user_one_response'] ?? 'pending') : ($row['user_two_response'] ?? 'pending'))));
            $their_response = strtolower(trim((string) ($is_user_one ? ($row['user_two_response'] ?? 'pending') : ($row['user_one_response'] ?? 'pending'))));
            $is_mutual      = self::responses_are_mutual($my_response, $their_response);

            // Self-heal: If both users have accepted, ensure row status is 'matched' and contact_revealed is 1
            if (($row['status'] ?? '') !== 'archived' && $is_mutual) {
                if ($row['status'] !== 'matched' || empty($row['contact_revealed'])) {
                    $wpdb->update(
                        $table,
                        [
                            'status'           => 'matched',
                            'contact_revealed' => 1,
                            'updated_at'       => current_time('mysql'),
                        ],
                        ['id' => (int) $row['id']]
                    );
                    $row['status']           = 'matched';
                    $row['contact_revealed'] = 1;
                }
            }

            $other_user = get_userdata($other_id);
            $other_pool = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$pool_table} WHERE user_id = %d", $other_id),
                ARRAY_A
            );

            // Days remaining to respond
            $days_remaining = 0;
            if ($row['status'] === 'approved') {
                $ref_date       = !empty($row['approved_at']) ? $row['approved_at'] : (!empty($row['created_at']) ? $row['created_at'] : $row['updated_at']);
                $deadline       = strtotime($ref_date . ' +' . $expiry_days . ' days');
                $days_remaining = max(0, (int) ceil(($deadline - current_time('timestamp')) / DAY_IN_SECONDS));
            }

            $other_photos = $this->get_user_photos($other_id);
            $other_p1 = !empty($other_photos['user_photo1']) ? $other_photos['user_photo1'] : (!empty($other_pool['user_photo1']) ? $other_pool['user_photo1'] : '');
            $other_p2 = !empty($other_photos['user_photo2']) ? $other_photos['user_photo2'] : (!empty($other_pool['user_photo2']) ? $other_pool['user_photo2'] : '');
            $other_p3 = !empty($other_photos['user_photo3']) ? $other_photos['user_photo3'] : (!empty($other_pool['user_photo3']) ? $other_pool['user_photo3'] : '');
            $photos_list = array_values(array_filter([$other_p1, $other_p2, $other_p3]));

            $other_meta = [
                'phone_number'         => $is_mutual ? (string) get_user_meta($other_id, 'phone_number', true) : '',
                'user_social_links'    => $is_mutual ? (string) get_user_meta($other_id, 'user_social_links', true) : '',
                'user_marital_status'  => (string) get_user_meta($other_id, 'user_marital_status', true),
                'user_education'       => (string) get_user_meta($other_id, 'user_education', true),
                'user_photo1'          => $other_p1,
                'user_photo2'          => $other_p2,
                'user_photo3'          => $other_p3,
                'user_about_me'        => (string) get_user_meta($other_id, 'user_about_me', true),
                'pref_additional_info' => (string) get_user_meta($other_id, 'pref_additional_info', true),
            ];

            $candidate_loc = trim(($other_pool['city'] ?? '') . ', ' . ($other_pool['state'] ?? '') . ', ' . ($other_pool['country'] ?? ($other_pool['location'] ?? '')), ', ') ?: '—';
            $candidate_loc = (string) preg_replace('/,\s*,/', ',', $candidate_loc);

            $out[] = [
                'match_id'             => (int) $row['id'],
                'candidate_id'         => $other_id,
                'name'                 => $other_user ? $other_user->display_name : 'Candidate #' . $other_id,
                'email'                => $is_mutual && $other_user ? $other_user->user_email : '',
                'phone_number'         => $other_meta['phone_number'],
                'social_links'         => $other_meta['user_social_links'],
                'marital_status'       => $other_meta['user_marital_status'],
                'education'            => $other_meta['user_education'],
                'photo'                => $other_p1,
                'user_photo1'          => $other_p1,
                'user_photo2'          => $other_p2,
                'user_photo3'          => $other_p3,
                'photos'               => $photos_list,
                'user_about_me'        => $other_meta['user_about_me'],
                'pref_additional_info' => $other_meta['pref_additional_info'],
                'age'                  => $this->calc_age($other_pool['birth_date'] ?? ''),
                'location'             => $candidate_loc,
                'country'              => $other_pool['country'] ?? '',
                'state'                => $other_pool['state'] ?? '',
                'city'                 => $other_pool['city'] ?? '',
                'origin'               => $other_pool['origin'] ?? '—',
                'religion'             => $other_pool['religion'] ?? '—',
                'modesty'              => $other_pool['modesty'] ?? '—',
                'job'                  => $other_pool['job'] ?? '—',
                'languages'            => $other_pool['languages'] ?? '—',
                'height_formatted'     => $this->cm_to_feet((int) ($other_pool['height_cm'] ?? 0)),
                'status'               => $row['status'],
                'score'                => $row['score'],
                'contact_revealed'     => (int) $row['contact_revealed'],
                'my_response'          => $my_response,
                'their_response'       => $their_response,
                'days_remaining'       => $days_remaining,
            ];
        }

        return $out;
    }

    /**
     * Get past match history for a user, strictly excluding the active match record.
     * Only includes matches that were approved by admin (status: approved, matched, rejected, expired).
     *
     * @param int $user_id          WordPress user ID.
     * @param int $exclude_match_id Optional active match ID to omit.
     * @return array<int, array<string, mixed>> Array of past match summary records.
     */
    public function find_match_history_for_user(int $user_id, int $exclude_match_id = 0): array
    {
        if ($user_id <= 0) {
            return [];
        }

        global $wpdb;
        $table      = $wpdb->prefix . 'matches';
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $where = [
            "(user_one_id = %d OR user_two_id = %d)",
            "status IN ('approved', 'matched', 'archived', 'rejected', 'expired')",
        ];
        $args = [$user_id, $user_id];

        if ($exclude_match_id > 0) {
            $where[] = "id != %d";
            $args[]  = $exclude_match_id;
        }

        $where_sql = implode(' AND ', $where);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE {$where_sql}
                 ORDER BY COALESCE(approved_at, created_at) DESC, id DESC",
                ...$args
            ),
            ARRAY_A
        );

        if (empty($rows)) {
            return [];
        }

        $out = [];
        $date_format = get_option('date_format', 'M j, Y');

        foreach ((array) $rows as $row) {
            $is_user_one    = ((int) $row['user_one_id'] === $user_id);
            $other_id       = $is_user_one ? (int) $row['user_two_id'] : (int) $row['user_one_id'];
            $my_response    = strtolower(trim((string) ($is_user_one ? ($row['user_one_response'] ?? 'pending') : ($row['user_two_response'] ?? 'pending'))));
            $their_response = strtolower(trim((string) ($is_user_one ? ($row['user_two_response'] ?? 'pending') : ($row['user_one_response'] ?? 'pending'))));
            $status         = (string) ($row['status'] ?? 'approved');

            $is_mutual = self::responses_are_mutual($my_response, $their_response);
            $raw_date = !empty($row['approved_at']) ? $row['approved_at'] : (!empty($row['created_at']) ? $row['created_at'] : ($row['updated_at'] ?? ''));
            $is_overdue = $status === 'approved' && !$is_mutual && !empty($raw_date)
                && strtotime($raw_date . ' +' . $this->get_match_expiry_days() . ' days') <= current_time('timestamp');
            $can_open = (in_array($status, ['matched', 'archived'], true) && $is_mutual)
                || ($status === 'approved' && !$is_overdue
                    && !in_array($my_response, ['rejected', 'decline', 'declined'], true)
                    && !in_array($their_response, ['rejected', 'decline', 'declined'], true));
            if ($is_mutual && in_array($status, ['approved', 'matched', 'archived'], true)) {
                $status = 'matched';
            } elseif (in_array($status, ['approved', 'matched', 'archived'], true)
                && (in_array($my_response, ['rejected', 'decline', 'declined'], true)
                    || in_array($their_response, ['rejected', 'decline', 'declined'], true))) {
                $status = 'rejected';
            } elseif ($is_overdue) {
                $status = 'expired';
            } elseif (in_array($status, ['matched', 'archived'], true)) {
                $status = in_array($my_response, ['rejected', 'decline', 'declined'], true)
                    || in_array($their_response, ['rejected', 'decline', 'declined'], true) ? 'rejected' : 'closed';
            }

            $other_user = get_userdata($other_id);
            $other_pool = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$pool_table} WHERE user_id = %d", $other_id),
                ARRAY_A
            );

            $candidate_loc_parts = array_filter([
                $other_pool['city'] ?? '',
                $other_pool['state'] ?? '',
                $other_pool['country'] ?? ($other_pool['location'] ?? ''),
            ]);
            $candidate_loc = !empty($candidate_loc_parts) ? implode(', ', $candidate_loc_parts) : '—';

            $formatted_date = !empty($raw_date) ? (function_exists('date_i18n') ? date_i18n($date_format, strtotime($raw_date)) : date($date_format, strtotime($raw_date))) : '—';

            // Status label & badge class
            $status_label = match ($status) {
                'matched'  => __('Mutual Match', 'matchmaker'),
                'rejected' => __('Declined', 'matchmaker'),
                'expired'  => __('Expired', 'matchmaker'),
                'closed'   => __('Closed', 'matchmaker'),
                default    => __('Approved', 'matchmaker'),
            };

            $status_class = match ($status) {
                'matched'  => 'mm-history-badge-matched',
                'rejected' => 'mm-history-badge-declined',
                'expired'  => 'mm-history-badge-expired',
                'closed'   => 'mm-history-badge-declined',
                default    => 'mm-history-badge-approved',
            };

            // Individual response helper formatting
            $format_response = function (string $resp, string $match_status): array {
                if (in_array($resp, ['accepted', 'accept'], true)) {
                    return [
                        'label' => __('Accepted', 'matchmaker'),
                        'class' => 'mm-response-val-accepted',
                    ];
                }
                if (in_array($resp, ['rejected', 'decline', 'declined'], true)) {
                    return [
                        'label' => __('Declined', 'matchmaker'),
                        'class' => 'mm-response-val-declined',
                    ];
                }
                if ($match_status === 'expired') {
                    return [
                        'label' => __('Expired (No response)', 'matchmaker'),
                        'class' => 'mm-response-val-expired',
                    ];
                }
                return [
                    'label' => __('Pending', 'matchmaker'),
                    'class' => 'mm-response-val-pending',
                ];
            };

            $my_fmt    = $format_response($my_response, $status);
            $their_fmt = $format_response($their_response, $status);

            $hist_photos = $this->get_user_photos($other_id);
            $p1 = !empty($hist_photos['user_photo1']) ? $hist_photos['user_photo1'] : (!empty($other_pool['user_photo1']) ? $other_pool['user_photo1'] : '');
            $p2 = !empty($hist_photos['user_photo2']) ? $hist_photos['user_photo2'] : (!empty($other_pool['user_photo2']) ? $other_pool['user_photo2'] : '');
            $p3 = !empty($hist_photos['user_photo3']) ? $hist_photos['user_photo3'] : (!empty($other_pool['user_photo3']) ? $other_pool['user_photo3'] : '');
            $photos_list = array_values(array_filter([$p1, $p2, $p3]));

            $out[] = [
                'match_id'             => (int) $row['id'],
                'candidate_id'         => $other_id,
                'name'                 => $other_user ? $other_user->display_name : ('User #' . $other_id),
                'photo'                => $p1,
                'user_photo1'          => $p1,
                'user_photo2'          => $p2,
                'user_photo3'          => $p3,
                'photos'               => $photos_list,
                'location'             => $candidate_loc,
                'age'                  => $this->calc_age($other_pool['birth_date'] ?? ''),
                'date_formatted'       => $formatted_date,
                'raw_date'             => $raw_date,
                'status'               => $status,
                'status_label'         => $status_label,
                'status_class'         => $status_class,
                'is_mutual'            => $is_mutual,
                'can_open'             => $can_open,
                'phone_number'         => $is_mutual ? (string) get_user_meta($other_id, 'phone_number', true) : '',
                'user_social_links'    => $is_mutual ? (string) get_user_meta($other_id, 'user_social_links', true) : '',
                'user_email'           => $is_mutual ? (string) ($other_user ? $other_user->user_email : '') : '',
                'my_response'               => $my_response,
                'my_response_label'         => $my_fmt['label'],
                'my_response_class'         => $my_fmt['class'],
                'their_response'            => $their_response,
                'their_response_label'      => $their_fmt['label'],
                'their_response_class'      => $their_fmt['class'],
                'my_rejection_reason'       => (string) ($is_user_one ? ($row['user_one_rejection_reason'] ?? '') : ($row['user_two_rejection_reason'] ?? '')),
                'their_rejection_reason'    => (string) ($is_user_one ? ($row['user_two_rejection_reason'] ?? '') : ($row['user_one_rejection_reason'] ?? '')),
                'user_one_rejection_reason' => (string) ($row['user_one_rejection_reason'] ?? ''),
                'user_two_rejection_reason' => (string) ($row['user_two_rejection_reason'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Get all match records involving a user (for admin view), with candidate pivot columns.
     *
     * @param int $user_id WordPress user ID.
     * @return array<int, object> Match rows with candidate_id, my_response, their_response.
     */
    public function find_all_matches_for_user(int $user_id): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.*,
                    CASE WHEN m.user_one_id = %d THEN m.user_two_id   ELSE m.user_one_id    END AS candidate_id,
                    CASE WHEN m.user_one_id = %d THEN m.user_one_response ELSE m.user_two_response END AS my_response,
                    CASE WHEN m.user_one_id = %d THEN m.user_two_response ELSE m.user_one_response END AS their_response,
                    CASE WHEN m.user_one_id = %d THEN m.user_one_rejection_reason ELSE m.user_two_rejection_reason END AS my_rejection_reason,
                    CASE WHEN m.user_one_id = %d THEN m.user_two_rejection_reason ELSE m.user_one_rejection_reason END AS their_rejection_reason
                 FROM {$table} m
                 WHERE m.user_one_id = %d OR m.user_two_id = %d
                 ORDER BY (m.status = 'pending_review') DESC, m.score DESC, m.created_at DESC",
                $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id
            ),
            ARRAY_A
        );

        if (!empty($rows)) {
            foreach ($rows as &$r) {
                $u1_r = strtolower(trim((string) ($r['user_one_response'] ?? '')));
                $u2_r = strtolower(trim((string) ($r['user_two_response'] ?? '')));
                if (($r['status'] ?? '') !== 'archived' && in_array($u1_r, ['accepted', 'accept'], true) && in_array($u2_r, ['accepted', 'accept'], true)) {
                    if (($r['status'] ?? '') !== 'matched' || empty($r['contact_revealed'])) {
                        $wpdb->update(
                            $table,
                            [
                                'status'           => 'matched',
                                'contact_revealed' => 1,
                                'updated_at'       => current_time('mysql'),
                            ],
                            ['id' => (int) $r['id']]
                        );
                        $r['status']           = 'matched';
                        $r['contact_revealed'] = 1;
                    }
                }
            }
            unset($r);
        }

        return $rows ?: [];
    }

    /**
     * Search and retrieve matches for the admin matches queue, filtered by status / search / source with optional pagination.
     *
     * @param array<string, mixed> $filters Optional filters (status, search, source).
     * @param int                  $limit   Optional limit for pagination (0 = no limit).
     * @param int                  $offset  Optional offset for pagination.
     * @return array<int, array<string, mixed>> Match records.
     */
    public function search_matches(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        return $this->get_all_matches($filters, $limit, $offset);
    }

    /**
     * Get all matches for the admin matches queue, filtered by status / search / source with optional pagination.
     *
     * @param array<string, mixed> $filters Optional filters (status, search, source).
     * @param int                  $limit   Optional limit for pagination (0 = no limit).
     * @param int                  $offset  Optional offset for pagination.
     * @return array<int, array<string, mixed>> Match records.
     */
    public function get_all_matches(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        global $wpdb;
        $matches_table = $wpdb->prefix . 'matches';
        $pool_table    = $wpdb->prefix . 'matchmaking_pool';

        $where = ['1=1'];
        $args  = [];

        if (!empty($filters['status'])) {
            $where[] = 'm.status = %s';
            $args[]  = $filters['status'];
        }

        if (!empty($filters['source'])) {
            $where[] = 'm.match_source = %s';
            $args[]  = $filters['source'];
        }

        if (!empty($filters['search'])) {
            $search_str = trim((string) $filters['search']);
            $wc         = '%' . $wpdb->esc_like($search_str) . '%';

            if (preg_match('/^(?:match\s*#?|#)?(\d+)$/i', $search_str, $id_match)) {
                $match_id_num = (int) $id_match[1];
                $where[]      = '(m.id = %d OR u1.display_name LIKE %s OR u1.user_email LIKE %s OR u2.display_name LIKE %s OR u2.user_email LIKE %s)';
                $args[]       = $match_id_num;
                $args[]       = $wc;
                $args[]       = $wc;
                $args[]       = $wc;
                $args[]       = $wc;
            } else {
                $where[] = '(u1.display_name LIKE %s OR u1.user_email LIKE %s OR u2.display_name LIKE %s OR u2.user_email LIKE %s)';
                $args[]  = $wc;
                $args[]  = $wc;
                $args[]  = $wc;
                $args[]  = $wc;
            }
        }

        $where_sql = implode(' AND ', $where);

        $query = "
            SELECT m.*,
                u1.display_name AS u1_name, u1.user_email AS u1_email,
                u2.display_name AS u2_name, u2.user_email AS u2_email,
                p1.user_type AS u1_type, p1.gender AS u1_gender, p1.country AS u1_country, p1.city AS u1_city, p1.birth_date AS u1_birth,
                p2.user_type AS u2_type, p2.gender AS u2_gender, p2.country AS u2_country, p2.city AS u2_city, p2.birth_date AS u2_birth
            FROM {$matches_table} m
            LEFT JOIN {$wpdb->users} u1 ON m.user_one_id = u1.ID
            LEFT JOIN {$wpdb->users} u2 ON m.user_two_id = u2.ID
            LEFT JOIN {$pool_table} p1 ON m.user_one_id = p1.user_id
            LEFT JOIN {$pool_table} p2 ON m.user_two_id = p2.user_id
            WHERE {$where_sql}
            ORDER BY (m.status = 'pending_review') DESC, m.created_at DESC
        ";

        if ($limit > 0) {
            $query .= " LIMIT %d OFFSET %d";
            $args[] = $limit;
            $args[] = max(0, $offset);
        }

        $results = !empty($args)
            ? $wpdb->get_results($wpdb->prepare($query, ...$args), ARRAY_A)
            : $wpdb->get_results($query, ARRAY_A);

        if (!empty($results)) {
            foreach ($results as &$r) {
                $u1_r = strtolower(trim((string) ($r['user_one_response'] ?? '')));
                $u2_r = strtolower(trim((string) ($r['user_two_response'] ?? '')));
                if (($r['status'] ?? '') !== 'archived' && in_array($u1_r, ['accepted', 'accept'], true) && in_array($u2_r, ['accepted', 'accept'], true)) {
                    if (($r['status'] ?? '') !== 'matched' || empty($r['contact_revealed'])) {
                        $wpdb->update(
                            $matches_table,
                            [
                                'status'           => 'matched',
                                'contact_revealed' => 1,
                                'updated_at'       => current_time('mysql'),
                            ],
                            ['id' => (int) $r['id']]
                        );
                        $r['status']           = 'matched';
                        $r['contact_revealed'] = 1;
                    }
                }
            }
            unset($r);
        }

        return $results ?: [];
    }

    /**
     * Get total count of matches matching filters for pagination.
     *
     * @param array<string, mixed> $filters Optional filters (status, search, source).
     * @return int Total matching matches count.
     */
    public function search_matches_count(array $filters = []): int
    {
        global $wpdb;
        $matches_table = $wpdb->prefix . 'matches';
        $pool_table    = $wpdb->prefix . 'matchmaking_pool';

        $where = ['1=1'];
        $args  = [];

        if (!empty($filters['status'])) {
            $where[] = 'm.status = %s';
            $args[]  = $filters['status'];
        }

        if (!empty($filters['source'])) {
            $where[] = 'm.match_source = %s';
            $args[]  = $filters['source'];
        }

        if (!empty($filters['search'])) {
            $search_str = trim((string) $filters['search']);
            $wc         = '%' . $wpdb->esc_like($search_str) . '%';

            if (preg_match('/^(?:match\s*#?|#)?(\d+)$/i', $search_str, $id_match)) {
                $match_id_num = (int) $id_match[1];
                $where[]      = '(m.id = %d OR u1.display_name LIKE %s OR u1.user_email LIKE %s OR u2.display_name LIKE %s OR u2.user_email LIKE %s)';
                $args[]       = $match_id_num;
                $args[]       = $wc;
                $args[]       = $wc;
                $args[]       = $wc;
                $args[]       = $wc;
            } else {
                $where[] = '(u1.display_name LIKE %s OR u1.user_email LIKE %s OR u2.display_name LIKE %s OR u2.user_email LIKE %s)';
                $args[]  = $wc;
                $args[]  = $wc;
                $args[]  = $wc;
                $args[]  = $wc;
            }
        }

        $where_sql = implode(' AND ', $where);

        $query = "
            SELECT COUNT(*)
            FROM {$matches_table} m
            LEFT JOIN {$wpdb->users} u1 ON m.user_one_id = u1.ID
            LEFT JOIN {$wpdb->users} u2 ON m.user_two_id = u2.ID
            LEFT JOIN {$pool_table} p1 ON m.user_one_id = p1.user_id
            LEFT JOIN {$pool_table} p2 ON m.user_two_id = p2.user_id
            WHERE {$where_sql}
        ";

        return (int) (!empty($args) ? $wpdb->get_var($wpdb->prepare($query, ...$args)) : $wpdb->get_var($query));
    }

    /**
     * Create a new match record (INSERT IGNORE to prevent duplicates).
     *
     * Enforces canonical pair ordering: user_one_id = min, user_two_id = max.
     *
     * @param int    $user_a         First user ID.
     * @param int    $user_b         Second user ID.
     * @param int    $initiator_id   The user who triggered the match job.
     * @param string $status         Initial match status ('pending_review').
     * @param string $match_source   e.g. 'algorithm', 'admin_manual'.
     * @param int    $score          Flexible score (0–6).
     * @return int|false Insert ID on success, false on failure or duplicate.
     */
    public function create_match(
        int    $user_a,
        int    $user_b,
        int    $initiator_id,
        string $status = 'pending_review',
        string $match_source = 'auto',
        int    $score = 0
    ): int|false {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        // Enforce canonical ordering
        $u1 = min($user_a, $user_b);
        $u2 = max($user_a, $user_b);

        // Check for existing pair first to avoid duplicate errors
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE user_one_id = %d AND user_two_id = %d",
                $u1,
                $u2
            )
        );

        if (!empty($existing)) {
            return false;
        }

        $result = $wpdb->insert(
            $table,
            [
                'user_one_id'       => $u1,
                'user_two_id'       => $u2,
                'initiator_user_id' => $initiator_id,
                'status'            => $status,
                'user_one_response' => 'pending',
                'user_two_response' => 'pending',
                'match_source'      => $match_source,
                'score'             => $score,
                'contact_revealed'  => 0,
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d']
        );

        if ($result === false) {
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::error('DB error in create_match: ' . $wpdb->last_error, [
                    'user_a'       => $user_a,
                    'user_b'       => $user_b,
                    'initiator_id' => $initiator_id,
                    'match_source' => $match_source,
                    'db_error'     => $wpdb->last_error,
                ], 'repository');
            }
            error_log('[Matchmaker] create_match failed: ' . $wpdb->last_error);
            return false;
        }

        $inserted_id = (int) $wpdb->insert_id;
        if ($inserted_id > 0 && class_exists(\Matchmaker\Service\FileLoggerService::class)) {
            \Matchmaker\Service\FileLoggerService::info('Match record #' . $inserted_id . ' created (users: #' . $u1 . ' & #' . $u2 . ', source: ' . $match_source . ', score: ' . $score . '/6, status: ' . $status . ').', [
                'match_id'     => $inserted_id,
                'user_one_id'  => $u1,
                'user_two_id'  => $u2,
                'initiator_id' => $initiator_id,
                'match_source' => $match_source,
                'score'        => $score,
                'status'       => $status,
            ], 'repository');
        }

        return $inserted_id;
    }

    /**
     * Update a user's response on a match record and handle status transitions.
     *
     * @param int         $match_id         Match record ID.
     * @param int         $user_id          The responding user's ID.
     * @param string      $action           'accept' or 'decline'.
     * @param string|null $rejection_reason Optional rejection feedback from the user.
     * @return array<string, mixed> Result with updated fields and next_step.
     */
    public function update_match_response(int $match_id, int $user_id, string $action, ?string $rejection_reason = null): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        $match = $this->find_match_by_id($match_id);
        if (!$match) {
            return ['success' => false, 'message' => 'Match not found.'];
        }

        // Verify user is a participant
        if ((int) $match['user_one_id'] !== $user_id && (int) $match['user_two_id'] !== $user_id) {
            return ['success' => false, 'message' => 'Unauthorized.'];
        }

        if (($match['status'] ?? '') === 'archived') {
            return ['success' => false, 'message' => __('This match has been archived and can no longer be changed.', 'matchmaker')];
        }

        $is_user_one    = ((int) $match['user_one_id'] === $user_id);
        $norm_action    = strtolower(trim($action));
        $is_accepting   = in_array($norm_action, ['accept', 'accepted'], true);
        $is_declining   = in_array($norm_action, ['decline', 'declined', 'reject', 'rejected'], true);
        $new_val        = $is_accepting ? 'accepted' : 'rejected';

        $other_raw      = $is_user_one ? ($match['user_two_response'] ?? 'pending') : ($match['user_one_response'] ?? 'pending');
        $other_is_acc   = in_array(strtolower(trim((string) $other_raw)), ['accepted', 'accept'], true);

        $update_data = $is_user_one ? ['user_one_response' => $new_val] : ['user_two_response' => $new_val];
        $update_data['updated_at'] = current_time('mysql');

        $is_mutual = false;
        if ($is_declining) {
            $update_data['status'] = 'rejected';
            if (!empty($rejection_reason)) {
                $reason_col = $is_user_one ? 'user_one_rejection_reason' : 'user_two_rejection_reason';
                $update_data[$reason_col] = sanitize_textarea_field($rejection_reason);
            }
        } elseif ($is_accepting && $other_is_acc) {
            $update_data['status']           = 'matched';
            $update_data['contact_revealed'] = 1;
            $is_mutual                       = true;
        }

        $updated = $wpdb->update($table, $update_data, ['id' => $match_id, 'status' => (string) ($match['status'] ?? '')]);
        if ($updated !== 1) {
            return ['success' => false, 'message' => __('The match could not be updated. Please refresh and try again.', 'matchmaker')];
        }

        if ($is_declining) {
            \Matchmaker\Service\NotificationService::instance()->send_match_expired_admin_email($match_id, 'declined_by_user', $user_id, $rejection_reason);
        } elseif ($is_mutual) {
            \Matchmaker\Service\NotificationService::instance()->send_mutual_match_notifications($match_id);
        }

        $next_step = 3;
        if ($is_declining) {
            $next_step = 1;
        } elseif ($is_mutual) {
            $next_step = 5;
        }

        return [
            'success'        => true,
            'next_step'      => $next_step,
            'is_mutual'      => $is_mutual,
            'other_user_id'  => $is_user_one ? (int) $match['user_two_id'] : (int) $match['user_one_id'],
            'match'          => $match,
        ];
    }

    /**
     * Check if user currently has an active approved match awaiting response.
     * Automatically self-heals and expires overdue approved records in the background.
     *
     * @param int $user_id          WordPress user ID.
     * @param int $exclude_match_id Optional match ID to exclude (e.g. match currently being evaluated).
     * @return bool True if an active, non-expired approved match exists.
     */
    public function has_active_approved_match(int $user_id, int $exclude_match_id = 0): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        global $wpdb;
        $table       = $wpdb->prefix . 'matches';
        $expiry_days = $this->get_match_expiry_days();

        // 1. Background self-healing: Auto-expire any stale approved matches for this user past the deadline
        $stale_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND status = 'approved'
                   AND COALESCE(approved_at, created_at, updated_at) < DATE_SUB(NOW(), INTERVAL %d DAY)",
                $user_id,
                $user_id,
                $expiry_days
            ),
            ARRAY_A
        );

        if (!empty($stale_rows)) {
            foreach ($stale_rows as $stale) {
                $stale_id = (int) ($stale['id'] ?? 0);
                if ($stale_id > 0) {
                    $this->expire_match($stale_id, 'auto_expired_overdue');
                }
            }
        }

        // 2. Query remaining active approved matches
        if ($exclude_match_id > 0) {
            $cnt = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table}
                     WHERE (user_one_id = %d OR user_two_id = %d)
                       AND status = 'approved'
                       AND id != %d",
                    $user_id,
                    $user_id,
                    $exclude_match_id
                )
            );
        } else {
            $cnt = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table}
                     WHERE (user_one_id = %d OR user_two_id = %d)
                       AND status = 'approved'",
                    $user_id,
                    $user_id
                )
            );
        }

        return $cnt > 0;
    }

    /**
     * Get details of the active approved match for a user (for descriptive blockage notices).
     *
     * @param int $user_id          WordPress user ID.
     * @param int $exclude_match_id Optional match ID to exclude.
     * @return array<string, mixed>|null Active match details or null if none.
     */
    public function get_active_approved_match_info(int $user_id, int $exclude_match_id = 0): ?array
    {
        if ($user_id <= 0) {
            return null;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        if ($exclude_match_id > 0) {
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table}
                     WHERE (user_one_id = %d OR user_two_id = %d)
                       AND status = 'approved'
                       AND id != %d
                     ORDER BY created_at DESC LIMIT 1",
                    $user_id,
                    $user_id,
                    $exclude_match_id
                ),
                ARRAY_A
            );
        } else {
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table}
                     WHERE (user_one_id = %d OR user_two_id = %d)
                       AND status = 'approved'
                     ORDER BY created_at DESC LIMIT 1",
                    $user_id,
                    $user_id
                ),
                ARRAY_A
            );
        }

        if (empty($row)) {
            return null;
        }

        $is_u1       = ((int) $row['user_one_id'] === $user_id);
        $partner_id  = $is_u1 ? (int) $row['user_two_id'] : (int) $row['user_one_id'];
        $partner_obj = get_userdata($partner_id);

        $expiry_days    = $this->get_match_expiry_days();
        $ref_date       = !empty($row['approved_at']) ? $row['approved_at'] : (!empty($row['created_at']) ? $row['created_at'] : $row['updated_at']);
        $deadline       = strtotime($ref_date . ' +' . $expiry_days . ' days');
        $days_remaining = max(0, (int) ceil(($deadline - current_time('timestamp')) / DAY_IN_SECONDS));

        return [
            'match_id'       => (int) $row['id'],
            'partner_id'     => $partner_id,
            'partner_name'   => $partner_obj ? $partner_obj->display_name : 'User #' . $partner_id,
            'partner_email'  => $partner_obj ? $partner_obj->user_email : '',
            'approved_at'    => $row['approved_at'] ?? $row['created_at'],
            'days_remaining' => $days_remaining,
        ];
    }

    /**
     * Mark a match as expired and trigger admin notification and event logging.
     *
     * @param int      $match_id          Match row ID.
     * @param string   $reason            Reason for expiry.
     * @param int|null $declining_user_id Optional user ID.
     * @return bool
     */
    public function expire_match(int $match_id, string $reason, ?int $declining_user_id = null): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        $match = $this->find_match_by_id($match_id);

        $updated = $wpdb->update(
            $table,
            [
                'status'     => 'expired',
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $match_id]
        );

        if ($updated !== false) {
            $this->dismiss_notifications_for_match($match_id, 'match_approved');
            \Matchmaker\Service\NotificationService::instance()->send_match_expired_admin_email($match_id, $reason, $declining_user_id);

            $this->log_event(
                'match_lifecycle',
                'match_expired',
                sprintf(__('Match #%d Expired (%s)', 'matchmaker'), $match_id, str_replace('_', ' ', $reason)),
                sprintf(__('Match #%d between User #%d and User #%d transitioned to expired. Reason: %s', 'matchmaker'), $match_id, (int) ($match['user_one_id'] ?? 0), (int) ($match['user_two_id'] ?? 0), $reason),
                [
                    'match_id'          => $match_id,
                    'reason'            => $reason,
                    'declining_user_id' => $declining_user_id,
                    'match'             => $match,
                ],
                $match_id,
                $declining_user_id,
                null,
                'warning'
            );

            return true;
        }

        return false;
    }

    /**
     * Check for approved matches that have not been responded to for the configured expiry duration, and expire them.
     *
     * @return int Number of matches expired.
     */
    public function check_7day_match_expirations(): int
    {
        global $wpdb;
        $table       = $wpdb->prefix . 'matches';
        $expiry_days = $this->get_match_expiry_days();

        $expired_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE status = 'approved' AND COALESCE(approved_at, created_at, updated_at) < DATE_SUB(NOW(), INTERVAL %d DAY)",
                $expiry_days
            ),
            ARRAY_A
        );

        $count = 0;
        foreach ((array) $expired_rows as $row) {
            $match_id = (int) $row['id'];
            $this->expire_match($match_id, $expiry_days . '_day_idle_timeout');
            $count++;
        }

        return $count;
    }

    /**
     * Approve a match (admin action).
     *
     * Validates quota and tier before approving. Returns true on success.
     *
     * @param int $match_id   Match record ID.
     * @param int $admin_id   The approving admin user ID.
     * @return array<string, mixed> Result with success flag and message.
     */
    public function approve_match(int $match_id, int $admin_id): array
    {
        global $wpdb;
        $table      = $wpdb->prefix . 'matches';
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $match = $this->find_match_by_id($match_id);
        if (!$match) {
            return ['success' => false, 'message' => __('Match record not found.', 'matchmaker')];
        }

        if (($match['status'] ?? '') !== 'pending_review') {
            return ['success' => false, 'message' => __('Only matches pending review can be approved.', 'matchmaker')];
        }

        $u1_id = (int) $match['user_one_id'];
        $u2_id = (int) $match['user_two_id'];

        $p1 = $this->get_user_pool($u1_id);
        $p2 = $this->get_user_pool($u2_id);
        $t1 = is_array($p1) ? ($p1['user_type'] ?? '') : '';
        if (empty($t1)) {
            $t1 = (string) $wpdb->get_var($wpdb->prepare("SELECT user_type FROM {$pool_table} WHERE user_id = %d", $u1_id));
        }
        if (empty($t1)) {
            $t1 = (string) get_user_meta($u1_id, 'user_type', true);
        }
        if (empty($t1)) {
            $t1 = 'free';
        }

        $t2 = is_array($p2) ? ($p2['user_type'] ?? '') : '';
        if (empty($t2)) {
            $t2 = (string) $wpdb->get_var($wpdb->prepare("SELECT user_type FROM {$pool_table} WHERE user_id = %d", $u2_id));
        }
        if (empty($t2)) {
            $t2 = (string) get_user_meta($u2_id, 'user_type', true);
        }
        if (empty($t2)) {
            $t2 = 'free';
        }

        $max_quota = $this->get_max_cycle_matches();

        // Quota gate: Validate monthly cycle quota for both members if they are on paid/monthly tiers
        if (!in_array($t1, ['free', 'event'], true)) {
            $q1 = $this->maybe_reset_monthly_quota($u1_id);
            if ($q1 >= $max_quota) {
                $u1_obj  = get_userdata($u1_id);
                $u1_name = $u1_obj ? $u1_obj->display_name : "User #{$u1_id}";
                return ['success' => false, 'message' => sprintf(__('Approval blocked: %s has already used their %d-match monthly quota.', 'matchmaker'), $u1_name, $max_quota)];
            }
        }

        if (!in_array($t2, ['free', 'event'], true)) {
            $q2 = $this->maybe_reset_monthly_quota($u2_id);
            if ($q2 >= $max_quota) {
                $u2_obj  = get_userdata($u2_id);
                $u2_name = $u2_obj ? $u2_obj->display_name : "User #{$u2_id}";
                return ['success' => false, 'message' => sprintf(__('Approval blocked: %s has already used their %d-match monthly quota.', 'matchmaker'), $u2_name, $max_quota)];
            }
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            return ['success' => false, 'message' => __('Could not start the match approval transaction.', 'matchmaker')];
        }

        $updated = $wpdb->update(
            $table,
            [
                'status'      => 'approved',
                'approved_by' => $admin_id,
                'approved_at' => current_time('mysql'),
            ],
            ['id' => $match_id, 'status' => 'pending_review'],
            ['%s', '%d', '%s'],
            ['%d', '%s']
        );

        $archived = $updated !== 1 ? false : $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = 'archived', contact_revealed = 1, updated_at = %s
             WHERE status = 'matched'
               AND (user_one_id IN (%d, %d) OR user_two_id IN (%d, %d))",
            current_time('mysql'),
            $u1_id,
            $u2_id,
            $u1_id,
            $u2_id
        ));

        if ($updated !== 1 || $archived === false) {
            $rolled_back = $wpdb->query('ROLLBACK');
            \Matchmaker\Service\FileLoggerService::error(
                'Failed to approve match #' . $match_id . ' or archive its previous mutual matches.',
                ['match_id' => $match_id, 'rollback_succeeded' => $rolled_back !== false],
                'repository'
            );
            return ['success' => false, 'message' => $rolled_back === false
                ? __('Match approval failed and rollback could not be confirmed. Check the match records.', 'matchmaker')
                : __('Match approval failed while updating or archiving matches. Please try again.', 'matchmaker')];
        }

        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            \Matchmaker\Service\FileLoggerService::error(
                'Could not confirm commit for match approval #' . $match_id . '.',
                ['match_id' => $match_id],
                'repository'
            );
            return ['success' => false, 'message' => __('Match approval could not be confirmed. Check the match records before retrying.', 'matchmaker')];
        }

        // Increment quota for each member on a paid/monthly tier (skips free and event members)
        if (!in_array($t1, ['free', 'event'], true)) {
            $this->increment_quota($u1_id);
        }

        if (!in_array($t2, ['free', 'event'], true)) {
            $this->increment_quota($u2_id);
        }

        return [
            'success'       => true,
            'message'       => sprintf(__('Match #%d approved successfully. Member notifications dispatched.', 'matchmaker'), $match_id),
            'match_id'      => $match_id,
            'u1_id'         => $u1_id,
            'u2_id'         => $u2_id,
        ];
    }

    /**
     * Reject a match (admin action).
     *
     * @param int $match_id Match record ID.
     * @return bool True on success.
     */
    public function reject_match(int $match_id): bool
    {
        global $wpdb;
        $table  = $wpdb->prefix . 'matches';
        $result = $wpdb->update(
            $table,
            ['status' => 'admin_rejected'],
            ['id'     => $match_id],
            ['%s'],
            ['%d']
        );
        if ($result !== false) {
            $this->dismiss_notifications_for_match($match_id, 'match_approved');
            if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
                \Matchmaker\Service\FileLoggerService::info('Match #' . $match_id . ' status changed to admin_rejected.', ['match_id' => $match_id], 'repository');
            }
            return true;
        }

        if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
            \Matchmaker\Service\FileLoggerService::error('DB error in reject_match for match #' . $match_id . ': ' . $wpdb->last_error, ['match_id' => $match_id, 'db_error' => $wpdb->last_error], 'repository');
        }
        return false;
    }

    /**
     * Cancel an approved match and revert it back to pending_review (admin action).
     *
     * Resets status, clears approval metadata, dismisses notifications, and restores quotas.
     *
     * @param int $match_id Match record ID.
     * @param int $admin_id The admin user ID performing the cancellation.
     * @return array<string, mixed> Result array with success flag, message, match_id, u1_id, u2_id.
     */
    public function cancel_approved_match(int $match_id, int $admin_id): array
    {
        global $wpdb;
        $table      = $wpdb->prefix . 'matches';
        $pool_table = $wpdb->prefix . 'matchmaking_pool';

        $match = $this->find_match_by_id($match_id);
        if (!$match) {
            return ['success' => false, 'message' => __('Match record not found.', 'matchmaker')];
        }

        if (($match['status'] ?? '') !== 'approved') {
            return [
                'success' => false,
                'message' => sprintf(__('Only approved matches can be cancelled and reverted to pending. Current status: %s.', 'matchmaker'), (string) ($match['status'] ?? 'unknown')),
            ];
        }

        $u1_id = (int) $match['user_one_id'];
        $u2_id = (int) $match['user_two_id'];

        $updated = $wpdb->update(
            $table,
            [
                'status'            => 'pending_review',
                'approved_by'       => null,
                'approved_at'       => null,
                'user_one_response' => 'pending',
                'user_two_response' => 'pending',
                'updated_at'        => current_time('mysql'),
            ],
            ['id' => $match_id],
            ['%s', null, null, '%s', '%s', '%s'],
            ['%d']
        );

        if ($updated === false) {
            return ['success' => false, 'message' => __('Database error while cancelling match.', 'matchmaker')];
        }

        // Dismiss unread match_approved notifications
        $this->dismiss_notifications_for_match($match_id, 'match_approved');

        // Roll back / decrement quota for both members if they are on paid/monthly tiers
        $p1 = $this->get_user_pool($u1_id);
        $p2 = $this->get_user_pool($u2_id);
        $t1 = is_array($p1) ? ($p1['user_type'] ?? '') : '';
        if (empty($t1)) {
            $t1 = (string) $wpdb->get_var($wpdb->prepare("SELECT user_type FROM {$pool_table} WHERE user_id = %d", $u1_id));
        }
        if (empty($t1)) {
            $t1 = (string) get_user_meta($u1_id, 'user_type', true);
        }
        if (empty($t1)) {
            $t1 = 'free';
        }

        $t2 = is_array($p2) ? ($p2['user_type'] ?? '') : '';
        if (empty($t2)) {
            $t2 = (string) $wpdb->get_var($wpdb->prepare("SELECT user_type FROM {$pool_table} WHERE user_id = %d", $u2_id));
        }
        if (empty($t2)) {
            $t2 = (string) get_user_meta($u2_id, 'user_type', true);
        }
        if (empty($t2)) {
            $t2 = 'free';
        }

        if (!in_array($t1, ['free', 'event'], true)) {
            $this->decrement_quota($u1_id);
        }
        if (!in_array($t2, ['free', 'event'], true)) {
            $this->decrement_quota($u2_id);
        }

        return [
            'success'  => true,
            'message'  => sprintf(__('Match #%d approval cancelled and reverted to pending review. Member quotas restored.', 'matchmaker'), $match_id),
            'match_id' => $match_id,
            'u1_id'    => $u1_id,
            'u2_id'    => $u2_id,
        ];
    }

    /**
     * Reset a rejected, admin-rejected, or expired match back to pending review status.
     *
     * @param int $match_id Match record ID.
     * @param int $admin_id The admin user ID performing the reset.
     * @return array<string, mixed> Result array with success flag, message, match_id, u1_id, u2_id.
     */
    public function reset_match_to_pending(int $match_id, int $admin_id): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        $match = $this->find_match_by_id($match_id);
        if (!$match) {
            return ['success' => false, 'message' => __('Match record not found.', 'matchmaker')];
        }

        $prev_status = (string) ($match['status'] ?? 'unknown');
        if (!in_array($prev_status, ['rejected', 'admin_rejected', 'expired'], true)) {
            return [
                'success' => false,
                'message' => sprintf(__('Only rejected or expired matches can be reset to pending. Current status: %s.', 'matchmaker'), $prev_status),
            ];
        }

        $u1_id = (int) $match['user_one_id'];
        $u2_id = (int) $match['user_two_id'];

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = 'pending_review',
                 approved_by = NULL,
                 approved_at = NULL,
                 user_one_response = 'pending',
                 user_two_response = 'pending',
                 user_one_rejection_reason = NULL,
                 user_two_rejection_reason = NULL,
                 updated_at = %s
             WHERE id = %d",
            current_time('mysql'),
            $match_id
        ));

        if ($updated === false) {
            return ['success' => false, 'message' => __('Database error while resetting match.', 'matchmaker')];
        }

        // Dismiss unread notifications for this match
        $this->dismiss_notifications_for_match($match_id);

        // Synchronize / recalculate quota for both members
        $this->recalculate_user_quota($u1_id);
        $this->recalculate_user_quota($u2_id);

        $this->log_event(
            'match_lifecycle',
            'admin_reset_pending',
            sprintf(__('Match #%d Reset to Pending Review', 'matchmaker'), $match_id),
            sprintf(__('Admin #%d reset match #%d back to pending review status (previous status: %s).', 'matchmaker'), $admin_id, $match_id, $prev_status),
            ['match_id' => $match_id, 'admin_id' => $admin_id, 'prev_status' => $prev_status],
            $match_id,
            $admin_id,
            null,
            'info'
        );

        \Matchmaker\Service\FileLoggerService::info(
            'Match #' . $match_id . ' reset to pending review by admin #' . $admin_id . ' (prev_status: ' . $prev_status . ').',
            ['match_id' => $match_id, 'admin_id' => $admin_id, 'prev_status' => $prev_status],
            'repository'
        );

        return [
            'success'  => true,
            'message'  => sprintf(__('Match #%d has been reset to pending review.', 'matchmaker'), $match_id),
            'match_id' => $match_id,
            'u1_id'    => $u1_id,
            'u2_id'    => $u2_id,
        ];
    }

    /**
     * Get match statistics for a user's portal dashboard.
     *
     * @param int $user_id WordPress user ID.
     * @return array<string, int> Stats: received_this_term, days_remaining, total_accepted.
     */
    public function get_match_stats(int $user_id): array
    {
        global $wpdb;
        $table       = $wpdb->prefix . 'matches';
        $cycle       = $this->get_user_subscription_cycle($user_id);
        $cycle_start = $cycle['start_date'];

        // 1. Count of matches received this term/cycle (using monthly quota count: approved / delivered matches)
        $received_this_term = $this->maybe_reset_monthly_quota($user_id);

        // Self-heal: If quota count is 0 but an active approved or mutual match exists, recalculate
        if ($received_this_term === 0) {
            $has_active = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND status IN ('approved', 'matched')",
                $user_id, $user_id
            ));
            if ($has_active > 0) {
                $received_this_term = $this->recalculate_user_quota($user_id);
            }
        }

        // 2. Remaining days to respond to current active approved match
        $active_row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, user_one_id, user_two_id, user_one_response, user_two_response, approved_at, updated_at, created_at
                 FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND status = 'approved'
                 ORDER BY created_at DESC LIMIT 1",
                $user_id, $user_id
            ),
            ARRAY_A
        );

        $days_remaining = 0;
        if ($active_row) {
            $expiry_days    = $this->get_match_expiry_days();
            $ref_date       = !empty($active_row['approved_at']) ? $active_row['approved_at'] : (!empty($active_row['created_at']) ? $active_row['created_at'] : $active_row['updated_at']);
            $deadline       = strtotime($ref_date . ' +' . $expiry_days . ' days');
            $days_remaining = max(0, (int) ceil(($deadline - current_time('timestamp')) / DAY_IN_SECONDS));
        }

        // 3. Count of total matches accepted by the user in the current subscription cycle
        $total_accepted = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE (
                    (user_one_id = %d AND user_one_response IN ('accepted', 'accept'))
                    OR (user_two_id = %d AND user_two_response IN ('accepted', 'accept'))
                    OR ((user_one_id = %d OR user_two_id = %d) AND status = 'matched')
                 )
                 AND (
                    status = 'matched'
                    OR COALESCE(NULLIF(updated_at, '0000-00-00 00:00:00'), NULLIF(approved_at, '0000-00-00 00:00:00'), created_at) >= %s
                 )",
                $user_id, $user_id, $user_id, $user_id, $cycle_start
            )
        );

        return [
            'received_this_term' => $received_this_term,
            'days_remaining'     => $days_remaining,
            'total_accepted'     => $total_accepted,
        ];
    }

    /**
     * Get the last match run timestamp for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return int|null Unix timestamp or null if never run.
     */
    public function get_last_match_run(int $user_id): ?int
    {
        $val = get_user_meta($user_id, 'mm_last_match_run', true);
        return $val ? (int) $val : null;
    }

    /**
     * Record the current time as the last match run for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function set_last_match_run(int $user_id): void
    {
        update_user_meta($user_id, 'mm_last_match_run', current_time('timestamp'));
    }

    // =========================================================================
    // NOTIFICATION METHODS (wp_matchmaker_notifications)
    // =========================================================================

    /**
     * Insert a new notification record into the database.
     *
     * @param int    $user_id  Recipient user ID.
     * @param int    $match_id Related match ID.
     * @param string $type     Notification type slug.
     * @param string $title    Short notification title.
     * @param string $message  Full notification message.
     * @return void
     */
    public function create_notification(int $user_id, int $match_id, string $type, string $title, string $message): void
    {
        if ($user_id <= 0 || $match_id <= 0) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_notifications';

        $wpdb->insert(
            $table,
            [
                'user_id'    => $user_id,
                'match_id'   => $match_id,
                'type'       => sanitize_key($type),
                'title'      => sanitize_text_field($title),
                'message'    => sanitize_textarea_field($message),
                'is_read'    => 0,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%d', '%s']
        );

        $this->flush_unread_transient($user_id);
    }

    /**
     * Dismiss / mark read all notifications for a specific match (e.g. stale match_approved alerts).
     *
     * @param int         $match_id The match ID.
     * @param string|null $type     Optional specific notification type (e.g. 'match_approved').
     * @return void
     */
    public function dismiss_notifications_for_match(int $match_id, ?string $type = null): void
    {
        if ($match_id <= 0) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_notifications';

        if (!empty($type)) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET is_read = 1 WHERE match_id = %d AND type = %s",
                    $match_id,
                    $type
                )
            );
        } else {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET is_read = 1 WHERE match_id = %d",
                    $match_id
                )
            );
        }
    }

    /**
     * Count unread notifications for a user (with 15s transient caching).
     *
     * @param int $user_id WordPress user ID.
     * @return int Unread count.
     */
    public function get_unread_count(int $user_id): int
    {
        if ($user_id <= 0) {
            return 0;
        }

        $transient_key = "mm_unread_count_{$user_id}";
        $cached = get_transient($transient_key);

        if ($cached !== false) {
            return (int) $cached;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_notifications';

        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_read = 0",
                $user_id
            )
        );

        set_transient($transient_key, $count, 15);
        return $count;
    }

    /**
     * Mark all unread notifications as read for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function mark_notifications_read(int $user_id): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_notifications';

        $wpdb->update(
            $table,
            ['is_read' => 1],
            ['user_id' => $user_id, 'is_read' => 0],
            ['%d'],
            ['%d', '%d']
        );

        $this->flush_unread_transient($user_id);
    }

    /**
     * Flush the cached unread count transient for a user.
     *
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function flush_unread_transient(int $user_id): void
    {
        if ($user_id > 0) {
            delete_transient("mm_unread_count_{$user_id}");
        }
    }

    /**
     * Check whether a user has a currently matched, non-archived record.
     */
    public function has_active_mutual_match(int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matches';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE (user_one_id = %d OR user_two_id = %d) AND status = 'matched'",
            $user_id,
            $user_id
        )) > 0;
    }

    /**
     * Check if a user has a mutual match or a recently archived match in the current subscription cycle.
     *
     * @param int $user_id WordPress user ID.
     * @return bool True if a qualifying mutual match exists, false otherwise.
     */
    public function has_mutual_match_this_cycle(int $user_id): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matches';
        $cycle = $this->get_user_subscription_cycle($user_id);

        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE (user_one_id = %d OR user_two_id = %d)
                   AND (
                       status = 'matched'
                       OR (status = 'archived' AND COALESCE(NULLIF(updated_at, '0000-00-00 00:00:00'), NULLIF(approved_at, '0000-00-00 00:00:00'), created_at) >= %s)
                   )",
                $user_id,
                $user_id,
                $cycle['start_date']
            )
        );

        return $count > 0;
    }

    /**
     * Check if a user has a mutually accepted match ('matched' status) in the active cycle.
     * Alias for has_mutual_match_this_cycle.
     *
     * @param int $user_id WordPress user ID.
     * @return bool True if a mutual match exists in the current cycle, false otherwise.
     */
    public function has_mutual_match_this_month(int $user_id): bool
    {
        return $this->has_mutual_match_this_cycle($user_id);
    }

    // =========================================================================
    // ENVIRONMENT MODE & TEST RESET
    // =========================================================================

    /**
     * Get the current environment mode ('test' or 'live').
     *
     * @return string
     */
    public function get_environment_mode(): string
    {
        $mode = (string) get_option('mm_environment_mode', 'live');
        return in_array($mode, ['test', 'live'], true) ? $mode : 'live';
    }

    /**
     * Check if the plugin is currently running in test mode.
     *
     * @return bool
     */
    public function is_test_mode(): bool
    {
        return $this->get_environment_mode() === 'test';
    }

    /**
     * Reset matchmaking test data (matches, notifications, logs, cycle counters).
     * Strictly preserves all user profiles in wp_matchmaking_pool and wp_users.
     *
     * @return array{matches_deleted: int, notifications_deleted: int, logs_deleted: int, profiles_preserved: int}
     */
    public function reset_test_matchmaking_data(): array
    {
        global $wpdb;

        $matches_table       = $wpdb->prefix . 'matches';
        $notifications_table = $wpdb->prefix . 'matchmaker_notifications';
        $logs_table          = $wpdb->prefix . 'matchmaker_logs';
        $pool_table          = $wpdb->prefix . 'matchmaking_pool';

        $matches_deleted       = (int) $wpdb->query("TRUNCATE TABLE {$matches_table}");
        $notifications_deleted = (int) $wpdb->query("TRUNCATE TABLE {$notifications_table}");
        $logs_deleted          = (int) $wpdb->query("TRUNCATE TABLE {$logs_table}");

        // If truncate returns false or 0, fallback to DELETE
        if ($matches_deleted === 0) {
            $matches_deleted = (int) $wpdb->query("DELETE FROM {$matches_table}");
        }
        if ($notifications_deleted === 0) {
            $notifications_deleted = (int) $wpdb->query("DELETE FROM {$notifications_table}");
        }
        if ($logs_deleted === 0) {
            $logs_deleted = (int) $wpdb->query("DELETE FROM {$logs_table}");
        }

        // Reset cycle counters and match run timestamps in usermeta
        $usermeta_table = !empty($wpdb->usermeta) ? $wpdb->usermeta : ($wpdb->prefix . 'usermeta');
        $wpdb->query("DELETE FROM {$usermeta_table} WHERE meta_key IN ('cycle_matches_count', 'mm_cycle_matches_count', 'mm_last_match_run')");

        // Preserve count from pool
        $profiles_preserved = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$pool_table}");

        // Log this reset event into the fresh logs table
        $this->log_event(
            'match_lifecycle',
            'test_data_reset',
            __('Test Mode Data Reset Executed', 'matchmaker'),
            sprintf(__('Cleared all match pairs, notifications, and logs. Preserved %d candidate profiles.', 'matchmaker'), $profiles_preserved),
            [
                'admin_user_id'      => get_current_user_id(),
                'profiles_preserved' => $profiles_preserved,
                'reset_at'           => current_time('mysql'),
            ],
            null,
            get_current_user_id(),
            null,
            'warning'
        );

        return [
            'matches_deleted'       => $matches_deleted,
            'notifications_deleted' => $notifications_deleted,
            'logs_deleted'          => $logs_deleted,
            'profiles_preserved'    => $profiles_preserved,
        ];
    }

    // =========================================================================
    // STRUCTURED LOGGING CRUD
    // =========================================================================

    /**
     * Log a matchmaking or notification event into wp_matchmaker_logs.
     *
     * @param string      $log_type     Type: 'match_lifecycle', 'match_engine', 'notification', 'email'.
     * @param string      $event_type   Event identifier (e.g. 'match_created', 'admin_approved', 'email_sent').
     * @param string      $title        Human-readable title.
     * @param string|null $message      Description or rendered message.
     * @param array|null  $details      Additional metadata array to be JSON-encoded.
     * @param int|null    $reference_id Match ID or target entity ID.
     * @param int|null    $user_id      Subject user ID.
     * @param string|null $recipient    Recipient email / identifier.
     * @param string      $status       'info', 'success', 'warning', 'error'.
     * @return int Log ID inserted.
     */
    public function log_event(
        string $log_type,
        string $event_type,
        string $title,
        ?string $message = null,
        ?array $details = null,
        ?int $reference_id = null,
        ?int $user_id = null,
        ?string $recipient = null,
        string $status = 'info'
    ): int {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_logs';

        $json_str = null;
        if ($details !== null) {
            $json_str = function_exists('wp_json_encode') ? wp_json_encode($details) : json_encode($details);
        }

        $data = [
            'log_type'     => $log_type,
            'event_type'   => $event_type,
            'title'        => $title,
            'message'      => $message,
            'details_json' => $json_str,
            'reference_id' => $reference_id,
            'user_id'      => $user_id,
            'recipient'    => $recipient,
            'status'       => $status,
            'created_at'   => current_time('mysql'),
        ];

        $format = ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s'];

        $inserted = $wpdb->insert($table, $data, $format);

        // Stream event to file-based logs (info.log and error.log)
        if (class_exists(\Matchmaker\Service\FileLoggerService::class)) {
            $context_data = is_array($details) ? $details : [];
            if ($reference_id !== null) {
                $context_data['reference_id'] = $reference_id;
            }
            if ($user_id !== null) {
                $context_data['user_id'] = $user_id;
            }
            if ($recipient !== null) {
                $context_data['recipient'] = $recipient;
            }

            $log_msg = "[{$log_type}:{$event_type}] {$title}" . ($message ? " - {$message}" : "");

            if ($status === 'error') {
                \Matchmaker\Service\FileLoggerService::error($log_msg, $context_data, $log_type);
            } elseif ($status === 'warning') {
                \Matchmaker\Service\FileLoggerService::warning($log_msg, $context_data, $log_type);
            } else {
                \Matchmaker\Service\FileLoggerService::info($log_msg, $context_data, $log_type);
            }
        }

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Retrieve paginated logs with optional filtering.
     *
     * @param string      $log_type   Filter by type ('match_lifecycle', 'match_engine', 'notification', 'email' or comma-separated / empty for all).
     * @param int         $limit      Number of rows to fetch.
     * @param int         $offset     Offset for pagination.
     * @param string|null $search     Search term in title, message, recipient.
     * @param string|null $event_type Filter by specific event_type.
     * @return array<int, array<string, mixed>>
     */
    public function get_logs(
        string $log_type = '',
        int $limit = 50,
        int $offset = 0,
        ?string $search = null,
        ?string $event_type = null
    ): array {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_logs';

        $where = [];
        $args  = [];

        if (!empty($log_type)) {
            $types = array_filter(array_map('trim', explode(',', $log_type)));
            if (!empty($types)) {
                $placeholders = implode(',', array_fill(0, count($types), '%s'));
                $where[] = "log_type IN ({$placeholders})";
                foreach ($types as $t) {
                    $args[] = $t;
                }
            }
        }

        if (!empty($event_type)) {
            $where[] = 'event_type = %s';
            $args[]  = $event_type;
        }

        if (!empty($search)) {
            $like = '%' . $wpdb->esc_like(trim($search)) . '%';
            $where[] = '(title LIKE %s OR message LIKE %s OR recipient LIKE %s)';
            $args[]  = $like;
            $args[]  = $like;
            $args[]  = $like;
        }

        $sql = "SELECT * FROM {$table}";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY id DESC LIMIT %d OFFSET %d';
        $args[] = max(1, $limit);
        $args[] = max(0, $offset);

        $prepared = !empty($args) ? $wpdb->prepare($sql, $args) : $sql;
        $results  = $wpdb->get_results($prepared, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Get count of logs matching criteria.
     *
     * @param string      $log_type   Filter by type.
     * @param string|null $search     Search term.
     * @param string|null $event_type Filter by event type.
     * @return int
     */
    public function get_logs_count(
        string $log_type = '',
        ?string $search = null,
        ?string $event_type = null
    ): int {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_logs';

        $where = [];
        $args  = [];

        if (!empty($log_type)) {
            $types = array_filter(array_map('trim', explode(',', $log_type)));
            if (!empty($types)) {
                $placeholders = implode(',', array_fill(0, count($types), '%s'));
                $where[] = "log_type IN ({$placeholders})";
                foreach ($types as $t) {
                    $args[] = $t;
                }
            }
        }

        if (!empty($event_type)) {
            $where[] = 'event_type = %s';
            $args[]  = $event_type;
        }

        if (!empty($search)) {
            $like = '%' . $wpdb->esc_like(trim($search)) . '%';
            $where[] = '(title LIKE %s OR message LIKE %s OR recipient LIKE %s)';
            $args[]  = $like;
            $args[]  = $like;
            $args[]  = $like;
        }

        $sql = "SELECT COUNT(*) FROM {$table}";
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $prepared = !empty($args) ? $wpdb->prepare($sql, $args) : $sql;
        return (int) $wpdb->get_var($prepared);
    }

    /**
     * Get a single log record by ID.
     *
     * @param int $log_id Log ID.
     * @return array<string, mixed>|null
     */
    public function get_log_by_id(int $log_id): ?array
    {
        if ($log_id <= 0) {
            return null;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_logs';
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $log_id), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    // =========================================================================
    // EVENT CLICK TRACKING METHODS
    // =========================================================================

    /**
     * Record or increment a "Join Event" click for a user on a given event.
     *
     * @param int $event_id Event post ID.
     * @param int $user_id  WordPress user ID.
     * @return bool True on success, false on failure.
     */
    public function record_event_click(int $event_id, int $user_id): bool
    {
        if ($event_id <= 0 || $user_id <= 0) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_event_clicks';
        $now   = gmdate('Y-m-d H:i:s');

        $sql = "INSERT INTO {$table} (event_id, user_id, click_count, first_clicked_at, last_clicked_at)
                VALUES (%d, %d, 1, %s, %s)
                ON DUPLICATE KEY UPDATE click_count = click_count + 1, last_clicked_at = %s";

        $result = $wpdb->query($wpdb->prepare($sql, $event_id, $user_id, $now, $now, $now));

        return $result !== false;
    }

    /**
     * Get aggregated click summary for all events.
     *
     * @return array<int, array<string, mixed>> List of events with click counts and unique users.
     */
    public function get_events_click_summary(): array
    {
        global $wpdb;
        $clicks_table = $wpdb->prefix . 'matchmaker_event_clicks';
        $posts_table  = !empty($wpdb->posts) ? $wpdb->posts : ($wpdb->prefix . 'posts');

        $sql = "SELECT c.event_id,
                       COALESCE(p.post_title, CONCAT('Event #', c.event_id)) AS event_title,
                       p.post_date AS event_date,
                       p.post_status AS event_status,
                       SUM(c.click_count) AS total_clicks,
                       COUNT(DISTINCT c.user_id) AS unique_users,
                       MIN(c.first_clicked_at) AS first_clicked_at,
                       MAX(c.last_clicked_at) AS last_clicked_at
                FROM {$clicks_table} c
                LEFT JOIN {$posts_table} p ON p.ID = c.event_id
                GROUP BY c.event_id, p.post_title, p.post_date, p.post_status
                ORDER BY last_clicked_at DESC";

        $rows = $wpdb->get_results($sql, ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Get detailed list of users who clicked "Join Event" for a specific event.
     *
     * @param int $event_id Event post ID.
     * @return array<int, array<string, mixed>>
     */
    public function get_event_click_details(int $event_id): array
    {
        if ($event_id <= 0) {
            return [];
        }

        global $wpdb;
        $clicks_table = $wpdb->prefix . 'matchmaker_event_clicks';
        $users_table  = $wpdb->users;
        $pool_table   = $wpdb->prefix . 'matchmaking_pool';

        $sql = "SELECT c.id,
                       c.event_id,
                       c.user_id,
                       c.click_count,
                       c.first_clicked_at,
                       c.last_clicked_at,
                       u.user_login,
                       u.user_email,
                       u.display_name,
                       pool.user_type,
                       pool.gender,
                       pool.country,
                       pool.city
                FROM {$clicks_table} c
                LEFT JOIN {$users_table} u ON u.ID = c.user_id
                LEFT JOIN {$pool_table} pool ON pool.user_id = c.user_id
                WHERE c.event_id = %d
                ORDER BY c.last_clicked_at DESC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, $event_id), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as &$row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0) {
                $phone = (string) (get_user_meta($uid, 'phone_number', true) 
                    ?: get_user_meta($uid, 'billing_phone', true) 
                    ?: get_user_meta($uid, 'phone', true) 
                    ?: '');
                $row['phone'] = $phone;

                $first_name = (string) get_user_meta($uid, 'first_name', true);
                $last_name  = (string) get_user_meta($uid, 'last_name', true);
                $full_name  = trim("{$first_name} {$last_name}");
                $row['full_name'] = !empty($full_name) ? $full_name : ((string) ($row['display_name'] ?: $row['user_login'] ?: "User #{$uid}"));
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Get click count for a specific user and event.
     *
     * @param int $event_id Event post ID.
     * @param int $user_id  WordPress user ID.
     * @return int Total clicks for this user on this event.
     */
    public function get_event_click_count_for_user(int $event_id, int $user_id): int
    {
        if ($event_id <= 0 || $user_id <= 0) {
            return 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_event_clicks';
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT click_count FROM {$table} WHERE event_id = %d AND user_id = %d",
                $event_id,
                $user_id
            )
        );

        return (int) ($count ?: 0);
    }

    // =========================================================================
    // WAITING LIST CRUD
    // =========================================================================

    /**
     * Insert or update a waiting list entry (unique on email + level_id).
     *
     * @param string   $first_name
     * @param string   $last_name
     * @param string   $email
     * @param int      $level_id
     * @param string   $level_name
     * @param string   $checkout_url
     * @param int|null $user_id
     * @return int|false Entry ID or false on failure.
     */
    public function upsert_waiting_list_entry(
        string $first_name,
        string $last_name,
        string $email,
        int $level_id,
        string $level_name,
        string $checkout_url,
        ?int $user_id = null
    ): int|false {
        $email = strtolower(trim($email));
        if ($email === '') {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_waiting_list';
        $now   = gmdate('Y-m-d H:i:s');

        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE email = %s AND level_id = %d LIMIT 1",
                $email,
                max(0, $level_id)
            )
        );

        if ($existing_id) {
            $data = [
                'first_name'   => $first_name,
                'last_name'    => $last_name,
                'level_name'   => $level_name,
                'checkout_url' => $checkout_url,
                'updated_at'   => $now,
            ];
            if ($user_id !== null && $user_id > 0) {
                $data['user_id'] = $user_id;
            }
            $wpdb->update($table, $data, ['id' => (int) $existing_id]);
            return (int) $existing_id;
        }

        $inserted = $wpdb->insert(
            $table,
            [
                'first_name'   => $first_name,
                'last_name'    => $last_name,
                'email'        => $email,
                'level_id'     => max(0, $level_id),
                'level_name'   => $level_name,
                'checkout_url' => $checkout_url,
                'user_id'      => ($user_id !== null && $user_id > 0) ? $user_id : null,
                'status'       => 'waiting',
                'created_at'   => $now,
                'updated_at'   => $now,
            ]
        );

        return $inserted !== false ? (int) $wpdb->insert_id : false;
    }

    /**
     * Build shared WHERE clause + params for waiting list queries.
     *
     * @param array<string, mixed> $args
     * @return array{where: string, params: array<int, mixed>}
     */
    private function build_waiting_list_where(array $args): array
    {
        global $wpdb;
        $clauses = ['1=1'];
        $params  = [];

        $status = (string) ($args['status'] ?? '');
        if (in_array($status, ['waiting', 'notified', 'converted'], true)) {
            $clauses[] = 'w.status = %s';
            $params[]  = $status;
        }

        if (isset($args['level_id']) && $args['level_id'] !== '' && (int) $args['level_id'] >= 0) {
            $clauses[] = 'w.level_id = %d';
            $params[]  = (int) $args['level_id'];
        }

        $visitor_type = (string) ($args['visitor_type'] ?? '');
        if ($visitor_type === 'existing') {
            $clauses[] = 'w.user_id IS NOT NULL AND w.user_id > 0';
        } elseif ($visitor_type === 'new') {
            $clauses[] = '(w.user_id IS NULL OR w.user_id = 0)';
        }

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $like      = '%' . $wpdb->esc_like($search) . '%';
            $clauses[] = '(w.first_name LIKE %s OR w.last_name LIKE %s OR w.email LIKE %s OR w.level_name LIKE %s)';
            $params[]  = $like;
            $params[]  = $like;
            $params[]  = $like;
            $params[]  = $like;
        }

        return [
            'where'  => implode(' AND ', $clauses),
            'params' => $params,
        ];
    }

    /**
     * Get filtered waiting list entries joined with WP user & pool metadata.
     *
     * @param array<string, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    public function get_waiting_list_entries(array $args = []): array
    {
        global $wpdb;
        $table      = $wpdb->prefix . 'matchmaker_waiting_list';
        $pool_table = $wpdb->prefix . 'matchmaking_pool';
        $users_join = !empty($wpdb->users) ? "LEFT JOIN {$wpdb->users} u ON u.ID = w.user_id" : '';
        $users_cols = !empty($wpdb->users) ? ', u.display_name AS wp_display_name' : '';

        $built  = $this->build_waiting_list_where($args);
        $where  = $built['where'];
        $params = $built['params'];

        $limit  = max(1, (int) ($args['limit'] ?? 50));
        $offset = max(0, (int) ($args['offset'] ?? 0));

        $sql = "SELECT w.*, pool.user_type AS pool_user_type{$users_cols}
                FROM {$table} w
                LEFT JOIN {$pool_table} pool ON pool.user_id = w.user_id
                {$users_join}
                WHERE {$where}
                ORDER BY w.created_at DESC, w.id DESC
                LIMIT %d OFFSET %d";

        $params[] = $limit;
        $params[] = $offset;

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Count waiting list entries matching filter criteria.
     *
     * @param array<string, mixed> $args
     * @return int
     */
    public function count_waiting_list_entries(array $args = []): int
    {
        global $wpdb;
        $table  = $wpdb->prefix . 'matchmaker_waiting_list';
        $built  = $this->build_waiting_list_where($args);
        $sql    = "SELECT COUNT(*) FROM {$table} w WHERE {$built['where']}";

        if (!empty($built['params'])) {
            $sql = $wpdb->prepare($sql, $built['params']);
        }

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Get waiting list summary counts.
     *
     * @return array<string, int>
     */
    public function get_waiting_list_stats(): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_waiting_list';

        $row = $wpdb->get_row(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN status = 'notified' THEN 1 ELSE 0 END) AS notified,
                SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
                SUM(CASE WHEN user_id IS NOT NULL AND user_id > 0 THEN 1 ELSE 0 END) AS existing_users,
                SUM(CASE WHEN user_id IS NULL OR user_id = 0 THEN 1 ELSE 0 END) AS new_visitors
             FROM {$table}",
            ARRAY_A
        );

        return [
            'total'          => (int) ($row['total'] ?? 0),
            'waiting'        => (int) ($row['waiting'] ?? 0),
            'notified'       => (int) ($row['notified'] ?? 0),
            'converted'      => (int) ($row['converted'] ?? 0),
            'existing_users' => (int) ($row['existing_users'] ?? 0),
            'new_visitors'   => (int) ($row['new_visitors'] ?? 0),
        ];
    }

    /**
     * Fetch waiting list rows by explicit IDs.
     *
     * @param array<int, int|string> $ids
     * @return array<int, array<string, mixed>>
     */
    public function get_waiting_list_entries_by_ids(array $ids): array
    {
        $clean_ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (empty($clean_ids)) {
            return [];
        }

        global $wpdb;
        $table        = $wpdb->prefix . 'matchmaker_waiting_list';
        $placeholders = implode(',', array_fill(0, count($clean_ids), '%d'));
        $sql          = $wpdb->prepare("SELECT * FROM {$table} WHERE id IN ({$placeholders})", $clean_ids);
        $rows         = $wpdb->get_results($sql, ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Mark waiting list entries as notified.
     *
     * @param array<int, int|string> $ids
     * @return int Number of updated rows.
     */
    public function mark_waiting_list_notified(array $ids): int
    {
        $clean_ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (empty($clean_ids)) {
            return 0;
        }

        global $wpdb;
        $table        = $wpdb->prefix . 'matchmaker_waiting_list';
        $now          = gmdate('Y-m-d H:i:s');
        $placeholders = implode(',', array_fill(0, count($clean_ids), '%d'));
        $params       = array_merge([$now, $now], $clean_ids);

        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET status = CASE WHEN status = 'converted' THEN 'converted' ELSE 'notified' END,
                     notified_at = %s,
                     updated_at = %s
                 WHERE id IN ({$placeholders})",
                $params
            )
        );

        return $updated !== false ? (int) $updated : 0;
    }

    /**
     * Link waiting list entries to a WordPress user ID by email, and optionally mark converted for a level.
     *
     * @param string $email
     * @param int    $user_id
     * @param int    $converted_level_id Optional level ID that was just checked out.
     * @return int Number of affected rows.
     */
    public function link_waiting_list_user_by_email(string $email, int $user_id, int $converted_level_id = 0): int
    {
        $email = strtolower(trim($email));
        if ($email === '' || $user_id <= 0) {
            return 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_waiting_list';
        $now   = gmdate('Y-m-d H:i:s');

        $affected = (int) $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET user_id = %d, updated_at = %s WHERE email = %s AND (user_id IS NULL OR user_id = 0)",
                $user_id,
                $now,
                $email
            )
        );

        if ($converted_level_id > 0) {
            $affected += (int) $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET user_id = %d, status = 'converted', updated_at = %s WHERE email = %s AND (level_id = %d OR level_id = 0)",
                    $user_id,
                    $now,
                    $email,
                    $converted_level_id
                )
            );
        }

        return $affected;
    }

    /**
     * Delete a single waiting list entry by ID.
     *
     * @param int $id
     * @return bool
     */
    public function delete_waiting_list_entry(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        global $wpdb;
        $table   = $wpdb->prefix . 'matchmaker_waiting_list';
        $deleted = $wpdb->delete($table, ['id' => $id], ['%d']);

        return $deleted !== false && $deleted > 0;
    }

    // =========================================================================
    // SMS LOGS CRUD
    // =========================================================================

    /**
     * Insert a new outbound SMS log record.
     *
     * @param array<string, mixed> $data
     * @return int|false Inserted row ID or false on failure.
     */
    public function insert_sms_log(array $data): int|false
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_sms_logs';
        $now   = gmdate('Y-m-d H:i:s');

        $inserted = $wpdb->insert(
            $table,
            [
                'campaign_id'   => !empty($data['campaign_id']) ? (string) $data['campaign_id'] : null,
                'user_id'       => !empty($data['user_id']) ? (int) $data['user_id'] : null,
                'to_number'     => (string) ($data['to_number'] ?? ''),
                'from_number'   => (string) ($data['from_number'] ?? ''),
                'message_type'  => (string) ($data['message_type'] ?? 'custom'),
                'body'          => (string) ($data['body'] ?? ''),
                'twilio_sid'    => !empty($data['twilio_sid']) ? (string) $data['twilio_sid'] : null,
                'status'        => in_array(($data['status'] ?? 'queued'), ['queued', 'sent', 'delivered', 'failed'], true) ? (string) $data['status'] : 'queued',
                'error_code'    => !empty($data['error_code']) ? (string) $data['error_code'] : null,
                'error_message' => !empty($data['error_message']) ? (string) $data['error_message'] : null,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]
        );

        return $inserted !== false ? (int) $wpdb->insert_id : false;
    }

    /**
     * Update an SMS log row by ID.
     *
     * @param int                  $log_id
     * @param array<string, mixed> $data
     * @return bool
     */
    public function update_sms_log(int $log_id, array $data): bool
    {
        if ($log_id <= 0 || empty($data)) {
            return false;
        }
        global $wpdb;
        $table              = $wpdb->prefix . 'matchmaker_sms_logs';
        $data['updated_at'] = gmdate('Y-m-d H:i:s');
        $updated            = $wpdb->update($table, $data, ['id' => $log_id]);

        return $updated !== false;
    }

    /**
     * Update SMS log delivery status by Twilio Message SID (for StatusCallback webhook).
     *
     * @param string      $sid
     * @param string      $status
     * @param string|null $error_code
     * @param string|null $error_message
     * @return bool
     */
    public function update_sms_log_by_sid(string $sid, string $status, ?string $error_code = null, ?string $error_message = null): bool
    {
        $sid = trim($sid);
        if ($sid === '' || !in_array($status, ['queued', 'sent', 'delivered', 'failed'], true)) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_sms_logs';
        $data  = [
            'status'     => $status,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        if ($error_code !== null) {
            $data['error_code'] = $error_code;
        }
        if ($error_message !== null) {
            $data['error_message'] = $error_message;
        }

        $updated = $wpdb->update($table, $data, ['twilio_sid' => $sid]);
        return $updated !== false;
    }

    /**
     * Build shared WHERE clause + params for SMS log queries.
     *
     * @param array<string, mixed> $args
     * @return array{where: string, params: array<int, mixed>}
     */
    private function build_sms_logs_where(array $args): array
    {
        global $wpdb;
        $clauses = ['1=1'];
        $params  = [];

        $status = (string) ($args['status'] ?? '');
        if (in_array($status, ['queued', 'sent', 'delivered', 'failed'], true)) {
            $clauses[] = 's.status = %s';
            $params[]  = $status;
        }

        $msg_type = trim((string) ($args['message_type'] ?? ''));
        if ($msg_type !== '') {
            $clauses[] = 's.message_type = %s';
            $params[]  = $msg_type;
        }

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $like      = '%' . $wpdb->esc_like($search) . '%';
            $clauses[] = '(s.to_number LIKE %s OR s.body LIKE %s OR s.twilio_sid LIKE %s OR s.error_message LIKE %s)';
            $params[]  = $like;
            $params[]  = $like;
            $params[]  = $like;
            $params[]  = $like;
        }

        return [
            'where'  => implode(' AND ', $clauses),
            'params' => $params,
        ];
    }

    /**
     * Fetch filtered SMS log rows.
     *
     * @param array<string, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    public function get_sms_logs(array $args = []): array
    {
        global $wpdb;
        $table  = $wpdb->prefix . 'matchmaker_sms_logs';
        $built  = $this->build_sms_logs_where($args);
        $params = $built['params'];

        $limit  = max(1, (int) ($args['limit'] ?? 30));
        $offset = max(0, (int) ($args['offset'] ?? 0));

        $sql      = "SELECT s.* FROM {$table} s WHERE {$built['where']} ORDER BY s.created_at DESC, s.id DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Count SMS log rows matching filter criteria.
     *
     * @param array<string, mixed> $args
     * @return int
     */
    public function count_sms_logs(array $args = []): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_sms_logs';
        $built = $this->build_sms_logs_where($args);
        $sql   = "SELECT COUNT(*) FROM {$table} s WHERE {$built['where']}";

        if (!empty($built['params'])) {
            $sql = $wpdb->prepare($sql, $built['params']);
        }

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Get SMS delivery summary statistics.
     *
     * @return array<string, int>
     */
    public function get_sms_stats(): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'matchmaker_sms_logs';
        $row   = $wpdb->get_row(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed
             FROM {$table}",
            ARRAY_A
        );

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'sent'      => (int) ($row['sent'] ?? 0),
            'delivered' => (int) ($row['delivered'] ?? 0),
            'queued'    => (int) ($row['queued'] ?? 0),
            'failed'    => (int) ($row['failed'] ?? 0),
        ];
    }
}
