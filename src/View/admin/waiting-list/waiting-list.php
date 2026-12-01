<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Waiting List Page
 *
 * Variables provided by AdminPortal::render_waiting_list_page():
 * @var array<int, array<string, mixed>> $entries
 * @var array<string, int>               $stats
 * @var array<int, object>               $pmpro_levels
 * @var int                              $total_items
 * @var int                              $current_page
 * @var int                              $total_pages
 * @var string                           $filter_status
 * @var string                           $filter_level
 * @var string                           $filter_visitor
 * @var string                           $search_query
 * @var bool                             $wl_enabled
 * @var string                           $default_subject
 * @var string                           $default_template
 * @var array<string, string>            $placeholders
 */

$repo      = \Matchmaker\Repository\MatchRepository::instance();
$nonce     = wp_create_nonce('mm_admin_nonce');
$ajax_url  = admin_url('admin-ajax.php');
?>
<div class="wrap mm-admin-wrap">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <h1 style="margin:0;font-size:24px;font-weight:700;display:flex;align-items:center;gap:10px;">
                ⏳ <?php esc_html_e('Waiting List', 'matchmaker'); ?>
            </h1>
            <p class="description" style="margin:4px 0 0;">
                <?php esc_html_e('Visitors and members who joined the waiting list from PMPro checkout pages. Customize and send bulk space-available notifications with direct checkout links.', 'matchmaker'); ?>
            </p>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
            <?php if ($wl_enabled) : ?>
                <span style="background:#FFF7ED;color:#9A3412;border:1px solid #FDBA74;font-weight:700;padding:6px 14px;border-radius:20px;font-size:13px;">
                    🟠 <?php esc_html_e('Waiting List Mode: ON', 'matchmaker'); ?>
                </span>
            <?php else : ?>
                <span style="background:#ECFDF5;color:#065F46;border:1px solid #10B981;font-weight:700;padding:6px 14px;border-radius:20px;font-size:13px;">
                    🟢 <?php esc_html_e('Waiting List Mode: OFF (Checkout Open)', 'matchmaker'); ?>
                </span>
            <?php endif; ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=matchmaking-settings')); ?>" class="button">
                ⚙️ <?php esc_html_e('Waiting List Settings', 'matchmaker'); ?>
            </a>
        </div>
    </div>

    <!-- Summary Stats -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:20px;">
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
            <div style="font-size:12px;color:#6b7280;font-weight:600;"><?php esc_html_e('Total Entries', 'matchmaker'); ?></div>
            <div style="font-size:24px;font-weight:700;color:#111827;margin-top:4px;"><?php echo (int) $stats['total']; ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
            <div style="font-size:12px;color:#9A3412;font-weight:600;"><?php esc_html_e('Waiting', 'matchmaker'); ?></div>
            <div style="font-size:24px;font-weight:700;color:#CC723F;margin-top:4px;"><?php echo (int) $stats['waiting']; ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
            <div style="font-size:12px;color:#1D4ED8;font-weight:600;"><?php esc_html_e('Notified', 'matchmaker'); ?></div>
            <div style="font-size:24px;font-weight:700;color:#1D4ED8;margin-top:4px;"><?php echo (int) $stats['notified']; ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
            <div style="font-size:12px;color:#065F46;font-weight:600;"><?php esc_html_e('Converted', 'matchmaker'); ?></div>
            <div style="font-size:24px;font-weight:700;color:#059669;margin-top:4px;"><?php echo (int) $stats['converted']; ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
            <div style="font-size:12px;color:#4b5563;font-weight:600;"><?php esc_html_e('Existing / New', 'matchmaker'); ?></div>
            <div style="font-size:18px;font-weight:700;color:#111827;margin-top:6px;">
                <?php echo (int) $stats['existing_users']; ?> / <?php echo (int) $stats['new_visitors']; ?>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <form method="get" action="" style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:14px 16px;margin-bottom:20px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
        <input type="hidden" name="page" value="matchmaking-waiting-list">

        <select name="wl_status">
            <option value=""><?php esc_html_e('All Statuses', 'matchmaker'); ?></option>
            <option value="waiting" <?php selected($filter_status, 'waiting'); ?>><?php esc_html_e('Waiting', 'matchmaker'); ?></option>
            <option value="notified" <?php selected($filter_status, 'notified'); ?>><?php esc_html_e('Notified', 'matchmaker'); ?></option>
            <option value="converted" <?php selected($filter_status, 'converted'); ?>><?php esc_html_e('Converted', 'matchmaker'); ?></option>
        </select>

        <select name="wl_level">
            <option value=""><?php esc_html_e('All Plans / Levels', 'matchmaker'); ?></option>
            <option value="0" <?php selected($filter_level, '0'); ?>><?php esc_html_e('General Membership', 'matchmaker'); ?></option>
            <?php foreach ($pmpro_levels as $lvl) : ?>
                <option value="<?php echo esc_attr((string) $lvl->id); ?>" <?php selected($filter_level, (string) $lvl->id); ?>>
                    <?php echo esc_html((string) $lvl->name); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="wl_visitor">
            <option value=""><?php esc_html_e('All Visitor Types', 'matchmaker'); ?></option>
            <option value="new" <?php selected($filter_visitor, 'new'); ?>><?php esc_html_e('New Visitors Only', 'matchmaker'); ?></option>
            <option value="existing" <?php selected($filter_visitor, 'existing'); ?>><?php esc_html_e('Existing Members Only', 'matchmaker'); ?></option>
        </select>

        <input type="search" name="s" value="<?php echo esc_attr($search_query); ?>" placeholder="<?php esc_attr_e('Search name, email, or plan...', 'matchmaker'); ?>" style="min-width:220px;">

        <button type="submit" class="button button-primary"><?php esc_html_e('Filter', 'matchmaker'); ?></button>
        <a href="<?php echo esc_url(admin_url('admin.php?page=matchmaking-waiting-list')); ?>" class="button"><?php esc_html_e('Reset', 'matchmaker'); ?></a>
    </form>

    <!-- Entries Table -->
    <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;overflow:hidden;margin-bottom:24px;">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:36px;text-align:center;">
                        <input type="checkbox" id="mm-wl-select-all">
                    </th>
                    <th><?php esc_html_e('Name & Email', 'matchmaker'); ?></th>
                    <th><?php esc_html_e('Account Link', 'matchmaker'); ?></th>
                    <th><?php esc_html_e('Requested Plan / Checkout', 'matchmaker'); ?></th>
                    <th style="width:110px;"><?php esc_html_e('Status', 'matchmaker'); ?></th>
                    <th style="width:155px;"><?php esc_html_e('Dates (UTC)', 'matchmaker'); ?></th>
                    <th style="width:90px;"><?php esc_html_e('Actions', 'matchmaker'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)) : ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:30px;color:#6b7280;">
                            <?php esc_html_e('No waiting list entries found matching your filters.', 'matchmaker'); ?>
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($entries as $entry) : ?>
                        <?php
                        $eid          = (int) $entry['id'];
                        $uid          = !empty($entry['user_id']) ? (int) $entry['user_id'] : 0;
                        $full_name    = trim(((string) $entry['first_name']) . ' ' . ((string) $entry['last_name']));
                        $status       = (string) ($entry['status'] ?? 'waiting');
                        $checkout_url = (string) ($entry['checkout_url'] ?? '');
                        $pool_tier    = (string) ($entry['pool_user_type'] ?? '');
                        ?>
                        <tr id="mm-wl-row-<?php echo $eid; ?>">
                            <td style="text-align:center;">
                                <input type="checkbox" class="mm-wl-row-cb" value="<?php echo $eid; ?>">
                            </td>
                            <td>
                                <strong><?php echo esc_html($full_name); ?></strong><br>
                                <a href="mailto:<?php echo esc_attr((string) $entry['email']); ?>" style="color:#4b5563;font-size:12px;">
                                    <?php echo esc_html((string) $entry['email']); ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($uid > 0) : ?>
                                    <span style="display:inline-block;background:#EFF6FF;color:#1D4ED8;border:1px solid #BFDBFE;border-radius:12px;padding:2px 8px;font-size:11px;font-weight:600;">
                                        <?php esc_html_e('Existing Member', 'matchmaker'); ?>
                                    </span>
                                    <?php if ($pool_tier !== '') : ?>
                                        <span style="font-size:11px;color:#6b7280;margin-left:4px;">
                                            (<?php echo esc_html($repo->format_tier_label($pool_tier)); ?>)
                                        </span>
                                    <?php endif; ?>
                                    <br>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=matchmaking-pool&user_id=' . $uid)); ?>" style="font-size:12px;">
                                        <?php echo sprintf(esc_html__('Pool #%d', 'matchmaker'), $uid); ?>
                                    </a>
                                    &middot;
                                    <a href="<?php echo esc_url(admin_url('user-edit.php?user_id=' . $uid)); ?>" style="font-size:12px;">
                                        <?php esc_html_e('WP User', 'matchmaker'); ?>
                                    </a>
                                <?php else : ?>
                                    <span style="display:inline-block;background:#F3F4F6;color:#374151;border:1px solid #D1D5DB;border-radius:12px;padding:2px 8px;font-size:11px;font-weight:600;">
                                        <?php esc_html_e('New Visitor', 'matchmaker'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo esc_html((string) ($entry['level_name'] ?: __('General Membership', 'matchmaker'))); ?></strong>
                                <?php if ((int) $entry['level_id'] > 0) : ?>
                                    <span style="color:#6b7280;font-size:11px;">(#<?php echo (int) $entry['level_id']; ?>)</span>
                                <?php endif; ?>
                                <?php if ($checkout_url !== '') : ?>
                                    <br><a href="<?php echo esc_url($checkout_url); ?>" target="_blank" rel="noopener" style="font-size:11px;color:#CC723F;word-break:break-all;">
                                        <?php echo esc_html($checkout_url); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($status === 'converted') : ?>
                                    <span style="background:#ECFDF5;color:#065F46;border:1px solid #A7F3D0;border-radius:12px;padding:3px 9px;font-size:11px;font-weight:700;">
                                        <?php esc_html_e('Converted', 'matchmaker'); ?>
                                    </span>
                                <?php elseif ($status === 'notified') : ?>
                                    <span style="background:#EFF6FF;color:#1D4ED8;border:1px solid #BFDBFE;border-radius:12px;padding:3px 9px;font-size:11px;font-weight:700;">
                                        <?php esc_html_e('Notified', 'matchmaker'); ?>
                                    </span>
                                <?php else : ?>
                                    <span style="background:#FFF7ED;color:#9A3412;border:1px solid #FDBA74;border-radius:12px;padding:3px 9px;font-size:11px;font-weight:700;">
                                        <?php esc_html_e('Waiting', 'matchmaker'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px;color:#4b5563;">
                                <div><strong><?php esc_html_e('Joined:', 'matchmaker'); ?></strong> <?php echo esc_html((string) $entry['created_at']); ?></div>
                                <?php if (!empty($entry['notified_at'])) : ?>
                                    <div style="color:#1D4ED8;"><strong><?php esc_html_e('Emailed:', 'matchmaker'); ?></strong> <?php echo esc_html((string) $entry['notified_at']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="button button-small mm-wl-delete-btn" data-id="<?php echo $eid; ?>" style="color:#b91c1c;">
                                    <?php esc_html_e('Delete', 'matchmaker'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1) : ?>
            <div style="padding:12px 16px;border-top:1px solid #eee;display:flex;justify-content:space-between;align-items:center;">
                <span style="font-size:12px;color:#6b7280;">
                    <?php echo sprintf(esc_html__('Page %d of %d (%d total)', 'matchmaker'), $current_page, $total_pages, $total_items); ?>
                </span>
                <div style="display:flex;gap:6px;">
                    <?php for ($p = 1; $p <= $total_pages; $p++) : ?>
                        <?php $p_url = add_query_arg('paged', $p); ?>
                        <a href="<?php echo esc_url($p_url); ?>" class="button button-small <?php echo $p === $current_page ? 'button-primary' : ''; ?>">
                            <?php echo $p; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bulk Email Composer -->
    <div style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:22px;">
        <h2 style="margin-top:0;border-bottom:1px solid #eee;padding-bottom:10px;">
            📨 <?php esc_html_e('Send Bulk Email to Waiting List', 'matchmaker'); ?>
        </h2>
        <p class="description" style="margin-bottom:16px;">
            <?php esc_html_e('Select entries in the table above (or target all entries matching your current filter), customize the message below, and send. Each recipient automatically receives their specific checkout page link via {checkout_url}.', 'matchmaker'); ?>
        </p>

        <?php if ($wl_enabled) : ?>
            <div style="background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;padding:10px 14px;border-radius:6px;margin-bottom:16px;font-size:13px;">
                ⚠️ <?php esc_html_e('Note: Waiting List Mode is currently ON. Remember to turn Waiting List Mode OFF in Settings before sending checkout links, otherwise recipients will be redirected back to the waiting list.', 'matchmaker'); ?>
            </div>
        <?php endif; ?>

        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Recipients', 'matchmaker'); ?></th>
                <td>
                    <label style="margin-right:18px;">
                        <input type="radio" name="mm_wl_email_scope" value="selected" checked>
                        <?php esc_html_e('Checked rows only', 'matchmaker'); ?> (<strong id="mm-wl-selected-count">0</strong> <?php esc_html_e('selected', 'matchmaker'); ?>)
                    </label>
                    <label>
                        <input type="radio" name="mm_wl_email_scope" value="filtered">
                        <?php echo sprintf(esc_html__('All %d entries matching current filter', 'matchmaker'), (int) $total_items); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mm-wl-email-subject"><?php esc_html_e('Email Subject', 'matchmaker'); ?></label></th>
                <td>
                    <input type="text" id="mm-wl-email-subject" value="<?php echo esc_attr($default_subject); ?>" class="large-text">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mm-wl-email-body"><?php esc_html_e('Email Message (HTML)', 'matchmaker'); ?></label></th>
                <td>
                    <textarea id="mm-wl-email-body" rows="10" class="large-text code"><?php echo esc_textarea($default_template); ?></textarea>
                    <div style="margin-top:8px;font-size:12px;color:#4b5563;">
                        <strong><?php esc_html_e('Available Placeholders:', 'matchmaker'); ?></strong>
                        <ul style="margin:6px 0 0 18px;list-style:disc;">
                            <?php foreach ($placeholders as $tag => $desc) : ?>
                                <li><code><?php echo esc_html($tag); ?></code> — <?php echo esc_html($desc); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </td>
            </tr>
        </table>

        <div style="display:flex;gap:12px;align-items:center;margin-top:12px;">
            <button type="button" id="mm-wl-send-email-btn" class="button button-primary button-large" style="background:#CC723F;border-color:#b85e2c;">
                ✉️ <?php esc_html_e('Queue & Send Bulk Email', 'matchmaker'); ?>
            </button>
            <button type="button" id="mm-wl-save-default-btn" class="button button-secondary">
                💾 <?php esc_html_e('Save as Default Template', 'matchmaker'); ?>
            </button>
            <span id="mm-wl-email-status" style="font-size:13px;font-weight:600;"></span>
        </div>
    </div>
</div>

<script>
jQuery(function($) {
    var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
    var nonce   = <?php echo wp_json_encode($nonce); ?>;

    function updateSelectedCount() {
        $('#mm-wl-selected-count').text($('.mm-wl-row-cb:checked').length);
    }

    $('#mm-wl-select-all').on('change', function() {
        $('.mm-wl-row-cb').prop('checked', $(this).is(':checked'));
        updateSelectedCount();
    });

    $(document).on('change', '.mm-wl-row-cb', updateSelectedCount);

    $(document).on('click', '.mm-wl-delete-btn', function() {
        var btn = $(this);
        var id  = btn.data('id');
        if (!confirm('<?php echo esc_js(__('Delete this waiting list entry?', 'matchmaker')); ?>')) {
            return;
        }
        $.post(ajaxUrl, {
            action: 'mm_delete_waiting_list_entry',
            nonce: nonce,
            entry_id: id
        }, function(res) {
            if (res && res.success) {
                $('#mm-wl-row-' + id).fadeOut(200, function() { $(this).remove(); updateSelectedCount(); });
            } else {
                alert((res && res.data && res.data.message) ? res.data.message : 'Error deleting entry.');
            }
        });
    });

    $('#mm-wl-save-default-btn').on('click', function() {
        var status = $('#mm-wl-email-status');
        status.css('color', '#4b5563').text('Saving...');
        $.post(ajaxUrl, {
            action: 'mm_save_waiting_list_email_default',
            nonce: nonce,
            subject: $('#mm-wl-email-subject').val(),
            template: $('#mm-wl-email-body').val()
        }, function(res) {
            if (res && res.success) {
                status.css('color', '#059669').text(res.data.message || 'Default template saved.');
            } else {
                status.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Failed to save.');
            }
        });
    });

    $('#mm-wl-send-email-btn').on('click', function() {
        var scope   = $('input[name="mm_wl_email_scope"]:checked').val();
        var ids     = $('.mm-wl-row-cb:checked').map(function() { return $(this).val(); }).get();
        var subject = $('#mm-wl-email-subject').val();
        var body    = $('#mm-wl-email-body').val();
        var status  = $('#mm-wl-email-status');

        if (scope === 'selected' && ids.length === 0) {
            alert('<?php echo esc_js(__('Please select at least one row or choose "All entries matching current filter".', 'matchmaker')); ?>');
            return;
        }
        if (!confirm('<?php echo esc_js(__('Are you sure you want to send this bulk email now?', 'matchmaker')); ?>')) {
            return;
        }

        var btn = $(this).prop('disabled', true);
        status.css('color', '#4b5563').text('Queueing emails...');

        $.post(ajaxUrl, {
            action: 'mm_send_waiting_list_bulk_email',
            nonce: nonce,
            scope: scope,
            entry_ids: ids,
            wl_status: <?php echo wp_json_encode($filter_status); ?>,
            wl_level: <?php echo wp_json_encode($filter_level); ?>,
            wl_visitor: <?php echo wp_json_encode($filter_visitor); ?>,
            s: <?php echo wp_json_encode($search_query); ?>,
            subject: subject,
            template: body
        }, function(res) {
            btn.prop('disabled', false);
            if (res && res.success) {
                status.css('color', '#059669').text(res.data.message);
            } else {
                status.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Failed to send.');
            }
        }).fail(function() {
            btn.prop('disabled', false);
            status.css('color', '#dc2626').text('Network error.');
        });
    });
});
</script>
