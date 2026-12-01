<?php
declare(strict_types=1);

namespace Matchmaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Matchmaker\Admin\AdminPortal;
use Matchmaker\Frontend\WaitingListController;
use Matchmaker\Repository\MatchRepository;
use Matchmaker\Service\ProfileService;
use Matchmaker\Service\WaitingListService;

final class WaitingListTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__mm_options']         = [];
        $GLOBALS['__mm_usermeta']        = [];
        $GLOBALS['__mm_users']           = [];
        $GLOBALS['__mm_sent_mails']      = [];
        $GLOBALS['admin_menu_pages']     = [];
        $GLOBALS['admin_submenu_pages']  = [];
        $GLOBALS['__mm_current_user_id'] = 1;
        $GLOBALS['__mm_users'][1]        = new \FakeWP_User(1, 'Admin', 'admin@example.com', 'admin');
        $GLOBALS['__mm_users'][1]->roles = ['administrator'];
        $GLOBALS['wpdb']                 = new \Fakewpdb();
        $_GET                            = [];
        $_POST                           = [];
    }

    public function test_waiting_list_enabled_and_excluded_levels(): void
    {
        $service = WaitingListService::instance();

        $this->assertFalse($service->is_enabled());
        $this->assertFalse($service->should_redirect_level(3));

        update_option('mm_waiting_list_enabled', 1);
        $this->assertTrue($service->is_enabled());
        $this->assertTrue($service->should_redirect_level(3));
        $this->assertTrue($service->should_redirect_level(0));

        update_option('mm_waiting_list_excluded_levels', [6, '9', 0]);
        $this->assertSame([6, 9], $service->get_excluded_level_ids());
        $this->assertFalse($service->should_redirect_level(6));
        $this->assertFalse($service->should_redirect_level(9));
        $this->assertTrue($service->should_redirect_level(3));
    }

    public function test_profile_service_get_waiting_list_url_fallback(): void
    {
        $url = ProfileService::instance()->get_waiting_list_url();
        $this->assertStringContainsString('/waiting-list/', $url);
    }

    public function test_repository_upsert_and_link_user_by_email(): void
    {
        $repo = MatchRepository::instance();

        // Empty email rejected
        $this->assertFalse($repo->upsert_waiting_list_entry('Ali', 'Hassan', '', 3, 'Monthly', 'https://example.com/checkout/?pmpro_level=3'));

        // Valid insert
        $id = $repo->upsert_waiting_list_entry('Ali', 'Hassan', 'ALI@Example.com', 3, 'Monthly', 'https://example.com/checkout/?pmpro_level=3', null);
        $this->assertIsInt($id);

        $insert_found = false;
        foreach ($GLOBALS['wpdb']->queries as $q) {
            if (str_contains($q, 'INSERT INTO wp_matchmaker_waiting_list')) {
                $insert_found = true;
                break;
            }
        }
        $this->assertTrue($insert_found);

        // Link user by email + mark converted for level 3
        $repo->link_waiting_list_user_by_email('ALI@Example.com', 42, 3);
        $update_found    = false;
        $converted_found = false;
        foreach ($GLOBALS['wpdb']->queries as $q) {
            if (str_contains($q, 'UPDATE wp_matchmaker_waiting_list SET user_id = 42')) {
                $update_found = true;
            }
            if (str_contains($q, "status = 'converted'") && str_contains($q, 'level_id = 3')) {
                $converted_found = true;
            }
        }
        $this->assertTrue($update_found);
        $this->assertTrue($converted_found);
    }

    public function test_waiting_list_interpolate_placeholders(): void
    {
        $service = WaitingListService::instance();

        $entry = [
            'first_name'   => 'Sara',
            'last_name'    => 'Ahmed',
            'email'        => 'sara@example.com',
            'level_id'     => 3,
            'level_name'   => 'Monthly Matchmaking',
            'checkout_url' => 'https://example.com/membership-checkout/?pmpro_level=3',
        ];

        $subject = $service->interpolate('Space open for {first_name} ({level_name})', $entry);
        $body    = $service->interpolate('Hi {name}, click {checkout_url}', $entry);

        $this->assertSame('Space open for Sara (Monthly Matchmaking)', $subject);
        $this->assertSame('Hi Sara Ahmed, click https://example.com/membership-checkout/?pmpro_level=3', $body);
    }

    public function test_queue_bulk_email_validation_and_dispatch(): void
    {
        $service = WaitingListService::instance();

        $empty = $service->queue_bulk_email([], 'Subject', 'Body');
        $this->assertFalse($empty['success']);

        $no_subj = $service->queue_bulk_email([1], '   ', 'Body');
        $this->assertFalse($no_subj['success']);

        $GLOBALS['wpdb']->mock_results['SELECT * FROM wp_matchmaker_waiting_list WHERE id IN (10)'] = [
            [
                'id'           => 10,
                'first_name'   => 'Omar',
                'last_name'    => 'Zaid',
                'email'        => 'omar@example.com',
                'level_id'     => 3,
                'level_name'   => 'Monthly',
                'checkout_url' => 'https://example.com/checkout/?pmpro_level=3',
            ],
        ];

        $res = $service->queue_bulk_email([10], 'Open Spot for {first_name}', '<p>Go to {checkout_url}</p>');
        $this->assertTrue($res['success']);
        $this->assertSame(1, $res['total_recipients']);

        // Execute batch directly (since as_schedule_single_action queues it in mock layer)
        $service->process_batch([
            'campaign_id'   => $res['campaign_id'],
            'entry_ids'     => [10],
            'subject'       => 'Open Spot for {first_name}',
            'template'      => '<p>Go to {checkout_url}</p>',
            'batch_index'   => 1,
            'total_batches' => 1,
        ]);

        $notified_updated = false;
        foreach ($GLOBALS['wpdb']->queries as $q) {
            if (str_contains($q, 'UPDATE wp_matchmaker_waiting_list') && str_contains($q, "'notified'")) {
                $notified_updated = true;
                break;
            }
        }
        $this->assertTrue($notified_updated);
    }

    public function test_waiting_list_controller_form_and_level_extraction(): void
    {
        $_GET['pmpro_level'] = '3';
        $ctrl = WaitingListController::instance();

        $this->assertSame(3, $ctrl->get_requested_level_id());
        $html = $ctrl->render_waiting_list_form();

        $this->assertStringContainsString('id="mm-waiting-list-form"', $html);
        $this->assertStringContainsString('name="first_name"', $html);
        $this->assertStringContainsString('name="last_name"', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="level_id" value="3"', $html);
    }

    public function test_admin_portal_registers_waiting_list_submenu(): void
    {
        AdminPortal::instance()->register_menu();
        $this->assertArrayHasKey('matchmaking-pool', $GLOBALS['admin_submenu_pages']);
        $this->assertArrayHasKey('matchmaking-waiting-list', $GLOBALS['admin_submenu_pages']['matchmaking-pool']);
    }
}
