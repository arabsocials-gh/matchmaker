<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin SMS / Twilio Gateway Page (4 Tabs, Separate Forms per Tab)
 *
 * Variables provided by AdminPortal::render_sms_page():
 * @var string                          $active_tab
 * @var bool                            $sms_enabled
 * @var bool                            $is_configured
 * @var array<string, string>           $masked_creds
 * @var bool                            $failure_alerts_enabled
 * @var string                          $failure_alert_email
 * @var bool                            $auto_match_approval
 * @var string                          $tpl_match_approval
 * @var string                          $tpl_manual
 * @var string                          $tpl_bulk
 * @var string                          $default_country_code
 * @var int                             $batch_size
 * @var int                             $batch_delay
 * @var string                          $status_callback_url
 * @var array<string, int>              $sms_stats
 * @var array<int, array<string,mixed>> $sms_logs
 * @var int                             $total_logs
 * @var int                             $current_page
 * @var int                             $total_pages
 * @var string                          $filter_status
 * @var string                          $filter_type
 * @var string                          $search_query
 */

$base_url = admin_url('admin.php?page=matchmaking-sms');
?>
<div class="wrap mm-admin-wrap">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 style="margin:0;font-size:24px;font-weight:700;display:flex;align-items:center;gap:10px;">
                📱 <?php esc_html_e('SMS Gateway (Twilio)', 'matchmaker'); ?>
            </h1>
            <p class="description" style="margin:4px 0 0;">
                <?php esc_html_e('Configure encrypted Twilio credentials, customize SMS templates, send bulk SMS via Action Scheduler, and monitor delivery logs & failure alerts.', 'matchmaker'); ?>
            </p>
        </div>
        <div>
            <?php if ($is_configured) : ?>
                <span style="background:#ECFDF5;color:#065F46;border:1px solid #10B981;font-weight:700;padding:6px 14px;border-radius:20px;font-size:13px;">
                    🟢 <?php esc_html_e('Twilio Gateway: Active & Configured', 'matchmaker'); ?>
                </span>
            <?php else : ?>
                <span style="background:#FFF7ED;color:#9A3412;border:1px solid #FDBA74;font-weight:700;padding:6px 14px;border-radius:20px;font-size:13px;">
                    🟠 <?php esc_html_e('Twilio Gateway: Inactive / Incomplete', 'matchmaker'); ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <?php settings_errors('mm_admin_notices'); ?>

    <!-- Tab Navigation -->
    <nav class="nav-tab-wrapper" style="margin-bottom:22px;">
        <a href="<?php echo esc_url(add_query_arg('tab', 'credentials', $base_url)); ?>" class="nav-tab <?php echo $active_tab === 'credentials' ? 'nav-tab-active' : ''; ?>">
            🔐 <?php esc_html_e('Credentials & Test SMS', 'matchmaker'); ?>
        </a>
        <a href="<?php echo esc_url(add_query_arg('tab', 'templates', $base_url)); ?>" class="nav-tab <?php echo $active_tab === 'templates' ? 'nav-tab-active' : ''; ?>">
            📝 <?php esc_html_e('Templates & Settings', 'matchmaker'); ?>
        </a>
        <a href="<?php echo esc_url(add_query_arg('tab', 'bulk', $base_url)); ?>" class="nav-tab <?php echo $active_tab === 'bulk' ? 'nav-tab-active' : ''; ?>">
            📨 <?php esc_html_e('Send Bulk / Direct SMS', 'matchmaker'); ?>
        </a>
        <a href="<?php echo esc_url(add_query_arg('tab', 'logs', $base_url)); ?>" class="nav-tab <?php echo $active_tab === 'logs' ? 'nav-tab-active' : ''; ?>">
            📊 <?php esc_html_e('SMS Logs & Failures', 'matchmaker'); ?>
            <?php if (!empty($sms_stats['failed'])) : ?>
                <span style="background:#DC2626;color:#fff;border-radius:10px;padding:1px 7px;font-size:11px;margin-left:4px;"><?php echo (int) $sms_stats['failed']; ?></span>
            <?php endif; ?>
        </a>
    </nav>

    <?php if ($active_tab === 'credentials') : ?>
        <!-- TAB 1, FORM A: TWILIO CREDENTIALS -->
        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:22px;margin-bottom:24px;">
            <h2 style="margin-top:0;border-bottom:1px solid #eee;padding-bottom:10px;">
                <?php esc_html_e('Twilio API Credentials (AES-256 Encrypted)', 'matchmaker'); ?>
            </h2>
            <p class="description">
                <?php esc_html_e('Credentials are encrypted in the database using AES-256-CBC and masked below. Leave a masked field unchanged to keep the existing secret.', 'matchmaker'); ?>
            </p>
            <form method="post" action="<?php echo esc_url(add_query_arg('tab', 'credentials', $base_url)); ?>">
                <?php wp_nonce_field('mm_sms_credentials_nonce'); ?>
                <input type="hidden" name="mm_sms_action" value="save_credentials">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Twilio Gateway', 'matchmaker'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="mm_sms_enabled" value="1" <?php checked($sms_enabled, true); ?>>
                                <?php esc_html_e('Allow Matchmaker & public API functions (mm_send_sms / mm_send_bulk_sms) to send SMS', 'matchmaker'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_twilio_account_sid"><?php esc_html_e('Twilio Account SID', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_twilio_account_sid" name="mm_twilio_account_sid" value="<?php echo esc_attr($masked_creds['account_sid_masked']); ?>" class="regular-text code" autocomplete="off" placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_twilio_auth_token"><?php esc_html_e('Twilio Auth Token', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_twilio_auth_token" name="mm_twilio_auth_token" value="<?php echo esc_attr($masked_creds['auth_token_masked']); ?>" class="regular-text code" autocomplete="off" placeholder="Enter new Auth Token to update">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_twilio_from_number"><?php esc_html_e('From Phone Number (E.164)', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_twilio_from_number" name="mm_twilio_from_number" value="<?php echo esc_attr($masked_creds['from_number']); ?>" class="regular-text code" placeholder="+15551234567">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_twilio_messaging_service_sid"><?php esc_html_e('Messaging Service SID (Optional)', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_twilio_messaging_service_sid" name="mm_twilio_messaging_service_sid" value="<?php echo esc_attr($masked_creds['messaging_service_sid']); ?>" class="regular-text code" placeholder="MGxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                            <p class="description"><?php esc_html_e('If provided, Twilio Messaging Service SID is used instead of From Phone Number.', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Failure Notifications', 'matchmaker'); ?></th>
                        <td>
                            <label style="display:block;margin-bottom:8px;">
                                <input type="checkbox" name="mm_sms_failure_alerts_enabled" value="1" <?php checked($failure_alerts_enabled, true); ?>>
                                <?php esc_html_e('Send admin email alert on SMS sending or Twilio connection failures (5-minute cooldown)', 'matchmaker'); ?>
                            </label>
                            <input type="email" name="mm_sms_failure_alert_email" value="<?php echo esc_attr($failure_alert_email); ?>" class="regular-text" placeholder="<?php echo esc_attr((string) get_option('admin_email')); ?>">
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary" style="background:#CC723F;border-color:#b85e2c;">
                        💾 <?php esc_html_e('Save Encrypted Credentials', 'matchmaker'); ?>
                    </button>
                </p>
            </form>
        </div>

        <!-- TAB 1, FORM B: TEST CONNECTION & TEST SMS -->
        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:22px;">
            <h2 style="margin-top:0;border-bottom:1px solid #eee;padding-bottom:10px;">
                🧪 <?php esc_html_e('Send Test SMS', 'matchmaker'); ?>
            </h2>
            <form method="post" action="<?php echo esc_url(add_query_arg('tab', 'credentials', $base_url)); ?>">
                <?php wp_nonce_field('mm_sms_test_nonce'); ?>
                <input type="hidden" name="mm_sms_action" value="send_test_sms">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="mm_sms_test_to"><?php esc_html_e('Test Recipient Phone', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_sms_test_to" name="mm_sms_test_to" class="regular-text" placeholder="+14155551234" required>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_test_body"><?php esc_html_e('Test Message', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_test_body" name="mm_sms_test_body" rows="3" class="large-text" required><?php echo esc_textarea(__('Test SMS from Arab Zawaj Matchmaker Twilio Gateway.', 'matchmaker')); ?></textarea>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-secondary">
                        🚀 <?php esc_html_e('Send Test SMS Now', 'matchmaker'); ?>
                    </button>
                </p>
            </form>
        </div>

    <?php elseif ($active_tab === 'templates') : ?>
        <!-- TAB 2: TEMPLATES & GATEWAY SETTINGS (SEPARATE FORM) -->
        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:22px;">
            <h2 style="margin-top:0;border-bottom:1px solid #eee;padding-bottom:10px;">
                📝 <?php esc_html_e('SMS Templates & Gateway Settings', 'matchmaker'); ?>
            </h2>
            <form method="post" action="<?php echo esc_url(add_query_arg('tab', 'templates', $base_url)); ?>">
                <?php wp_nonce_field('mm_sms_templates_nonce'); ?>
                <input type="hidden" name="mm_sms_action" value="save_templates">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Auto Match Approval SMS', 'matchmaker'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="mm_sms_auto_match_approval_enabled" value="1" <?php checked($auto_match_approval, true); ?>>
                                <?php esc_html_e('Automatically send an SMS to both members when a match is approved', 'matchmaker'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_match_approval_template"><?php esc_html_e('Match Approval SMS Template', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_match_approval_template" name="mm_sms_match_approval_template" rows="3" class="large-text"><?php echo esc_textarea($tpl_match_approval); ?></textarea>
                            <p class="description"><?php esc_html_e('Placeholders: {user_name}, {candidate_name}, {dashboard_url}, {site_name}', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_manual_template"><?php esc_html_e('Manual / Direct SMS Template', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_manual_template" name="mm_sms_manual_template" rows="3" class="large-text"><?php echo esc_textarea($tpl_manual); ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_bulk_template"><?php esc_html_e('Bulk SMS Default Template', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_bulk_template" name="mm_sms_bulk_template" rows="3" class="large-text"><?php echo esc_textarea($tpl_bulk); ?></textarea>
                            <p class="description"><?php esc_html_e('Placeholders: {first_name}, {name}, {dashboard_url}, {site_name}, {site_url}', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_default_country_code"><?php esc_html_e('Default Country Code', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="text" id="mm_sms_default_country_code" name="mm_sms_default_country_code" value="<?php echo esc_attr($default_country_code); ?>" class="small-text" placeholder="+1">
                            <p class="description"><?php esc_html_e('Prepended when a phone number does not start with "+".', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_batch_size"><?php esc_html_e('Bulk Batch Size & Delay', 'matchmaker'); ?></label></th>
                        <td>
                            <input type="number" id="mm_sms_batch_size" name="mm_sms_batch_size" value="<?php echo esc_attr((string) $batch_size); ?>" min="1" max="100" class="small-text">
                            <?php esc_html_e('messages per Action Scheduler batch, staggered by', 'matchmaker'); ?>
                            <input type="number" name="mm_sms_batch_delay" value="<?php echo esc_attr((string) $batch_delay); ?>" min="0" max="300" class="small-text">
                            <?php esc_html_e('seconds.', 'matchmaker'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Twilio StatusCallback URL', 'matchmaker'); ?></th>
                        <td>
                            <code style="padding:4px 8px;background:#f3f4f6;display:inline-block;"><?php echo esc_html($status_callback_url); ?></code>
                            <p class="description"><?php esc_html_e('Sent automatically with each Twilio API request to update delivery status (delivered/failed).', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary" style="background:#CC723F;border-color:#b85e2c;">
                        💾 <?php esc_html_e('Save Templates & Settings', 'matchmaker'); ?>
                    </button>
                </p>
            </form>
        </div>

    <?php elseif ($active_tab === 'bulk') : ?>
        <!-- TAB 3: SEND BULK / DIRECT SMS (SEPARATE FORM) -->
        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:22px;">
            <h2 style="margin-top:0;border-bottom:1px solid #eee;padding-bottom:10px;">
                📨 <?php esc_html_e('Send Bulk / Direct SMS (via Action Scheduler)', 'matchmaker'); ?>
            </h2>
            <form method="post" action="<?php echo esc_url(add_query_arg('tab', 'bulk', $base_url)); ?>">
                <?php wp_nonce_field('mm_sms_bulk_nonce'); ?>
                <input type="hidden" name="mm_sms_action" value="send_bulk_sms">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="mm_sms_target_mode"><?php esc_html_e('Target Audience', 'matchmaker'); ?></label></th>
                        <td>
                            <select id="mm_sms_target_mode" name="mm_sms_target_mode" onchange="document.getElementById('mm_sms_custom_phones_row').style.display = this.value === 'custom' ? 'table-row' : 'none';">
                                <option value="custom"><?php esc_html_e('Custom Phone Numbers (comma or newline separated)', 'matchmaker'); ?></option>
                                <option value="all_pool"><?php esc_html_e('All Active Pool Members (with phone_number)', 'matchmaker'); ?></option>
                                <option value="monthly"><?php esc_html_e('Monthly Tier Members (with phone_number)', 'matchmaker'); ?></option>
                                <option value="free"><?php esc_html_e('Free Tier Members (with phone_number)', 'matchmaker'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr id="mm_sms_custom_phones_row">
                        <th scope="row"><label for="mm_sms_custom_phones"><?php esc_html_e('Phone Numbers', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_custom_phones" name="mm_sms_custom_phones" rows="3" class="large-text" placeholder="+14155551234, +966501234567"></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mm_sms_bulk_body"><?php esc_html_e('SMS Message', 'matchmaker'); ?></label></th>
                        <td>
                            <textarea id="mm_sms_bulk_body" name="mm_sms_bulk_body" rows="4" class="large-text" required><?php echo esc_textarea($tpl_bulk); ?></textarea>
                            <p class="description"><?php esc_html_e('Supports placeholders: {first_name}, {name}, {dashboard_url}, {site_name}.', 'matchmaker'); ?></p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" class="button button-primary button-large" style="background:#CC723F;border-color:#b85e2c;" onclick="return confirm('<?php echo esc_js(__('Queue this SMS campaign via Action Scheduler?', 'matchmaker')); ?>');">
                        ✉️ <?php esc_html_e('Queue Bulk SMS Campaign', 'matchmaker'); ?>
                    </button>
                </p>
            </form>
        </div>

    <?php else : ?>
        <!-- TAB 4: SMS LOGS & FAILURES (SEPARATE FILTER FORM) -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px;">
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
                <div style="font-size:12px;color:#6b7280;font-weight:600;"><?php esc_html_e('Total SMS', 'matchmaker'); ?></div>
                <div style="font-size:24px;font-weight:700;"><?php echo (int) $sms_stats['total']; ?></div>
            </div>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
                <div style="font-size:12px;color:#1D4ED8;font-weight:600;"><?php esc_html_e('Sent', 'matchmaker'); ?></div>
                <div style="font-size:24px;font-weight:700;color:#1D4ED8;"><?php echo (int) $sms_stats['sent']; ?></div>
            </div>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
                <div style="font-size:12px;color:#065F46;font-weight:600;"><?php esc_html_e('Delivered', 'matchmaker'); ?></div>
                <div style="font-size:24px;font-weight:700;color:#059669;"><?php echo (int) $sms_stats['delivered']; ?></div>
            </div>
            <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
                <div style="font-size:12px;color:#DC2626;font-weight:600;"><?php esc_html_e('Failed', 'matchmaker'); ?></div>
                <div style="font-size:24px;font-weight:700;color:#DC2626;"><?php echo (int) $sms_stats['failed']; ?></div>
            </div>
        </div>

        <form method="get" action="" style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:14px 16px;margin-bottom:18px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <input type="hidden" name="page" value="matchmaking-sms">
            <input type="hidden" name="tab" value="logs">
            <select name="sms_status">
                <option value=""><?php esc_html_e('All Statuses', 'matchmaker'); ?></option>
                <option value="sent" <?php selected($filter_status, 'sent'); ?>><?php esc_html_e('Sent', 'matchmaker'); ?></option>
                <option value="delivered" <?php selected($filter_status, 'delivered'); ?>><?php esc_html_e('Delivered', 'matchmaker'); ?></option>
                <option value="queued" <?php selected($filter_status, 'queued'); ?>><?php esc_html_e('Queued', 'matchmaker'); ?></option>
                <option value="failed" <?php selected($filter_status, 'failed'); ?>><?php esc_html_e('Failed', 'matchmaker'); ?></option>
            </select>
            <select name="sms_type">
                <option value=""><?php esc_html_e('All Types', 'matchmaker'); ?></option>
                <option value="match_approved" <?php selected($filter_type, 'match_approved'); ?>><?php esc_html_e('Match Approved', 'matchmaker'); ?></option>
                <option value="manual" <?php selected($filter_type, 'manual'); ?>><?php esc_html_e('Manual', 'matchmaker'); ?></option>
                <option value="bulk" <?php selected($filter_type, 'bulk'); ?>><?php esc_html_e('Bulk', 'matchmaker'); ?></option>
                <option value="test" <?php selected($filter_type, 'test'); ?>><?php esc_html_e('Test', 'matchmaker'); ?></option>
                <option value="custom" <?php selected($filter_type, 'custom'); ?>><?php esc_html_e('Public API / Custom', 'matchmaker'); ?></option>
            </select>
            <input type="search" name="s" value="<?php echo esc_attr($search_query); ?>" placeholder="<?php esc_attr_e('Search phone, SID, error...', 'matchmaker'); ?>">
            <button type="submit" class="button button-primary"><?php esc_html_e('Filter', 'matchmaker'); ?></button>
            <a href="<?php echo esc_url(add_query_arg('tab', 'logs', $base_url)); ?>" class="button"><?php esc_html_e('Reset', 'matchmaker'); ?></a>
        </form>

        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;overflow:hidden;">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:140px;"><?php esc_html_e('Recipient', 'matchmaker'); ?></th>
                        <th style="width:110px;"><?php esc_html_e('Type', 'matchmaker'); ?></th>
                        <th><?php esc_html_e('Message', 'matchmaker'); ?></th>
                        <th style="width:180px;"><?php esc_html_e('Twilio SID', 'matchmaker'); ?></th>
                        <th style="width:95px;"><?php esc_html_e('Status', 'matchmaker'); ?></th>
                        <th style="width:150px;"><?php esc_html_e('Timestamp (UTC)', 'matchmaker'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sms_logs)) : ?>
                        <tr><td colspan="6" style="text-align:center;padding:24px;color:#6b7280;"><?php esc_html_e('No SMS logs found.', 'matchmaker'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($sms_logs as $log) : ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) $log['to_number']); ?></strong></td>
                                <td><code><?php echo esc_html((string) $log['message_type']); ?></code></td>
                                <td>
                                    <?php echo esc_html((string) $log['body']); ?>
                                    <?php if (!empty($log['error_message'])) : ?>
                                        <div style="color:#DC2626;font-size:12px;margin-top:4px;">
                                            <strong><?php esc_html_e('Error:', 'matchmaker'); ?></strong> <?php echo esc_html((string) $log['error_message']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:11px;font-family:monospace;"><?php echo esc_html((string) ($log['twilio_sid'] ?: '—')); ?></td>
                                <td><strong><?php echo esc_html(ucfirst((string) $log['status'])); ?></strong></td>
                                <td style="font-size:12px;"><?php echo esc_html((string) $log['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
