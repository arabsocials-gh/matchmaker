<?php
declare(strict_types=1);

namespace Matchmaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Matchmaker\Admin\AdminPortal;
use Matchmaker\Service\TwilioSmsService;

final class TwilioSmsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__mm_options']            = [];
        $GLOBALS['__mm_usermeta']           = [];
        $GLOBALS['__mm_users']              = [];
        $GLOBALS['__mm_sent_mails']         = [];
        $GLOBALS['__mm_transients']         = [];
        $GLOBALS['__mm_mock_http_response'] = null;
        $GLOBALS['__mm_last_http_request']  = null;
        $GLOBALS['admin_menu_pages']        = [];
        $GLOBALS['admin_submenu_pages']     = [];
        $GLOBALS['__mm_current_user_id']    = 1;
        $GLOBALS['__mm_users'][1]           = new \FakeWP_User(1, 'Admin', 'admin@example.com', 'admin');
        $GLOBALS['__mm_users'][1]->roles    = ['administrator'];
        $GLOBALS['wpdb']                    = new \Fakewpdb();
    }

    public function test_encryption_decryption_and_ui_masking(): void
    {
        $svc = TwilioSmsService::instance();

        $sid   = 'AC00000000000000000000000000000000';
        $token = 'tok_secret_9876543210zyxwvut';

        $enc_sid = $svc->encrypt_value($sid);
        $this->assertNotSame($sid, $enc_sid);
        $this->assertSame($sid, $svc->decrypt_value($enc_sid));

        $svc->save_credentials([
            'mm_sms_enabled'         => true,
            'account_sid'            => $sid,
            'auth_token'             => $token,
            'from_number'            => '+15551234567',
            'failure_alerts_enabled' => true,
            'failure_alert_email'    => 'alerts@example.com',
        ]);

        // Stored DB option is encrypted, not plaintext
        $this->assertNotSame($sid, get_option('mm_twilio_account_sid_enc'));
        $this->assertNotSame($token, get_option('mm_twilio_auth_token_enc'));

        // Masked values hide middle characters and keep secrets intact on re-save
        $masked = $svc->get_masked_credentials();
        $this->assertStringContainsString('••••', $masked['account_sid_masked']);
        $this->assertStringEndsWith(substr($sid, -4), $masked['account_sid_masked']);

        $svc->save_credentials([
            'mm_sms_enabled' => true,
            'account_sid'    => $masked['account_sid_masked'],
            'auth_token'     => $masked['auth_token_masked'],
            'from_number'    => '+15551234567',
        ]);

        $creds = $svc->get_credentials();
        $this->assertSame($sid, $creds['account_sid']);
        $this->assertSame($token, $creds['auth_token']);
        $this->assertTrue(mm_is_sms_configured());
    }

    public function test_e164_normalization_and_public_api_send_success(): void
    {
        $svc = TwilioSmsService::instance();
        $this->assertSame('+14155551234', $svc->normalize_e164('(415) 555-1234'));
        $this->assertSame('+966501234567', $svc->normalize_e164('+966 501 234 567'));

        $svc->save_credentials([
            'mm_sms_enabled' => true,
            'account_sid'    => 'ACtest123',
            'auth_token'     => 'authtest123',
            'from_number'    => '+15550001111',
        ]);

        $GLOBALS['__mm_mock_http_response'] = [
            'response' => ['code' => 201],
            'body'     => json_encode(['sid' => 'SM999888777']),
        ];

        $res = mm_send_sms('(415) 555-1234', 'Hello {first_name}!', ['vars' => ['first_name' => 'Amina'], 'message_type' => 'custom']);

        $this->assertTrue($res['success']);
        $this->assertSame('SM999888777', $res['sid']);
        $this->assertSame('+14155551234', $GLOBALS['__mm_last_http_request']['args']['body']['To']);
        $this->assertSame('Hello Amina!', $GLOBALS['__mm_last_http_request']['args']['body']['Body']);
    }

    public function test_failure_notification_sent_on_twilio_error(): void
    {
        $svc = TwilioSmsService::instance();
        $svc->save_credentials([
            'mm_sms_enabled'         => true,
            'account_sid'            => 'ACtest123',
            'auth_token'             => 'authtest123',
            'from_number'            => '+15550001111',
            'failure_alerts_enabled' => true,
            'failure_alert_email'    => 'ops@example.com',
        ]);

        $GLOBALS['__mm_mock_http_response'] = [
            'response' => ['code' => 400],
            'body'     => json_encode(['code' => 21211, 'message' => 'Invalid To Phone Number']),
        ];

        $res = mm_send_sms('+14155551234', 'Test failure');
        $this->assertFalse($res['success']);
        $this->assertSame('Invalid To Phone Number', $res['error']);
        $this->assertNotEmpty($GLOBALS['__mm_sent_mails']);
        $this->assertSame('ops@example.com', $GLOBALS['__mm_sent_mails'][0]['to']);
    }

    public function test_bulk_sms_public_api_queues_and_processes(): void
    {
        $svc = TwilioSmsService::instance();
        $svc->save_credentials([
            'mm_sms_enabled' => true,
            'account_sid'    => 'ACtest123',
            'auth_token'     => 'authtest123',
            'from_number'    => '+15550001111',
        ]);

        $GLOBALS['__mm_mock_http_response'] = [
            'response' => ['code' => 201],
            'body'     => json_encode(['sid' => 'SM_BULK_1']),
        ];

        $res = mm_send_bulk_sms(['+14155550001', '+14155550002'], 'Bulk update from {site_name}');
        $this->assertTrue($res['success']);
        $this->assertSame(2, $res['total_recipients']);
        $this->assertSame(1, $res['total_batches']);
    }

    public function test_admin_portal_registers_sms_submenu(): void
    {
        AdminPortal::instance()->register_menu();
        $this->assertArrayHasKey('matchmaking-pool', $GLOBALS['admin_submenu_pages']);
        $this->assertArrayHasKey('matchmaking-sms', $GLOBALS['admin_submenu_pages']['matchmaking-pool']);
    }
}