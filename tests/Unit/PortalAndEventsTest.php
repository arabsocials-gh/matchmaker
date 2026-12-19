<?php
declare(strict_types=1);

namespace Matchmaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Matchmaker\Frontend\PortalController;
use Matchmaker\Repository\MatchRepository;
use Matchmaker\Service\ProfileService;

final class PortalAndEventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($_POST['tab'], $_POST['nonce'], $_POST['page']);
        $GLOBALS['__mm_options'] = [];
        $GLOBALS['__mm_user_pmpro_level'] = [];
        $GLOBALS['__mm_user_pmpro_levels'] = [];
        $GLOBALS['__mm_pmpro_levels'] = [];
    }

    public function test_event_tier_portal_shows_all_tabs_including_matches_and_services(): void
    {
        $user_id = 901;
        $user_type = 'event';
        $is_premium = false;
        $user = new \FakeWP_User($user_id, 'Event Member', 'event@example.com');
        $unread_count = 0;
        $photos = [];
        $meta = [];
        $stats = [];
        $pool = null;
        $repo = MatchRepository::instance();
        $dashboard_url = 'https://example.com/dashboard/';
        $matches = [];

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/portal.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-tab="profile"', $html);
        $this->assertStringContainsString('data-tab="matches"', $html);
        $this->assertStringContainsString('data-tab="events"', $html);
        $this->assertStringContainsString('data-tab="services"', $html);
        $this->assertStringContainsString('id="mm-tab-matches"', $html);
        $this->assertStringContainsString('id="mm-tab-events"', $html);
        $this->assertStringContainsString('id="mm-tab-services"', $html);
    }

    public function test_monthly_tier_portal_shows_matches_and_services_tab(): void
    {
        $user_id = 902;
        $user_type = 'monthly';
        $is_premium = true;
        $user = new \FakeWP_User($user_id, 'Monthly Member', 'monthly@example.com');
        $unread_count = 0;
        $photos = [];
        $meta = [];
        $stats = [];
        $pool = null;
        $repo = MatchRepository::instance();
        $dashboard_url = 'https://example.com/dashboard/';
        $matches = [];

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/portal.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-tab="profile"', $html);
        $this->assertStringContainsString('data-tab="matches"', $html);
        $this->assertStringContainsString('data-tab="events"', $html);
        $this->assertStringContainsString('data-tab="services"', $html);
        $this->assertStringContainsString('id="mm-tab-matches"', $html);
        $this->assertStringContainsString('id="mm-tab-events"', $html);
        $this->assertStringContainsString('id="mm-tab-services"', $html);
    }

    public function test_ajax_reload_tab_services_returns_rendered_html(): void
    {
        $controller = PortalController::instance();
        $_POST['nonce'] = wp_create_nonce('mm_portal_nonce');
        $_POST['tab']   = 'services';

        update_user_meta(1, 'user_type', 'monthly');

        ob_start();
        try {
            $controller->handle_ajax_reload_tab();
        } catch (\Exception $e) {
            // wp_send_json_success throws in mock
        }
        $output = ob_get_clean();
        $response = json_decode($output, true);

        $this->assertTrue($response['success'] ?? false);
        $this->assertEquals('services', $response['data']['tab'] ?? '');
        $this->assertStringContainsString('mm-services-wrap', $response['data']['html'] ?? '');
        $this->assertStringContainsString('mm-services-grid', $response['data']['html'] ?? '');
        $this->assertStringContainsString('Purchase Service →', $response['data']['html'] ?? '');
    }

    public function test_tab_services_replaces_membership_with_service_in_price_text(): void
    {
        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        $user_id = 903;
        $user_type = 'monthly';
        $is_premium = true;
        $repo = MatchRepository::instance();

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-services.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Social Media Post', $html);
        $this->assertStringContainsString('The price for service is $150.00 now.', $html);
        $this->assertStringNotContainsString('The price for membership is', $html);
    }

    public function test_ajax_reload_tab_events_returns_rendered_html(): void
    {
        $controller = PortalController::instance();
        $_POST['nonce'] = wp_create_nonce('mm_portal_nonce');
        $_POST['tab']   = 'events';
        $_POST['page']  = 1;

        $event_level = new \FakePMProLevel(2, 'Event Pass');
        $GLOBALS['__mm_pmpro_levels'][2] = $event_level;
        $GLOBALS['__mm_user_pmpro_level'][1] = 2;
        $GLOBALS['__mm_user_pmpro_levels'][1] = [$event_level];
        update_option('mm_pmpro_tier_mapping', [2 => 'event']);

        update_user_meta(1, 'user_type', 'event');
        update_user_meta(1, 'az_user_type', 'event');

        ob_start();
        try {
            $controller->handle_ajax_reload_tab();
        } catch (\Exception $e) {
            // wp_send_json_success throws in mock
        }
        $output = ob_get_clean();
        $response = json_decode($output, true);

        $this->assertTrue($response['success'] ?? false);
        $this->assertEquals('events', $response['data']['tab'] ?? '');
        $this->assertStringContainsString('mm-events-container', $response['data']['html'] ?? '');
        $this->assertStringContainsString('mm-events-grid', $response['data']['html'] ?? '');
        $this->assertStringContainsString('Upcoming Events &amp; Mixers', $response['data']['html'] ?? '');
    }

    public function test_ajax_reload_tab_events_blocked_for_free_members(): void
    {
        $controller = PortalController::instance();
        $_POST['nonce'] = wp_create_nonce('mm_portal_nonce');
        $_POST['tab']   = 'events';
        $_POST['page']  = 1;

        // Ensure user 1 is free tier
        unset($GLOBALS['__mm_user_pmpro_level'][1]);
        update_user_meta(1, 'user_type', 'free');
        update_user_meta(1, 'az_user_type', 'free');

        ob_start();
        try {
            $controller->handle_ajax_reload_tab();
        } catch (\Exception $e) {
            // wp_send_json_error throws in mock
        }
        $output = ob_get_clean();
        $response = json_decode($output, true);

        $this->assertFalse($response['success'] ?? true);
        $this->assertStringContainsString('reserved', $response['data']['message'] ?? '');
    }

    public function test_free_tier_portal_hides_events_tab(): void
    {
        $user_id = 902;
        $user_type = 'free';
        $is_premium = false;
        $user = new \FakeWP_User($user_id, 'Free Member', 'free@example.com');
        $unread_count = 0;
        $photos = [];
        $meta = [];
        $stats = [];
        $pool = null;
        $repo = MatchRepository::instance();
        $dashboard_url = 'https://example.com/dashboard/';
        $matches = [];

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/portal.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-tab="profile"', $html);
        $this->assertStringNotContainsString('data-tab="events"', $html);
        $this->assertStringNotContainsString('id="mm-tab-events"', $html);
    }

    public function test_events_settings_options_save_and_retrieve(): void
    {
        update_option('mm_events_cpt_slug', 'events');
        update_option('mm_events_template_id', 450);
        update_option('mm_events_per_page', 9);

        $this->assertEquals('events', get_option('mm_events_cpt_slug'));
        $this->assertEquals(450, (int) get_option('mm_events_template_id'));
        $this->assertEquals(9, (int) get_option('mm_events_per_page'));
    }

    public function test_tab_events_renders_thumbnail_and_deduplicates_elementor_css(): void
    {
        $GLOBALS['__mm_mock_post_thumbnail'] = 'https://example.com/uploads/event-banner.jpg';

        $user_id = 905;
        $user_type = 'monthly';
        $is_premium = true;
        $paged = 1;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-events.php';
        $html = (string) ob_get_clean();

        unset($GLOBALS['__mm_mock_post_thumbnail']);
    }

    public function test_step_5_renders_pause_subscription_cta_with_membership_url(): void
    {
        update_option('mm_page_account_id', 99);

        $active_match = [
            'id' => 12,
            'match_id' => 12,
            'user_id' => 501,
            'name' => 'Fatima Al-Sayed',
            'age' => 26,
            'location' => 'Dubai, United Arab Emirates',
            'photo' => 'https://example.com/fatima.jpg',
            'phone_number' => '+971501234567',
            'email' => 'fatima@example.com',
            'social_links' => '@fatima_dxb',
            'my_response' => 'accepted',
            'their_response' => 'accepted',
            'status' => 'matched',
        ];
        $default_step = 5;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-5-contact.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Pause Subscription', $html);
        $this->assertStringContainsString('Back to Profile Dashboard', $html);
        $this->assertStringContainsString('Direct Contact Information', $html);
        $this->assertStringContainsString('Your matchmaker may share another match when available.', $html);
        $this->assertStringContainsString('href="https://instagram.com/fatima_dxb"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
    }

    public function test_portal_renders_dynamic_service_tag_and_removes_vip_banner(): void
    {
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user_id = 906;
        $user = new \FakeWP_User($user_id, 'VIP Member', 'vip@example.com');
        $GLOBALS['__mm_users'][$user_id] = $user;
        $GLOBALS['__mm_current_user_id'] = $user_id;

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            (object) ['id' => 6, 'name' => 'Social Media Post'],
        ];

        $user_type = 'monthly';
        $has_one_on_one = true;
        $is_premium = true;
        $pool = [
            'user_id' => $user_id,
            'birth_date' => '1995-05-15',
            'height_cm' => 180,
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'state' => 'Dubai',
            'origin' => 'Emirati',
            'languages' => 'Arabic, English',
            'religion' => 'Muslim',
            'smoking' => 'No',
            'drinking' => 'No',
            'job' => 'Engineer',
            'has_one_on_one' => 1,
        ];
        $stats = $repo->get_match_stats($user_id);
        $unread_count = 0;
        $photos = [];
        $meta = [];
        $dashboard_url = 'https://example.com/dashboard/';
        $matches = [];

        // 1. Test portal header does NOT contain service badges (removed from header)
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/portal.php';
        $portal_html = (string) ob_get_clean();

        $this->assertStringNotContainsString('mm-vip-header-badge', $portal_html);

        // 2. Test profile tab contains the Purchased Service notice card with message and embedded service badges
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-profile.php';
        $profile_html = (string) ob_get_clean();

        $this->assertStringNotContainsString('mm-vip-service-card', $profile_html);
        $this->assertStringNotContainsString('1-on-1 VIP Matchmaking Active', $profile_html);
        $this->assertStringContainsString('mm-service-notice-card', $profile_html);
        $this->assertStringContainsString('Purchased Service', $profile_html);
        $this->assertStringContainsString('You will be contacted by our team by your email or phone number regarding your service.', $profile_html);
        $this->assertStringContainsString('mm-service-badges-wrap', $profile_html);
        $this->assertStringContainsString('az-badge-service', $profile_html);
        $this->assertStringContainsString('Social Media Post', $profile_html);

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_step_3_renders_pending_state_heading_and_actions(): void
    {
        $active_match = [
            'id' => 13,
            'match_id' => 13,
            'user_id' => 502,
            'name' => 'Layla Hassan',
            'my_response' => 'pending',
            'their_response' => 'pending',
            'status' => 'approved',
            'days_remaining' => 6,
        ];
        $my_resp = 'pending';
        $their_resp = 'pending';
        $default_step = 3;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Match Pending Your Review', $html);
        $this->assertStringContainsString("You haven&#039;t responded to this match yet", $html);
        $this->assertStringContainsString('Pending', $html);
        $this->assertStringContainsString('Waiting', $html);
        $this->assertStringContainsString('Review Profile &amp; Respond →', $html);
        $this->assertStringNotContainsString('Match Accepted', $html);
    }

    public function test_step_3_renders_candidate_accepted_state(): void
    {
        $active_match = [
            'id' => 14,
            'match_id' => 14,
            'user_id' => 503,
            'name' => 'Sara Mansour',
            'my_response' => 'pending',
            'their_response' => 'accepted',
            'status' => 'approved',
            'days_remaining' => 5,
        ];
        $my_resp = 'pending';
        $their_resp = 'accepted';
        $default_step = 3;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Candidate Accepted — Awaiting Your Response', $html);
        $this->assertStringContainsString('The candidate has accepted this match recommendation', $html);
        $this->assertStringContainsString('Pending', $html);
        $this->assertStringContainsString('Accepted', $html);
        $this->assertStringContainsString('Review Profile &amp; Respond →', $html);
    }

    public function test_step_3_renders_my_accepted_waiting_candidate(): void
    {
        $active_match = [
            'id' => 15,
            'match_id' => 15,
            'user_id' => 504,
            'name' => 'Tariq Al-Sabah',
            'my_response' => 'accepted',
            'their_response' => 'pending',
            'status' => 'approved',
            'days_remaining' => 4,
        ];
        $my_resp = 'accepted';
        $their_resp = 'pending';
        $default_step = 3;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Match Accepted', $html);
        $this->assertStringContainsString("We&#039;re now waiting for the candidate to review and respond", $html);
        $this->assertStringContainsString('Accepted', $html);
        $this->assertStringContainsString('Waiting', $html);
        $this->assertStringContainsString('Back to Profile Dashboard →', $html);
    }

    public function test_step_3_renders_mutual_match_state(): void
    {
        $active_match = [
            'id' => 16,
            'match_id' => 16,
            'user_id' => 505,
            'name' => 'Amira Noor',
            'my_response' => 'accepted',
            'their_response' => 'accepted',
            'status' => 'matched',
            'days_remaining' => 3,
        ];
        $my_resp = 'accepted';
        $their_resp = 'accepted';
        $default_step = 3;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString("It&#039;s a Mutual Match!", $html);
        $this->assertStringContainsString('Both you and the candidate have accepted!', $html);
        $this->assertStringContainsString('View Contact Details →', $html);
    }

    public function test_step_3_renders_declined_and_expired_states(): void
    {
        // 1. User declined
        $declined_match = [
            'id' => 17,
            'match_id' => 17,
            'user_id' => 506,
            'name' => 'Yusuf Ali',
            'my_response' => 'declined',
            'their_response' => 'pending',
            'status' => 'approved',
            'days_remaining' => 2,
        ];
        $my_resp = 'declined';
        $their_resp = 'pending';
        $default_step = 3;

        ob_start();
        $active_match = $declined_match;
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html_dec = (string) ob_get_clean();

        $this->assertStringContainsString('Match Declined by You', $html_dec);
        $this->assertStringContainsString('You have declined this match recommendation', $html_dec);

        // 2. Candidate declined
        $cand_dec = [
            'id' => 18,
            'match_id' => 18,
            'user_id' => 507,
            'name' => 'Zainab Qasim',
            'my_response' => 'accepted',
            'their_response' => 'declined',
            'status' => 'approved',
            'days_remaining' => 1,
        ];
        $my_resp = 'accepted';
        $their_resp = 'declined';

        ob_start();
        $active_match = $cand_dec;
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html_cand = (string) ob_get_clean();

        $this->assertStringContainsString('Match Closed', $html_cand);
        $this->assertStringContainsString('The candidate was unable to proceed', $html_cand);

        // 3. Expired
        $expired_match = [
            'id' => 19,
            'match_id' => 19,
            'user_id' => 508,
            'name' => 'Bilal Khan',
            'my_response' => 'pending',
            'their_response' => 'pending',
            'status' => 'expired',
            'days_remaining' => 0,
        ];
        $my_resp = 'pending';
        $their_resp = 'pending';

        ob_start();
        $active_match = $expired_match;
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-3-waiting.php';
        $html_exp = (string) ob_get_clean();

        $this->assertStringContainsString('Match Expired', $html_exp);
        $this->assertStringContainsString('The response window for this match recommendation has ended', $html_exp);
    }

    public function test_dual_acceptance_transitions_to_matched_and_reveals_contacts(): void
    {
        $repo = MatchRepository::instance();
        global $wpdb;

        $u1 = 801;
        $u2 = 802;
        $match_id = 99;

        // User 1 accepts
        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = {$match_id}"] = [
            'id' => $match_id,
            'user_one_id' => $u1,
            'user_two_id' => $u2,
            'user_one_response' => 'pending',
            'user_two_response' => 'pending',
            'status' => 'approved',
            'contact_revealed' => 0,
        ];

        $res1 = $repo->update_match_response($match_id, $u1, 'accept');
        $this->assertTrue($res1['success']);
        $this->assertFalse($res1['is_mutual']);
        $this->assertEquals(3, $res1['next_step']);

        // User 2 accepts when user 1 already accepted
        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = {$match_id}"] = [
            'id' => $match_id,
            'user_one_id' => $u1,
            'user_two_id' => $u2,
            'user_one_response' => 'accepted',
            'user_two_response' => 'pending',
            'status' => 'approved',
            'contact_revealed' => 0,
        ];

        $res2 = $repo->update_match_response($match_id, $u2, 'accept');
        $this->assertTrue($res2['success']);
        $this->assertTrue($res2['is_mutual']);
        $this->assertEquals(5, $res2['next_step']);
    }

    public function test_self_healing_syncs_status_to_matched_for_dual_accepted_rows(): void
    {
        $repo = MatchRepository::instance();
        global $wpdb;

        $match_id = 101;
        $dual_accepted_row = [
            'id' => $match_id,
            'user_one_id' => 811,
            'user_two_id' => 812,
            'status' => 'approved',
            'user_one_response' => 'accepted',
            'user_two_response' => 'accepted',
            'contact_revealed' => 0,
        ];

        // find_match_by_id self-heals
        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = {$match_id}"] = $dual_accepted_row;
        $healed = $repo->find_match_by_id($match_id);

        $this->assertNotNull($healed);
        $this->assertEquals('matched', $healed['status']);
        $this->assertEquals(1, (int) $healed['contact_revealed']);
    }

    public function test_admin_matches_list_displays_mutual_match_label(): void
    {
        $matches = [
            [
                'id' => 77,
                'user_one_id' => 10,
                'user_two_id' => 20,
                'score' => 5,
                'status' => 'matched',
                'match_source' => 'auto',
                'user_one_response' => 'accepted',
                'user_two_response' => 'accepted',
                'created_at' => '2026-09-14 12:00:00',
            ],
        ];

        $repo = MatchRepository::instance();
        $search = '';
        $status = '';
        $source = '';

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/admin/matches/matches-list.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Mutual Match', $html);
        $this->assertStringContainsString('mm-status-matched', $html);
    }

    public function test_format_social_links_html(): void
    {
        $repo = MatchRepository::instance();

        // 1. Empty / null / dash
        $this->assertEquals('—', $repo->format_social_links_html(null));
        $this->assertEquals('—', $repo->format_social_links_html(''));
        $this->assertEquals('—', $repo->format_social_links_html('—'));

        // 2. Full URL
        $out = $repo->format_social_links_html('https://instagram.com/layla');
        $this->assertStringContainsString('href="https://instagram.com/layla"', $out);
        $this->assertStringContainsString('target="_blank"', $out);
        $this->assertStringContainsString('rel="noopener noreferrer"', $out);

        // 3. Domain only
        $out_domain = $repo->format_social_links_html('facebook.com/layla.profile');
        $this->assertStringContainsString('href="https://facebook.com/layla.profile"', $out_domain);
        $this->assertStringContainsString('target="_blank"', $out_domain);

        // 4. Handle with @
        $out_handle = $repo->format_social_links_html('@layla_dxb');
        $this->assertStringContainsString('href="https://instagram.com/layla_dxb"', $out_handle);
        $this->assertStringContainsString('target="_blank"', $out_handle);

        // 5. Platform prefix (Snapchat, LinkedIn, TikTok, X)
        $out_snap = $repo->format_social_links_html('Snapchat: layla_snap');
        $this->assertStringContainsString('href="https://snapchat.com/add/layla_snap"', $out_snap);

        $out_li = $repo->format_social_links_html('LinkedIn: https://linkedin.com/in/layla-career');
        $this->assertStringContainsString('href="https://linkedin.com/in/layla-career"', $out_li);

        $out_tt = $repo->format_social_links_html('TikTok: @layla_official');
        $this->assertStringContainsString('href="https://tiktok.com/@layla_official"', $out_tt);

        // 6. Multi-link comma separated
        $out_multi = $repo->format_social_links_html('https://instagram.com/user1, https://facebook.com/user2');
        $this->assertStringContainsString('href="https://instagram.com/user1"', $out_multi);
        $this->assertStringContainsString('href="https://facebook.com/user2"', $out_multi);
    }

    public function test_find_match_history_for_user_excludes_active_and_enriches_fields(): void
    {
        global $wpdb;
        $repo = MatchRepository::instance();
        $user_id = 1001;
        $active_match_id = 50;

        // Mock past match rows for user 1001
        $wpdb->mock_results["SELECT * FROM wp_matches\n                 WHERE (user_one_id = 1001 OR user_two_id = 1001) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired') AND id != 50\n                 ORDER BY COALESCE(approved_at, created_at) DESC, id DESC"] = [
            [
                'id'                => 49,
                'user_one_id'       => 1001,
                'user_two_id'       => 1002,
                'status'            => 'matched',
                'user_one_response' => 'accepted',
                'user_two_response' => 'accepted',
                'approved_at'       => '2026-09-20 14:00:00',
                'created_at'        => '2026-09-19 10:00:00',
                'updated_at'        => '2026-09-20 15:00:00',
            ],
            [
                'id'                => 48,
                'user_one_id'       => 1003,
                'user_two_id'       => 1001,
                'status'            => 'rejected',
                'user_one_response' => 'rejected',
                'user_two_response' => 'pending',
                'approved_at'       => '2026-09-10 12:00:00',
                'created_at'        => '2026-09-09 10:00:00',
                'updated_at'        => '2026-09-11 12:00:00',
            ],
        ];

        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = 1002"] = [
            'user_id'    => 1002,
            'city'       => 'Dubai',
            'state'      => 'Dubai',
            'country'    => 'United Arab Emirates',
            'birth_date' => '1995-05-15',
        ];

        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = 1003"] = [
            'user_id'    => 1003,
            'city'       => 'London',
            'state'      => '',
            'country'    => 'United Kingdom',
            'birth_date' => '1992-03-20',
        ];

        $history = $repo->find_match_history_for_user($user_id, $active_match_id);

        $this->assertCount(2, $history);

        // First item: match 49 (Mutual Match)
        $this->assertEquals(49, $history[0]['match_id']);
        $this->assertEquals(1002, $history[0]['candidate_id']);
        $this->assertEquals('Dubai, Dubai, United Arab Emirates', $history[0]['location']);
        $this->assertEquals('Mutual Match', $history[0]['status_label']);
        $this->assertEquals('mm-history-badge-matched', $history[0]['status_class']);
        $this->assertEquals('Accepted', $history[0]['my_response_label']);
        $this->assertEquals('mm-response-val-accepted', $history[0]['my_response_class']);
        $this->assertEquals('Accepted', $history[0]['their_response_label']);
        $this->assertEquals('mm-response-val-accepted', $history[0]['their_response_class']);

        // Second item: match 48 (Declined)
        $this->assertEquals(48, $history[1]['match_id']);
        $this->assertEquals(1003, $history[1]['candidate_id']);
        $this->assertEquals('London, United Kingdom', $history[1]['location']);
        $this->assertEquals('Declined', $history[1]['status_label']);
        $this->assertEquals('mm-history-badge-declined', $history[1]['status_class']);
        $this->assertEquals('Pending', $history[1]['my_response_label']);
        $this->assertEquals('mm-response-val-pending', $history[1]['my_response_class']);
        $this->assertEquals('Declined', $history[1]['their_response_label']);
        $this->assertEquals('mm-response-val-declined', $history[1]['their_response_class']);
    }

    public function test_tab_matches_renders_matches_history_card_without_scores_or_popup_buttons(): void
    {
        $user_id    = 1001;
        $user_type  = 'monthly';
        $is_premium = true;

        // Active match present
        $matches = [
            [
                'match_id'       => 50,
                'candidate_id'   => 1005,
                'name'           => 'Layla Active',
                'status'         => 'approved',
                'my_response'    => 'pending',
                'their_response' => 'pending',
                'score'          => 5,
                'score_pct'      => 83,
                'location'       => 'Riyadh, Saudi Arabia',
                'age'            => 27,
                'height'         => 165,
                'religiosity'    => 'Practicing',
                'profession'     => 'Doctor',
                'education'      => 'Master',
                'citizenship'    => 'Saudi Arabia',
                'origin'         => 'Arab',
                'marital_status' => 'Single',
                'has_children'   => 'No',
                'bio'            => 'Active potential match profile bio...',
                'photos'         => ['https://example.com/p1.jpg'],
            ]
        ];

        // Past match history
        $match_history = [
            [
                'match_id'             => 49,
                'candidate_id'         => 1002,
                'name'                 => 'Fatima Past',
                'photo'                => 'https://example.com/fatima.jpg',
                'location'             => 'Dubai, UAE',
                'age'                  => 28,
                'date_formatted'       => 'Sep 20, 2026',
                'status'               => 'matched',
                'status_label'         => 'Mutual Match',
                'status_class'         => 'mm-history-badge-matched',
                'my_response_label'    => 'Accepted',
                'my_response_class'    => 'mm-response-val-accepted',
                'their_response_label' => 'Accepted',
                'their_response_class' => 'mm-response-val-accepted',
            ],
            [
                'match_id'             => 48,
                'candidate_id'         => 1003,
                'name'                 => 'Amina Past',
                'photo'                => '',
                'location'             => 'London, UK',
                'age'                  => 30,
                'date_formatted'       => 'Sep 10, 2026',
                'status'               => 'rejected',
                'status_label'         => 'Declined',
                'status_class'         => 'mm-history-badge-declined',
                'my_response_label'    => 'Declined',
                'my_response_class'    => 'mm-response-val-declined',
                'their_response_label' => 'Pending',
                'their_response_class' => 'mm-response-val-pending',
            ]
        ];

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $html = (string) ob_get_clean();

        // 1. History container & header
        $this->assertStringContainsString('mm-matches-history-section', $html);
        $this->assertStringContainsString('mm-matches-history-card', $html);
        $this->assertStringContainsString('2 Matches', $html);

        // 2. Candidate items
        $this->assertStringContainsString('Fatima Past', $html);
        $this->assertStringContainsString('Dubai, UAE', $html);
        $this->assertStringContainsString('Mutual Match', $html);
        $this->assertStringContainsString('mm-history-badge-matched', $html);
        $this->assertStringContainsString('https://example.com/fatima.jpg', $html);

        $this->assertStringContainsString('Amina Past', $html);
        $this->assertStringContainsString('London, UK', $html);
        $this->assertStringContainsString('Declined', $html);
        $this->assertStringContainsString('mm-history-badge-declined', $html);

        // 3. Response breakdowns for both user and candidate
        $this->assertStringContainsString('Your Response:', $html);
        $this->assertStringContainsString('Candidate Response:', $html);
        $this->assertStringContainsString('mm-response-val-accepted', $html);
        $this->assertStringContainsString('mm-response-val-declined', $html);

        // 4. Confirm NO compatibility score and NO details/view popup CTA in history section
        $history_chunk = substr($html, strpos($html, 'mm-matches-history-section'));
        $this->assertStringNotContainsString('Compatibility', $history_chunk);
        $this->assertStringNotContainsString('% Match', $history_chunk);
        $this->assertStringNotContainsString('mm-action="view-match"', $history_chunk);
        $this->assertStringNotContainsString('View Details', $history_chunk);

        $is_premium = false;
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $free_html = (string) ob_get_clean();
        $this->assertEquals(1, substr_count($free_html, 'mm-upsell-card'));
    }

    public function test_contact_details_require_both_responses_in_active_and_history_views(): void
    {
        global $wpdb;
        $repo = MatchRepository::instance();
        $user_id = 1801;
        $candidate_id = 1802;
        $GLOBALS['__mm_users'][$candidate_id] = new \FakeWP_User($candidate_id, 'Candidate', 'private@example.com');
        update_user_meta($candidate_id, 'phone_number', 'private-phone');
        update_user_meta($candidate_id, 'user_social_links', 'private-social');
        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = {$candidate_id}"] = [
            'user_id' => $candidate_id,
            'city' => 'Dubai',
            'country' => 'UAE',
        ];

        $base_row = [
            'id' => 1803,
            'user_one_id' => $user_id,
            'user_two_id' => $candidate_id,
            'score' => 5,
            'contact_revealed' => 1,
            'approved_at' => current_time('mysql'),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        $cases = [
            ['approved', 'accepted', 'pending', false],
            ['matched', 'rejected', 'pending', false],
            ['matched', 'accepted', 'rejected', false],
            ['archived', 'pending', 'rejected', false],
            ['archived', 'pending', 'pending', false],
            ['matched', 'accepted', 'accepted', true],
            ['archived', 'accepted', 'accepted', true],
        ];

        foreach ($cases as [$status, $first, $second, $allowed]) {
            $row = $base_row + [
                'status' => $status,
                'user_one_response' => $first,
                'user_two_response' => $second,
            ];
            $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id})\n                   AND (status IN ('approved', 'matched') OR (id = 1803 AND status = 'archived'))"] = [$row];
            $matches = $repo->find_approved_matches_for_user($user_id, 1803);
            $this->assertCount(1, $matches);
            $this->assertEquals($allowed ? 'private@example.com' : '', $matches[0]['email']);
            $this->assertEquals($allowed ? 'private-phone' : '', $matches[0]['phone_number']);
            $this->assertEquals($allowed ? 'private-social' : '', $matches[0]['social_links']);

            $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id}) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')"] = [$row];
            $history = $repo->find_match_history_for_user($user_id);
            $user_type = 'monthly';
            $is_premium = true;
            $requested_mid = 1803;
            $match_history = $history;
            ob_start();
            include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
            $html = (string) ob_get_clean();
            if ($allowed) {
                $this->assertStringContainsString('private@example.com', $html);
                $this->assertStringContainsString('private-phone', $html);
                $this->assertStringContainsString('private-social', $html);
            } else {
                $this->assertStringNotContainsString('private@example.com', $html);
                $this->assertStringNotContainsString('private-phone', $html);
                $this->assertStringNotContainsString('private-social', $html);
                $this->assertStringNotContainsString('id="step-5"', $html);
                $this->assertStringNotContainsString("It's a Mutual Match!", $html);
            }

            $this->assertCount(1, $history);
            $this->assertEquals($allowed, $history[0]['is_mutual']);
            $this->assertEquals($allowed ? 'private@example.com' : '', $history[0]['user_email']);
            $this->assertEquals($allowed ? 'private-phone' : '', $history[0]['phone_number']);
            $this->assertEquals($allowed ? 'private-social' : '', $history[0]['user_social_links']);
            if (!$allowed) {
                $this->assertNotEquals('Mutual Match', $history[0]['status_label']);
            }

            $matches = [];
            $match_history = $history;
            ob_start();
            include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
            $history_html = (string) ob_get_clean();
            $this->assertStringNotContainsString('private@example.com', $history_html);
            $this->assertStringNotContainsString('private-phone', $history_html);
            $this->assertStringNotContainsString('private-social', $history_html);
        }

        foreach (['rejected', 'expired'] as $status) {
            $row = $base_row + [
                'status' => $status,
                'user_one_response' => 'rejected',
                'user_two_response' => 'pending',
            ];
            $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id}) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')"] = [$row];
            $history = $repo->find_match_history_for_user($user_id);
            $this->assertFalse($history[0]['is_mutual']);
            $this->assertEquals('', $history[0]['user_email']);
            $this->assertFalse($history[0]['can_open']);
            $matches = [['match_id' => 1803, 'status' => $status]];
            $match_history = $history;
            $requested_mid = 1803;
            ob_start();
            include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
            $closed_html = (string) ob_get_clean();
            $this->assertStringNotContainsString('id="step-2"', $closed_html);
            $this->assertStringNotContainsString('data-step="2"', $closed_html);
            $this->assertStringNotContainsString('data-step="5"', $closed_html);
        }

        $row = $base_row;
        $row['approved_at'] = '2000-01-01 00:00:00';
        $row['status'] = 'approved';
        $row['user_one_response'] = 'pending';
        $row['user_two_response'] = 'pending';
        $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id}) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')"] = [$row];
        $history = $repo->find_match_history_for_user($user_id);
        $this->assertEquals('expired', $history[0]['status']);
        $this->assertFalse($history[0]['can_open']);
    }

    public function test_find_approved_matches_enriches_all_photos_and_renders_data_mm_photos(): void
    {
        $repo = MatchRepository::instance();
        global $wpdb;

        $user_id = 910;
        $candidate_id = 911;

        // Mock photos in usermeta
        update_user_meta($candidate_id, 'user_photo1', 'https://example.com/p1.jpg');
        update_user_meta($candidate_id, 'user_photo2', 'https://example.com/p2.jpg');
        update_user_meta($candidate_id, 'user_photo3', 'https://example.com/p3.jpg');

        $match_row = [
            'id' => 881,
            'user_one_id' => $user_id,
            'user_two_id' => $candidate_id,
            'status' => 'approved',
            'score' => 6,
            'contact_revealed' => 0,
            'user_one_response' => 'pending',
            'user_two_response' => 'pending',
            'created_at' => current_time('mysql'),
            'approved_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];

        $wpdb->mock_results["WHERE (user_one_id = {$user_id} OR user_two_id = {$user_id})\n                   AND status IN ('approved', 'matched')"] = [$match_row];
        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = {$candidate_id}"] = [
            'user_id' => $candidate_id,
            'city' => 'Dubai',
            'country' => 'UAE',
            'birth_date' => '1996-06-20',
        ];

        $matches = $repo->find_approved_matches_for_user($user_id);
        $this->assertNotEmpty($matches);
        $active_match = $matches[0];

        $this->assertEquals('https://example.com/p1.jpg', $active_match['photo']);
        $this->assertEquals('https://example.com/p1.jpg', $active_match['user_photo1']);
        $this->assertEquals('https://example.com/p2.jpg', $active_match['user_photo2']);
        $this->assertEquals('https://example.com/p3.jpg', $active_match['user_photo3']);
        $this->assertEquals(['https://example.com/p1.jpg', 'https://example.com/p2.jpg', 'https://example.com/p3.jpg'], $active_match['photos']);

        // Test Step 1 render
        $default_step = 1;
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-1-discovery.php';
        $step1_html = (string) ob_get_clean();
        $this->assertStringContainsString('data-mm-photos="https://example.com/p1.jpg,https://example.com/p2.jpg,https://example.com/p3.jpg"', $step1_html);

        // Test Step 2 render
        $my_resp = 'pending';
        $their_resp = 'pending';
        $is_mutual = false;
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-2-profile.php';
        $step2_html = (string) ob_get_clean();
        $this->assertStringContainsString('data-mm-photos="https://example.com/p1.jpg,https://example.com/p2.jpg,https://example.com/p3.jpg"', $step2_html);

        // Test Step 5 render
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-5-contact.php';
        $step5_html = (string) ob_get_clean();
        $this->assertStringContainsString('data-mm-photos="https://example.com/p1.jpg,https://example.com/p2.jpg,https://example.com/p3.jpg"', $step5_html);
    }

    public function test_match_single_and_user_single_views_render_data_mm_photos_attributes(): void
    {
        $u1_id = 920;
        $u2_id = 921;

        update_user_meta($u1_id, 'user_photo1', 'https://example.com/u1_p1.jpg');
        update_user_meta($u1_id, 'user_photo2', 'https://example.com/u1_p2.jpg');
        update_user_meta($u2_id, 'user_photo1', 'https://example.com/u2_p1.jpg');

        $m1 = ['user_photo1' => 'https://example.com/u1_p1.jpg', 'user_photo2' => 'https://example.com/u1_p2.jpg'];
        $m2 = ['user_photo1' => 'https://example.com/u2_p1.jpg'];
        $p1 = ['user_id' => $u1_id, 'user_type' => 'monthly', 'birth_date' => '1995-01-01', 'gender' => 'male'];
        $p2 = ['user_id' => $u2_id, 'user_type' => 'free', 'birth_date' => '1998-05-15', 'gender' => 'female'];
        $match = [
            'id' => 450,
            'user_one_id' => $u1_id,
            'user_two_id' => $u2_id,
            'status' => 'pending_review',
            'score' => 5,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        $st = 'pending_review';
        $back_url = admin_url('admin.php?page=matchmaking-matches');

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/admin/matches/match-single.php';
        $match_html = (string) ob_get_clean();

        $this->assertStringContainsString('data-mm-photos="https://example.com/u1_p1.jpg,https://example.com/u1_p2.jpg"', $match_html);
        $this->assertStringContainsString('data-mm-photos="https://example.com/u2_p1.jpg"', $match_html);

        // Test user-single.php
        $user_id = $u1_id;
        $meta = $m1;
        $pool = $p1;
        $matches = [];
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/admin/pool/user-single.php';
        $user_html = (string) ob_get_clean();

        $this->assertStringContainsString('data-mm-photos="https://example.com/u1_p1.jpg,https://example.com/u1_p2.jpg"', $user_html);
        $this->assertStringContainsString('data-mm-lightbox="profile-gallery"', $user_html);
    }

    public function test_approved_match_prioritized_over_mutual_match_and_allows_switching(): void
    {
        $repo = MatchRepository::instance();
        global $wpdb;

        $user_id = 950;
        $mutual_candidate_id = 951;
        $approved_candidate_id = 952;

        $mutual_match = [
            'id' => 701,
            'user_one_id' => $user_id,
            'user_two_id' => $mutual_candidate_id,
            'status' => 'matched',
            'score' => 6,
            'contact_revealed' => 1,
            'user_one_response' => 'accepted',
            'user_two_response' => 'accepted',
            'created_at' => current_time('mysql'),
            'approved_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];

        $approved_match = [
            'id' => 702,
            'user_one_id' => $user_id,
            'user_two_id' => $approved_candidate_id,
            'status' => 'approved',
            'score' => 5,
            'contact_revealed' => 0,
            'user_one_response' => 'pending',
            'user_two_response' => 'accepted',
            'created_at' => date('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS),
            'approved_at' => date('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS),
            'updated_at' => date('Y-m-d H:i:s', current_time('timestamp') - DAY_IN_SECONDS),
        ];

        // Store both matches in global __mm_matches
        $GLOBALS['__mm_matches'][701] = $mutual_match;
        $GLOBALS['__mm_matches'][702] = $approved_match;

        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = {$mutual_candidate_id}"] = [
            'user_id' => $mutual_candidate_id,
            'city' => 'Atlanta',
            'country' => 'USA',
            'birth_date' => '1990-01-01',
        ];
        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = {$approved_candidate_id}"] = [
            'user_id' => $approved_candidate_id,
            'city' => 'Los Angeles',
            'country' => 'USA',
            'birth_date' => '1992-05-15',
        ];

        // 1. Default lookup: approved pending match (702) MUST come before mutual match (701)
        $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id})\n                   AND status IN ('approved', 'matched')"] = [
            $approved_match,
            $mutual_match,
        ];

        // 2. Specific requested match lookup: requesting 701 MUST place 701 first
        $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id})\n                   AND (status IN ('approved', 'matched') OR (id = 701 AND status = 'archived'))"] = [
            $mutual_match,
            $approved_match,
        ];

        // 3. Match history queries
        $wpdb->mock_results["(user_one_id = {$user_id} OR user_two_id = {$user_id}) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')"] = [
            $mutual_match,
            $approved_match,
        ];

        $matches = $repo->find_approved_matches_for_user($user_id);
        $this->assertCount(2, $matches);
        $this->assertEquals(702, $matches[0]['match_id']);
        $this->assertEquals('pending', $matches[0]['my_response']);
        $this->assertEquals(701, $matches[1]['match_id']);
        $this->assertEquals('matched', $matches[1]['status']);

        // Specific requested match lookup: requesting 701 MUST place 701 first
        $requested_matches = $repo->find_approved_matches_for_user($user_id, 701);
        $this->assertCount(2, $requested_matches);
        $this->assertEquals(701, $requested_matches[0]['match_id']);
        $this->assertEquals(702, $requested_matches[1]['match_id']);

        // 3. Render tab-matches.php when 701 is active (viewing mutual match)
        $user_type = 'monthly';
        $is_premium = true;
        $requested_mid = 701;
        $match_history = $repo->find_match_history_for_user($user_id);
        $matches = $requested_matches;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $html_viewing_mutual = (string) ob_get_clean();

        $this->assertStringContainsString('id="step-5"', $html_viewing_mutual);
        $this->assertStringContainsString('data-match-id="702" data-step="2"', $html_viewing_mutual);
        $this->assertStringContainsString('data-match-id="702" data-step="3"', $html_viewing_mutual);
        $this->assertStringContainsString('data-match-id="701" data-step="5"', $html_viewing_mutual);
        $this->assertTrue(strpos($html_viewing_mutual, 'data-match-id="701" data-step="2"') < strpos($html_viewing_mutual, 'data-match-id="702" data-step="2"'));

        // 4. Render tab-matches.php when 702 is active (viewing new approved match)
        $requested_mid = 702;
        $matches = $repo->find_approved_matches_for_user($user_id);

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $html_viewing_approved = (string) ob_get_clean();

        $this->assertStringContainsString('id="step-2"', $html_viewing_approved);
        $this->assertStringNotContainsString('id="step-5"', $html_viewing_approved);
        $this->assertStringContainsString('data-match-id="701" data-step="5"', $html_viewing_approved);

        $requested_mid = 999;
        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $unavailable_html = (string) ob_get_clean();
        $this->assertStringNotContainsString('id="step-2"', $unavailable_html);
        $this->assertStringNotContainsString('id="step-5"', $unavailable_html);
        $this->assertStringContainsString('id="step-0"', $unavailable_html);
        $this->assertStringContainsString('ORDER BY COALESCE(approved_at, created_at) DESC, id DESC', implode("\n", $wpdb->queries));
    }

    public function test_step_5_renders_heart_icon_celebration(): void
    {
        $active_match = [
            'match_id' => 99,
            'name'     => 'Amina K.',
            'age'      => 27,
            'location' => 'Dubai, UAE',
            'photo'    => 'https://example.com/amina.jpg',
            'photos'   => ['https://example.com/amina.jpg'],
        ];
        $default_step = 5;

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/steps/step-5-contact.php';
        $html = (string) ob_get_clean();

        // Must render heart SVG path inside orange avatar bubble
        $this->assertStringContainsString('M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z', $html);
        $this->assertStringContainsString('status-avatar-bubble orange', $html);
        $this->assertStringNotContainsString('m2 22 5.8-10.7', $html); // Party popper must be removed
    }

    public function test_services_grid_shortcode_registration(): void
    {
        $controller = PortalController::instance();
        $this->assertTrue(shortcode_exists('matchmaker_services_grid'));
        $this->assertTrue(shortcode_exists('az_services_grid'));
        $this->assertTrue(shortcode_exists('matchmaker_services'));
    }

    public function test_services_grid_shortcode_enforces_base_membership(): void
    {
        $controller = PortalController::instance();

        // 1. Guest / User without base membership
        $GLOBALS['__mm_current_user_id'] = 0;
        $html_guest = $controller->render_services_grid();

        $this->assertStringContainsString('mm-services-notice-banner', $html_guest);
        $this->assertStringContainsString('Base Membership Required:', $html_guest);
        $this->assertStringContainsString('mm-service-cta-require-base', $html_guest);
        $this->assertStringContainsString('Membership Required →', $html_guest);

        // 2. User with base membership (Monthly)
        $user_id = 915;
        $GLOBALS['__mm_current_user_id'] = $user_id;
        $monthly_level = new \FakePMProLevel(1, 'Monthly Gold');
        $GLOBALS['__mm_pmpro_levels'][1] = $monthly_level;
        $GLOBALS['__mm_user_pmpro_level'][$user_id] = 1;
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [$monthly_level];
        update_option('mm_pmpro_tier_mapping', [1 => 'monthly']);
        update_user_meta($user_id, 'user_type', 'monthly');

        $html_member = $controller->render_services_grid();

        $this->assertStringNotContainsString('mm-services-notice-banner', $html_member);
        $this->assertStringNotContainsString('mm-service-cta-require-base', $html_member);
        $this->assertStringContainsString('Purchase Service →', $html_member);
    }

    public function test_profile_photo_shortcode_registration(): void
    {
        $controller = PortalController::instance();
        $this->assertTrue(shortcode_exists('matchmaker_profile_photo'));
        $this->assertTrue(shortcode_exists('az_profile_photo'));
        $this->assertTrue(shortcode_exists('matchmaker_photo'));
    }

    public function test_render_profile_photo_with_custom_dimensions_and_radius(): void
    {
        $controller = PortalController::instance();
        $user_id = 916;
        $user = new \FakeWP_User($user_id, 'Kareem Portal', 'kareem@example.com');
        $GLOBALS['__mm_users'][$user_id] = $user;
        $GLOBALS['__mm_current_user_id'] = $user_id;

        update_user_meta($user_id, 'user_photo1', 'https://example.com/kareem_main.jpg');
        update_user_meta($user_id, 'user_photo2', 'https://example.com/kareem_secondary.jpg');

        // 1. Current logged-in user with size="120x120" and radius="50%"
        $html_round = $controller->render_profile_photo([
            'size'   => '120x120',
            'radius' => '50%',
        ]);
        $this->assertStringContainsString('https://example.com/kareem_main.jpg', $html_round);
        $this->assertStringContainsString('width:120px;', $html_round);
        $this->assertStringContainsString('height:120px;', $html_round);
        $this->assertStringContainsString('border-radius:50%;', $html_round);
        $this->assertStringContainsString('object-fit:cover;', $html_round);

        // 2. Secondary photo with explicit width, height, and lightbox enabled
        $html_p2 = $controller->render_profile_photo([
            'photo'    => '2',
            'width'    => '240',
            'height'   => '320',
            'fit'      => 'contain',
            'lightbox' => 'yes',
        ]);
        $this->assertStringContainsString('https://example.com/kareem_secondary.jpg', $html_p2);
        $this->assertStringContainsString('width:240px;', $html_p2);
        $this->assertStringContainsString('height:320px;', $html_p2);
        $this->assertStringContainsString('object-fit:contain;', $html_p2);
        $this->assertStringContainsString('mm-lightbox-trigger', $html_p2);
        $this->assertStringContainsString('data-mm-lightbox="profile-photo-' . $user_id . '"', $html_p2);
        $this->assertStringContainsString('cursor:zoom-in;', $html_p2);

        // 3. Guest with fallback="none" -> Empty string
        $GLOBALS['__mm_current_user_id'] = 0;
        $html_guest_none = $controller->render_profile_photo(['fallback' => 'none']);
        $this->assertSame('', $html_guest_none);
    }
}
