<?php
declare(strict_types=1);

namespace Matchmaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Matchmaker\Core\PMProSync;
use Matchmaker\Core\FreeRegHandler;
use Matchmaker\Service\ProfileService;

final class SettingsAndPlanMappingTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__mm_options'] = [];
        $GLOBALS['__mm_usermeta'] = [];
        $GLOBALS['__mm_users'] = [];
        $GLOBALS['__mm_current_user_id'] = 1;
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['__mm_current_user_id'] = 1;
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
    }

    public function test_default_tier_mapping_fallback(): void
    {
        $sync = PMProSync::instance();
        
        $this->assertEquals('monthly', $sync->get_user_type_by_level_id(3));
        $this->assertEquals('event', $sync->get_user_type_by_level_id(6));
        $this->assertEquals('free', $sync->get_user_type_by_level_id(2));
        $this->assertEquals('free', $sync->get_user_type_by_level_id(999));
        $this->assertEquals(3, $sync->get_services_group_id());
        $this->assertTrue($sync->is_service_level(4));
        $this->assertTrue($sync->is_service_level(5));
    }

    public function test_custom_pmpro_tier_mapping_and_level_tags(): void
    {
        $custom_mapping = [
            10 => 'monthly',
            12 => 'event',
            1  => 'free',
        ];
        update_option('mm_pmpro_tier_mapping', $custom_mapping);
        update_option('mm_pmpro_level_tags', [
            10 => 'Featured Monthly',
            4  => 'VIP 1-on-1',
        ]);
        update_option('mm_services_group_id', 5);

        $sync = PMProSync::instance();
        
        $this->assertEquals('monthly', $sync->get_user_type_by_level_id(10));
        $this->assertEquals('event', $sync->get_user_type_by_level_id(12));
        $this->assertEquals('free', $sync->get_user_type_by_level_id(1));
        $this->assertEquals([10], $sync->get_levels_for_tier('monthly'));
        $this->assertEquals(10, $sync->get_primary_level_for_tier('monthly'));
        $this->assertEquals('Featured Monthly', $sync->get_level_tag(10));
        $this->assertEquals('VIP 1-on-1', $sync->get_level_tag(4));
        $this->assertEquals(5, $sync->get_services_group_id());
    }

    public function test_service_checkout_gating_blocks_user_without_basic_membership(): void
    {
        $sync = PMProSync::instance();

        // 1. Guest user attempting to checkout service level 4 -> should be blocked
        $GLOBALS['__mm_current_user_id'] = 0;
        $_REQUEST['level'] = 4;
        $result = $sync->check_service_requires_basic_membership(true);
        $this->assertFalse($result);

        // 2. Logged in member with Free tier -> should be allowed
        $GLOBALS['__mm_current_user_id'] = 801;
        $GLOBALS['__mm_user_pmpro_levels'][801] = [
            new \FakePMProLevel(2, 'Free Membership'),
        ];
        $result = $sync->check_service_requires_basic_membership(true);
        $this->assertTrue($result);

        // 3. Checkout non-service level (e.g. Monthly level 3) -> should not be gated
        $_REQUEST['level'] = 3;
        $GLOBALS['__mm_current_user_id'] = 0;
        $result = $sync->check_service_requires_basic_membership(true);
        $this->assertTrue($result);

        unset($_REQUEST['level']);
        unset($GLOBALS['__mm_current_user_id']);
    }

    public function test_dynamic_page_url_resolvers(): void
    {
        $profile_service = ProfileService::instance();

        // Default URLs without configured page IDs
        $this->assertEquals('https://example.com/dashboard/', $profile_service->get_dashboard_url());
        $this->assertEquals('https://example.com/personal-matchmaking-questionnaire/', $profile_service->get_form_url());
        $this->assertEquals('https://example.com/events-2/', $profile_service->get_events_url());

        // With configured page IDs
        update_option('mm_page_dashboard_id', 42);
        update_option('mm_page_questionnaire_id', 43);
        update_option('mm_page_checkout_id', 44);

        $this->assertEquals('https://example.com/?page_id=42', $profile_service->get_dashboard_url());
        $this->assertEquals('https://example.com/?page_id=43', $profile_service->get_form_url());
        $this->assertStringContainsString('page_id=44', $profile_service->get_membership_checkout_url(3));
    }

    public function test_elementor_free_registration_form_id_matching(): void
    {
        $handler = FreeRegHandler::instance();

        // Default ID '2784843'
        $this->assertTrue($handler->matches_form_id('2784843'));
        $this->assertFalse($handler->matches_form_id('9999999'));

        // Custom comma-separated IDs
        update_option('mm_free_reg_form_id', '12345, 67890');
        $this->assertTrue($handler->matches_form_id('12345'));
        $this->assertTrue($handler->matches_form_id('67890'));
        $this->assertFalse($handler->matches_form_id('2784843'));
    }

    public function test_pmpro_sync_all_membership_levels_handles_array_and_int(): void
    {
        $sync = PMProSync::instance();
        $user_id = 701;

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking'),
        ];

        // 1. Array format as passed by PMPro core do_action('pmpro_after_all_membership_level_changes', $old_levels_by_user)
        $pmpro_hook_data = [
            $user_id => [2], // user 701 had old level 2
        ];
        $sync->sync_all_membership_levels($pmpro_hook_data);
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));

        // 2. Direct int format with 1-on-1 VIP add-on
        $user_id_2 = 702;
        $GLOBALS['__mm_user_pmpro_levels'][$user_id_2] = [
            new \FakePMProLevel(4, 'VIP 1-on-1 Matchmaking'),
        ];
        $sync->sync_all_membership_levels($user_id_2);
        // Base tier is free, but 1-on-1 VIP flag is active
        $this->assertEquals('free', get_user_meta($user_id_2, 'user_type', true));
        $this->assertEquals(1, get_user_meta($user_id_2, 'mm_has_one_on_one', true));
        $this->assertTrue($sync->has_active_one_on_one_service($user_id_2));
    }

    public function test_pmpro_membership_cancellation_downgrades_user_type_to_free(): void
    {
        $sync = PMProSync::instance();
        $user_id = 703;

        // User starts with Monthly membership
        pmpro_changeMembershipLevel(3, $user_id);
        $sync->sync_pmpro_level_to_user_type(3, $user_id, 2);
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));

        // User cancels membership (level 0)
        pmpro_changeMembershipLevel(0, $user_id);
        $sync->sync_pmpro_level_to_user_type(0, $user_id, 3);

        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals('free', ProfileService::instance()->get_user_type($user_id));
        $this->assertEquals('free', $sync->get_current_user_type($user_id));
    }

    public function test_pmpro_membership_downgrade_updates_user_type(): void
    {
        $sync = PMProSync::instance();
        $user_id = 704;

        // User starts with Monthly membership (level 3)
        pmpro_changeMembershipLevel(3, $user_id);
        $sync->sync_pmpro_level_to_user_type(3, $user_id, 0);
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));

        // User changes plan to Event Single Pass (level 6)
        pmpro_changeMembershipLevel(6, $user_id);
        $sync->sync_pmpro_level_to_user_type(6, $user_id, 3);
        $this->assertEquals('event', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals('event', ProfileService::instance()->get_user_type($user_id));
    }

    public function test_pmpro_expiry_sync_downgrades_to_free(): void
    {
        $sync = PMProSync::instance();
        $user_id = 705;

        // User starts with monthly membership
        pmpro_changeMembershipLevel(3, $user_id);
        $sync->sync_pmpro_level_to_user_type(3, $user_id, 0);
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));

        // Membership expires
        pmpro_changeMembershipLevel(0, $user_id);
        $sync->handle_expiry_sync($user_id, 3);

        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals('free', ProfileService::instance()->get_user_type($user_id));
    }

    public function test_one_on_one_coexists_with_free_and_monthly_tiers(): void
    {
        $sync = PMProSync::instance();
        $user_id = 706;

        // 1. Free (Group 1) + 1-on-1 (Group 3)
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(2, 'Free Membership'),
            new \FakePMProLevel(4, '1-on-1 VIP Matchmaking'),
        ];
        $sync->sync_all_membership_levels($user_id);

        $this->assertEquals('free', $sync->get_current_user_type($user_id));
        $this->assertTrue($sync->has_active_one_on_one_service($user_id));
        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals(1, get_user_meta($user_id, 'mm_has_one_on_one', true));

        // 2. User buys Monthly (Group 2) -> cancels Free (Group 1), but retains 1-on-1 (Group 3)
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(2, 'Free Membership'),
            new \FakePMProLevel(3, 'Monthly Membership'),
            new \FakePMProLevel(4, '1-on-1 VIP Matchmaking'),
        ];
        $sync->sync_all_membership_levels($user_id);

        $this->assertEquals('monthly', $sync->get_current_user_type($user_id));
        $this->assertTrue($sync->has_active_one_on_one_service($user_id));
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals(1, get_user_meta($user_id, 'mm_has_one_on_one', true));

        // Free level (2) should have been cancelled
        $active_level_ids = array_map(static fn($lvl) => (int) $lvl->id, $GLOBALS['__mm_user_pmpro_levels'][$user_id]);
        $this->assertNotContains(2, $active_level_ids);
        $this->assertContains(3, $active_level_ids);
        $this->assertContains(4, $active_level_ids);
    }

    public function test_dynamic_services_levels_discovery(): void
    {
        global $wpdb;
        $sync = PMProSync::instance();

        // 1. Dynamic discovery via options (pmpro_groups / pmprommpu_groups)
        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [4, 5, 25, 26],
        ]);

        $services = $sync->get_services_levels();
        $service_ids = array_map(static fn($s) => is_object($s) ? (int) $s->id : (int) $s, $services);

        $this->assertContains(4, $service_ids);
        $this->assertContains(5, $service_ids);
        $this->assertContains(25, $service_ids);
        $this->assertContains(26, $service_ids);
        $this->assertTrue($sync->is_service_level(25));
        $this->assertTrue($sync->is_service_level(26));

        // 2. Dynamic discovery via custom tier mapping ('service')
        update_option('pmprommpu_groups', []);
        update_option('mm_pmpro_tier_mapping', [
            3  => 'monthly',
            2  => 'free',
            30 => 'service',
        ]);

        $services2 = $sync->get_services_levels();
        $service_ids2 = array_map(static fn($s) => is_object($s) ? (int) $s->id : (int) $s, $services2);
        $this->assertContains(30, $service_ids2);
        $this->assertTrue($sync->is_service_level(30));
    }

    public function test_get_user_active_services_returns_dynamic_tags_and_names(): void
    {
        $sync = PMProSync::instance();

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [4, 6],
        ]);
        update_option('mm_pmpro_level_tags', [
            6 => 'Featured Post Tag',
        ]);

        $user_id = 88;
        // Mock PMPro functions level objects
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            (object) ['id' => 6, 'name' => 'Social Media Post'],
        ];

        $user_services = $sync->get_user_active_services($user_id);
        $this->assertCount(1, $user_services);
        $this->assertEquals(6, $user_services[0]['id']);
        $this->assertEquals('Social Media Post', $user_services[0]['name']);
        $this->assertEquals('Featured Post Tag', $user_services[0]['tag']);

        // Test fallback to level name if no custom tag configured
        update_option('mm_pmpro_level_tags', []);
        $user_services2 = $sync->get_user_active_services($user_id);
        $this->assertEquals('Social Media Post', $user_services2[0]['tag']);

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_service_repeat_checkout_filters_bypass_duplicate_checks(): void
    {
        $sync = PMProSync::instance();

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        $user_id = 99;

        // In checkout context with a service level ID
        $_REQUEST['level'] = 6;
        $_POST['submit-checkout'] = '1';

        $has_level = true;
        $filtered = $sync->filter_pmpro_has_membership_level_for_checkout($has_level, $user_id, 6);
        $this->assertFalse($filtered, 'Should return false during service checkout to allow repeat purchase');

        // Outside checkout context or non-service level
        unset($_REQUEST['level'], $_POST['submit-checkout']);
        $filtered_non_checkout = $sync->filter_pmpro_has_membership_level_for_checkout($has_level, $user_id, 2);
        $this->assertTrue($filtered_non_checkout);
    }

    public function test_service_purchase_keeps_free_membership_intact(): void
    {
        $sync = PMProSync::instance();
        $user_id = 112;

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        // User has Free membership (level 2) and purchases service (level 6)
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(2, 'Free Membership'),
            new \FakePMProLevel(6, 'Social Media Post'),
        ];

        $sync->sync_pmpro_level_to_user_type(6, $user_id);

        $this->assertEquals('free', $sync->get_current_user_type($user_id));
        $this->assertTrue($sync->has_active_one_on_one_service($user_id));
        $this->assertTrue(pmpro_hasMembershipLevel(2, $user_id), 'Free membership must remain intact when service is purchased');

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_active_services_block_base_membership_cancellation(): void
    {
        $sync = PMProSync::instance();
        $user_id = 113;

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking'),
            new \FakePMProLevel(6, 'Social Media Post'),
        ];

        // Attempt to cancel base tier (level 3) while service (level 6) is active
        $cancel_base_result = pmpro_cancelMembershipLevel(3, $user_id);
        $this->assertFalse($cancel_base_result, 'Base membership cancellation must be blocked while services are active');
        $this->assertTrue(pmpro_hasMembershipLevel(3, $user_id), 'Base membership must still be present');

        // Cancelling the service level (level 6) itself is permitted
        $cancel_service_result = pmpro_cancelMembershipLevel(6, $user_id);
        $this->assertTrue($cancel_service_result, 'Service level cancellation should be allowed');
        $this->assertFalse(pmpro_hasMembershipLevel(6, $user_id), 'Service level should now be cancelled');

        // Now that no services remain, cancelling base membership defers cancellation to end of cycle (preserving access during grace period)
        $cancel_base_now = pmpro_cancelMembershipLevel(3, $user_id);
        $this->assertFalse($cancel_base_now, 'Base membership cancellation is deferred to end of billing cycle');
        $this->assertNotEmpty(get_user_meta($user_id, 'mm_subscription_cancelled_at', true));
        $this->assertNotEmpty(get_user_meta($user_id, 'mm_subscription_expires_at', true));

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_sync_all_users_user_types_consolidates_strictly_to_three_base_tiers(): void
    {
        global $wpdb;
        $sync = PMProSync::instance();

        $u1 = 801; // User with Monthly membership
        $u2 = 802; // User with Event membership
        $u3 = 803; // User with Free membership + 1-on-1 Service
        $u4 = 804; // User with legacy 'one_on_one' user_type meta

        $wpdb->users = 'wp_users';
        $GLOBALS['__mm_user_pmpro_levels'][$u1] = [new \FakePMProLevel(3, 'Monthly Matchmaking')];
        $GLOBALS['__mm_user_pmpro_levels'][$u2] = [new \FakePMProLevel(6, 'Event Access')];
        $GLOBALS['__mm_user_pmpro_levels'][$u3] = [new \FakePMProLevel(2, 'Free Membership'), new \FakePMProLevel(4, '1-on-1 VIP Matchmaking')];
        
        $wpdb->mock_cols['SELECT ID FROM wp_users'] = [$u1, $u2, $u3, $u4];

        update_user_meta($u4, 'user_type', 'one_on_one');
        update_user_meta($u4, 'mm_has_one_on_one', 1);

        $synced_count = $sync->sync_all_users_user_types();
        $this->assertEquals(4, $synced_count);

        // Verify all 4 users are strictly 'monthly', 'event', or 'free'
        $this->assertEquals('monthly', get_user_meta($u1, 'user_type', true));
        $this->assertEquals('event', get_user_meta($u2, 'user_type', true));
        $this->assertEquals('free', get_user_meta($u3, 'user_type', true));
        $this->assertEquals('free', get_user_meta($u4, 'user_type', true));

        $this->assertEquals(1, get_user_meta($u3, 'mm_has_one_on_one', true));
        // User 804 has no active PMPro service level, so stale mm_has_one_on_one is cleared to 0
        $this->assertEquals(0, get_user_meta($u4, 'mm_has_one_on_one', true));

        unset($GLOBALS['__mm_user_pmpro_levels'][$u1], $GLOBALS['__mm_user_pmpro_levels'][$u2], $GLOBALS['__mm_user_pmpro_levels'][$u3]);
    }

    public function test_locked_profile_when_user_has_only_service_without_base_membership(): void
    {
        $sync = PMProSync::instance();
        $user_id = 901;

        // User has only service (level 4) and NO base membership (level 1, 2, 3)
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(4, '1-on-1 VIP Matchmaking'),
        ];

        $this->assertTrue($sync->has_active_one_on_one_service($user_id));
        $this->assertFalse($sync->has_active_base_membership($user_id));

        // Test locked profile screen rendering
        $portal_ctrl = \Matchmaker\Frontend\PortalController::instance();
        $locked_html = $portal_ctrl->render_locked_profile_screen($user_id);

        $this->assertStringContainsString('Base Membership Required', $locked_html);
        $this->assertStringContainsString('Active Add-on Service:', $locked_html);
        $this->assertStringContainsString('1-on-1 VIP Matchmaking', $locked_html);
        $this->assertStringContainsString('Select a Membership Plan', $locked_html);

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_pmpro_cancel_action_links_and_can_cancel_filters_block_base_levels(): void
    {
        $sync = PMProSync::instance();
        $user_id = 902;

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [
            3 => [6],
        ]);

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking'),
            new \FakePMProLevel(6, 'Social Media Post'),
        ];

        // 1. Test filter_pmpro_can_cancel_membership_level
        // Base level 3 must NOT be cancellable
        $can_cancel_base = $sync->filter_pmpro_can_cancel_membership_level(true, $user_id, 3);
        $this->assertFalse($can_cancel_base, 'filter_pmpro_can_cancel_membership_level should return false for base level when services are active');

        // Service level 6 must be cancellable
        $can_cancel_service = $sync->filter_pmpro_can_cancel_membership_level(true, $user_id, 6);
        $this->assertTrue($can_cancel_service, 'filter_pmpro_can_cancel_membership_level should return true for service level');

        // 2. Test filter_pmpro_member_action_links
        $base_links = [
            'change' => '<a href="/change">Change</a>',
            'cancel' => '<a href="/cancel">Cancel</a>',
        ];

        $filtered_base_links = $sync->filter_pmpro_member_action_links($base_links, (object) ['id' => 3], $user_id);
        $this->assertArrayNotHasKey('cancel', $filtered_base_links, 'Cancel link should be removed for base level');
        $this->assertArrayHasKey('change', $filtered_base_links, 'Change link should remain intact');

        $service_links = [
            'cancel' => '<a href="/cancel">Cancel</a>',
        ];
        $filtered_service_links = $sync->filter_pmpro_member_action_links($service_links, (object) ['id' => 6], $user_id);
        $this->assertArrayHasKey('cancel', $filtered_service_links, 'Cancel link should remain for service level');

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_membership_cancellation_auto_assigns_free_membership_and_updates_user_type(): void
    {
        $sync = PMProSync::instance();
        $user_id = 903;

        // User starts with Monthly membership (level 3)
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking'),
        ];
        $sync->sync_pmpro_level_to_user_type(3, $user_id, 0);
        $this->assertEquals('monthly', get_user_meta($user_id, 'user_type', true));

        // User cancels Monthly membership (level 0)
        pmpro_changeMembershipLevel(0, $user_id);
        $sync->sync_pmpro_level_to_user_type(0, $user_id, 3);

        // 1. User type should be free in usermeta, pool, and profile service
        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals('free', ProfileService::instance()->get_user_type($user_id));
        $this->assertEquals('free', $sync->get_current_user_type($user_id));

        // 2. Free membership level (level 2) should be automatically assigned
        $this->assertTrue(pmpro_hasMembershipLevel(2, $user_id), 'Free membership level (2) must be assigned on base cancellation');

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id], $GLOBALS['__mm_user_pmpro_level'][$user_id]);
    }

    public function test_grace_period_retains_active_tier_until_expiration(): void
    {
        $sync = PMProSync::instance();
        $user_id = 904;

        // 1. Subscription cancelled at gateway, but access remains active until 15 days in the future
        $future_enddate = gmdate('Y-m-d H:i:s', time() + (86400 * 15));
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking', 'Paid access', $future_enddate),
        ];

        // During grace period, user_type must remain 'monthly'
        $this->assertEquals('monthly', $sync->get_current_user_type($user_id));
        $this->assertEquals('monthly', ProfileService::instance()->get_user_type($user_id));

        // 2. Subscription period has ended (enddate is 1 hour in the past)
        $past_enddate = gmdate('Y-m-d H:i:s', time() - 3600);
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(3, 'Monthly Matchmaking', 'Expired access', $past_enddate),
        ];

        // On expiry, user_type must resolve to 'free' and assign free level
        $this->assertEquals('free', $sync->get_current_user_type($user_id));
        $sync->handle_expiry_sync($user_id, 3);

        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertTrue(pmpro_hasMembershipLevel(2, $user_id), 'Free membership level (2) must be assigned upon expiry');

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id], $GLOBALS['__mm_user_pmpro_level'][$user_id]);
    }

    public function test_sync_all_users_detailed_metrics_and_service_free_assignment(): void
    {
        global $wpdb;
        $sync = PMProSync::instance();

        $u1 = 910; // Monthly user
        $u2 = 911; // Event user
        $u3 = 912; // Free user
        $u4 = 913; // Service-only user (VIP 1-on-1, level 4) with NO base membership

        $wpdb->users = 'wp_users';
        $GLOBALS['__mm_user_pmpro_levels'][$u1] = [new \FakePMProLevel(3, 'Monthly Matchmaking')];
        $GLOBALS['__mm_user_pmpro_levels'][$u2] = [new \FakePMProLevel(6, 'Event Access')];
        $GLOBALS['__mm_user_pmpro_levels'][$u3] = [new \FakePMProLevel(2, 'Free Membership')];
        $GLOBALS['__mm_user_pmpro_levels'][$u4] = [new \FakePMProLevel(4, 'VIP 1-on-1 Matchmaking')];

        $wpdb->mock_cols['SELECT ID FROM wp_users'] = [$u1, $u2, $u3, $u4];

        // Run sync with detailed = true
        $stats = $sync->sync_all_users_user_types(true);

        $this->assertIsArray($stats);
        $this->assertEquals(4, $stats['total_users']);
        $this->assertEquals(4, $stats['synced_users']);
        $this->assertEquals(1, $stats['monthly_users']);
        $this->assertEquals(1, $stats['event_users']);
        $this->assertEquals(2, $stats['free_users']); // u3 and u4
        $this->assertEquals(1, $stats['service_only_assigned_free']); // u4
        $this->assertEquals(1, $stats['has_active_services']); // u4

        // Check user 913: has user_type = free, mm_has_one_on_one = 1, and Free membership level (2) assigned
        $this->assertEquals('free', get_user_meta($u4, 'user_type', true));
        $this->assertEquals(1, get_user_meta($u4, 'mm_has_one_on_one', true));
        $this->assertTrue(pmpro_hasMembershipLevel(2, $u4), 'User 913 must have Free level 2 assigned');
        $this->assertTrue(pmpro_hasMembershipLevel(4, $u4), 'User 913 must still retain active service level 4');

        unset($GLOBALS['__mm_user_pmpro_levels'][$u1], $GLOBALS['__mm_user_pmpro_levels'][$u2], $GLOBALS['__mm_user_pmpro_levels'][$u3], $GLOBALS['__mm_user_pmpro_levels'][$u4]);
    }

    public function test_special_sync_url_and_secret_key(): void
    {
        $sync = PMProSync::instance();

        $key = $sync->get_sync_secret_key();
        $this->assertNotEmpty($key);
        $this->assertEquals(32, strlen($key));

        // Subsequent call returns same persisted key
        $this->assertEquals($key, $sync->get_sync_secret_key());

        $url = $sync->get_special_sync_url();
        $this->assertStringContainsString('mm_sync_user_types=1', $url);
        $this->assertStringContainsString('key=' . $key, $url);

        $json_url = $sync->get_special_sync_url('json');
        $this->assertStringContainsString('format=json', $json_url);
    }

    public function test_handle_special_link_sync_trigger_unauthorized(): void
    {
        $sync = PMProSync::instance();

        $_GET['mm_sync_user_types'] = '1';
        $_GET['key'] = 'wrong_invalid_key';
        $GLOBALS['__mm_current_user_id'] = 0; // Guest

        $caught = false;
        try {
            $sync->handle_special_link_sync_trigger();
        } catch (\RuntimeException $e) {
            $caught = true;
            $this->assertStringContainsString('Unauthorized access', $e->getMessage());
        } finally {
            $this->assertEquals(403, $GLOBALS['__mm_last_status_header']);
            unset($_GET['mm_sync_user_types'], $_GET['key'], $GLOBALS['__mm_current_user_id']);
        }
        $this->assertTrue($caught, 'Should throw RuntimeException on unauthorized sync access');
    }

    public function test_handle_special_link_sync_trigger_authorized_with_key(): void
    {
        global $wpdb;
        $sync = PMProSync::instance();

        $key = $sync->get_sync_secret_key();
        $_GET['mm_sync_user_types'] = '1';
        $_GET['key'] = $key;
        $GLOBALS['__mm_current_user_id'] = 0; // Guest with secret key

        $u1 = 920;
        $wpdb->users = 'wp_users';
        $GLOBALS['__mm_user_pmpro_levels'][$u1] = [new \FakePMProLevel(3, 'Monthly Matchmaking')];
        $wpdb->mock_cols['SELECT ID FROM wp_users'] = [$u1];

        ob_start();
        $sync->handle_special_link_sync_trigger();
        $output = ob_get_clean();

        $this->assertStringContainsString('Synchronization Complete', $output);
        $this->assertStringContainsString('Total Users Processed', $output);
        $this->assertEquals('monthly', get_user_meta($u1, 'user_type', true));

        unset($_GET['mm_sync_user_types'], $_GET['key'], $GLOBALS['__mm_user_pmpro_levels'][$u1]);
    }

    public function test_handle_special_link_sync_trigger_authorized_json_format(): void
    {
        global $wpdb;
        $sync = PMProSync::instance();

        $key = $sync->get_sync_secret_key();
        $_GET['mm_sync_user_types'] = '1';
        $_GET['key'] = $key;
        $_GET['format'] = 'json';

        $u1 = 921;
        $wpdb->users = 'wp_users';
        $GLOBALS['__mm_user_pmpro_levels'][$u1] = [new \FakePMProLevel(6, 'Event Access')];
        $wpdb->mock_cols['SELECT ID FROM wp_users'] = [$u1];

        $caught = false;
        ob_start();
        try {
            $sync->handle_special_link_sync_trigger();
        } catch (\RuntimeException $e) {
            $caught = true;
        } finally {
            $json_output = ob_get_clean();
            $data = json_decode($json_output, true);
            $this->assertTrue($data['success']);
            $this->assertEquals(1, $data['data']['stats']['total_users']);
            $this->assertEquals(1, $data['data']['stats']['event_users']);
            unset($_GET['mm_sync_user_types'], $_GET['key'], $_GET['format'], $GLOBALS['__mm_user_pmpro_levels'][$u1]);
        }
        $this->assertTrue($caught, 'wp_send_json_success should throw RuntimeException');
    }

    public function test_membership_account_card_details_resolution(): void
    {
        $sync = PMProSync::instance();
        $user_id = 930;

        // 1. Monthly base tier with active add-on service
        $start_date = '2026-01-15 10:00:00';
        $monthly_level = new \FakePMProLevel(3, 'Monthly Membership', '$29/month', 0);
        $monthly_level->startdate = $start_date;
        $monthly_level->billing_amount = 29.00;

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            $monthly_level,
            new \FakePMProLevel(4, 'Private Matchmaking'),
        ];

        $details = $sync->get_membership_level_card_details($monthly_level, $user_id);

        $this->assertEquals('Active', $details['status']);
        $this->assertEquals('Base Plan (Monthly)', $details['category_label']);
        $this->assertFalse($details['is_service']);
        $this->assertStringContainsString('Jan', $details['start_date']);
        $this->assertEquals('Renewal Cycle', $details['expiration_label']);
        $this->assertEquals('Auto-Renewing Monthly', $details['expiration_value']);
        $this->assertTrue($details['show_service_lock_notice'], 'Base tier must show service lock notice when services are active');

        // 2. Add-on service level (Level 4)
        $service_level = new \FakePMProLevel(4, 'Private Matchmaking', 'VIP Service');
        $service_level->startdate = $start_date;
        $service_level->initial_payment = 99.00;

        $service_details = $sync->get_membership_level_card_details($service_level, $user_id);
        $this->assertEquals('Add-on Service', $service_details['category_label']);
        $this->assertTrue($service_details['is_service']);
        $this->assertEquals('Ongoing / Active Service', $service_details['expiration_value']);
        $this->assertFalse($service_details['show_service_lock_notice'], 'Service levels should not show base lock notice');

        // 3. Level with explicit expiration date
        $future_enddate = '2026-10-30 23:59:59';
        $event_level = new \FakePMProLevel(6, 'Event Pass', 'Single Event', $future_enddate);
        $event_level->startdate = $start_date;

        $event_details = $sync->get_membership_level_card_details($event_level, $user_id);
        $this->assertEquals('Expires On', $event_details['expiration_label']);
        $this->assertStringContainsString('Oct', $event_details['expiration_value']);

        // 4. Free level
        $free_level = new \FakePMProLevel(2, 'Free Membership', 'Free tier', 0);
        $free_details = $sync->get_membership_level_card_details($free_level, $user_id);
        $this->assertEquals('Base Plan (Free Tier)', $free_details['category_label']);
        $this->assertEquals('Never (Free Plan)', $free_details['expiration_value']);

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_render_membership_account_card_details_output(): void
    {
        $sync = PMProSync::instance();
        $user_id = 931;

        $monthly_level = new \FakePMProLevel(3, 'Monthly Membership', '$29/mo', 0);
        $monthly_level->startdate = '2026-03-01 12:00:00';
        $monthly_level->billing_amount = 29.00;

        update_user_meta($user_id, 'mm_email_verified', 1);
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            $monthly_level,
            new \FakePMProLevel(4, '1-on-1 VIP Matchmaking'),
        ];
        $GLOBALS['__mm_current_user_id'] = $user_id;

        try {
            ob_start();
            $sync->render_membership_account_card_details($monthly_level);
            $html = ob_get_clean();

            $this->assertStringContainsString('mm-account-membership-details', $html);
            $this->assertStringContainsString('Active', $html);
            $this->assertStringContainsString('Base Plan (Monthly)', $html);
            $this->assertStringContainsString('Auto-Renewing Monthly', $html);
            $this->assertStringContainsString('Base membership is active and linked to your add-on services', $html);
        } finally {
            unset($GLOBALS['__mm_user_pmpro_levels'][$user_id], $GLOBALS['__mm_current_user_id']);
        }
    }

    public function test_deferred_cancellation_preserves_paid_tier_until_cycle_end(): void
    {
        $sync = PMProSync::instance();
        $user_id = 940;

        $monthly_level = new \FakePMProLevel(3, 'Monthly Matchmaking', '$29/mo', 0);
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [$monthly_level];
        $sync->sync_pmpro_level_to_user_type(3, $user_id, 0);

        $this->assertEquals('monthly', $sync->get_current_user_type($user_id));

        // Member triggers PMPro cancellation
        $result = pmpro_cancelMembershipLevel(3, $user_id);
        $this->assertFalse($result, 'Cancellation filter should halt immediate removal');

        // Level must still be present with future enddate
        $this->assertTrue(pmpro_hasMembershipLevel(3, $user_id));
        $this->assertNotEmpty($monthly_level->enddate);
        $this->assertGreaterThan(time(), strtotime((string) $monthly_level->enddate));

        // Metadata recorded
        $this->assertNotEmpty(get_user_meta($user_id, 'mm_subscription_cancelled_at', true));
        $this->assertNotEmpty(get_user_meta($user_id, 'mm_subscription_expires_at', true));
        $this->assertEquals(3, (int) get_user_meta($user_id, 'mm_cancelled_level_id', true));

        // User type must remain 'monthly' during grace period
        $this->assertEquals('monthly', $sync->get_current_user_type($user_id));
        $this->assertEquals('monthly', ProfileService::instance()->get_user_type($user_id));

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_membership_account_card_renders_cancelled_subscription_notice(): void
    {
        $sync = PMProSync::instance();
        $user_id = 941;

        $future_exp = date('Y-m-d H:i:s', time() + (20 * 86400));
        $monthly_level = new \FakePMProLevel(3, 'Monthly Matchmaking', '$29/mo', $future_exp);
        $monthly_level->user_id = $user_id;

        update_user_meta($user_id, 'mm_subscription_cancelled_at', date('Y-m-d H:i:s'));
        update_user_meta($user_id, 'mm_subscription_expires_at', $future_exp);
        update_user_meta($user_id, 'mm_cancelled_level_id', 3);

        $details = $sync->get_membership_level_card_details($monthly_level, $user_id);
        $this->assertTrue($details['is_subscription_cancelled']);
        $this->assertStringContainsString('Subscription cancelled. Access remains active until', $details['cancelled_notice']);

        ob_start();
        $sync->render_membership_account_card_details($monthly_level);
        $html = ob_get_clean();

        $this->assertStringContainsString('mm-account-cancelled-notice', $html);
        $this->assertStringContainsString('Subscription cancelled. Access remains active until', $html);

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_membership_action_links_hides_cancel_for_deferred_cancellation(): void
    {
        $sync = PMProSync::instance();
        $user_id = 942;

        $future_exp = date('Y-m-d H:i:s', time() + (20 * 86400));
        $monthly_level = new \FakePMProLevel(3, 'Monthly Matchmaking', '$29/mo', $future_exp);

        update_user_meta($user_id, 'mm_subscription_cancelled_at', date('Y-m-d H:i:s'));
        update_user_meta($user_id, 'mm_cancelled_level_id', 3);

        $links = [
            'change' => '<a href="/change">Change</a>',
            'cancel' => '<a href="/cancel">Cancel</a>',
        ];

        $filtered = $sync->filter_pmpro_member_action_links($links, $monthly_level, $user_id);
        $this->assertArrayNotHasKey('cancel', $filtered, 'Cancel link should be hidden for already cancelled subscription');
        $this->assertArrayHasKey('change', $filtered, 'Change link should remain intact');
    }

    public function test_render_account_error_notice_for_cancelled_subscription(): void
    {
        $sync = PMProSync::instance();
        $user_id = 943;
        $GLOBALS['__mm_current_user_id'] = $user_id;

        $future_exp = date('Y-m-d H:i:s', time() + (25 * 86400));
        update_user_meta($user_id, 'mm_subscription_expires_at', $future_exp);
        $_GET['msg'] = 'subscription_cancelled';

        ob_start();
        $sync->render_account_error_notice();
        $html = ob_get_clean();

        $this->assertStringContainsString('pmpro_message pmpro_alert', $html);
        $this->assertStringContainsString('Your subscription has been cancelled', $html);
        $this->assertStringContainsString('Your access will remain active until', $html);

        unset($GLOBALS['__mm_current_user_id']);
        $_GET = [];
    }

    public function test_post_expiry_sync_assigns_free_membership_and_free_user_type(): void
    {
        $sync = PMProSync::instance();
        $user_id = 944;

        // Level has now expired (1 hour ago)
        $past_exp = date('Y-m-d H:i:s', time() - 3600);
        $expired_level = new \FakePMProLevel(3, 'Monthly Matchmaking', '$29/mo', $past_exp);
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [$expired_level];

        // Should resolve to 'free'
        $this->assertEquals('free', $sync->get_current_user_type($user_id));

        // When expiration cron runs
        $sync->handle_expiry_sync($user_id, 3);

        $this->assertEquals('free', get_user_meta($user_id, 'user_type', true));
        $this->assertEquals('free', ProfileService::instance()->get_user_type($user_id));
        $this->assertTrue(pmpro_hasMembershipLevel(2, $user_id), 'Free membership level must be automatically assigned on expiration');

        unset($GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_subscription_cycle_anchored_quota_does_not_reset_on_calendar_month_boundary(): void
    {
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user_id = 950;

        // User started subscription 10 days ago (e.g. Oct 26)
        $start_ts = time() - (10 * 86400);
        $end_ts   = $start_ts + (30 * 86400); // 20 days in future

        update_user_meta($user_id, 'mm_subscription_cycle_start', $start_ts);
        update_user_meta($user_id, 'mm_subscription_cycle_end', $end_ts);
        update_user_meta($user_id, 'cycle_matches_count', 4);

        // Even if calendar month changes, quota must NOT reset because current time is inside the 30-day window
        $quota = $repo->maybe_reset_monthly_quota($user_id);
        $this->assertEquals(4, $quota, 'Quota should be retained while within active subscription cycle');
        $this->assertEquals(4, (int) get_user_meta($user_id, 'cycle_matches_count', true));
    }

    public function test_subscription_cycle_rollover_resets_quota_and_archives_previous_mutual_matches(): void
    {
        global $wpdb;
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user_id = 951;

        // User previous cycle was 35 days ago (expired 5 days ago)
        $old_start_ts = time() - (35 * 86400);
        $old_end_ts   = time() - (5 * 86400);

        update_user_meta($user_id, 'mm_subscription_cycle_start', $old_start_ts);
        update_user_meta($user_id, 'mm_subscription_cycle_end', $old_end_ts);
        update_user_meta($user_id, 'cycle_matches_count', 7);

        // Mock old mutual match in previous cycle
        $wpdb->mock_results["SELECT id FROM wp_matches\n                 WHERE (user_one_id = 951 OR user_two_id = 951)\n                   AND status = 'matched'\n                   AND (updated_at < '" . date('Y-m-d H:i:s', time() - (5 * 86400)) . "' OR (updated_at IS NULL AND created_at < '" . date('Y-m-d H:i:s', time() - (5 * 86400)) . "'))"] = [
            ['id' => 88],
        ];

        // When checking or resetting quota, new cycle starts
        $quota = $repo->maybe_reset_monthly_quota($user_id);
        $this->assertEquals(0, $quota, 'Quota must reset to 0 when entering a new cycle');
        $this->assertEquals(0, (int) get_user_meta($user_id, 'cycle_matches_count', true));
        $this->assertGreaterThanOrEqual(time() - (5 * 86400), (int) get_user_meta($user_id, 'mm_subscription_cycle_start', true));
    }

    public function test_archived_mutual_match_offers_contact_screen_without_inline_details(): void
    {
        global $wpdb;
        $repo = \Matchmaker\Repository\MatchRepository::instance();
        $user_id = 952;
        $candidate_id = 953;

        $wpdb->mock_rows["SELECT * FROM wp_matchmaking_pool WHERE user_id = 953"] = [
            'user_id'    => 953,
            'city'       => 'Amman',
            'state'      => '',
            'country'    => 'Jordan',
            'birth_date' => '1996-07-12',
        ];

        update_user_meta($candidate_id, 'phone_number', '+962 7 9123 4567');
        update_user_meta($candidate_id, 'user_social_links', 'Instagram: @candidate_jo');

        $wpdb->mock_results["SELECT * FROM wp_matches\n                 WHERE (user_one_id = 952 OR user_two_id = 952) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')\n                 ORDER BY COALESCE(approved_at, created_at) DESC, id DESC"] = [
            [
                'id'                => 101,
                'user_one_id'       => 952,
                'user_two_id'       => 953,
                'status'            => 'archived',
                'user_one_response' => 'accepted',
                'user_two_response' => 'accepted',
                'approved_at'       => '2026-08-15 10:00:00',
                'created_at'        => '2026-08-14 10:00:00',
                'updated_at'        => '2026-08-16 12:00:00',
            ],
        ];

        $history = $repo->find_match_history_for_user($user_id);
        $this->assertCount(1, $history);
        $this->assertTrue($history[0]['is_mutual']);
        $this->assertEquals('+962 7 9123 4567', $history[0]['phone_number']);
        $this->assertEquals('Instagram: @candidate_jo', $history[0]['user_social_links']);

        // Verify HTML rendering in tab-matches
        $match_history = $history;
        $matches = [];
        $is_premium = true;
        $user_type = 'monthly';

        ob_start();
        include dirname(dirname(__DIR__)) . '/src/View/frontend/portal/tab-matches.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('data-match-id="101" data-step="2"', $html);
        $this->assertStringContainsString('data-match-id="101" data-step="5"', $html);
        $this->assertStringContainsString('Contact Info', $html);
        $this->assertStringNotContainsString('+962 7 9123 4567', $html);
        $this->assertStringNotContainsString('@candidate_jo', $html);
    }
}


