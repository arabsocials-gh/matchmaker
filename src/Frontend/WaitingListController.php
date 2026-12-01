<?php
declare(strict_types=1);

namespace Matchmaker\Frontend;

use Matchmaker\Repository\MatchRepository;
use Matchmaker\Service\FileLoggerService;
use Matchmaker\Service\ProfileService;
use Matchmaker\Service\WaitingListService;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WaitingListController
 *
 * Handles:
 * - Redirecting PMPro checkout traffic to the Waiting List page when enabled.
 * - Admin bypass & notice banner on PMPro checkout when Waiting List mode is active.
 * - [matchmaker_waiting_list_form] shortcode & AJAX submission handler.
 * - Linking existing/newly registered WordPress users to waiting list entries by email.
 *
 * @package Matchmaker\Frontend
 * @since   2.18.0
 */
class WaitingListController
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('template_redirect', [$this, 'maybe_redirect_checkout_to_waiting_list'], 5);
        add_action('pmpro_checkout_before_form', [$this, 'render_admin_waiting_list_banner']);

        add_shortcode('matchmaker_waiting_list_form', [$this, 'render_waiting_list_form']);

        add_action('wp_ajax_mm_submit_waiting_list', [$this, 'handle_ajax_submit']);
        add_action('wp_ajax_nopriv_mm_submit_waiting_list', [$this, 'handle_ajax_submit']);

        // Auto-link waiting list rows when a visitor later registers or checks out
        add_action('user_register', [$this, 'link_user_on_register'], 20, 1);
        add_action('pmpro_after_checkout', [$this, 'link_user_on_checkout'], 20, 2);
    }

    /**
     * Determine whether the current request is a PMPro checkout page.
     *
     * @return bool
     */
    public function is_checkout_request(): bool
    {
        if (function_exists('pmpro_is_checkout') && pmpro_is_checkout()) {
            return true;
        }
        $checkout_page_id = (int) get_option('mm_page_checkout_id', 0);
        if ($checkout_page_id > 0 && function_exists('is_page') && is_page($checkout_page_id)) {
            return true;
        }
        return false;
    }

    /**
     * Extract requested PMPro level ID from query parameters.
     *
     * @return int
     */
    public function get_requested_level_id(): int
    {
        if (isset($_GET['pmpro_level']) && is_numeric($_GET['pmpro_level'])) {
            return max(0, (int) $_GET['pmpro_level']);
        }
        if (isset($_GET['level']) && is_numeric($_GET['level'])) {
            return max(0, (int) $_GET['level']);
        }
        return 0;
    }

    /**
     * Redirect non-admin visitors away from PMPro checkout pages when Waiting List mode is active.
     *
     * @return void
     */
    public function maybe_redirect_checkout_to_waiting_list(): void
    {
        if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX)) {
            return;
        }

        if (!$this->is_checkout_request()) {
            return;
        }

        $service = WaitingListService::instance();
        if (!$service->is_enabled()) {
            return;
        }

        // Administrators bypass redirect so they can still inspect/test checkout
        if (current_user_can('manage_options')) {
            return;
        }

        $level_id = $this->get_requested_level_id();
        if (!$service->should_redirect_level($level_id)) {
            return;
        }

        $waiting_list_url = ProfileService::instance()->get_waiting_list_url();
        if ($waiting_list_url === '') {
            return;
        }

        // Prevent redirect loop if Waiting List page is somehow misconfigured as checkout page
        $wl_page_id = (int) get_option('mm_page_waiting_list_id', 0);
        if ($wl_page_id > 0 && function_exists('is_page') && is_page($wl_page_id)) {
            return;
        }

        if ($level_id > 0) {
            $waiting_list_url = add_query_arg('pmpro_level', $level_id, $waiting_list_url);
        }

        wp_safe_redirect($waiting_list_url);
        exit;
    }

    /**
     * Show an admin-only notice on the PMPro checkout page when Waiting List mode is active.
     *
     * @return void
     */
    public function render_admin_waiting_list_banner(): void
    {
        if (!current_user_can('manage_options') || !WaitingListService::instance()->is_enabled()) {
            return;
        }
        ?>
        <div style="background:#FFF7ED;border:1px solid #FDBA74;color:#9A3412;padding:12px 16px;border-radius:8px;margin-bottom:18px;font-size:14px;">
            <strong><?php esc_html_e('Admin Notice — Waiting List Mode is ON:', 'matchmaker'); ?></strong>
            <?php esc_html_e('Regular visitors and members are currently redirected from checkout to the Waiting List page. You can see this page because you are logged in as an Administrator.', 'matchmaker'); ?>
        </div>
        <?php
    }

    /**
     * Render [matchmaker_waiting_list_form] shortcode.
     *
     * @return string
     */
    public function render_waiting_list_form(): string
    {
        $service  = WaitingListService::instance();
        $level_id = $this->get_requested_level_id();

        $prefill_first = '';
        $prefill_last  = '';
        $prefill_email = '';

        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            if ($user && $user->ID > 0) {
                $prefill_first = (string) ($user->first_name ?: get_user_meta($user->ID, 'first_name', true));
                $prefill_last  = (string) ($user->last_name ?: get_user_meta($user->ID, 'last_name', true));
                $prefill_email = (string) $user->user_email;
            }
        }

        $all_levels = function_exists('pmpro_getAllLevels') ? pmpro_getAllLevels(true, true) : [];
        if (!is_array($all_levels)) {
            $all_levels = [];
        }

        $level_name = $level_id > 0 ? $service->get_level_name($level_id) : '';
        $ajax_url   = admin_url('admin-ajax.php');
        $nonce      = wp_create_nonce('mm_waiting_list_nonce');

        ob_start();
        ?>
        <div class="mm-wl-card" style="max-width:520px;margin:24px auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:28px;box-shadow:0 4px 16px rgba(0,0,0,0.05);">
            <h3 style="margin:0 0 8px 0;font-size:22px;font-weight:700;color:#111827;">
                <?php esc_html_e('Join Our Waiting List', 'matchmaker'); ?>
            </h3>
            <p style="margin:0 0 20px 0;font-size:14px;color:#4b5563;line-height:1.5;">
                <?php esc_html_e('Enrollment is currently at capacity. Leave your details below and we will email you as soon as a spot opens up.', 'matchmaker'); ?>
            </p>

            <?php if ($level_id > 0) : ?>
                <div style="background:#FFF8F3;border:1px solid #F3D6C3;border-radius:8px;padding:10px 14px;margin-bottom:18px;font-size:13px;color:#9A3412;">
                    <?php echo sprintf(esc_html__('Selected Plan: %s', 'matchmaker'), '<strong>' . esc_html($level_name) . '</strong>'); ?>
                </div>
            <?php endif; ?>

            <form id="mm-waiting-list-form" method="post">
                <input type="hidden" name="action" value="mm_submit_waiting_list">
                <input type="hidden" name="nonce" value="<?php echo esc_attr($nonce); ?>">
                <?php if ($level_id > 0) : ?>
                    <input type="hidden" name="level_id" value="<?php echo esc_attr((string) $level_id); ?>">
                <?php endif; ?>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                    <div>
                        <label for="mm_wl_first_name" style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px;">
                            <?php esc_html_e('First Name', 'matchmaker'); ?> <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="text" id="mm_wl_first_name" name="first_name" value="<?php echo esc_attr($prefill_first); ?>" required
                               style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;box-sizing:border-box;">
                    </div>
                    <div>
                        <label for="mm_wl_last_name" style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px;">
                            <?php esc_html_e('Last Name', 'matchmaker'); ?> <span style="color:#dc2626;">*</span>
                        </label>
                        <input type="text" id="mm_wl_last_name" name="last_name" value="<?php echo esc_attr($prefill_last); ?>" required
                               style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;box-sizing:border-box;">
                    </div>
                </div>

                <div style="margin-bottom:14px;">
                    <label for="mm_wl_email" style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px;">
                        <?php esc_html_e('Email Address', 'matchmaker'); ?> <span style="color:#dc2626;">*</span>
                    </label>
                    <input type="email" id="mm_wl_email" name="email" value="<?php echo esc_attr($prefill_email); ?>" required
                           style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;box-sizing:border-box;">
                </div>

                <?php if ($level_id <= 0) : ?>
                    <div style="margin-bottom:16px;">
                        <label for="mm_wl_level_id" style="display:block;font-size:13px;font-weight:600;color:#374151;margin-bottom:6px;">
                            <?php esc_html_e('Membership Plan', 'matchmaker'); ?>
                        </label>
                        <select id="mm_wl_level_id" name="level_id" style="width:100%;padding:10px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;box-sizing:border-box;background:#fff;">
                            <option value="0"><?php esc_html_e('General / Default Membership', 'matchmaker'); ?></option>
                            <?php foreach ($all_levels as $lvl) : ?>
                                <option value="<?php echo esc_attr((string) $lvl->id); ?>">
                                    <?php echo esc_html((string) $lvl->name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <button type="submit" id="mm-wl-submit-btn"
                        style="width:100%;padding:12px 18px;background:#CC723F;color:#ffffff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;">
                    <?php esc_html_e('Join Waiting List', 'matchmaker'); ?>
                </button>

                <div id="mm-wl-feedback" style="display:none;margin-top:14px;padding:12px 14px;border-radius:8px;font-size:14px;line-height:1.5;"></div>
            </form>
        </div>

        <script>
        (function() {
            var form = document.getElementById('mm-waiting-list-form');
            if (!form) return;
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var btn = document.getElementById('mm-wl-submit-btn');
                var fb  = document.getElementById('mm-wl-feedback');
                btn.disabled = true;
                btn.style.opacity = '0.7';
                fb.style.display = 'none';

                var data = new FormData(form);
                fetch('<?php echo esc_url($ajax_url); ?>', {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    fb.style.display = 'block';
                    if (res && res.success) {
                        fb.style.background = '#ECFDF5';
                        fb.style.border = '1px solid #A7F3D0';
                        fb.style.color = '#065F46';
                        fb.textContent = (res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('You have been added to the waiting list! We will email you when space opens.', 'matchmaker')); ?>';
                        form.querySelector('button[type="submit"]').style.display = 'none';
                    } else {
                        fb.style.background = '#FEF2F2';
                        fb.style.border = '1px solid #FECACA';
                        fb.style.color = '#991B1B';
                        fb.textContent = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('Something went wrong. Please try again.', 'matchmaker')); ?>';
                        btn.disabled = false;
                        btn.style.opacity = '1';
                    }
                })
                .catch(function() {
                    fb.style.display = 'block';
                    fb.style.background = '#FEF2F2';
                    fb.style.border = '1px solid #FECACA';
                    fb.style.color = '#991B1B';
                    fb.textContent = '<?php echo esc_js(__('Network error. Please try again.', 'matchmaker')); ?>';
                    btn.disabled = false;
                    btn.style.opacity = '1';
                });
            });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * AJAX handler for [matchmaker_waiting_list_form] submission.
     * Does NOT create a WordPress user; stores entry in DB and links user_id if email already exists.
     *
     * @return void
     */
    public function handle_ajax_submit(): void
    {
        check_ajax_referer('mm_waiting_list_nonce', 'nonce');

        $first_name = sanitize_text_field(wp_unslash((string) ($_POST['first_name'] ?? '')));
        $last_name  = sanitize_text_field(wp_unslash((string) ($_POST['last_name'] ?? '')));
        $email      = sanitize_email(wp_unslash((string) ($_POST['email'] ?? '')));
        $level_id   = max(0, (int) ($_POST['level_id'] ?? 0));

        if ($first_name === '' || $last_name === '') {
            wp_send_json_error(['message' => __('Please enter both your first and last name.', 'matchmaker')]);
        }
        if ($email === '' || !is_email($email)) {
            wp_send_json_error(['message' => __('Please enter a valid email address.', 'matchmaker')]);
        }

        $service      = WaitingListService::instance();
        $level_name   = $service->get_level_name($level_id);
        $checkout_url = ProfileService::instance()->get_membership_checkout_url($level_id > 0 ? $level_id : null);

        // Link to existing WP user if an account with this email already exists
        $existing_user = function_exists('get_user_by') ? get_user_by('email', $email) : false;
        $user_id       = ($existing_user && !empty($existing_user->ID)) ? (int) $existing_user->ID : null;

        $entry_id = MatchRepository::instance()->upsert_waiting_list_entry(
            $first_name,
            $last_name,
            $email,
            $level_id,
            $level_name,
            $checkout_url,
            $user_id
        );

        if (!$entry_id) {
            wp_send_json_error(['message' => __('Could not save your request. Please try again.', 'matchmaker')]);
        }

        if (class_exists(FileLoggerService::class)) {
            FileLoggerService::info(
                sprintf('Waiting list signup: %s (%s) for level #%d (%s).', $first_name . ' ' . $last_name, $email, $level_id, $level_name),
                ['entry_id' => $entry_id, 'user_id' => $user_id, 'level_id' => $level_id],
                'admin'
            );
        }

        wp_send_json_success([
            'entry_id' => $entry_id,
            'message'  => __('Thank you! You are on the waiting list. We will send you an email as soon as space becomes available.', 'matchmaker'),
        ]);
    }

    /**
     * Link waiting list entries when a new WordPress user registers with a matching email.
     *
     * @param int $user_id
     * @return void
     */
    public function link_user_on_register(int $user_id): void
    {
        if ($user_id <= 0) {
            return;
        }
        $user = get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return;
        }
        MatchRepository::instance()->link_waiting_list_user_by_email((string) $user->user_email, $user_id);
    }

    /**
     * Link waiting list entries and mark matching level as converted after PMPro checkout.
     *
     * @param int   $user_id
     * @param mixed $morder
     * @return void
     */
    public function link_user_on_checkout(int $user_id, mixed $morder = null): void
    {
        if ($user_id <= 0) {
            return;
        }
        $user = get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return;
        }
        $level_id = 0;
        if (is_object($morder) && !empty($morder->membership_id)) {
            $level_id = (int) $morder->membership_id;
        }
        MatchRepository::instance()->link_waiting_list_user_by_email((string) $user->user_email, $user_id, $level_id);
    }
}
