<?php
declare(strict_types=1);

namespace Matchmaker\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class DBMigrator
 *
 * Handles database schema creation and migration for the matchmaking tables.
 */
class DBMigrator {
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_init', [$this, 'maybe_migrate']);
    }

    public static function activate(): void
    {
        $self = self::instance();
        $self->maybe_migrate();
        \Matchmaker\Admin\AdminPortal::register_role_and_caps();
    }

    public function maybe_migrate(): void
    {
        global $wpdb;

        $option_name = 'mm_matchmaking_db_v2_version';
        $new_version = '2.16.0';
        $installed_version = (string) get_option($option_name, '0.0.0');
        
        // Handle legacy versioning correctly without blocking upgrades
        $legacy_installed = (int) get_option('mm_matchmaking_db_version', 0);
        if ($legacy_installed >= 1 && $installed_version === '0.0.0') {
            $installed_version = '2.0.0'; // Assume 2.0.0 if legacy is set but v2 is not
        }

        if (version_compare($installed_version, $new_version, '>=')) {
            return;
        }

        if (file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charset_collate = $wpdb->get_charset_collate();

        $pool_table          = $wpdb->prefix . 'matchmaking_pool';
        $matches_table       = $wpdb->prefix . 'matches';
        $notifications_table = $wpdb->prefix . 'matchmaker_notifications';
        $logs_table          = $wpdb->prefix . 'matchmaker_logs';
        $event_clicks_table  = $wpdb->prefix . 'matchmaker_event_clicks';
        $waiting_list_table  = $wpdb->prefix . 'matchmaker_waiting_list';
        $sms_logs_table      = $wpdb->prefix . 'matchmaker_sms_logs';

        $sql_pool = "CREATE TABLE {$pool_table} (
            user_id bigint(20) unsigned NOT NULL,
            gender enum('male','female') NOT NULL,
            pref_gender enum('male','female') NOT NULL,
            birth_date date NOT NULL,
            preferred_age_min tinyint(3) unsigned NOT NULL,
            preferred_age_max tinyint(3) unsigned NOT NULL,
            country varchar(100) NOT NULL DEFAULT '',
            state varchar(100) NOT NULL DEFAULT '',
            city varchar(100) NOT NULL DEFAULT '',
            pref_country longtext DEFAULT NULL,
            pref_state longtext DEFAULT NULL,
            pref_city longtext DEFAULT NULL,
            religion varchar(100) NOT NULL,
            pref_religion longtext DEFAULT NULL,
            modesty varchar(50) NOT NULL,
            pref_modesty longtext DEFAULT NULL,
            origin varchar(100) DEFAULT NULL,
            pref_origin longtext DEFAULT NULL,
            languages longtext DEFAULT NULL,
            pref_languages longtext DEFAULT NULL,
            height_cm smallint(5) unsigned DEFAULT NULL,
            preferred_height_min smallint(5) unsigned DEFAULT NULL,
            preferred_height_max smallint(5) unsigned DEFAULT NULL,
            job varchar(150) DEFAULT NULL,
            smoking varchar(50) DEFAULT NULL,
            pref_smoking longtext DEFAULT NULL,
            drinking varchar(50) DEFAULT NULL,
            pref_drinking longtext DEFAULT NULL,
            user_type enum('monthly','one_on_one','free','event') NOT NULL,
            has_one_on_one tinyint(1) NOT NULL DEFAULT 0,
            is_parent_applying tinyint(1) NOT NULL DEFAULT 0,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (user_id),
            KEY idx_match_core (is_active, gender, pref_gender),
            KEY idx_active_gender_type (is_active, gender, user_type),
            KEY idx_birth_date (birth_date),
            KEY idx_country_city (country, city),
            KEY idx_country (country),
            KEY idx_religion (religion),
            KEY idx_user_type (user_type),
            KEY idx_one_on_one (has_one_on_one),
            KEY idx_active_one_on_one (is_active, has_one_on_one),
            KEY idx_parent_applying (is_parent_applying)
        ) {$charset_collate};";

        $sql_matches = "CREATE TABLE {$matches_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_one_id bigint(20) unsigned NOT NULL,
            user_two_id bigint(20) unsigned NOT NULL,
            initiator_user_id bigint(20) unsigned NOT NULL,
            status enum('pending_review','approved','admin_rejected','matched','rejected','expired','archived') NOT NULL DEFAULT 'pending_review',
            user_one_response enum('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
            user_two_response enum('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
            user_one_rejection_reason text DEFAULT NULL,
            user_two_rejection_reason text DEFAULT NULL,
            match_source enum('auto','manual','featured') NOT NULL DEFAULT 'auto',
            score smallint(5) unsigned DEFAULT NULL,
            contact_revealed tinyint(1) NOT NULL DEFAULT 0,
            approved_by bigint(20) unsigned DEFAULT NULL,
            approved_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_pair  (user_one_id, user_two_id),
            KEY idx_user_one (user_one_id),
            KEY idx_user_two (user_two_id),
            KEY idx_pair_status (user_one_id, user_two_id, status),
            KEY idx_status_updated (status, updated_at),
            KEY idx_initiator_created (initiator_user_id, created_at),
            KEY idx_initiator (initiator_user_id),
            KEY idx_status (status)
        ) {$charset_collate};";

        $sql_notifications = "CREATE TABLE {$notifications_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            match_id bigint(20) unsigned NOT NULL,
            type varchar(50) NOT NULL DEFAULT 'match_approved',
            title varchar(255) NOT NULL,
            message text DEFAULT NULL,
            is_read tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_user_read (user_id, is_read),
            KEY idx_match_id (match_id)
        ) {$charset_collate};";

        $sql_logs = "CREATE TABLE {$logs_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            log_type enum('match_lifecycle','match_engine','notification','email') NOT NULL DEFAULT 'match_lifecycle',
            reference_id bigint(20) unsigned DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            recipient varchar(191) DEFAULT NULL,
            event_type varchar(50) NOT NULL,
            title varchar(255) NOT NULL,
            message text DEFAULT NULL,
            details_json longtext DEFAULT NULL,
            status varchar(50) NOT NULL DEFAULT 'info',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_type_created (log_type, created_at),
            KEY idx_ref_id (reference_id),
            KEY idx_user_id (user_id),
            KEY idx_event_type (event_type),
            KEY idx_status (status)
        ) {$charset_collate};";

        $sql_event_clicks = "CREATE TABLE {$event_clicks_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            click_count int(10) unsigned NOT NULL DEFAULT 1,
            first_clicked_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_clicked_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_event_user (event_id, user_id),
            KEY idx_event (event_id),
            KEY idx_user (user_id),
            KEY idx_last_clicked (last_clicked_at)
        ) {$charset_collate};";

        $sql_waiting_list = "CREATE TABLE {$waiting_list_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            first_name varchar(100) NOT NULL DEFAULT '',
            last_name varchar(100) NOT NULL DEFAULT '',
            email varchar(190) NOT NULL,
            level_id bigint(20) unsigned NOT NULL DEFAULT 0,
            level_name varchar(190) NOT NULL DEFAULT '',
            checkout_url text DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            status enum('waiting','notified','converted') NOT NULL DEFAULT 'waiting',
            notified_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY idx_email_level (email, level_id),
            KEY idx_status (status),
            KEY idx_level_id (level_id),
            KEY idx_user_id (user_id),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        $sql_sms_logs = "CREATE TABLE {$sms_logs_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            campaign_id varchar(64) DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            to_number varchar(32) NOT NULL,
            from_number varchar(32) NOT NULL DEFAULT '',
            message_type varchar(32) NOT NULL DEFAULT 'custom',
            body text NOT NULL,
            twilio_sid varchar(64) DEFAULT NULL,
            status enum('queued','sent','delivered','failed') NOT NULL DEFAULT 'queued',
            error_code varchar(32) DEFAULT NULL,
            error_message text DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_campaign (campaign_id),
            KEY idx_user (user_id),
            KEY idx_status (status),
            KEY idx_type (message_type),
            KEY idx_twilio_sid (twilio_sid),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_pool);
        dbDelta($sql_matches);
        dbDelta($sql_notifications);
        dbDelta($sql_logs);
        dbDelta($sql_event_clicks);
        dbDelta($sql_waiting_list);
        dbDelta($sql_sms_logs);

        // Direct schema patch: dbDelta does NOT modify existing ENUM definitions or always drop columns
        $wpdb->query(
            "ALTER TABLE {$matches_table} MODIFY COLUMN status ENUM('pending_review','approved','admin_rejected','matched','rejected','expired','archived') NOT NULL DEFAULT 'pending_review'"
        );

        $wpdb->query(
            "ALTER TABLE {$matches_table} MODIFY COLUMN match_source ENUM('auto','manual','featured') NOT NULL DEFAULT 'auto'"
        );

        // Self-heal any match records created with empty or null match_source
        $wpdb->query(
            "UPDATE {$matches_table} SET match_source = 'featured' WHERE match_source = '' OR match_source IS NULL"
        );

        $cols = (array) $wpdb->get_col("DESC {$pool_table}", 0);
        if (!empty($cols)) {
            if (!in_array('country', $cols, true)) {
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN country varchar(100) NOT NULL DEFAULT '' AFTER preferred_age_max");
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN state varchar(100) NOT NULL DEFAULT '' AFTER country");
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN city varchar(100) NOT NULL DEFAULT '' AFTER state");
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN pref_country varchar(255) NOT NULL DEFAULT '' AFTER city");
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN pref_state varchar(255) NOT NULL DEFAULT '' AFTER pref_country");
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN pref_city varchar(255) NOT NULL DEFAULT '' AFTER pref_state");
            }
            if (in_array('location', $cols, true)) {
                $wpdb->query("UPDATE {$pool_table} SET country = location WHERE country = '' AND location != ''");
                $wpdb->query("ALTER TABLE {$pool_table} DROP COLUMN location");
            }
            if (in_array('pref_location', $cols, true)) {
                $wpdb->query("UPDATE {$pool_table} SET pref_country = pref_location WHERE pref_country = '' AND pref_location != ''");
                $wpdb->query("ALTER TABLE {$pool_table} DROP COLUMN pref_location");
            }
            if (!in_array('has_one_on_one', $cols, true)) {
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN has_one_on_one tinyint(1) NOT NULL DEFAULT 0 AFTER user_type");
                $wpdb->query("ALTER TABLE {$pool_table} ADD INDEX idx_one_on_one (has_one_on_one)");
            }
            if (!in_array('is_parent_applying', $cols, true)) {
                $wpdb->query("ALTER TABLE {$pool_table} ADD COLUMN is_parent_applying tinyint(1) NOT NULL DEFAULT 0 AFTER has_one_on_one");
                $wpdb->query("ALTER TABLE {$pool_table} ADD INDEX idx_parent_applying (is_parent_applying)");
            }
            // Auto backfill has_one_on_one from user_type = 'one_on_one'
            $wpdb->query("UPDATE {$pool_table} SET has_one_on_one = 1 WHERE user_type = 'one_on_one'");

            // Ensure all multi-select preference and list columns are LONGTEXT to prevent truncation errors
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_country longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_state longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_city longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_religion longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_modesty longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_origin longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN languages longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_languages longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_smoking longtext DEFAULT NULL");
            $wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN pref_drinking longtext DEFAULT NULL");
        }

        $match_cols = (array) $wpdb->get_col("DESC {$matches_table}", 0);
        if (!empty($match_cols)) {
            if (!in_array('user_one_rejection_reason', $match_cols, true)) {
                $wpdb->query("ALTER TABLE {$matches_table} ADD COLUMN user_one_rejection_reason text DEFAULT NULL AFTER user_two_response");
            }
            if (!in_array('user_two_rejection_reason', $match_cols, true)) {
                $wpdb->query("ALTER TABLE {$matches_table} ADD COLUMN user_two_rejection_reason text DEFAULT NULL AFTER user_one_rejection_reason");
            }
        }

        // Self-heal wp_users column collations if latin1 is detected (prevents Illegal mix of collations on Arabic/UTF-8 usernames)
        if (!empty($wpdb->users)) {
            $user_cols = $wpdb->get_results("SHOW FULL COLUMNS FROM {$wpdb->users}");
            if (is_array($user_cols)) {
                $needs_collation_fix = false;
                foreach ($user_cols as $col) {
                    $field     = $col->Field ?? '';
                    $collation = $col->Collation ?? '';
                    if (in_array($field, ['user_login', 'user_nicename', 'display_name', 'user_email'], true)) {
                        if (is_string($collation) && stripos($collation, 'latin1') !== false) {
                            $needs_collation_fix = true;
                            break;
                        }
                    }
                }

                if ($needs_collation_fix) {
                    $target_collate = !empty($wpdb->collate) ? $wpdb->collate : 'utf8mb4_unicode_520_ci';
                    $target_charset = !empty($wpdb->charset) ? $wpdb->charset : 'utf8mb4';
                    $wpdb->query(
                        "ALTER TABLE {$wpdb->users} 
                         MODIFY COLUMN `user_login` VARCHAR(60) CHARACTER SET {$target_charset} COLLATE {$target_collate} NOT NULL DEFAULT '',
                         MODIFY COLUMN `user_nicename` VARCHAR(50) CHARACTER SET {$target_charset} COLLATE {$target_collate} NOT NULL DEFAULT '',
                         MODIFY COLUMN `display_name` VARCHAR(250) CHARACTER SET {$target_charset} COLLATE {$target_collate} NOT NULL DEFAULT '',
                         MODIFY COLUMN `user_email` VARCHAR(100) CHARACTER SET {$target_charset} COLLATE {$target_collate} NOT NULL DEFAULT ''"
                    );
                }
            }
        }

        update_option($option_name, $new_version);
        // Maintain legacy numeric option for older code/tests expecting this.
        update_option('mm_matchmaking_db_version', 2);
    }
}
