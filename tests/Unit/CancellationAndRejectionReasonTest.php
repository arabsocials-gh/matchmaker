<?php
declare(strict_types=1);

namespace Matchmaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Matchmaker\Repository\MatchRepository;
use Matchmaker\Service\MatchService;
use Matchmaker\Service\NotificationService;
use Matchmaker\Core\PMProSync;
use Matchmaker\Frontend\PortalController;

final class CancellationAndRejectionReasonTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__mm_options']   = [];
        $GLOBALS['__mm_usermeta']  = [];
        $GLOBALS['__mm_users']     = [];
        $GLOBALS['__mm_actions']   = [];
        $GLOBALS['__mm_filters']   = [];
        $GLOBALS['wpdb']           = new \Fakewpdb();
        unset($_POST, $_GET, $_REQUEST, $GLOBALS['__mm_is_admin']);
    }

    public function test_match_decline_with_reason_stores_rejection_reason_and_logs(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        $repo = MatchRepository::instance();

        $match_id = 101;
        $match_row = [
            'id'                        => $match_id,
            'user_one_id'               => 10,
            'user_two_id'               => 20,
            'initiator_user_id'         => 10,
            'status'                    => 'approved',
            'user_one_response'         => 'pending',
            'user_two_response'         => 'pending',
            'user_one_rejection_reason' => null,
            'user_two_rejection_reason' => null,
            'contact_revealed'          => 0,
        ];

        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = {$match_id}"] = $match_row;

        $reason_text = 'Looking for someone living closer to Dubai.';
        $result = MatchService::instance()->handle_match_response($match_id, 10, 'decline', $reason_text);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['next_step']);

        // Verify update query executed on wp_matches
        $has_update = false;
        foreach ($wpdb->queries as $q) {
            if (str_contains($q, 'UPDATE wp_matches')) {
                $has_update = true;
                break;
            }
        }
        $this->assertTrue($has_update);
    }

    public function test_match_decline_via_portal_controller_validates_minimum_length(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        $match_id = 102;
        $match_row = [
            'id'                        => $match_id,
            'user_one_id'               => 15,
            'user_two_id'               => 25,
            'initiator_user_id'         => 15,
            'status'                    => 'approved',
            'user_one_response'         => 'pending',
            'user_two_response'         => 'pending',
            'user_one_rejection_reason' => null,
            'user_two_rejection_reason' => null,
            'contact_revealed'          => 0,
        ];
        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = {$match_id}"] = $match_row;

        $GLOBALS['__mm_current_user_id'] = 15;
        $_POST['nonce'] = 'test_portal_nonce';
        $_POST['match_id'] = $match_id;
        $_POST['response_action'] = 'decline';
        $_POST['rejection_reason'] = 'bad'; // < 5 chars

        $controller = PortalController::instance();

        ob_start();
        try {
            $controller->handle_ajax_match_response();
        } catch (\RuntimeException $e) {
            // caught
        }
        $json_output = (string) ob_get_clean();
        $this->assertStringContainsString('at least 5 characters', $json_output);

        // Now with valid length
        $_POST['rejection_reason'] = 'Age preference differs from my criteria';
        ob_start();
        try {
            $controller->handle_ajax_match_response();
        } catch (\RuntimeException $e) {
            // caught
        }
        $valid_json = (string) ob_get_clean();
        $this->assertStringContainsString('"success":true', $valid_json);
    }

    public function test_pmpro_cancellation_saves_reason_details_and_logs(): void
    {
        $user_id  = 55;
        $level_id = 3; // monthly tier (DEFAULT_LEVEL_MAPPING 3 => 'monthly')

        $_REQUEST['mm_cancellation_reason']  = 'Found partner through Arab Zawaj';
        $_REQUEST['mm_cancellation_details'] = 'Met a wonderful match and getting married next month! Thank you.';

        $sync = PMProSync::instance();
        $res = $sync->defer_cancellation_to_end_of_period(true, $level_id, $user_id);

        $this->assertFalse($res); // Should return false to halt immediate level removal

        $saved_reason  = get_user_meta($user_id, 'mm_cancellation_reason', true);
        $saved_details = get_user_meta($user_id, 'mm_cancellation_details', true);
        $saved_date    = get_user_meta($user_id, 'mm_cancellation_date', true);

        $this->assertEquals('Found partner through Arab Zawaj', $saved_reason);
        $this->assertEquals('Met a wonderful match and getting married next month! Thank you.', $saved_details);
        $this->assertNotEmpty($saved_date);
    }

    public function test_match_history_includes_rejection_reasons(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        $repo = MatchRepository::instance();

        $history_query = "SELECT * FROM wp_matches
                 WHERE (user_one_id = 10 OR user_two_id = 10) AND status IN ('approved', 'matched', 'archived', 'rejected', 'expired')
                 ORDER BY COALESCE(approved_at, created_at) DESC, id DESC";

        $wpdb->mock_results[$history_query] = [
            [
                'id'                        => 201,
                'user_one_id'               => 10,
                'user_two_id'               => 30,
                'initiator_user_id'         => 10,
                'status'                    => 'rejected',
                'user_one_response'         => 'rejected',
                'user_two_response'         => 'pending',
                'user_one_rejection_reason' => 'Distance is too far.',
                'user_two_rejection_reason' => null,
                'created_at'                => '2026-10-01 12:00:00',
                'approved_at'               => null,
                'updated_at'                => '2026-10-01 12:00:00',
            ],
        ];

        $history = $repo->find_match_history_for_user(10);
        $this->assertNotEmpty($history);
        $this->assertEquals('Distance is too far.', $history[0]['my_rejection_reason']);
        $this->assertEquals('Distance is too far.', $history[0]['user_one_rejection_reason']);
    }

    public function test_cancelled_membership_card_details_shows_cancelled_active_status(): void
    {
        $user_id = 77;
        $level_id = 3;
        $future_exp = date('Y-m-d H:i:s', time() + (20 * 86400));

        update_user_meta($user_id, 'mm_subscription_cancelled_at', date('Y-m-d H:i:s'));
        update_user_meta($user_id, 'mm_subscription_expires_at', $future_exp);
        update_user_meta($user_id, 'mm_cancelled_level_id', $level_id);

        $level_obj = (object) [
            'id'             => $level_id,
            'name'           => 'Monthly Gold',
            'user_id'        => $user_id,
            'startdate'      => date('Y-m-d H:i:s', time() - (10 * 86400)),
            'enddate'        => $future_exp,
            'billing_amount' => '49.00',
        ];

        $sync = PMProSync::instance();
        $details = $sync->get_membership_level_card_details($level_obj, $user_id);

        $this->assertTrue($details['is_subscription_cancelled']);
        $this->assertStringContainsString('Cancelled (Active until', $details['status']);
        $this->assertEquals('mm-badge-cancelled-active', $details['status_badge_class']);
        $this->assertStringContainsString('Subscription cancelled. Access remains active until', $details['cancelled_notice']);
    }

    public function test_cancelled_membership_action_links_and_can_cancel_suppression(): void
    {
        $user_id = 88;
        $level_id = 3;
        $future_exp = date('Y-m-d H:i:s', time() + (15 * 86400));

        update_user_meta($user_id, 'mm_subscription_cancelled_at', date('Y-m-d H:i:s'));
        update_user_meta($user_id, 'mm_subscription_expires_at', $future_exp);
        update_user_meta($user_id, 'mm_cancelled_level_id', $level_id);

        $sync = PMProSync::instance();

        // 1. Action links should have cancel removed
        $links = [
            'change' => '<a href="/change">Change</a>',
            'cancel' => '<a href="/cancel">Cancel</a>',
            'pmpro_cancel' => '<a href="/cancel">Cancel</a>',
        ];

        $level_obj = (object) ['id' => $level_id, 'enddate' => $future_exp];
        $filtered = $sync->filter_pmpro_member_action_links($links, $level_obj, $user_id);

        $this->assertArrayNotHasKey('cancel', $filtered);
        $this->assertArrayNotHasKey('pmpro_cancel', $filtered);
        $this->assertArrayHasKey('change', $filtered);

        // 2. Can cancel filter should return false
        $can_cancel = $sync->filter_pmpro_can_cancel_membership_level(true, $user_id, $level_obj);
        $this->assertFalse($can_cancel);
    }

    public function test_monthly_recurring_level_with_future_enddate_detected_as_cancelled_without_usermeta(): void
    {
        $user_id = 99;
        $level_id = 3;
        $future_exp = date('Y-m-d H:i:s', time() + (30 * 86400));

        // No mm_subscription_cancelled_at in usermeta
        $level_obj = (object) [
            'id'             => $level_id,
            'name'           => 'Monthly Membership',
            'user_id'        => $user_id,
            'startdate'      => date('Y-m-d H:i:s', time() - (5 * 86400)),
            'enddate'        => $future_exp,
            'billing_amount' => '50.00',
        ];

        $sync = PMProSync::instance();

        // 1. is_level_subscription_cancelled should return true
        $this->assertTrue($sync->is_level_subscription_cancelled($user_id, $level_obj));

        // 2. Card details should show cancelled status
        $details = $sync->get_membership_level_card_details($level_obj, $user_id);
        $this->assertTrue($details['is_subscription_cancelled']);
        $this->assertStringContainsString('Cancelled (Active until', $details['status']);
        $this->assertEquals('mm-badge-cancelled-active', $details['status_badge_class']);

        // 3. Action links should strip cancel link
        $links = [
            'change' => '<a href="/change">Change</a>',
            'cancel' => '<a href="/cancel">Cancel</a>',
        ];
        $filtered = $sync->filter_pmpro_member_action_links($links, $level_obj, $user_id);
        $this->assertArrayNotHasKey('cancel', $filtered);
    }

    public function test_get_user_cancellation_info_resolves_all_fields(): void
    {
        $user_id = 105;
        $future_exp = date('Y-m-d H:i:s', time() + (14 * 86400));

        update_user_meta($user_id, 'mm_subscription_cancelled_at', date('Y-m-d H:i:s'));
        update_user_meta($user_id, 'mm_subscription_expires_at', $future_exp);
        update_user_meta($user_id, 'mm_cancellation_reason', 'Taking a temporary break');
        update_user_meta($user_id, 'mm_cancellation_details', 'Busy with studies this semester.');
        update_user_meta($user_id, 'mm_cancellation_date', '2026-10-05 14:00:00');

        $sync = PMProSync::instance();
        $info = $sync->get_user_cancellation_info($user_id);

        $this->assertNotNull($info);
        $this->assertTrue($info['is_cancelled']);
        $this->assertEquals('Taking a temporary break', $info['reason']);
        $this->assertEquals('Busy with studies this semester.', $info['details']);
        $this->assertNotEmpty($info['expires_at']);
        $this->assertNotEmpty($info['cancellation_date']);
    }

    public function test_get_user_cancellation_info_with_only_pmpro_enddate_and_no_reason(): void
    {
        $user_id = 106;
        $level_id = 3;
        $future_exp = date('Y-m-d H:i:s', time() + (10 * 86400));

        $level_obj = (object) [
            'id'             => $level_id,
            'name'           => 'Monthly Tier',
            'user_id'        => $user_id,
            'enddate'        => $future_exp,
            'billing_amount' => '30.00',
        ];

        // Mock pmpro_getMembershipLevelsForUser
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [$level_obj];

        $sync = PMProSync::instance();
        $info = $sync->get_user_cancellation_info($user_id);

        $this->assertNotNull($info);
        $this->assertTrue($info['is_cancelled']);
        $this->assertEquals('Not specified', $info['reason']);
        $this->assertNotEmpty($info['expires_at']);
    }

    public function test_get_user_cancellation_info_returns_null_for_active_user(): void
    {
        $user_id = 107;
        // Clean user with no cancellation data
        delete_user_meta($user_id, 'mm_subscription_cancelled_at');
        delete_user_meta($user_id, 'mm_subscription_expires_at');
        delete_user_meta($user_id, 'mm_cancellation_reason');
        delete_user_meta($user_id, 'mm_cancellation_details');

        $sync = PMProSync::instance();
        $info = $sync->get_user_cancellation_info($user_id);

        $this->assertNull($info);
    }

    public function test_pmpro_cancel_processed_and_cancel_on_next_payment_date_handlers_save_metadata(): void
    {
        $user_id = 120;
        $level_id = 3;
        $future_exp = date('Y-m-d H:i:s', time() + (25 * 86400));

        $level_obj = (object) [
            'id'      => $level_id,
            'name'    => 'Monthly Gold',
            'user_id' => $user_id,
            'enddate' => $future_exp,
        ];
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [$level_obj];

        $_REQUEST['mm_cancellation_reason']  = 'Too expensive / financial reasons';
        $_REQUEST['mm_cancellation_details'] = 'Subscription fee is higher than expected.';

        $sync = PMProSync::instance();
        $sync->handle_pmpro_cancel_on_next_payment_date(true, $level_id, $user_id);

        $this->assertEquals('Too expensive / financial reasons', get_user_meta($user_id, 'mm_cancellation_reason', true));
        $this->assertEquals('Subscription fee is higher than expected.', get_user_meta($user_id, 'mm_cancellation_details', true));
        $this->assertEquals($future_exp, get_user_meta($user_id, 'mm_subscription_expires_at', true));
        $this->assertEquals($level_id, (int) get_user_meta($user_id, 'mm_cancelled_level_id', true));
    }

    public function test_render_cancel_before_submit_fields_outputs_hidden_inputs(): void
    {
        $_REQUEST['mm_cancellation_reason']  = 'Taking a temporary break';
        $_REQUEST['mm_cancellation_details'] = 'Traveling for work.';

        $sync = PMProSync::instance();
        ob_start();
        $sync->render_cancel_before_submit_fields(null, [3]);
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('name="mm_cancellation_reason" value="Taking a temporary break"', $html);
        $this->assertStringContainsString('name="mm_cancellation_details" value="Traveling for work."', $html);
    }

    public function test_match_rejection_stores_in_wp_matches_table_columns(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        $repo = MatchRepository::instance();

        // Mock find_match_by_id
        $match_row = [
            'id'                        => 500,
            'user_one_id'               => 15,
            'user_two_id'               => 25,
            'initiator_user_id'         => 15,
            'status'                    => 'approved',
            'user_one_response'         => 'pending',
            'user_two_response'         => 'pending',
            'user_one_rejection_reason' => null,
            'user_two_rejection_reason' => null,
        ];
        $wpdb->mock_rows["SELECT * FROM wp_matches WHERE id = 500"] = $match_row;

        $res = $repo->update_match_response(500, 15, 'decline', 'Lifestyle incompatibility and location distance.');

        $this->assertTrue($res['success']);
        $this->assertEquals(1, $res['next_step']);

        // Verify update was issued with user_one_rejection_reason
        $last_update = end($wpdb->updates);
        $this->assertNotEmpty($last_update);
        $this->assertEquals('wp_matches', $last_update['table']);
        $this->assertEquals('rejected', $last_update['data']['status']);
        $this->assertEquals('rejected', $last_update['data']['user_one_response']);
        $this->assertEquals('Lifestyle incompatibility and location distance.', $last_update['data']['user_one_rejection_reason']);
    }

    public function test_maybe_block_cancel_page_prevents_redirect_loop_and_protects_services(): void
    {
        $sync = PMProSync::instance();
        $user_id = 999;
        $GLOBALS['__mm_current_user_id'] = $user_id;

        update_option('mm_services_group_id', 3);
        update_option('pmprommpu_groups', [3 => [4]]);

        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            new \FakePMProLevel(1, 'Standard Monthly'),
            new \FakePMProLevel(4, 'VIP Service Addon'),
        ];

        // 1. Visiting membership account page directly: MUST NOT REDIRECT
        $_SERVER['REQUEST_URI'] = '/membership-account/';
        $redirect_called = false;
        $GLOBALS['__mm_last_redirect'] = null;
        $sync->maybe_block_cancel_page_for_active_services();
        $this->assertNull($GLOBALS['__mm_last_redirect'], 'Visiting account page must never trigger redirect loop.');

        // 2. Loop breaker: query param msg=cannot_cancel_base_with_services present: MUST NOT REDIRECT
        $_GET['msg'] = 'cannot_cancel_base_with_services';
        $_REQUEST['membership_cancel'] = '1';
        $sync->maybe_block_cancel_page_for_active_services();
        $this->assertNull($GLOBALS['__mm_last_redirect'], 'When msg query param is set, must terminate to break loop.');
        unset($_GET['msg'], $_REQUEST['membership_cancel']);

        // 3. User cancels a service level (level 4): MUST NOT REDIRECT (allowed)
        $_SERVER['REQUEST_URI'] = '/membership-account/membership-cancel/';
        $GLOBALS['__mm_is_page'] = 'membership-cancel';
        $_REQUEST['action'] = 'cancel';
        $_REQUEST['level'] = 4;
        $sync->maybe_block_cancel_page_for_active_services();
        $this->assertNull($GLOBALS['__mm_last_redirect'], 'Cancelling add-on service must not be blocked.');

        // 4. User attempts to cancel base tier (level 1): MUST REDIRECT TO ACCOUNT PAGE
        $_REQUEST['level'] = 1;
        $sync->maybe_block_cancel_page_for_active_services();
        $this->assertNotNull($GLOBALS['__mm_last_redirect']);
        $this->assertStringContainsString('cannot_cancel_base_with_services', $GLOBALS['__mm_last_redirect']);

        unset(
            $GLOBALS['__mm_current_user_id'],
            $GLOBALS['__mm_user_pmpro_levels'][$user_id],
            $GLOBALS['__mm_is_page'],
            $GLOBALS['__mm_last_redirect'],
            $_SERVER['REQUEST_URI'],
            $_REQUEST['action'],
            $_REQUEST['level']
        );
    }

    public function test_stale_one_on_one_meta_and_stale_cancellation_meta_do_not_block_base_cancel(): void
    {
        $sync = \Matchmaker\Core\PMProSync::instance();
        $user_id = 918;
        $GLOBALS['__mm_users'][$user_id] = new \WP_User((object) ['ID' => $user_id, 'display_name' => 'Member 918']);
        $GLOBALS['__mm_current_user_id'] = $user_id;

        // User only has Monthly base level (ID 3), NO active add-on service level in PMPro,
        // but has stale mm_has_one_on_one = 1 and stale cancellation meta from an older level
        $GLOBALS['__mm_user_pmpro_levels'][$user_id] = [
            (object) ['id' => 3, 'ID' => 3, 'name' => 'Monthly Matchmaking', 'enddate' => null],
        ];
        update_user_meta($user_id, 'mm_has_one_on_one', 1);
        update_user_meta($user_id, 'mm_subscription_cancelled_at', '2026-01-01 00:00:00');
        update_user_meta($user_id, 'mm_cancelled_level_id', 99);
        update_user_meta($user_id, 'mm_subscription_expires_at', '2026-02-01 00:00:00');

        // 1. Even before sync, get_user_active_services must NOT fall back to stale mm_has_one_on_one
        $this->assertFalse($sync->has_active_one_on_one_service($user_id));
        $this->assertTrue($sync->block_base_membership_cancellation_with_active_services(true, 3, $user_id));

        // 2. Running sync_single_user_plan_state clears stale mm_has_one_on_one AND stale cancellation meta
        $state = $sync->sync_single_user_plan_state($user_id);
        $this->assertFalse($state['has_one_on_one']);
        $this->assertTrue($state['cancellation_cleared']);
        $this->assertSame(0, (int) get_user_meta($user_id, 'mm_has_one_on_one', true));
        $this->assertEmpty(get_user_meta($user_id, 'mm_subscription_cancelled_at', true));
        $this->assertEmpty(get_user_meta($user_id, 'mm_cancelled_level_id', true));

        // 3. Base cancellation is now permitted
        $this->assertTrue($sync->filter_pmpro_can_cancel_membership_level(true, $user_id, 3));

        unset($GLOBALS['__mm_current_user_id'], $GLOBALS['__mm_user_pmpro_levels'][$user_id]);
    }

    public function test_admin_sync_all_users_and_plans_post_action(): void
    {
        $admin_user = new \WP_User((object) ['ID' => 1, 'roles' => ['administrator']]);
        $GLOBALS['__mm_users'][1] = $admin_user;
        wp_set_current_user(1);

        $GLOBALS['__mm_settings_errors'] = [];
        $_GET  = ['page' => 'matchmaking-settings'];
        $_POST = [
            'mm_sync_all_users_and_plans' => '1',
            '_wpnonce'                    => wp_create_nonce('mm_sync_all_users_and_plans_nonce'),
        ];

        \Matchmaker\Admin\AdminPortal::instance()->handle_admin_actions();

        $errors = \get_settings_errors('mm_admin_notices');
        $found  = false;
        foreach ($errors as $err) {
            if (($err['code'] ?? '') === 'users_plans_synced_success') {
                $found = true;
                $this->assertStringContainsString('Quotas Recalculated:', $err['message']);
                $this->assertStringContainsString('Stale Cancellation Meta Cleared:', $err['message']);
            }
        }
        $this->assertTrue($found, 'Expected users_plans_synced_success admin notice.');

        $_GET  = [];
        $_POST = [];
    }
}


