<?php
/**
 * View: Member Portal – Matches Step 5 (Mutual Match Celebration & Contact Details Reveal)
 *
 * Available variables:
 *   @var array<string, mixed> $active_match
 *
 * @package Matchmaker\View
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- STATE 5: MUTUAL MATCH — REVEALED CONTACT INFO (STEP 5) -->
<div id="step-5" class="view-state <?php echo (($default_step ?? 1) === 5) ? 'active' : ''; ?>">
    <div style="padding: 24px 48px 0;">
        <button type="button" class="mm-back-btn" data-mm-action="matches-list">
            ← <?php esc_html_e('Back to Matches', 'matchmaker'); ?>
        </button>
    </div>
    <div class="centered-state-wrapper" style="max-width: 620px;">
        <div class="status-avatar-bubble orange" style="background: linear-gradient(135deg, #CC723F 0%, #E89158 100%); width: 76px; height: 76px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 10px 25px rgba(204, 114, 63, 0.35); margin: 0 auto 20px;">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="#ffffff" stroke="#ffffff" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
            </svg>
        </div>

        <h1 class="state-main-title font-cormorant" style="color: #144D34;"><?php esc_html_e("It's a Match!", 'matchmaker'); ?></h1>
        <p class="state-main-desc"><?php esc_html_e('You both accepted the match. Now you can connect directly outside Arab Zawaj.', 'matchmaker'); ?></p>

        <div class="matched-profile-summary-box">
            <?php
            $candidate_photos = !empty($active_match['photos']) ? $active_match['photos'] : (!empty($active_match['photo']) ? [$active_match['photo']] : []);
            $photos_attr = !empty($candidate_photos) ? esc_attr(implode(',', $candidate_photos)) : '';
            ?>
            <img src="<?php echo esc_url($active_match['photo'] ?: get_avatar_url(0, ['size' => 150])); ?>" alt="<?php echo esc_attr($active_match['name']); ?>" class="mm-lightbox-trigger" data-mm-lightbox="potential-match-photo" data-mm-photos="<?php echo $photos_attr; ?>" style="cursor:zoom-in;" title="<?php esc_attr_e('Click to view full photo', 'matchmaker'); ?>" onclick="if(window.MM_openLightbox){window.MM_openLightbox(this);return false;}">
            <div>
                <h2 class="font-cormorant"><?php echo esc_html($active_match['name']); ?></h2>
                <div class="meta-sub"><?php echo esc_html($active_match['age']); ?> • <?php echo esc_html($active_match['location']); ?></div>
                <span class="premium-tag-gold">★ <?php esc_html_e('Mutual Match Accepted', 'matchmaker'); ?></span>
            </div>
        </div>

        <div style="text-align: left; font-family: 'Cormorant SC', serif; font-size: 18px; text-transform: uppercase; font-weight: 700; margin-bottom: 14px;">
            <?php esc_html_e('Direct Contact Information', 'matchmaker'); ?>
        </div>

        <div class="contacts-grid">
            <div class="contact-entry-field">
                <div class="contact-icon-bubble">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                </div>
                <div class="contact-data-text">
                    <div class="label"><?php esc_html_e('Phone', 'matchmaker'); ?></div>
                    <div class="val"><?php echo esc_html($active_match['phone_number'] ?: '—'); ?></div>
                </div>
            </div>

            <div class="contact-entry-field">
                <div class="contact-icon-bubble">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"></circle><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.92 7.94"></path></svg>
                </div>
                <div class="contact-data-text">
                    <div class="label"><?php esc_html_e('Email', 'matchmaker'); ?></div>
                    <div class="val"><?php echo esc_html($active_match['email'] ?: '—'); ?></div>
                </div>
            </div>

            <div class="contact-entry-field full">
                <div class="contact-icon-bubble">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path></svg>
                </div>
                <div class="contact-data-text">
                    <div class="label"><?php esc_html_e('Social / Handle', 'matchmaker'); ?></div>
                    <div class="val"><?php echo \Matchmaker\Repository\MatchRepository::instance()->format_social_links_html($active_match['social_links'] ?? ''); ?></div>
                </div>
            </div>
        </div>

        <div class="notice-gray-box">
            <strong>ⓘ <?php esc_html_e('Important Note:', 'matchmaker'); ?></strong> <?php esc_html_e('Our platform does not provide internal chat messaging. You can now contact each other directly using the information above. Please communicate respectfully.', 'matchmaker'); ?>
        </div>

        <div class="highlight-next-match-box" style="background: #FFF7ED; border: 1.5px solid #FDBA74; border-radius: 12px; padding: 14px 18px; margin: 0 0 20px 0; display: flex; align-items: center; gap: 12px; text-align: left;">
            <div style="font-size: 22px; flex-shrink: 0; line-height: 1;">📅</div>
            <div style="color: #9A3412; font-size: 13.5px; font-weight: 600; line-height: 1.45;">
                <?php esc_html_e('Your matchmaker may share another match when available.', 'matchmaker'); ?>
            </div>
        </div>

        <div class="step-5-actions" style="display: flex; flex-direction: column; gap: 12px; margin-top: 8px;">
            <button type="button" class="btn btn-primary" style="width: 100%;" data-mm-action="switch-tab" data-tab="profile">
                <?php esc_html_e('Back to Profile Dashboard →', 'matchmaker'); ?>
            </button>

            <?php
            $account_url = \Matchmaker\Service\ProfileService::instance()->get_membership_account_url();
            ?>
            <a href="<?php echo esc_url($account_url); ?>" class="btn btn-outline-dark" style="width: 100%; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 2px;">
                    <rect x="6" y="4" width="4" height="16"></rect>
                    <rect x="14" y="4" width="4" height="16"></rect>
                </svg>
                <?php esc_html_e('Pause Subscription', 'matchmaker'); ?>
            </a>
        </div>
    </div>
</div>
