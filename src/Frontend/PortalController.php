<?php
declare(strict_types=1);

namespace Matchmaker\Frontend;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PortalController
 *
 * Handles the unified member portal shortcode [matchmaker_member_portal],
 * tab navigation, interactive match flow rendering, and AJAX match actions.
 *
 * @package Matchmaker\Frontend
 * @since   2.0.0
 */
class PortalController
{
    private static ?self $instance = null;

    /**
     * Get singleton instance
     *
     * @return self
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_shortcode('matchmaker_member_portal', [$this, 'render_portal']);
        add_shortcode('az_profile',                [$this, 'render_portal']); // Backward-compatibility alias
        add_shortcode('matchmaker_services_grid',  [$this, 'render_services_grid']);
        add_shortcode('az_services_grid',          [$this, 'render_services_grid']); // Alias
        add_shortcode('matchmaker_services',       [$this, 'render_services_grid']); // Alias
        add_shortcode('matchmaker_profile_photo',  [$this, 'render_profile_photo']);
        add_shortcode('az_profile_photo',          [$this, 'render_profile_photo']); // Alias
        add_shortcode('matchmaker_photo',          [$this, 'render_profile_photo']); // Alias

        // AJAX handlers matching member-portal.js action names
        add_action('wp_ajax_mm_submit_match_response', [$this, 'handle_ajax_match_response']);
        add_action('wp_ajax_mm_reload_tab_content',    [$this, 'handle_ajax_reload_tab']);
        add_action('wp_ajax_mm_portal_action',         [$this, 'handle_ajax_portal_action']);
        add_action('wp_ajax_mm_track_event_click',     [$this, 'handle_ajax_track_event_click']);

        // Conditional asset enqueue
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_assets']);
    }

    /**
     * Enqueue assets for portal (member-portal.css and member-portal.js)
     *
     * @return void
     */
    public function maybe_enqueue_assets(): void
    {
        global $post;

        $dashboard_id = (int) get_option('mm_page_dashboard_id', 0);
        $is_dashboard = ($dashboard_id > 0 && function_exists('is_page') && is_page($dashboard_id));
        $has_shortcode = is_a($post, 'WP_Post') && (
            has_shortcode($post->post_content, 'matchmaker_member_portal') ||
            has_shortcode($post->post_content, 'az_profile') ||
            has_shortcode($post->post_content, 'matchmaker_services_grid') ||
            has_shortcode($post->post_content, 'az_services_grid') ||
            has_shortcode($post->post_content, 'matchmaker_services') ||
            has_shortcode($post->post_content, 'matchmaker_profile_photo') ||
            has_shortcode($post->post_content, 'az_profile_photo') ||
            has_shortcode($post->post_content, 'matchmaker_photo')
        );

        if (!$is_dashboard && !$has_shortcode) {
            return;
        }

        $this->enqueue_portal_assets();
    }

    /**
     * Directly enqueue portal CSS & JS assets.
     *
     * @return void
     */
    public function enqueue_portal_assets(): void
    {
        $plugin_url = defined('MM_URL') ? MM_URL : plugin_dir_url(dirname(__FILE__, 3));
        $js_file    = dirname(__DIR__, 2) . '/assets/js/member-portal.js';
        $css_file   = dirname(__DIR__, 2) . '/assets/css/member-portal.css';
        $base_ver   = defined('MM_VERSION') ? MM_VERSION : '2.17.0';
        $js_ver     = $base_ver . '.' . (file_exists($js_file) ? (string) filemtime($js_file) : '0');
        $css_ver    = $base_ver . '.' . (file_exists($css_file) ? (string) filemtime($css_file) : '0');

        if (!wp_style_is('mm-member-portal-styles', 'enqueued')) {
            wp_enqueue_style(
                'mm-member-portal-styles',
                $plugin_url . 'assets/css/member-portal.css',
                [],
                $css_ver
            );
        }

        if (!wp_script_is('mm-member-portal-script', 'enqueued')) {
            wp_enqueue_script(
                'mm-member-portal-script',
                $plugin_url . 'assets/js/member-portal.js',
                ['jquery', 'heartbeat'],
                $js_ver,
                true
            );

            wp_localize_script('mm-member-portal-script', 'mmPortalData', [
                'ajaxUrl'       => admin_url('admin-ajax.php'),
                'nonce'         => wp_create_nonce('mm_portal_nonce'),
                'dashboardUrl'  => home_url('/dashboard/'),
                'membershipUrl' => home_url('/membership-account/'),
            ]);
        }
    }

    /**
     * Render the single unified member portal dashboard [matchmaker_member_portal].
     *
     * @param array|string $atts
     * @return string
     */
    public function render_portal(array|string $atts = []): string
    {
        $this->enqueue_portal_assets();

        if (!is_user_logged_in()) {
            $login_url = function_exists('pmpro_url') ? pmpro_url('login') : home_url('/login/');
            return '<div class="mm-portal-wrap"><div class="az-card" style="text-align:center; padding: 48px 24px;">'
                . '<div style="font-size:42px; margin-bottom:12px;">🔒</div>'
                . '<h2 style="font-family:\'Cormorant SC\', serif; font-size:24px; font-weight:700; color:#1e293b; margin-bottom:10px;">'
                . esc_html__('Member Access Required', 'matchmaker') . '</h2>'
                . '<p style="max-width:480px; margin:0 auto 20px; color:#64748b; font-size:15px; line-height:1.6;">'
                . esc_html__('Please log in to your account to view your matchmaking portal and recommendations.', 'matchmaker') . '</p>'
                . '<a href="' . esc_url($login_url) . '" class="btn btn-primary" style="display:inline-block; padding:12px 28px; background:#CC723F; color:#fff; text-decoration:none; border-radius:8px; font-weight:600;">'
                . esc_html__('Log In to Portal →', 'matchmaker') . '</a>'
                . '</div></div>';
        }

        $user_id  = get_current_user_id();
        $user_obj = wp_get_current_user();

        // Gating: If user has active services but NO base membership, show locked profile screen
        $pmpro_sync = \Matchmaker\Core\PMProSync::instance();
        if ($pmpro_sync->has_active_one_on_one_service($user_id) && !$pmpro_sync->has_active_base_membership($user_id)) {
            return $this->render_locked_profile_screen($user_id);
        }

        // Email Verification Gating: Unverified members must enter 6-digit code
        if (class_exists('\Matchmaker\Service\EmailVerificationService')) {
            $verify_service = \Matchmaker\Service\EmailVerificationService::instance();
            if (!$verify_service->is_user_verified($user_id)) {
                return $verify_service->render_verification_screen($user_id, 'portal');
            }
        }

        $repo = \Matchmaker\Repository\MatchRepository::instance();
        
        $pool = $repo->get_user_pool($user_id);

        if (!$pool) {
            $form_url = \Matchmaker\Service\ProfileService::instance()->get_form_url();
            return '<div class="mm-portal-wrap"><div class="az-card" style="text-align:center; padding: 48px 24px;">'
                . '<div style="font-size:42px; margin-bottom:12px;">📋</div>'
                . '<h2 style="font-family:\'Cormorant SC\', serif; font-size:24px; font-weight:700; color:#1e293b; margin-bottom:10px;">'
                . esc_html__('Complete Your Questionnaire', 'matchmaker') . '</h2>'
                . '<p style="max-width:520px; margin:0 auto 20px; color:#64748b; font-size:15px; line-height:1.6;">'
                . esc_html__('Your matchmaking profile has not been completed yet. Please fill out your profile questionnaire to start receiving curated matches.', 'matchmaker') . '</p>'
                . '<a href="' . esc_url($form_url) . '" class="btn btn-primary" style="display:inline-block; padding:12px 28px; background:#CC723F; color:#fff; text-decoration:none; border-radius:8px; font-weight:600;">'
                . esc_html__('Complete Questionnaire →', 'matchmaker') . '</a>'
                . '</div></div>';
        }

        // Determine user membership tier and 1-on-1 add-on status
        $user_type      = \Matchmaker\Service\ProfileService::instance()->get_user_type($user_id);
        $has_one_on_one = $repo->has_one_on_one($user_id);
        $is_premium     = in_array($user_type, ['monthly'], true);

        // Fetch meta, stats, and approved match records
        $meta          = $repo->get_meta_block($user_id);
        $stats         = $repo->get_match_stats($user_id);
        $requested_mid = isset($_GET['match_id']) ? (int) $_GET['match_id'] : (isset($_POST['match_id']) ? (int) $_POST['match_id'] : 0);
        $matches       = $repo->find_approved_matches_for_user($user_id, $requested_mid);
        $match_history = $repo->find_match_history_for_user($user_id);
        $unread_count  = \Matchmaker\Service\NotificationService::instance()->get_user_unread_count($user_id);
        $photos        = $repo->get_user_photos($user_id);
        $dashboard_url = \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();

        $data = [
            'user_id'        => $user_id,
            'user'           => $user_obj,
            'user_type'      => $user_type,
            'has_one_on_one' => $has_one_on_one,
            'is_premium'     => $is_premium,
            'pool'           => $pool,
            'matches'        => $matches,
            'match_history'  => $match_history,
            'stats'          => $stats,
            'unread_count'   => $unread_count,
            'photos'         => $photos,
            'meta'           => $meta,
            'dashboard_url'  => $dashboard_url,
            'repo'           => $repo,
        ];

        ob_start();
        extract($data);
        include __DIR__ . '/../View/frontend/portal/portal.php';
        return (string) ob_get_clean();
    }

    /**
     * AJAX handler for submitting match response (Accept / Decline) sent by member-portal.js
     *
     * @return void
     */
    public function handle_ajax_match_response(): void
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'mm_portal_nonce')) {
            wp_send_json_error(['message' => __('Security check failed. Please refresh the page.', 'matchmaker')]);
        }

        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('You must be logged in.', 'matchmaker')]);
        }

        $match_id = isset($_POST['match_id']) ? (int) $_POST['match_id'] : 0;
        $action   = isset($_POST['response_action']) ? sanitize_key((string) $_POST['response_action']) : '';

        if ($match_id <= 0 || !in_array($action, ['accept', 'decline'], true)) {
            wp_send_json_error(['message' => __('Invalid action request.', 'matchmaker')]);
        }

        $rejection_reason = null;
        if ($action === 'decline') {
            $rejection_reason = isset($_POST['rejection_reason']) ? sanitize_textarea_field(wp_unslash((string) $_POST['rejection_reason'])) : '';
            if (empty(trim($rejection_reason)) || mb_strlen(trim($rejection_reason)) < 5) {
                wp_send_json_error(['message' => __('Please provide a reason why you are declining this match (at least 5 characters).', 'matchmaker')]);
            }
        }

        $result = \Matchmaker\Service\MatchService::instance()->handle_match_response($match_id, $user_id, $action, $rejection_reason);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * AJAX handler for dynamic tab reload (Profile, Matches, Events, or Services) sent by member-portal.js
     *
     * @return void
     */
    public function handle_ajax_reload_tab(): void
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'mm_portal_nonce')) {
            wp_send_json_error(['message' => __('Security check failed.', 'matchmaker')]);
        }

        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('User not logged in.', 'matchmaker')]);
        }

        $tab       = isset($_POST['tab']) ? sanitize_key((string) $_POST['tab']) : 'profile';
        $user_type = \Matchmaker\Service\ProfileService::instance()->get_user_type($user_id);
        $page      = isset($_POST['page']) ? max(1, (int) $_POST['page']) : 1;

        if ($tab === 'matches') {
            $requested_mid = isset($_POST['match_id']) ? (int) $_POST['match_id'] : (isset($_GET['match_id']) ? (int) $_GET['match_id'] : 0);
            $html = $this->render_matches_html($user_id, $user_type, $requested_mid);
        } elseif ($tab === 'events') {
            if ($user_type === 'free') {
                wp_send_json_error(['message' => __('Events are reserved for Event and Monthly members.', 'matchmaker')]);
            }
            $html = $this->render_events_html($user_id, $user_type, $page);
        } elseif ($tab === 'services') {
            $html = $this->render_services_html($user_id, $user_type);
        } else {
            $html = $this->render_profile_html($user_id);
        }

        wp_send_json_success(['html' => $html, 'tab' => $tab, 'page' => $page]);
    }

    /**
     * Legacy / unified fallback portal action handler
     *
     * @return void
     */
    public function handle_ajax_portal_action(): void
    {
        $action = isset($_POST['portal_action']) ? sanitize_text_field(wp_unslash((string) $_POST['portal_action'])) : '';
        if ($action === 'accept_match' || $action === 'decline_match') {
            $_POST['response_action'] = ($action === 'accept_match') ? 'accept' : 'decline';
            $this->handle_ajax_match_response();
        } elseif ($action === 'get_matches_html' || $action === 'get_profile_html' || $action === 'get_events_html' || $action === 'get_services_html') {
            if ($action === 'get_matches_html') {
                $_POST['tab'] = 'matches';
            } elseif ($action === 'get_events_html') {
                $_POST['tab'] = 'events';
            } elseif ($action === 'get_services_html') {
                $_POST['tab'] = 'services';
            } else {
                $_POST['tab'] = 'profile';
            }
            $this->handle_ajax_reload_tab();
        } else {
            wp_send_json_error(['message' => __('Invalid action.', 'matchmaker')]);
        }
    }
    
    /**
     * Render the matches tab HTML
     *
     * @param int    $user_id
     * @param string $user_type
     * @param int    $requested_match_id Optional specific match ID to view.
     * @return string
     */
    private function render_matches_html(int $user_id, string $user_type, int $requested_match_id = 0): string
    {
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $requested_mid = $requested_match_id > 0 ? $requested_match_id : (isset($_REQUEST['match_id']) ? (int) $_REQUEST['match_id'] : 0);
        $matches = $repo->find_approved_matches_for_user($user_id, $requested_mid);
        $match_history = $repo->find_match_history_for_user($user_id);
        $has_one_on_one = $repo->has_one_on_one($user_id);
        $is_premium = in_array($user_type, ['monthly'], true);
        
        ob_start();
        include __DIR__ . '/../View/frontend/portal/tab-matches.php';
        return (string) ob_get_clean();
    }

    /**
     * Render the events tab HTML
     *
     * @param int    $user_id
     * @param string $user_type
     * @param int    $paged
     * @return string
     */
    private function render_events_html(int $user_id, string $user_type, int $paged = 1): string
    {
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $has_one_on_one = $repo->has_one_on_one($user_id);
        $is_premium = in_array($user_type, ['monthly'], true);

        ob_start();
        include __DIR__ . '/../View/frontend/portal/tab-events.php';
        return (string) ob_get_clean();
    }
    
    /**
     * Render the profile tab HTML
     *
     * @param int $user_id
     * @return string
     */
    private function render_profile_html(int $user_id): string
    {
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user = wp_get_current_user();
        $user_type = \Matchmaker\Service\ProfileService::instance()->get_user_type($user_id);
        $pool          = $repo->get_user_pool($user_id);
        $meta          = $repo->get_meta_block($user_id);
        $stats         = $repo->get_match_stats($user_id);
        $photos        = $repo->get_user_photos($user_id);
        $is_premium    = in_array($user_type, ['monthly'], true);
        $dashboard_url = \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();
        
        ob_start();
        include __DIR__ . '/../View/frontend/portal/tab-profile.php';
        return (string) ob_get_clean();
    }

    /**
     * Render the services tab HTML
     *
     * @param int    $user_id
     * @param string $user_type
     * @return string
     */
    private function render_services_html(int $user_id, string $user_type): string
    {
        $repo           = \Matchmaker\Repository\MatchRepository::instance();
        $user           = wp_get_current_user();
        $has_one_on_one = $repo->has_one_on_one($user_id);
        $is_premium     = in_array($user_type, ['monthly'], true);

        ob_start();
        include __DIR__ . '/../View/frontend/portal/tab-services.php';
        return (string) ob_get_clean();
    }

    /**
     * Render standalone services grid [matchmaker_services_grid].
     * Can be embedded on any frontend page outside the member dashboard.
     * Requires active base membership before purchasing services.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string Rendered HTML markup.
     */
    public function render_services_grid(array|string $atts = []): string
    {
        $this->enqueue_portal_assets();

        $parsed_atts = shortcode_atts([
            'columns'     => 2,
            'show_notice' => 'true',
        ], is_array($atts) ? $atts : [], 'matchmaker_services_grid');

        $user_id     = get_current_user_id();
        $user        = $user_id > 0 ? wp_get_current_user() : null;
        $sync        = \Matchmaker\Core\PMProSync::instance();
        $repo        = \Matchmaker\Repository\MatchRepository::instance();
        $user_type   = $user_id > 0 ? $sync->get_current_user_type($user_id) : 'guest';
        $has_base    = $user_id > 0 && $sync->has_active_base_membership($user_id);
        $is_premium  = in_array($user_type, ['monthly'], true);
        $columns     = max(1, min(4, (int) $parsed_atts['columns']));
        $show_notice = filter_var($parsed_atts['show_notice'], FILTER_VALIDATE_BOOLEAN);

        ob_start();
        include dirname(__DIR__) . '/View/frontend/portal/tab-services.php';
        return (string) ob_get_clean();
    }

    /**
     * Renders member/user profile photo shortcode: [matchmaker_profile_photo].
     *
     * Shortcode attributes:
     * - user_id: int (default: current logged in user)
     * - photo: string '1'|'2'|'3' (default '1')
     * - width: string (e.g. '150', '150px', '100%')
     * - height: string (e.g. '150', '150px', 'auto')
     * - size: string (e.g. '150', '150x150', 'thumbnail', 'medium', 'large', 'full')
     * - dimensions: string (e.g. '200x200')
     * - fit: string 'cover'|'contain'|'fill' (default 'cover')
     * - radius: string '12px'|'50%'|'circle' (default '12px')
     * - class: string (additional CSS class)
     * - style: string (additional inline CSS)
     * - alt: string (custom alt text)
     * - lightbox: string 'yes'|'no' (default 'no')
     * - fallback: string 'avatar'|'placeholder'|'none' (default 'avatar')
     *
     * @param array<string, mixed>|string $atts
     * @return string
     */
    public function render_profile_photo(array|string $atts = []): string
    {
        $raw_atts = is_array($atts) ? $atts : [];
        $parsed_atts = shortcode_atts([
            'user_id'       => 0,
            'photo'         => '1',
            'photo_num'     => '',
            'width'         => '',
            'height'        => '',
            'size'          => '',
            'dimensions'    => '',
            'fit'           => 'cover',
            'object_fit'    => '',
            'radius'        => '',
            'border_radius' => '',
            'class'         => '',
            'style'         => '',
            'alt'           => '',
            'lightbox'      => 'no',
            'fallback'      => 'avatar',
        ], $raw_atts, 'matchmaker_profile_photo');

        $user_id = (int) $parsed_atts['user_id'];
        if ($user_id <= 0) {
            $user_id = get_current_user_id();
        }

        if ($user_id <= 0 && $parsed_atts['fallback'] === 'none') {
            return '';
        }

        // Parse dimensions
        $dims = \Matchmaker\Frontend\FeaturedProfileController::parse_image_dimensions($parsed_atts, '100%', 'auto', '12px');
        $custom_class = trim('mm-profile-photo ' . preg_replace('/[^a-zA-Z0-9_\-\s]/', '', (string) $parsed_atts['class']));
        $extra_style  = trim((string) $parsed_atts['style']);
        if ($extra_style !== '' && !str_ends_with($extra_style, ';')) {
            $extra_style .= ';';
        }

        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user_photos = $user_id > 0 ? $repo->get_user_photos($user_id) : [];
        $photo_num = trim((string) ($parsed_atts['photo_num'] ?: $parsed_atts['photo']));
        if (!in_array($photo_num, ['1', '2', '3'], true)) {
            $photo_num = '1';
        }

        $photo_url = $user_photos['user_photo' . $photo_num] ?? '';

        $user = $user_id > 0 ? get_userdata($user_id) : null;
        $name = $user ? $user->display_name : ($user_id > 0 ? sprintf(__('Member #%d', 'matchmaker'), $user_id) : __('Member', 'matchmaker'));
        $alt_text = !empty($parsed_atts['alt']) ? sanitize_text_field((string) $parsed_atts['alt']) : $name;

        // If no photo found, handle fallback
        if (empty($photo_url)) {
            if ($parsed_atts['fallback'] === 'none') {
                return '';
            }
            if ($user_id > 0 && function_exists('get_avatar_url')) {
                $photo_url = (string) get_avatar_url($user_id, ['size' => $dims['size_num'] > 0 ? $dims['size_num'] : 150]);
            }
            if (empty($photo_url)) {
                // Anonymous silhouette
                $avatar_size = $dims['size_num'] > 0 ? $dims['size_num'] : 120;
                return \Matchmaker\Frontend\FeaturedProfileController::instance()->get_anonymous_avatar_html(
                    $avatar_size,
                    $dims['width'],
                    $dims['height'],
                    $dims['radius'],
                    $custom_class,
                    $extra_style
                );
            }
        }

        $enable_lightbox = filter_var($parsed_atts['lightbox'], FILTER_VALIDATE_BOOLEAN) || in_array(strtolower((string) $parsed_atts['lightbox']), ['yes', '1', 'true'], true);
        $lightbox_attrs = '';
        if ($enable_lightbox) {
            $this->enqueue_portal_assets();
            $custom_class = trim($custom_class . ' mm-lightbox-trigger');
            $all_photos = array_values(array_filter([
                $user_photos['user_photo1'] ?? '',
                $user_photos['user_photo2'] ?? '',
                $user_photos['user_photo3'] ?? '',
            ]));
            if (empty($all_photos) && $photo_url) {
                $all_photos = [$photo_url];
            }
            $photos_attr = esc_attr(implode(',', $all_photos));
            $lightbox_attrs = ' data-mm-lightbox="profile-photo-' . $user_id . '" data-mm-photos="' . $photos_attr . '" title="' . esc_attr__('Click to view full photo', 'matchmaker') . '" onclick="if(window.MM_openLightbox){window.MM_openLightbox(this);return false;}"';
        }

        $img_style = 'width:' . esc_attr($dims['width']) . ';'
                   . 'height:' . esc_attr($dims['height']) . ';'
                   . 'object-fit:' . esc_attr($dims['fit']) . ';'
                   . 'border-radius:' . esc_attr($dims['radius']) . ';'
                   . ($enable_lightbox ? 'cursor:zoom-in;' : '')
                   . ($extra_style ? ' ' . esc_attr($extra_style) : '');

        return '<img src="' . esc_url($photo_url) . '" alt="' . esc_attr($alt_text) . '" class="' . esc_attr($custom_class) . '" style="' . $img_style . '"' . $lightbox_attrs . '>';
    }

    /**
     * Render the locked profile screen when a user has active services but no base membership.
     *
     * @param int $user_id
     * @return string
     */
    public function render_locked_profile_screen(int $user_id): string
    {
        $levels_url      = \Matchmaker\Service\ProfileService::instance()->get_pricing_url();
        $active_services = \Matchmaker\Core\PMProSync::instance()->get_user_active_services($user_id);
        $service_names   = !empty($active_services) ? array_column($active_services, 'name') : ['Service'];
        $service_str     = implode(', ', $service_names);

        $html = '<div class="mm-portal-wrap mm-profile-locked-wrap" style="max-width:680px; margin:40px auto; font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;">';
        $html .= '<div class="az-card" style="background:#ffffff; border-radius:16px; border:2px solid #F59E0B; padding:48px 32px; text-align:center; box-shadow:0 10px 25px rgba(245, 158, 11, 0.1);">';
        $html .= '<div style="width:72px; height:72px; background:#FEF3C7; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 20px; font-size:32px; color:#D97706;">🔒</div>';
        $html .= '<h2 style="font-family:\'Cormorant SC\', serif; font-size:26px; font-weight:700; color:#1e293b; margin:0 0 12px 0;">' . esc_html__('Base Membership Required', 'matchmaker') . '</h2>';
        $html .= '<div style="background:#FFFBEB; border-left:4px solid #F59E0B; border-radius:8px; padding:14px 18px; margin:0 auto 24px; max-width:540px; text-align:left;">';
        $html .= '<p style="margin:0; font-size:14px; line-height:1.5; color:#92400E;"><strong>' . esc_html__('Active Add-on Service:', 'matchmaker') . '</strong> ' . esc_html($service_str) . '</p>';
        $html .= '</div>';
        $html .= '<p style="max-width:520px; margin:0 auto 24px; color:#64748b; font-size:15px; line-height:1.6;">' . esc_html__('You have an active add-on service, but an active base membership plan (Free, Monthly, or Event) is required to access your matchmaking profile, matches, and questionnaire.', 'matchmaker') . '</p>';
        $html .= '<div style="display:flex; justify-content:center; gap:12px; flex-wrap:wrap;">';
        $html .= '<a href="' . esc_url($levels_url) . '" class="btn btn-primary" style="display:inline-block; padding:12px 28px; background:#CC723F; color:#ffffff; text-decoration:none; border-radius:8px; font-weight:600; font-size:15px; transition:background 0.2s;">' . esc_html__('Select a Membership Plan →', 'matchmaker') . '</a>';
        $html .= '</div>';
        $html .= '</div></div>';

        return $html;
    }

    /**
     * AJAX handler to record a "Join Event" click.
     *
     * @return void
     */
    public function handle_ajax_track_event_click(): void
    {
        check_ajax_referer('mm_portal_nonce', 'nonce');

        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('User not logged in.', 'matchmaker')], 403);
            return;
        }

        $event_id = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;
        if ($event_id <= 0) {
            wp_send_json_error(['message' => __('Invalid event ID.', 'matchmaker')], 400);
            return;
        }

        $recorded = \Matchmaker\Repository\MatchRepository::instance()->record_event_click($event_id, $user_id);
        if ($recorded) {
            $count = \Matchmaker\Repository\MatchRepository::instance()->get_event_click_count_for_user($event_id, $user_id);

            // Retrieve event link from post meta / ACF field
            $event_link = (string) (get_post_meta($event_id, 'event_link', true) ?: '');
            if (empty($event_link) && function_exists('get_field')) {
                $acf_link = get_field('event_link', $event_id);
                if (!empty($acf_link)) {
                    $event_link = is_array($acf_link) ? (string) ($acf_link['url'] ?? '') : (string) $acf_link;
                }
            }
            if (empty($event_link)) {
                $event_link = (string) (get_post_meta($event_id, '_event_link', true) ?: get_post_meta($event_id, 'zoom_link', true) ?: '');
            }

            $event_title = get_the_title($event_id) ?: __('Event', 'matchmaker');

            wp_send_json_success([
                'event_id'    => $event_id,
                'user_id'     => $user_id,
                'click_count' => $count,
                'event_link'  => $event_link,
                'event_title' => $event_title,
            ]);
        } else {
            wp_send_json_error(['message' => __('Failed to record event click.', 'matchmaker')], 500);
        }
    }
}
