<?php
declare(strict_types=1);
namespace Matchmaker\Frontend;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AuthController
 *
 * Handles all authentication-related redirects and login page customizations.
 *
 * - Redirects wp-login.php to PMPro login page.
 * - Provides role-based login redirect (admins → wp-admin, members → /dashboard/).
 * - Redirects PMPro checkout confirmation to the questionnaire form.
 * - Hides the admin bar for subscribers.
 * - Customizes the PMPro login page UI with JS/CSS injection.
 * - Registers the [logout_url] shortcode.
 *
 * @package Matchmaker\Frontend
 * @since   1.0.0
 */
class AuthController
{
    private static ?self $instance = null;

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

    private function __construct()
    {
        $this->boot();
    }

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    private function boot(): void
    {
        add_filter('login_url',                            [$this, 'custom_pmpro_login_url'], 10, 3);
        add_action('login_init',                           [$this, 'custom_pmpro_redirect_wp_login']);
        add_action('template_redirect',                    [$this, 'custom_redirect_logged_in_user_from_login']);
        add_shortcode('logout_url',                        [$this, 'custom_logout_url_shortcode']);
        add_action('wp_logout',                            [$this, 'custom_logout_redirect']);
        add_filter('login_redirect',                       [$this, 'custom_role_based_login_redirect'], 99, 3);
        add_filter('pmpro_confirmation_url',               [$this, 'custom_pmpro_level_based_registration_redirect'], 10, 3);
        add_filter('show_admin_bar',                       [$this, 'custom_hide_admin_bar_for_subscribers']);
        add_action('wp_footer',                            [$this, 'custom_pmpro_login_page_design']);
        add_action('wp_footer',                            [$this, 'custom_pmpro_profile_edit_username_script']);
        add_action('profile_update',                       [$this, 'redirect_after_pmpro_profile_update'], 99, 3);
        add_filter('pmpro_member_profile_edit_user_object_fields', [$this, 'add_username_to_pmpro_profile_fields'], 10, 1);
        add_action('pmpro_user_profile_update_errors',             [$this, 'validate_and_save_pmpro_username_update'], 10, 3);
        add_action('user_profile_update_errors',                   [$this, 'validate_and_save_wp_username_update'], 10, 3);
        add_action('pmpro_checkout_after_email',                   [$this, 'render_checkout_privacy_policy_checkbox']);
        add_action('pmpro_checkout_after_user_fields',              [$this, 'render_checkout_privacy_policy_checkbox']);
        add_filter('pmpro_registration_checks',                    [$this, 'check_privacy_policy_consent'], 20, 1);
        add_action('pmpro_after_checkout',                         [$this, 'save_privacy_policy_consent_on_checkout'], 10, 2);
        add_action('user_register',                                [$this, 'save_privacy_policy_consent_on_user_register'], 10, 1);
    }

    /**
     * Override the default login URL to use PMPro's login page when available.
     *
     * @param string $login_url     The default login URL.
     * @param string $redirect      Optional redirect URL after login.
     * @param bool   $force_reauth  Whether to force re-authentication.
     * @return string Modified login URL.
     */
    public function custom_pmpro_login_url(string $login_url, string $redirect, bool $force_reauth): string
    {
        if (function_exists('pmpro_url')) {
            $pmpro_login = pmpro_url('login');
            if (!empty($pmpro_login) && !str_contains($pmpro_login, 'wp-login.php')) {
                if (!empty($redirect)) {
                    $pmpro_login = add_query_arg('redirect_to', $redirect, $pmpro_login);
                }
                return $pmpro_login;
            }
        }
        return $login_url;
    }

    /**
     * Redirect GET requests to wp-login.php to the PMPro login page.
     * Redirects already logged-in users visiting wp-login.php to the dashboard or home page.
     *
     * Allows pass-through for logout, password reset, and registration actions.
     *
     * @return void
     */
    public function custom_pmpro_redirect_wp_login(): void
    {
        global $pagenow;
        if ('wp-login.php' !== $pagenow) {
            return;
        }

        $action = isset($_REQUEST['action'])
            ? sanitize_text_field(wp_unslash($_REQUEST['action']))
            : '';

        if ('logout' === $action) {
            return;
        }

        if (is_user_logged_in()) {
            $dashboard_url = \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();
            wp_safe_redirect(!empty($dashboard_url) ? $dashboard_url : home_url('/'));
            if (!defined('MM_UNIT_TESTS')) {
                exit;
            }
        }

        if ('GET' !== $_SERVER['REQUEST_METHOD']) {
            return;
        }

        $allowed_actions = ['lostpassword', 'rp', 'resetpass', 'register', 'postpass'];
        if (in_array($action, $allowed_actions, true)) {
            return;
        }

        if (function_exists('pmpro_url')) {
            $pmpro_login = pmpro_url('login');
            if (!empty($pmpro_login) && !str_contains($pmpro_login, 'wp-login.php')) {
                $redirect_to = !empty($_REQUEST['redirect_to'])
                    ? esc_url_raw(wp_unslash($_REQUEST['redirect_to']))
                    : '';

                if (!empty($redirect_to)) {
                    $pmpro_login = add_query_arg('redirect_to', $redirect_to, $pmpro_login);
                }

                wp_safe_redirect($pmpro_login);
                if (!defined('MM_UNIT_TESTS')) {
                    exit;
                }
            }
        }
    }

    /**
     * Redirect already logged-in users visiting frontend login pages to the member dashboard.
     *
     * @return void
     */
    public function custom_redirect_logged_in_user_from_login(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return;
        }

        if (!is_user_logged_in()) {
            return;
        }

        if (is_front_page() || is_home()) {
            return;
        }

        $is_login_page = false;
        if (function_exists('pmpro_is_login_page') && pmpro_is_login_page()) {
            $is_login_page = true;
        } elseif (is_page('login')) {
            $is_login_page = true;
        }

        if ($is_login_page) {
            $dashboard_url = \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();
            wp_safe_redirect(!empty($dashboard_url) ? $dashboard_url : home_url('/'));
            if (!defined('MM_UNIT_TESTS')) {
                exit;
            }
        }
    }

    /**
     * [logout_url] shortcode — outputs the WordPress logout URL pointing to PMPro login page.
     *
     * @param array<string, string>|string $atts Shortcode attributes. Accepts 'redirect'.
     * @return string Escaped logout URL or empty string if not logged in.
     */
    public function custom_logout_url_shortcode(array|string $atts): string
    {
        if (!is_user_logged_in()) {
            return '';
        }
        $pmpro_login = function_exists('pmpro_url') ? pmpro_url('login') : home_url('/login/');
        $atts = shortcode_atts(['redirect' => $pmpro_login], $atts, 'logout_url');
        return esc_url(wp_logout_url($atts['redirect']));
    }

    /**
     * Force redirect to PMPro login page upon logout.
     *
     * @return void
     */
    public function custom_logout_redirect(): void
    {
        $pmpro_login = function_exists('pmpro_url') ? pmpro_url('login') : home_url('/login/');
        wp_safe_redirect($pmpro_login);
        exit;
    }

    /**
     * Redirect users to the appropriate destination after login.
     *
     * - Administrators / manage_options → /wp-admin/ (or requested wp-admin URL)
     * - All other logged-in members → /dashboard/
     *
     * @param string                  $redirect_to Default redirect destination URL.
     * @param string                  $request     Requested redirect destination URL passed via query string.
     * @param \WP_User|\WP_Error|null $user        WP_User object if login was successful.
     * @return string Redirect destination URL.
     */
    public function custom_role_based_login_redirect($redirect_to, $request = '', $user = null): string
    {
        if ($user instanceof \WP_User && $user->exists()) {
            if (in_array('administrator', (array) $user->roles, true) || user_can($user, 'manage_options')) {
                if (!empty($request) && strpos((string) $request, 'wp-admin') !== false) {
                    return (string) $request;
                }
                return admin_url();
            }

            if (in_array('events_organizer', (array) $user->roles, true) || user_can($user, 'manage_events_organizer')) {
                $cpt_slug = (string) get_option('mm_events_cpt_slug', 'event');
                if (!empty($request) && strpos((string) $request, 'wp-admin') !== false) {
                    return (string) $request;
                }
                return admin_url('edit.php?post_type=' . $cpt_slug);
            }

            if (in_array('matchmaker_admin', (array) $user->roles, true) || user_can($user, 'manage_matchmaker')) {
                if (!empty($request) && strpos((string) $request, 'wp-admin') !== false) {
                    return (string) $request;
                }
                return admin_url('admin.php?page=matchmaking-pool');
            }

            // Check if member has completed their profile in wp_matchmaking_pool
            $pool = \Matchmaker\Repository\MatchRepository::instance()->get_user_pool((int) $user->ID);
            if (empty($pool) || empty($pool['gender'])) {
                return \Matchmaker\Service\ProfileService::instance()->get_form_url();
            }

            return \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();
        }
        return (string) $redirect_to;
    }

    /**
     * Redirect users to the matchmaking questionnaire after a PMPro checkout.
     *
     * @param string   $rurl        The default confirmation URL.
     * @param int      $user_id     The user who completed checkout.
     * @param object   $pmpro_level The PMPro level object.
     * @return string Redirect URL.
     */
    public function custom_pmpro_level_based_registration_redirect(string $rurl, int $user_id, object $pmpro_level): string
    {
        if (!empty($pmpro_level->id)) {
            $lid = (int) $pmpro_level->id;
            if (\Matchmaker\Core\PMProSync::instance()->is_service_level($lid)) {
                return \Matchmaker\Service\ProfileService::instance()->get_dashboard_url();
            }
            return \Matchmaker\Service\ProfileService::instance()->get_form_url();
        }
        return $rurl;
    }

    /**
     * Hide the WordPress admin bar for subscribers.
     *
     * @param bool $show_admin_bar Whether to show the admin bar.
     * @return bool False for subscribers, original value otherwise.
     */
    public function custom_hide_admin_bar_for_subscribers(bool $show_admin_bar): bool
    {
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            if (in_array('subscriber', (array) $user->roles, true) && !user_can($user, 'manage_matchmaker') && !user_can($user, 'manage_options')) {
                return false;
            }
        }
        return $show_admin_bar;
    }

    /**
     * Inject CSS and JavaScript to enhance the PMPro login page appearance.
     *
     * Adds a subtitle, customizes heading text, adds a sign-up CTA, and adjusts link labels.
     * Only runs on the PMPro login page.
     *
     * @return void
     */
    public function custom_pmpro_login_page_design(): void
    {
        if (function_exists('pmpro_is_login_page') && !pmpro_is_login_page()) {
            return;
        }

        $signup_url = (function_exists('pmpro_url') && !empty(pmpro_url('checkout')))
            ? esc_url(add_query_arg('pmpro_level', '3', pmpro_url('checkout')))
            : esc_url(home_url('/membership-checkout/?pmpro_level=3'));
        ?>
        <style>
            #pmpro_login .pmpro_card_title,
            #pmpro_login h2.pmpro_card_title {
                font-family: 'Marcellus SC', serif !important;
                font-weight: 400 !important;
                font-size: 27px !important;
                color: #000000 !important;
                margin: 0 0 8px !important;
                border: none !important;
                padding-left: 38px !important;
            }

            .pmpro-login-subtitle {
                font-family: 'Poppins', sans-serif !important;
                font-weight: 400 !important;
                font-size: 14px !important;
                color: #000000A8 !important;
                margin: 0 0 24px !important;
                line-height: 1.4 !important;
                padding-left: 38px !important;
            }

            .pmpro-bottom-signup {
                font-family: 'Poppins', sans-serif !important;
                font-weight: 400 !important;
                font-size: 14px !important;
                color: #000000A8 !important;
                text-align: center !important;
                margin: 24px 0 0 !important;
                padding: 0 !important;
            }
            .pmpro-bottom-signup a {
                color: #000000 !important;
                font-weight: 600 !important;
                text-decoration: none !important;
            }
            .pmpro-bottom-signup a:hover {
                color: #d6712c !important;
                text-decoration: underline !important;
            }

            #pmpro_login .pmpro_actions_nav a,
            #pmpro_login .pmpro_card_actions a {
                font-family: 'Inter', sans-serif !important;
                font-weight: 400 !important;
                font-size: 14px !important;
                color: #000000 !important;
                text-decoration: none !important;
            }
            #pmpro_login .pmpro_actions_nav a:hover,
            #pmpro_login .pmpro_card_actions a:hover {
                color: #d6712c !important;
                text-decoration: underline !important;
            }
        </style>

        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var title = document.querySelector('#pmpro_login .pmpro_card_title, #pmpro_login h2.pmpro_card_title');
            if (title) {
                title.textContent = '<?php echo esc_js(__('Sign Into Your Account', 'matchmaker')); ?>';
            }

            if (title && !document.querySelector('.pmpro-login-subtitle')) {
                var subtitle = document.createElement('p');
                subtitle.className = 'pmpro-login-subtitle';
                subtitle.textContent = '<?php echo esc_js(__('Please enter your email and password below.', 'matchmaker')); ?>';
                title.parentNode.insertBefore(subtitle, title.nextSibling);
            }

            var form = document.querySelector('#loginform');
            if (form && !document.querySelector('.pmpro-bottom-signup')) {
                var signup = document.createElement('p');
                signup.className = 'pmpro-bottom-signup';
                signup.innerHTML = '<?php echo esc_js(__("Don't have an account?", 'matchmaker')); ?> <a href="<?php echo $signup_url; ?>"><?php echo esc_js(__('Sign Up', 'matchmaker')); ?></a>';
                form.parentNode.insertBefore(signup, form.nextSibling);
            }

            var forgotLink = document.querySelector('#pmpro_login .pmpro_actions_nav a, #pmpro_login .pmpro_card_actions a');
            if (forgotLink) {
                forgotLink.textContent = '<?php echo esc_js(__('Forget password', 'matchmaker')); ?>';
            }
        });
        </script>
        <?php
    }

    /**
     * Inject JavaScript to enhance the username field strictly on the PMPro member profile edit form.
     *
     * Adds client-side space prevention, character pattern validation, and helpful hints.
     * Strictly isolated from the PMPro login form.
     *
     * @return void
     */
    public function custom_pmpro_profile_edit_username_script(): void
    {
        if (function_exists('pmpro_is_login_page') && pmpro_is_login_page()) {
            return;
        }
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            /* PMPro Profile Edit Username Field Enhancements - strictly scoped to member profile edit forms */
            var profileForm = document.querySelector('#pmpro_member_profile_edit, #member-profile-edit, form.pmpro_form_profile, form[action*="member-profile-edit"]');
            if (!profileForm) {
                return;
            }
            var usernameInput = profileForm.querySelector('input[name="user_login"], input[name="username"]');
            if (usernameInput) {
                usernameInput.setAttribute('pattern', '^[a-zA-Z0-9_\\-\\.]+$');
                usernameInput.setAttribute('minlength', '3');
                usernameInput.setAttribute('maxlength', '60');
                usernameInput.setAttribute('placeholder', '<?php echo esc_js(__('Enter username', 'matchmaker')); ?>');
                
                var parentField = usernameInput.closest('.pmpro_form_field') || usernameInput.parentElement;
                if (parentField && !parentField.querySelector('.mm-username-hint')) {
                    var hint = document.createElement('p');
                    hint.className = 'pmpro_form_hint mm-username-hint';
                    hint.style.cssText = 'font-size: 12px; color: #6B7280; margin-top: 4px;';
                    hint.textContent = '<?php echo esc_js(__('No spaces allowed. Use letters, numbers, underscores, dashes, and periods.', 'matchmaker')); ?>';
                    parentField.appendChild(hint);
                }

                usernameInput.addEventListener('keydown', function (e) {
                    if (e.key === ' ' || e.keyCode === 32) {
                        e.preventDefault();
                    }
                });

                usernameInput.addEventListener('input', function () {
                    this.value = this.value.replace(/\s+/g, '');
                });
            }
        });
        </script>
        <?php
    }

    /**
     * Add Username field to PMPro frontend member profile edit fields list.
     *
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    public function add_username_to_pmpro_profile_fields(array $fields): array
    {
        $ordered = [];
        foreach ($fields as $key => $label) {
            if ($key === 'display_name') {
                $ordered['user_login'] = __('Username', 'matchmaker');
            }
            $ordered[$key] = $label;
        }
        if (!isset($ordered['user_login'])) {
            $ordered['user_login'] = __('Username', 'matchmaker');
        }
        return $ordered;
    }

    /**
     * Validate and safely save username updates on PMPro member profile edit form.
     *
     * @param mixed     $errors Array or WP_Error object passed by reference.
     * @param bool      $update Whether this is an update.
     * @param \stdClass $user   User object passed by reference.
     * @return void
     */
    public function validate_and_save_pmpro_username_update(mixed &$errors, bool $update, \stdClass &$user): void
    {
        if (!$update || empty($user->ID)) {
            return;
        }

        $user_id = (int) $user->ID;
        $current_user_data = get_userdata($user_id);
        if (!$current_user_data) {
            return;
        }

        // Retrieve submitted username
        $submitted_username = '';
        if (isset($_POST['user_login'])) {
            $submitted_username = (string) wp_unslash($_POST['user_login']);
        } elseif (isset($_POST['username'])) {
            $submitted_username = (string) wp_unslash($_POST['username']);
        } elseif (isset($user->user_login)) {
            $submitted_username = (string) $user->user_login;
        }

        $submitted_username = trim($submitted_username);
        if ($submitted_username === '') {
            return;
        }

        $current_login = (string) $current_user_data->user_login;
        if (strcasecmp($submitted_username, $current_login) === 0 && $submitted_username === $current_login) {
            return; // No change
        }

        // 1. Check for spaces
        if (preg_match('/\s/', $submitted_username)) {
            $msg = __('Username cannot contain spaces.', 'matchmaker');
            $this->add_profile_error($errors, 'username_spaces', $msg);
            return;
        }

        // 2. Check length (min 3, max 60)
        if (mb_strlen($submitted_username) < 3 || mb_strlen($submitted_username) > 60) {
            $msg = __('Username must be between 3 and 60 characters long.', 'matchmaker');
            $this->add_profile_error($errors, 'username_length', $msg);
            return;
        }

        // 3. Check format validity
        if (!validate_username($submitted_username)) {
            $msg = __('Username contains invalid characters.', 'matchmaker');
            $this->add_profile_error($errors, 'username_invalid', $msg);
            return;
        }

        // 4. Check database for existing username
        $existing_user_id = username_exists($submitted_username);
        if ($existing_user_id && (int) $existing_user_id !== $user_id) {
            $msg = __('This username is already taken. Please choose another.', 'matchmaker');
            $this->add_profile_error($errors, 'username_exists', $msg);
            return;
        }

        // 5. If there are other errors already accumulated, don't execute update yet
        $has_errors = is_array($errors) ? !empty($errors) : (is_object($errors) && method_exists($errors, 'has_errors') && $errors->has_errors());
        if ($has_errors) {
            return;
        }

        // 6. Safe database update of user_login and user_nicename on wp_users
        global $wpdb;
        $sanitized_login    = sanitize_user($submitted_username, true);
        $sanitized_nicename = sanitize_title($sanitized_login);

        if (empty($sanitized_login)) {
            $msg = __('Username contains invalid characters.', 'matchmaker');
            $this->add_profile_error($errors, 'username_invalid', $msg);
            return;
        }

        $updated = $wpdb->update(
            $wpdb->users,
            [
                'user_login'    => $sanitized_login,
                'user_nicename' => $sanitized_nicename,
            ],
            ['ID' => $user_id],
            ['%s', '%s'],
            ['%d']
        );

        if ($updated === false) {
            $msg = __('Could not update username. Please try again.', 'matchmaker');
            $this->add_profile_error($errors, 'username_db_error', $msg);
            return;
        }

        // Clear user cache in WordPress core
        clean_user_cache($user_id);

        // Update $user object reference
        $user->user_login = $sanitized_login;

        // If updating the currently logged-in user, refresh auth cookie and session
        if ($user_id === get_current_user_id()) {
            if (function_exists('wp_set_auth_cookie')) {
                wp_set_auth_cookie($user_id, true);
            }
            if (function_exists('wp_set_current_user')) {
                wp_set_current_user($user_id);
            }
        }

        // Log the change
        \Matchmaker\Repository\MatchRepository::instance()->log_event(
            'profile',
            'username_updated',
            sprintf(__('Username updated to %s', 'matchmaker'), $sanitized_login),
            sprintf(__('User #%d changed username from "%s" to "%s".', 'matchmaker'), $user_id, $current_login, $sanitized_login),
            [
                'user_id'      => $user_id,
                'old_username' => $current_login,
                'new_username' => $sanitized_login,
            ],
            null,
            $user_id,
            $current_user_data->user_email,
            'info'
        );
    }

    /**
     * Intercept standard WordPress profile update errors.
     *
     * @param mixed $errors
     * @param bool  $update
     * @param mixed $user
     * @return void
     */
    public function validate_and_save_wp_username_update(mixed &$errors, bool $update, mixed &$user): void
    {
        if (is_object($user) && isset($user->ID)) {
            $std_user = new \stdClass();
            $std_user->ID = (int) $user->ID;
            $std_user->user_login = isset($user->user_login) ? (string) $user->user_login : '';
            $this->validate_and_save_pmpro_username_update($errors, $update, $std_user);
            if (isset($std_user->user_login)) {
                $user->user_login = $std_user->user_login;
            }
        }
    }

    /**
     * Helper to append error messages to array or WP_Error.
     *
     * @param mixed  $errors
     * @param string $code
     * @param string $message
     * @return void
     */
    private function add_profile_error(mixed &$errors, string $code, string $message): void
    {
        if (is_array($errors)) {
            $errors[] = $message;
        } elseif (is_object($errors) && method_exists($errors, 'add')) {
            $errors->add($code, $message);
        }
    }

    /**
     * Redirect member to the PMPro membership account page after submitting the frontend profile edit form.
     *
     * @param int   $user_id
     * @param mixed $old_user_data
     * @param mixed $userdata
     * @return void
     */
    public function redirect_after_pmpro_profile_update(int $user_id, mixed $old_user_data = null, mixed $userdata = null): void
    {
        if (function_exists('is_admin') && is_admin()) {
            return;
        }

        if (isset($_POST['action']) && $_POST['action'] === 'update-profile') {
            $account_url = \Matchmaker\Service\ProfileService::instance()->get_membership_account_url();
            if (!empty($account_url)) {
                wp_safe_redirect($account_url);
                if (defined('MM_UNIT_TESTS')) {
                    return;
                }
                if (!headers_sent()) {
                    exit;
                } else {
                    echo '<script>window.location.href = ' . json_encode($account_url) . ';</script>';
                    exit;
                }
            }
        }
    }

    /**
     * Render the DOB input, Age Confirmation, Privacy Policy, and AUP consent checkboxes on the PMPro checkout page.
     * Only shown for logged-out users (new registrations / guest checkouts).
     *
     * @return void
     */
    public function render_checkout_privacy_policy_checkbox(): void
    {
        if (is_user_logged_in()) {
            return;
        }

        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;

        $phone_val       = sanitize_text_field((string) ($_REQUEST['phone_number'] ?? $_POST['phone_number'] ?? ''));
        $dob_val         = sanitize_text_field((string) ($_REQUEST['user_dob'] ?? $_POST['user_dob'] ?? ''));
        $age_checked     = (!empty($_REQUEST['mm_age_confirmed']) || !empty($_POST['mm_age_confirmed']) || !empty($_REQUEST['age_confirmed']) || !empty($_POST['age_confirmed'])) ? ' checked="checked"' : '';
        $privacy_checked = (!empty($_REQUEST['privacy_policy_consent']) || !empty($_POST['privacy_policy_consent']) || !empty($_REQUEST['mm_privacy_policy_consent']) || !empty($_POST['mm_privacy_policy_consent'])) ? ' checked="checked"' : '';
        $aup_checked     = (!empty($_REQUEST['mm_aup_consent']) || !empty($_POST['mm_aup_consent']) || !empty($_REQUEST['aup_consent']) || !empty($_POST['aup_consent'])) ? ' checked="checked"' : '';
        $sms_tx_checked  = !empty($_REQUEST['mm_sms_transactional_consent']) || !empty($_POST['mm_sms_transactional_consent']) ? ' checked="checked"' : '';
        $sms_mk_checked  = !empty($_REQUEST['mm_sms_marketing_consent']) || !empty($_POST['mm_sms_marketing_consent']) ? ' checked="checked"' : '';

        $privacy_url = function_exists('home_url') ? home_url('/privacy-policy/') : 'https://arabzawaj.org/privacy-policy/';
        $aup_url     = function_exists('home_url') ? home_url('/law-enforcement-requests-member-safety-policy/') : 'https://arabzawaj.org/law-enforcement-requests-member-safety-policy/';
        $terms_url   = 'https://arabzawaj.org/terms-conditions/';

        if (function_exists('wp_enqueue_script')) {
            $plugin_url = defined('MM_URL') ? MM_URL : plugin_dir_url(dirname(__FILE__, 3));
            $mask_file  = dirname(__DIR__, 2) . '/assets/js/phone-mask.js';
            $base_ver   = defined('MM_VERSION') ? MM_VERSION : '2.18.0';
            $mask_ver   = $base_ver . '.' . (file_exists($mask_file) ? (string) filemtime($mask_file) : '0');
            wp_enqueue_script('mm-phone-mask', $plugin_url . 'assets/js/phone-mask.js', [], $mask_ver, true);
        }

        ?>
        <style>
        #pmpro_privacy_policy_wrapper {
            width: 100% !important;
            max-width: 100% !important;
            flex: 0 0 100% !important;
            grid-column: 1 / -1 !important;
            clear: both !important;
            box-sizing: border-box !important;
            margin: 16px 0 20px 0 !important;
            display: block !important;
        }
        #pmpro_privacy_policy_wrapper .pmpro_checkout-field {
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            clear: both !important;
        }
        #pmpro_privacy_policy_wrapper input[type="date"],
        #pmpro_privacy_policy_wrapper input[type="tel"],
        #pmpro_privacy_policy_wrapper #mm_phone_number,
        #pmpro_privacy_policy_wrapper #user_dob {
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            display: block !important;
        }
        #pmpro_privacy_policy_wrapper .pmpro_checkout-field-age-confirm,
        #pmpro_privacy_policy_wrapper .pmpro_checkout-field-privacy-policy,
        #pmpro_privacy_policy_wrapper .pmpro_checkout-field-aup,
        #pmpro_privacy_policy_wrapper .pmpro_checkout-field-sms-consent {
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
        }
        </style>
        <div id="pmpro_privacy_policy_wrapper" class="pmpro_checkout-fields-compliance" style="width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; grid-column: 1 / -1 !important; clear: both !important; margin: 16px 0 20px 0; box-sizing: border-box; display: block;">

            <!-- 0. Phone Number Field (right after Confirm Email) -->
            <div class="pmpro_checkout-field pmpro_checkout-field-phone_number pmpro_checkout-field-tel" style="width: 100% !important; max-width: 100% !important; margin: 16px 0; box-sizing: border-box;">
                <label for="mm_phone_number" class="pmpro_label"><?php esc_html_e('Phone Number', 'matchmaker'); ?> <span class="pmpro_asterisk" style="color: #e11d48; font-weight: bold;">*</span></label>
                <input type="tel" id="mm_phone_number" name="phone_number" value="<?php echo esc_attr($phone_val); ?>" data-mm-phone-mask="1" required="required" placeholder="(555) 123-4567" class="input pmpro_required pmpro_input" style="width: 100% !important; max-width: 100% !important; box-sizing: border-box !important;" />
            </div>

            <!-- 1. Date of Birth Field -->
            <div class="pmpro_checkout-field pmpro_checkout-field-user_dob pmpro_checkout-field-date" style="width: 100% !important; max-width: 100% !important; margin: 16px 0; box-sizing: border-box;">
                <label for="user_dob" class="pmpro_label"><?php esc_html_e('Date of Birth', 'matchmaker'); ?> <span class="pmpro_asterisk" style="color: #e11d48; font-weight: bold;">*</span></label>
                <input type="date" id="user_dob" name="user_dob" value="<?php echo esc_attr($dob_val); ?>" required="required" max="<?php echo esc_attr(date('Y-m-d')); ?>" class="input pmpro_required pmpro_input" style="width: 100% !important; max-width: 100% !important; box-sizing: border-box !important;" />
                <div id="mm_dob_error" style="display: none; color: #e11d48; font-size: 13px; font-weight: 500; margin-top: 6px; line-height: 1.4;"></div>
            </div>

            <!-- 2. Age Confirmation Card -->
            <div class="pmpro_checkout-field pmpro_checkout-field-age-confirm" style="width: 100% !important; max-width: 100% !important; margin-bottom: 16px; padding: 14px 16px; background: #FFFDF9; border: 1px solid #F0E6D8; border-radius: 8px; box-sizing: border-box;">
                <div style="font-weight: 700; font-size: 14px; color: #1e293b; margin-bottom: 6px;">
                    <?php esc_html_e('Confirm your age', 'matchmaker'); ?>
                </div>
                <div style="font-size: 13px; line-height: 1.5; color: #475569; margin-bottom: 10px;">
                    <?php esc_html_e('You must be at least 18 years old and have reached the age of legal majority where you live, whichever is higher, to use Arab Zawaj.', 'matchmaker'); ?>
                </div>
                <div class="pmpro_checkout-field-inner" style="display: flex; align-items: flex-start; gap: 10px;">
                    <input type="checkbox" id="mm_age_confirmed" name="mm_age_confirmed" value="1" <?php echo $age_checked; ?> required="required" style="margin-top: 3px; accent-color: #CC723F; width: 18px; height: 18px; cursor: pointer;" />
                    <label for="mm_age_confirmed" class="pmpro_label" style="font-size: 14px; line-height: 1.5; color: #334155; margin: 0; cursor: pointer; display: inline;">
                        <?php esc_html_e('I confirm that I meet these age requirements.', 'matchmaker'); ?> <span class="pmpro_asterisk" style="color: #e11d48; font-weight: bold;">*</span>
                    </label>
                </div>
            </div>

            <!-- 3. Privacy Policy Checkbox Card -->
            <div class="pmpro_checkout-field pmpro_checkout-field-checkbox pmpro_checkout-field-privacy-policy" style="width: 100% !important; max-width: 100% !important; margin-bottom: 12px; padding: 14px 16px; background: #FFFDF9; border: 1px solid #F0E6D8; border-radius: 8px; box-sizing: border-box;">
                <div class="pmpro_checkout-field-inner" style="display: flex; align-items: flex-start; gap: 10px;">
                    <input type="checkbox" id="privacy_policy_consent" name="privacy_policy_consent" value="1" <?php echo $privacy_checked; ?> required="required" style="margin-top: 3px; accent-color: #CC723F; width: 18px; height: 18px; cursor: pointer;" />
                    <label for="privacy_policy_consent" class="pmpro_label" style="font-size: 14px; line-height: 1.5; color: #334155; margin: 0; cursor: pointer; display: inline;">
                        <?php
                        printf(
                            /* translators: %s: Privacy Policy link */
                            __('I have read and agree to the %s <span class="pmpro_asterisk" style="color: #e11d48; font-weight: bold;">*</span>', 'matchmaker'),
                            '<a href="' . esc_url($privacy_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('Privacy Policy', 'matchmaker') . '</a>'
                        );
                        ?>
                    </label>
                </div>
            </div>

            <!-- 4. AUP Checkbox Card -->
            <div class="pmpro_checkout-field pmpro_checkout-field-checkbox pmpro_checkout-field-aup" style="width: 100% !important; max-width: 100% !important; margin-bottom: 16px; padding: 14px 16px; background: #FFFDF9; border: 1px solid #F0E6D8; border-radius: 8px; box-sizing: border-box;">
                <div class="pmpro_checkout-field-inner" style="display: flex; align-items: flex-start; gap: 10px;">
                    <input type="checkbox" id="mm_aup_consent" name="mm_aup_consent" value="1" <?php echo $aup_checked; ?> required="required" style="margin-top: 3px; accent-color: #CC723F; width: 18px; height: 18px; cursor: pointer;" />
                    <label for="mm_aup_consent" class="pmpro_label" style="font-size: 14px; line-height: 1.5; color: #334155; margin: 0; cursor: pointer; display: inline;">
                        <?php
                        printf(
                            /* translators: %s: AUP link */
                            __('I have read and agree to the %s <span class="pmpro_asterisk" style="color: #e11d48; font-weight: bold;">*</span>', 'matchmaker'),
                            '<a href="' . esc_url($aup_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('AUP', 'matchmaker') . '</a>'
                        );
                        ?>
                    </label>
                </div>
            </div>

            <!-- 5. Transactional SMS Consent Checkbox (Optional, no optional label) -->
            <div class="pmpro_checkout-field pmpro_checkout-field-checkbox pmpro_checkout-field-sms-consent" style="width: 100% !important; max-width: 100% !important; margin-bottom: 12px; padding: 14px 16px; background: #FFFDF9; border: 1px solid #F0E6D8; border-radius: 8px; box-sizing: border-box;">
                <div class="pmpro_checkout-field-inner" style="display: flex; align-items: flex-start; gap: 10px;">
                    <input type="checkbox" id="mm_sms_transactional_consent" name="mm_sms_transactional_consent" value="1" <?php echo $sms_tx_checked; ?> style="margin-top: 3px; accent-color: #CC723F; width: 18px; height: 18px; flex-shrink: 0; cursor: pointer;" />
                    <label for="mm_sms_transactional_consent" class="pmpro_label" style="font-size: 13px; line-height: 1.55; color: #334155; margin: 0; cursor: pointer; display: inline;">
                        <?php
                        printf(
                            esc_html__('I agree to receive recurring transactional and informational text messages from Arab Zawaj regarding my membership, account notifications, matchmaking updates, potential matches, and introductions. Message frequency varies. Message and data rates may apply. Reply STOP to opt out or HELP for assistance. Consent is not a condition of membership or purchase. See our %1$s and %2$s.', 'matchmaker'),
                            '<a href="' . esc_url($terms_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('Terms & Conditions', 'matchmaker') . '</a>',
                            '<a href="' . esc_url($privacy_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('Privacy Policy', 'matchmaker') . '</a>'
                        );
                        ?>
                    </label>
                </div>
            </div>

            <!-- 6. Marketing SMS Consent Checkbox (Optional, no optional label) -->
            <div class="pmpro_checkout-field pmpro_checkout-field-checkbox pmpro_checkout-field-sms-consent" style="width: 100% !important; max-width: 100% !important; margin-bottom: 16px; padding: 14px 16px; background: #FFFDF9; border: 1px solid #F0E6D8; border-radius: 8px; box-sizing: border-box;">
                <div class="pmpro_checkout-field-inner" style="display: flex; align-items: flex-start; gap: 10px;">
                    <input type="checkbox" id="mm_sms_marketing_consent" name="mm_sms_marketing_consent" value="1" <?php echo $sms_mk_checked; ?> style="margin-top: 3px; accent-color: #CC723F; width: 18px; height: 18px; flex-shrink: 0; cursor: pointer;" />
                    <label for="mm_sms_marketing_consent" class="pmpro_label" style="font-size: 13px; line-height: 1.55; color: #334155; margin: 0; cursor: pointer; display: inline;">
                        <?php
                        printf(
                            esc_html__('I agree to receive recurring marketing and promotional text messages from Arab Zawaj, including promotional offers, special announcements, and upcoming events. Message frequency varies. Message and data rates may apply. Reply STOP to opt out or HELP for assistance. Consent is not a condition of membership or purchase. See our %1$s and %2$s.', 'matchmaker'),
                            '<a href="' . esc_url($terms_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('Terms & Conditions', 'matchmaker') . '</a>',
                            '<a href="' . esc_url($privacy_url) . '" target="_blank" rel="noopener noreferrer" style="color: #CC723F; font-weight: 600; text-decoration: underline;">' . esc_html__('Privacy Policy', 'matchmaker') . '</a>'
                        );
                        ?>
                    </label>
                </div>
            </div>

        </div>
        <script>
        (function() {
            function calculateAge(dobString) {
                if (!dobString) return null;
                var parts = dobString.split('-');
                if (parts.length !== 3) return null;
                var y = parseInt(parts[0], 10);
                var m = parseInt(parts[1], 10) - 1;
                var d = parseInt(parts[2], 10);
                var birthDate = new Date(y, m, d);
                if (isNaN(birthDate.getTime())) return null;

                var today = new Date();
                var age = today.getFullYear() - birthDate.getFullYear();
                var monthDiff = today.getMonth() - birthDate.getMonth();
                if (monthDiff < 0) {
                    age--;
                } else if (monthDiff === 0) {
                    if (today.getDate() < birthDate.getDate()) {
                        age--;
                    }
                }
                var isFuture = (birthDate.getTime() > today.getTime());
                return { age: age, isFuture: isFuture };
            }

            function getPaymentContainer() {
                return document.getElementById('pmpro_payment_information_fields');
            }

            function syncAgeGateState(showFeedback) {
                var dobInput = document.getElementById('user_dob');
                var errDiv = document.getElementById('mm_dob_error');
                var ageCheckbox = document.getElementById('mm_age_confirmed');
                var paymentContainer = getPaymentContainer();

                if (!dobInput) return true;

                var dobVal = (dobInput.value || '').trim();
                var isDobValid18 = false;
                var errorMessage = '';

                if (!dobVal) {
                    if (showFeedback) {
                        errorMessage = '<?php echo esc_js(__('Please enter your date of birth.', 'matchmaker')); ?>';
                    }
                } else {
                    var ageResult = calculateAge(dobVal);
                    if (!ageResult || ageResult.isFuture || ageResult.age < 18) {
                        errorMessage = '<?php echo esc_js(__('You do not meet the minimum age requirement (18+) to use Arab Zawaj.', 'matchmaker')); ?>';
                    } else {
                        isDobValid18 = true;
                    }
                }

                // Error UI
                if (errDiv) {
                    if (errorMessage) {
                        errDiv.textContent = errorMessage;
                        errDiv.style.display = 'block';
                    } else {
                        errDiv.textContent = '';
                        errDiv.style.display = 'none';
                    }
                }

                if (errorMessage) {
                    dobInput.style.borderColor = '#e11d48';
                } else {
                    dobInput.style.borderColor = '';
                }

                // Gate payment container: requires valid 18+ DOB and age confirmed checkbox
                var isAgeConfirmed = Boolean(ageCheckbox ? ageCheckbox.checked : false);
                var canShowPayment = (isDobValid18 ? isAgeConfirmed : false);

                if (paymentContainer) {
                    paymentContainer.style.display = canShowPayment ? 'block' : 'none';
                }

                return (isDobValid18 ? isAgeConfirmed : false);
            }

            function placeComplianceFields() {
                var wrapper = document.getElementById('pmpro_privacy_policy_wrapper');
                if (!wrapper) return;
                
                // Target confirm email row or field
                var confirmEmail = document.getElementById('bconfirmemail') 
                    || document.querySelector('input[name="bconfirmemail"]')
                    || document.getElementById('bemail')
                    || document.querySelector('input[name="bemail"]');
                    
                if (confirmEmail) {
                    var container = confirmEmail.closest('.pmpro_checkout-field') 
                        || confirmEmail.closest('tr') 
                        || confirmEmail.closest('div.pmpro_form_field')
                        || confirmEmail.closest('.form-group')
                        || confirmEmail.parentElement;

                    if (container) {
                        // If container is inside a multi-column row container (.pmpro_cols-2, .row, etc.),
                        // insert AFTER that entire container row so wrapper stays full width.
                        var colsRow = container.closest('.pmpro_cols-2')
                            || container.closest('.pmpro_checkout-fields-row')
                            || container.closest('.row');

                        var target = colsRow || container;
                        if (target) {
                            if (target.parentNode) {
                                if (target.nextSibling !== wrapper) {
                                    target.parentNode.insertBefore(wrapper, target.nextSibling);
                                }
                            }
                        }
                    }

                    // Dynamically inherit input classes from confirmEmail for perfect styling consistency
                    var userDob = document.getElementById('user_dob');
                    var phoneInput = document.getElementById('mm_phone_number');
                    [userDob, phoneInput].forEach(function(el) {
                        if (el) {
                            if (confirmEmail) {
                                if (confirmEmail.className) {
                                    var classes = confirmEmail.className.split(/\s+/);
                                    for (var i = 0; i < classes.length; i++) {
                                        var cls = classes[i].trim();
                                        if (cls) {
                                            if (!el.classList.contains(cls)) {
                                                el.classList.add(cls);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    });

                    // Dynamically inherit label classes if available
                    var confirmLabel = container ? container.querySelector('label') : null;
                    var dobLabel = wrapper.querySelector('label[for="user_dob"]');
                    var phoneLabel = wrapper.querySelector('label[for="mm_phone_number"]');
                    [dobLabel, phoneLabel].forEach(function(lbl) {
                        if (lbl) {
                            if (confirmLabel) {
                                if (confirmLabel.className) {
                                    var lClasses = confirmLabel.className.split(/\s+/);
                                    for (var j = 0; j < lClasses.length; j++) {
                                        var lCls = lClasses[j].trim();
                                        if (lCls) {
                                            if (!lbl.classList.contains(lCls)) {
                                                lbl.classList.add(lCls);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }

            function initAgeGateEvents() {
                var wrapper = document.getElementById('pmpro_privacy_policy_wrapper');
                if (!wrapper || wrapper.dataset.ageGateBound === '1') {
                    syncAgeGateState(false);
                    return;
                }
                wrapper.dataset.ageGateBound = '1';

                var dobInput = document.getElementById('user_dob');
                var ageCheckbox = document.getElementById('mm_age_confirmed');

                if (dobInput) {
                    dobInput.addEventListener('input', function() {
                        syncAgeGateState(true);
                    });
                    dobInput.addEventListener('change', function() {
                        syncAgeGateState(true);
                    });
                    dobInput.addEventListener('blur', function() {
                        if (dobInput.value) {
                            syncAgeGateState(true);
                        }
                    });
                }

                if (ageCheckbox) {
                    ageCheckbox.addEventListener('change', function() {
                        syncAgeGateState(false);
                    });
                }

                // Initial payment container gating state
                syncAgeGateState(false);

                // Intercept submission to prevent submit if DOB is invalid or under 18
                var form = document.getElementById('pmpro_form') 
                    || (dobInput ? dobInput.closest('form') : null)
                    || document.querySelector('form.pmpro_form');

                function handleFormSubmit(e) {
                    var dobVal = dobInput ? (dobInput.value || '').trim() : '';
                    var ageResult = calculateAge(dobVal);
                    var isConfirmed = Boolean(ageCheckbox ? ageCheckbox.checked : false);

                    if (!dobVal || !ageResult || ageResult.isFuture || ageResult.age < 18) {
                        if (e) {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                        }
                        syncAgeGateState(true);
                        if (dobInput) {
                            dobInput.focus();
                            dobInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }

                    if (!isConfirmed) {
                        if (e) {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                        }
                        if (ageCheckbox) {
                            ageCheckbox.focus();
                            ageCheckbox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }

                    return true;
                }

                if (form) {
                    form.addEventListener('submit', handleFormSubmit, true);
                }

                var submitBtn = document.getElementById('pmpro_btn-submit');
                if (submitBtn) {
                    submitBtn.addEventListener('click', function(e) {
                        var dobVal = dobInput ? (dobInput.value || '').trim() : '';
                        var ageResult = calculateAge(dobVal);
                        if (!dobVal || !ageResult || ageResult.isFuture || ageResult.age < 18) {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                            syncAgeGateState(true);
                            if (dobInput) {
                                dobInput.focus();
                                dobInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                            return false;
                        }
                    }, true);
                }
            }

            function setup() {
                placeComplianceFields();
                initAgeGateEvents();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', setup);
            } else {
                setup();
            }
            setTimeout(setup, 300);
        })();
        </script>
        <?php
    }

    /**
     * Validates DOB, age requirement (18+), Age Confirmation, Privacy Policy, and AUP consent during PMPro checkout.
     * Only enforced for logged-out users creating a new account.
     *
     * @param bool $okay
     * @return bool
     */
    public function check_privacy_policy_consent(bool $okay): bool
    {
        if (!$okay) {
            return false;
        }

        // Already logged in users have already agreed upon initial registration
        if (is_user_logged_in()) {
            return true;
        }

        $is_checkout = !empty($_REQUEST['submit-checkout']) 
            || isset($_POST['submit-checkout']) 
            || isset($_POST['bemail']) 
            || isset($_POST['pmpro_level'])
            || (function_exists('pmpro_is_checkout') && pmpro_is_checkout());

        if (!$is_checkout) {
            return $okay;
        }

        global $pmpro_msg, $pmpro_msgt;

        // 0. Validate Phone Number (if submitted via checkout form)
        $raw_phone = sanitize_text_field((string) ($_REQUEST['phone_number'] ?? $_POST['phone_number'] ?? ''));
        if (isset($_REQUEST['phone_number']) || isset($_POST['phone_number'])) {
            $phone_digits = preg_replace('/\D+/', '', $raw_phone) ?? '';
            if (strlen($phone_digits) < 7) {
                $pmpro_msg  = __('Please enter a valid phone number.', 'matchmaker');
                $pmpro_msgt = 'pmpro_error';
                return false;
            }
        }

        // 1. Validate Date of Birth & Minimum Age (18+)
        $raw_dob = sanitize_text_field((string) ($_REQUEST['user_dob'] ?? $_POST['user_dob'] ?? ''));
        if ($raw_dob === '') {
            $pmpro_msg  = __('Please enter your date of birth.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        $dob_timestamp = strtotime($raw_dob);
        if ($dob_timestamp === false) {
            $pmpro_msg  = __('Please enter a valid date of birth.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        try {
            $birth_dt = new \DateTime($raw_dob);
            $today    = new \DateTime('today');
            $age      = (int) $birth_dt->diff($today)->y;
            if ($birth_dt > $today || $age < 18) {
                $pmpro_msg  = __('You do not meet the minimum age requirement to use Arab Zawaj.', 'matchmaker');
                $pmpro_msgt = 'pmpro_error';
                return false;
            }
        } catch (\Exception $e) {
            $pmpro_msg  = __('Please enter a valid date of birth.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        // 2. Validate Age Confirmation Checkbox
        $age_confirmed = !empty($_REQUEST['mm_age_confirmed']) 
            || !empty($_POST['mm_age_confirmed'])
            || !empty($_REQUEST['age_confirmed']) 
            || !empty($_POST['age_confirmed']);

        if (!$age_confirmed) {
            $pmpro_msg  = __('You must confirm that you meet the age requirements.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        // 3. Validate Privacy Policy Consent Checkbox
        $privacy_consent = !empty($_REQUEST['privacy_policy_consent']) 
            || !empty($_POST['privacy_policy_consent']) 
            || !empty($_REQUEST['mm_privacy_policy_consent']) 
            || !empty($_POST['mm_privacy_policy_consent']);

        if (!$privacy_consent) {
            $pmpro_msg  = __('You must agree to the Privacy Policy to complete your registration.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        // 4. Validate AUP Consent Checkbox
        $aup_consent = !empty($_REQUEST['mm_aup_consent']) 
            || !empty($_POST['mm_aup_consent'])
            || !empty($_REQUEST['aup_consent']) 
            || !empty($_POST['aup_consent']);

        if (!$aup_consent) {
            $pmpro_msg  = __('You must agree to the Acceptable Use Policy (AUP) to complete your registration.', 'matchmaker');
            $pmpro_msgt = 'pmpro_error';
            return false;
        }

        return true;
    }

    /**
     * Save phone number, DOB, and compliance/SMS consent timestamps on successful checkout.
     *
     * @param int   $user_id
     * @param mixed $morder
     * @return void
     */
    public function save_privacy_policy_consent_on_checkout(int $user_id, mixed $morder = null): void
    {
        $this->save_checkout_and_registration_fields($user_id, true);
    }

    /**
     * Save phone number, DOB, and compliance/SMS consent timestamps on standard user registration.
     *
     * @param int $user_id
     * @return void
     */
    public function save_privacy_policy_consent_on_user_register(int $user_id): void
    {
        $this->save_checkout_and_registration_fields($user_id, false);
    }

    /**
     * Shared helper to persist checkout/registration phone number, DOB, and consents.
     *
     * @param int  $user_id
     * @param bool $sync_pool Whether to sync birth_date to matchmaking_pool if row exists.
     * @return void
     */
    private function save_checkout_and_registration_fields(int $user_id, bool $sync_pool): void
    {
        if ($user_id <= 0) {
            return;
        }

        $repo = \Matchmaker\Repository\MatchRepository::instance();

        // 0. Save formatted Phone Number (same usermeta key as questionnaire form)
        $raw_phone = sanitize_text_field((string) ($_REQUEST['phone_number'] ?? $_POST['phone_number'] ?? ''));
        if ($raw_phone !== '') {
            $formatted_phone = $repo->format_phone_number($raw_phone);
            if ($formatted_phone !== '') {
                update_user_meta($user_id, 'phone_number', $formatted_phone);
            }
        }

        // 1. Save Date of Birth
        $raw_dob = sanitize_text_field((string) ($_REQUEST['user_dob'] ?? $_POST['user_dob'] ?? ''));
        if (!empty($raw_dob) && strtotime($raw_dob) !== false) {
            $formatted_dob = gmdate('Y-m-d', (int) strtotime($raw_dob));
            update_user_meta($user_id, 'user_dob', $formatted_dob);
            update_user_meta($user_id, 'birth_date', $formatted_dob);

            if ($sync_pool) {
                $existing_pool = $repo->get_user_pool($user_id);
                if (!empty($existing_pool)) {
                    global $wpdb;
                    $pool_table = $wpdb->prefix . 'matchmaking_pool';
                    $wpdb->update($pool_table, ['birth_date' => $formatted_dob], ['user_id' => $user_id]);
                }
            }
        }

        // 2. Save Age Confirmation Timestamp
        $age_confirmed = !empty($_REQUEST['mm_age_confirmed'])
            || !empty($_POST['mm_age_confirmed'])
            || !empty($_REQUEST['age_confirmed'])
            || !empty($_POST['age_confirmed']);
        if ($age_confirmed) {
            update_user_meta($user_id, 'mm_age_confirmed', current_time('mysql'));
        }

        // 3. Save Privacy Policy Consent Timestamp
        $privacy_consent = !empty($_REQUEST['privacy_policy_consent'])
            || !empty($_POST['privacy_policy_consent'])
            || !empty($_REQUEST['mm_privacy_policy_consent'])
            || !empty($_POST['mm_privacy_policy_consent']);
        if ($privacy_consent) {
            update_user_meta($user_id, 'mm_privacy_policy_consent', current_time('mysql'));
        }

        // 4. Save AUP Consent Timestamp
        $aup_consent = !empty($_REQUEST['mm_aup_consent'])
            || !empty($_POST['mm_aup_consent'])
            || !empty($_REQUEST['aup_consent'])
            || !empty($_POST['aup_consent']);
        if ($aup_consent) {
            update_user_meta($user_id, 'mm_aup_consent', current_time('mysql'));
        }

        // 5. Save Optional SMS Consents (when checked)
        if (!empty($_REQUEST['mm_sms_transactional_consent']) || !empty($_POST['mm_sms_transactional_consent'])) {
            update_user_meta($user_id, 'mm_sms_transactional_consent', current_time('mysql'));
        }
        if (!empty($_REQUEST['mm_sms_marketing_consent']) || !empty($_POST['mm_sms_marketing_consent'])) {
            update_user_meta($user_id, 'mm_sms_marketing_consent', current_time('mysql'));
        }
    }
}

