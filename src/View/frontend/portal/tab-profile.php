<?php
/**
 * View: Member Portal – Profile Tab
 *
 * Available variables (extracted from $data array in PortalController):
 *   @var int                                    $user_id
 *   @var \WP_User                               $user
 *   @var string                                 $user_type
 *   @var bool                                   $is_premium
 *   @var array<string, mixed>|null              $pool
 *   @var array<string, mixed>                   $stats
 *   @var int                                    $unread_count
 *   @var array<string, string>                  $photos
 *   @var array<string, mixed>                   $meta
 *   @var string                                 $dashboard_url
 *   @var \Matchmaker\Repository\MatchRepository $repo
 *
 * @package Matchmaker\View
 */

if (!defined('ABSPATH')) {
    exit;
}

$repo     = $repo ?? \Matchmaker\Repository\MatchRepository::instance();
$photo    = !empty($photos['user_photo1']) ? $photos['user_photo1'] : '';
$name     = $user->display_name ?? '';
$age      = $repo->calc_age($pool['birth_date'] ?? '');
$height   = $repo->cm_to_feet((int) ($pool['height_cm'] ?? 0));
$smoking  = !empty($pool['smoking']) ? $pool['smoking'] : '—';
$drinking = !empty($pool['drinking']) ? $pool['drinking'] : '—';

$form_url   = \Matchmaker\Service\ProfileService::instance()->get_form_url();
$events_url = \Matchmaker\Service\ProfileService::instance()->get_events_url();
$mem_url    = \Matchmaker\Service\ProfileService::instance()->get_membership_account_url();
$pmpro_url  = \Matchmaker\Service\ProfileService::instance()->get_membership_checkout_url();

$badge_label = $repo->format_tier_label($user_type);
?>
<div class="az-wrap">

    <div class="az-card az-about-card">
        <div class="az-about-photo">
            <?php if (!empty($photo)) :
                $my_photos = array_values(array_filter([
                    $photos['user_photo1'] ?? '',
                    $photos['user_photo2'] ?? '',
                    $photos['user_photo3'] ?? '',
                ]));
                $my_photos_attr = !empty($my_photos) ? esc_attr(implode(',', $my_photos)) : '';
            ?>
                <img src="<?php echo esc_url($photo); ?>" alt="<?php echo esc_attr($name); ?>" class="mm-lightbox-trigger" data-mm-lightbox="profile-gallery" data-mm-photos="<?php echo $my_photos_attr; ?>" style="border-radius:14px;object-fit:cover;cursor:zoom-in;" title="<?php esc_attr_e('Click to view full photo', 'matchmaker'); ?>" onclick="if(window.MM_openLightbox){window.MM_openLightbox(this);return false;}">
            <?php else : ?>
                <div class="az-photo-placeholder" style="width:320px;height:320px;border-radius:14px;background:#f0ede6;display:flex;align-items:center;justify-content:center;font-size:48px;color:#CC723F;font-weight:700;">
                    <?php echo esc_html(strtoupper(substr($name ?: 'U', 0, 1))); ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="az-about-info">
            <div class="az-about-header"><h2><?php esc_html_e('About Me', 'matchmaker'); ?></h2><a href="<?php echo esc_url($form_url); ?>" class="az-edit-btn"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:2px;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg><?php esc_html_e('Edit Profile', 'matchmaker'); ?></a></div>
            <p class="az-user-name"><?php echo esc_html($name); ?></p>

            <div class="az-rows">
                <?php
                $is_parent = !empty($pool['is_parent_applying']) || !empty($meta['is_parent_applying']);
                if ($is_parent) : ?>
                    <div class="az-row"><span class="az-label"><?php esc_html_e('Application Type', 'matchmaker'); ?></span><span class="az-value" style="color:#CC723F; font-weight:600;"><?php esc_html_e('Parent applying on behalf of child', 'matchmaker'); ?></span></div>
                <?php endif; ?>
                <?php
                $loc_parts = array_filter([$pool['city'] ?? '', $pool['state'] ?? '', $pool['country'] ?? '']);
                $user_location_display = !empty($loc_parts) ? implode(', ', $loc_parts) : ($pool['location'] ?? '—');
                ?>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Location', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($user_location_display); ?></span></div>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Age', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($age); ?> <?php esc_html_e('Years Old', 'matchmaker'); ?></span></div>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Origin', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pool['origin'] ?? '—'); ?></span></div>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Languages', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pool['languages'] ?? '—'); ?></span></div>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Religion', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pool['religion'] ?? '—'); ?></span></div>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Marital Status', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($meta['user_marital_status'] ?? '—'); ?></span></div>
            </div>
        </div>
    </div>

    <?php 
    $active_services = \Matchmaker\Core\PMProSync::instance()->get_user_active_services((int) $user_id);
    if (!empty($active_services)) : 
    ?>
        <div class="az-card mm-service-notice-card" style="background:linear-gradient(135deg, #FFFDFB 0%, #FAF5F0 100%); border:1px solid rgba(204,114,63,0.3); border-left:4px solid #CC723F; padding:20px 24px; border-radius:12px; margin-bottom:20px; box-shadow:0 4px 14px rgba(204,114,63,0.06);">
            <div style="display:flex; align-items:flex-start; gap:14px;">
                <div style="width:40px; height:40px; border-radius:10px; background:rgba(204,114,63,0.12); color:#CC723F; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; margin-top:2px;">
                    ★
                </div>
                <div style="flex:1;">
                    <div style="font-size:12px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:#CC723F; margin-bottom:4px;">
                        <?php esc_html_e('Purchased Service', 'matchmaker'); ?>
                    </div>
                    <div style="font-size:14px; color:#374151; line-height:1.5; margin-bottom:12px;">
                        <?php esc_html_e('You will be contacted by our team by your email or phone number regarding your service.', 'matchmaker'); ?>
                    </div>
                    <div class="mm-service-badges-wrap" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <?php foreach ($active_services as $srv_item) : ?>
                            <span class="az-badge az-badge-service" style="background:#FAF5F0; color:#CC723F; border:1px solid rgba(204,114,63,0.3); padding:4px 12px; border-radius:20px; font-weight:700; font-size:12px;">★ <?php echo esc_html($srv_item['tag']); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="az-card az-mm-card">
        <div class="az-mm-header">
            <h3><?php esc_html_e('Your Matchmaking', 'matchmaker'); ?></h3>
            <span class="az-badge">● <?php echo esc_html($badge_label); ?></span>
        </div>

        
        <?php if($is_premium): ?>
        <p class="az-mm-sub"><?php esc_html_e('Your profile is currently active and eligible to receive curated matches each cycle.', 'matchmaker'); ?></p>

        <div class="az-stats-grid">
            <div class="az-stat-box">
                <div class="az-stat-num"><?php echo esc_html(sprintf('%02d', $stats['received_this_term'])); ?></div>
                <div class="az-stat-caption"><?php esc_html_e('Matches received this month', 'matchmaker'); ?></div>
            </div>
            <div class="az-stat-box">
                <div class="az-stat-num"><?php echo esc_html(sprintf('%02d', $stats['days_remaining'])); ?></div>
                <div class="az-stat-caption"><?php esc_html_e('Days remaining to respond', 'matchmaker'); ?></div>
            </div>
            <div class="az-stat-box">
                <div class="az-stat-num"><?php echo esc_html(sprintf('%02d', $stats['total_accepted'])); ?></div>
                <div class="az-stat-caption"><?php esc_html_e('Total matches accepted this month', 'matchmaker'); ?></div>
            </div>
        </div>

        <?php else : ?>
            <div class="az-card mm-upsell-card profile-card" style="margin-bottom:0;">
                <div class="mm-upsell-badge">★ <?php esc_html_e('Monthly Membership Required', 'matchmaker'); ?></div>
                <h2><?php esc_html_e('Unlock Your Hand-Picked Matches', 'matchmaker'); ?></h2>
                <p><?php esc_html_e('You are currently on a Free or Event membership. Upgrade to our Monthly Matchmaking plan to receive curated, bi-directionally compatible matches every cycle.', 'matchmaker'); ?></p>
                <a href="<?php echo esc_url($pmpro_url); ?>" class="btn btn-primary mm-upsell-btn">
                    <?php esc_html_e('Get Monthly Membership →', 'matchmaker'); ?>
                </a>
            </div>

        <?php endif; ?>
    </div>

    <?php
    $has_featured_service = \Matchmaker\Core\PMProSync::instance()->has_active_featured_profile_service($user_id);
    $feat_post_id         = \Matchmaker\Frontend\FeaturedProfileController::instance()->get_user_featured_post_id($user_id);
    $is_admin_created     = ($feat_post_id > 0) && (bool) get_post_meta($feat_post_id, '_mm_created_by_admin', true);
    if ($has_featured_service && !$is_admin_created) :
        $is_approved         = ($feat_post_id > 0) ? \Matchmaker\Frontend\FeaturedProfileController::instance()->is_profile_approved($feat_post_id) : false;
        $feat_visibility     = \Matchmaker\Frontend\FeaturedProfileController::instance()->get_profile_mode($feat_post_id, $user_id);
        $feat_anon_name      = (string) get_user_meta($user_id, 'mm_featured_anonymous_name', true);
    ?>
        <div class="az-card mm-featured-portal-card" id="mm-featured-portal-card">
            <div class="mm-featured-header">
                <div class="mm-featured-header-text">
                    <h3 class="mm-featured-title">
                        ⭐ <?php esc_html_e('Featured Profile Status', 'matchmaker'); ?>
                    </h3>
                    <p class="mm-featured-desc">
                        <?php esc_html_e('You have purchased the Featured Profile service. Choose how your profile appears on the public Featured Profiles directory below.', 'matchmaker'); ?>
                    </p>
                </div>
                <div class="mm-featured-header-badges">
                    <span id="mm-featured-approved-badge" class="mm-featured-badge mm-badge-live" style="<?php echo $is_approved ? '' : 'display:none;'; ?>">
                        <span class="mm-status-dot mm-dot-live"></span>
                        <span><?php esc_html_e('Live & Featured', 'matchmaker'); ?></span>
                    </span>
                    <span id="mm-featured-review-badge" class="mm-featured-badge mm-badge-review" style="<?php echo !$is_approved ? '' : 'display:none;'; ?>">
                        <span class="mm-status-dot mm-dot-review"></span>
                        <span><?php esc_html_e('Under Review', 'matchmaker'); ?></span>
                    </span>
                </div>
            </div>

            <!-- Administrator Review Notice Banner -->
            <div class="mm-featured-review-notice <?php echo $is_approved ? 'is-approved' : 'is-pending'; ?>" id="mm-featured-review-notice">
                <?php if ($is_approved) : ?>
                    <span class="mm-notice-icon">🟢</span>
                    <span class="mm-notice-text">
                        <strong><?php esc_html_e('Profile Active:', 'matchmaker'); ?></strong>
                        <?php esc_html_e('Your featured profile has been reviewed and accepted by our team and is currently visible on the public Featured Profiles directory.', 'matchmaker'); ?>
                    </span>
                <?php else : ?>
                    <span class="mm-notice-icon">⏳</span>
                    <span class="mm-notice-text">
                        <strong><?php esc_html_e('Under Review:', 'matchmaker'); ?></strong>
                        <?php esc_html_e('Our administration team will review your profile details. Upon acceptance, your profile will be actively featured on the public directory.', 'matchmaker'); ?>
                    </span>
                <?php endif; ?>
            </div>

            <div id="mm-featured-visibility-options" class="mm-visibility-options-wrapper">
                <div class="mm-visibility-heading">
                    <?php esc_html_e('Choose Your Visibility Mode:', 'matchmaker'); ?>
                </div>
                <div class="mm-visibility-grid">
                    <div class="mm-visibility-card <?php echo ($feat_visibility === 'anonymous') ? 'is-active' : ''; ?>" data-mode="anonymous">
                        <label class="mm-visibility-radio-label">
                            <input type="radio" class="mm-visibility-radio" name="mm_featured_visibility_mode" value="anonymous" <?php checked($feat_visibility, 'anonymous'); ?>>
                            <span class="mm-visibility-card-title">🔒 <?php esc_html_e('Anonymous (Recommended)', 'matchmaker'); ?></span>
                        </label>
                        <p class="mm-visibility-card-desc">
                            <?php esc_html_e('Your real name and photo will be hidden. A privacy silhouette and candidate title will be shown. Members can still view your background, education, and career to apply.', 'matchmaker'); ?>
                        </p>
                        <div id="mm-featured-anon-name-wrap" style="<?php echo ($feat_visibility === 'anonymous') ? '' : 'display:none;'; ?>">
                            <label for="mm-featured-display-name-input" class="mm-anon-input-label">
                                <?php esc_html_e('Anonymous Display Title / Alias:', 'matchmaker'); ?>
                            </label>
                            <div class="mm-anon-input-group">
                                <input type="text" id="mm-featured-display-name-input" value="<?php echo esc_attr($feat_anon_name); ?>" placeholder="<?php esc_attr_e('e.g. Anonymous User or custom alias', 'matchmaker'); ?>" maxlength="60">
                                <button type="button" id="mm-featured-save-name-btn" class="button">
                                    <?php esc_html_e('Save Title', 'matchmaker'); ?>
                                </button>
                            </div>
                            <span class="mm-anon-input-hint">
                                <?php esc_html_e('Leave blank to display as "Anonymous User".', 'matchmaker'); ?>
                            </span>
                        </div>
                    </div>

                    <div class="mm-visibility-card <?php echo ($feat_visibility === 'public') ? 'is-active' : ''; ?>" data-mode="public">
                        <label class="mm-visibility-radio-label">
                            <input type="radio" class="mm-visibility-radio" name="mm_featured_visibility_mode" value="public" <?php checked($feat_visibility, 'public'); ?>>
                            <span class="mm-visibility-card-title">🌐 <?php esc_html_e('Public', 'matchmaker'); ?></span>
                        </label>
                        <p class="mm-visibility-card-desc">
                            <?php esc_html_e('Your display name and primary profile photo will be publicly visible on the Featured Profiles page.', 'matchmaker'); ?>
                        </p>
                    </div>
                </div>
            </div>

            <div class="mm-featured-footer">
                <span id="mm-featured-save-status" style="font-size:12px; font-weight:600; display:none;"></span>
                <small style="color:#94a3b8; font-size:11px; margin-left:auto;">
                    <?php esc_html_e('Changes save automatically.', 'matchmaker'); ?>
                </small>
            </div>
        </div>
    <?php endif; ?>

    <div class="az-card">
        <h3 class="az-card-title"><?php esc_html_e('About Myself', 'matchmaker'); ?></h3>
        <?php if (!empty($meta['user_about_me'])) : ?>
            <p class="az-looking-text" style="margin-bottom: 16px;"><?php echo esc_html($meta['user_about_me']); ?></p>
        <?php endif; ?>
        <div class="az-rows">
            <div class="az-row"><span class="az-label"><?php esc_html_e('Height', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($height); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Education', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($meta['user_education'] ?? '—'); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Career', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pool['job'] ?? '—'); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Lifestyle', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html("{$smoking}, {$drinking}"); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Prayer Habits', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($meta['user_prayer'] ?? '—'); ?></span></div>
            <?php if (!empty($meta['user_social_links'])) : ?>
                <div class="az-row"><span class="az-label"><?php esc_html_e('Social Links', 'matchmaker'); ?></span><span class="az-value"><?php echo $repo->format_social_links_html($meta['user_social_links']); ?></span></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="az-card">
        <h3 class="az-card-title"><?php esc_html_e('About My Perfect Match', 'matchmaker'); ?></h3>
        <?php if (!empty($meta['pref_additional_info'])) : ?>
            <p class="az-looking-text"><?php echo esc_html($meta['pref_additional_info']); ?></p>
        <?php endif; ?>
        <div class="az-rows">
            <?php
            $pref_loc_parts = array_filter([$pool['pref_city'] ?? '', $pool['pref_state'] ?? '', $pool['pref_country'] ?? '']);
            $pref_location_display = !empty($pref_loc_parts) ? implode(', ', $pref_loc_parts) : ($pool['pref_location'] ?? '—');
            ?>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Preferred Location', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pref_location_display); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Preferred Background', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html($pool['pref_origin'] ?? '—'); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Age Preference', 'matchmaker'); ?></span><span class="az-value"><?php echo esc_html(($pool['preferred_age_min'] ?? 18) . ' to ' . ($pool['preferred_age_max'] ?? 80)); ?></span></div>
            <div class="az-row"><span class="az-label"><?php esc_html_e('Relationship Goal', 'matchmaker'); ?></span><span class="az-value"><?php esc_html_e('Marriage', 'matchmaker'); ?></span></div>
        </div>
    </div>

</div>
