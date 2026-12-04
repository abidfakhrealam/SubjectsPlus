<?php
/**
 * SubjectsPlus database migrations (shared by tools/migrate.php and Admin → Database Updates).
 *
 * Each migration runs once; applied ones are recorded in the `jgu_schema_migration` table
 * (table name kept from the 4.6 maintenance branch so existing sites upgrade without changes).
 * Statements whose change is already in place (column, index, table or key exists) are skipped,
 * so a migration that stopped half-way can simply be run again.
 */

if ( PHP_SAPI !== 'cli' && isset( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	http_response_code( 403 );
	exit;
}

require_once __DIR__ . '/lib/schema-tools.php';

function sp_migrations() {
	/** Ordered list of migrations: id => [description, list of SQL statements] */
	$migrations = array(

		// SP-DB-001 / SP-DB-002: sites upgraded from upstream SubjectsPlus 4.0 – 4.5 lack columns that
		// 4.6 added (record_status, dbbysub_active, staff_guide_order, course_code …). The later
		// migrations failed on 4.0 ("Unknown column record_status") and silently left 4.1 – 4.4 sites
		// without columns the code reads. This step adds what is missing and widens the 4.6 BIGINT
		// keys, always with NOT NULL (MySQL 8 error 1171 otherwise). Computed from the live schema,
		// so it does nothing on sites that already have the 4.6 layout.
		'2026_09_30_upstream_4x_schema_alignment' => array(
			'Bring databases from upstream SubjectsPlus 4.0 – 4.5 to the 4.6 layout (missing columns, BIGINT keys)',
			array( 'sp_migration_upstream_alignment' ),
		),
	
		'2026_10_01_login_attempt' => array(
			'Table for login throttling (failed-login lockout)',
			array(
				"CREATE TABLE IF NOT EXISTS `login_attempt` (
					`login_attempt_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`email` VARCHAR(255) NOT NULL,
					`ip` VARCHAR(45) NOT NULL,
					`success` TINYINT(1) NOT NULL DEFAULT 0,
					`attempted_at` DATETIME NOT NULL,
					PRIMARY KEY (`login_attempt_id`),
					KEY `idx_login_attempt_email_time` (`email`, `attempted_at`),
					KEY `idx_login_attempt_ip_time` (`ip`, `attempted_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			),
		),
	
		'2026_10_02_staff_widen_personal_fields' => array(
			'Widen staff personal-data columns so encrypted values fit (zip was 30 chars; encrypted values are 44+)',
			array(
				"ALTER TABLE `staff`
					MODIFY `emergency_contact_name` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `emergency_contact_relation` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `emergency_contact_phone` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `street_address` VARCHAR(512) NULL DEFAULT NULL,
					MODIFY `city` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `state` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `zip` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `home_phone` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `cell_phone` VARCHAR(255) NULL DEFAULT NULL,
					MODIFY `lat_long` VARCHAR(255) NULL DEFAULT NULL",
			),
		),
	
		'2026_10_03_staff_password_length' => array(
			'Ensure the password column fits modern hashes (bcrypt 60, argon2id ~100 chars)',
			array(
				"ALTER TABLE `staff` MODIFY `password` VARCHAR(255) NULL DEFAULT NULL",
			),
		),
	
		'2026_10_12_access_providers' => array(
			'Off-campus access providers (EZproxy, OpenAthens, RemoteXs/RemoteLog, MyLOFT, custom) and domain rules',
			array(
				"CREATE TABLE IF NOT EXISTS `access_provider` (
					`provider_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`name` VARCHAR(100) NOT NULL,
					`kind` VARCHAR(30) NOT NULL DEFAULT 'custom',
					`link_template` VARCHAR(1000) NOT NULL DEFAULT '',
					`portal_url` VARCHAR(1000) NOT NULL DEFAULT '',
					`note` VARCHAR(500) NOT NULL DEFAULT '',
					`is_default` TINYINT(1) NOT NULL DEFAULT 0,
					`active` TINYINT(1) NOT NULL DEFAULT 1,
					`updated_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`provider_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `access_rule` (
					`rule_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`provider_id` INT UNSIGNED NOT NULL,
					`domain` VARCHAR(255) NOT NULL,
					PRIMARY KEY (`rule_id`),
					UNIQUE KEY `uq_access_rule_domain` (`domain`),
					KEY `idx_access_rule_provider` (`provider_id`),
					CONSTRAINT `fk_access_rule_provider` FOREIGN KEY (`provider_id`) REFERENCES `access_provider` (`provider_id`) ON DELETE CASCADE
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			),
		),
	
		'2026_10_13_record_settings_workflow' => array(
			'Admin-managed formats, access restrictions and statuses; custom fields; workflow (transitions, rules, history, requests)',
			array(
				"ALTER TABLE `format` ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0, ADD COLUMN `active` TINYINT(1) NOT NULL DEFAULT 1",
				"UPDATE `format` SET sort_order = format_id",
				"ALTER TABLE `restrictions` ADD COLUMN `behaviour` VARCHAR(20) NOT NULL DEFAULT 'proxy', ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0, ADD COLUMN `active` TINYINT(1) NOT NULL DEFAULT 1",
				// meaning of the four built-in values in SubjectsPlus 4.6
				"UPDATE `restrictions` SET behaviour = CASE restrictions_id WHEN 1 THEN 'direct' WHEN 2 THEN 'proxy' WHEN 3 THEN 'campus' WHEN 4 THEN 'noproxy' ELSE 'proxy' END, sort_order = restrictions_id",
				"ALTER TABLE `location` ADD COLUMN `eres_display_saved` VARCHAR(1) NULL DEFAULT NULL",
				"CREATE TABLE IF NOT EXISTS `record_status_option` (
					`status_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`name` VARCHAR(100) NOT NULL,
					`stage` VARCHAR(20) NOT NULL DEFAULT 'active',
					`is_public` TINYINT(1) NOT NULL DEFAULT 0,
					`is_initial` TINYINT(1) NOT NULL DEFAULT 0,
					`color` VARCHAR(7) NOT NULL DEFAULT '#777777',
					`description` VARCHAR(255) NOT NULL DEFAULT '',
					`sort_order` INT NOT NULL DEFAULT 0,
					`active` TINYINT(1) NOT NULL DEFAULT 1,
					PRIMARY KEY (`status_id`),
					UNIQUE KEY `uq_status_name` (`name`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				// the four statuses SubjectsPlus 4.6 shipped with; 'Active' and 'Trial' were the ones shown publicly
				"INSERT IGNORE INTO `record_status_option` (name, stage, is_public, is_initial, color, sort_order) VALUES
					('Active','active',1,1,'#2e7d32',10),('Trial','trial',1,0,'#1565c0',20),
					('Inactive','inactive',0,0,'#757575',30),('Rejected','rejected',0,0,'#c62828',40)",
				// keep any other status names already used on records (4.6 only listed 'Active' ones in subject lists)
				"INSERT IGNORE INTO `record_status_option` (name, stage, is_public, sort_order)
					SELECT DISTINCT TRIM(record_status), 'active', 0, 90 FROM location WHERE record_status IS NOT NULL AND TRIM(record_status) <> ''",
				"CREATE TABLE IF NOT EXISTS `workflow_transition` (
					`transition_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`from_status_id` INT UNSIGNED NULL DEFAULT NULL,
					`to_status_id` INT UNSIGNED NOT NULL,
					`label` VARCHAR(100) NOT NULL DEFAULT '',
					`role` VARCHAR(30) NOT NULL DEFAULT 'records',
					`require_comment` TINYINT(1) NOT NULL DEFAULT 0,
					`notify` TINYINT(1) NOT NULL DEFAULT 0,
					`sort_order` INT NOT NULL DEFAULT 0,
					PRIMARY KEY (`transition_id`),
					KEY `idx_wt_from` (`from_status_id`),
					CONSTRAINT `fk_wt_from` FOREIGN KEY (`from_status_id`) REFERENCES `record_status_option` (`status_id`) ON DELETE CASCADE,
					CONSTRAINT `fk_wt_to` FOREIGN KEY (`to_status_id`) REFERENCES `record_status_option` (`status_id`) ON DELETE CASCADE
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `record_field` (
					`field_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`label` VARCHAR(150) NOT NULL,
					`type` VARCHAR(20) NOT NULL DEFAULT 'text',
					`options` TEXT NULL,
					`help` VARCHAR(255) NOT NULL DEFAULT '',
					`required` TINYINT(1) NOT NULL DEFAULT 0,
					`is_public` TINYINT(1) NOT NULL DEFAULT 0,
					`currency` VARCHAR(3) NOT NULL DEFAULT 'INR',
					`sort_order` INT NOT NULL DEFAULT 0,
					`active` TINYINT(1) NOT NULL DEFAULT 1,
					PRIMARY KEY (`field_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `record_field_value` (
					`title_id` BIGINT(20) NOT NULL,
					`field_id` INT UNSIGNED NOT NULL,
					`value` TEXT NULL,
					PRIMARY KEY (`title_id`, `field_id`),
					KEY `idx_rfv_field` (`field_id`),
					CONSTRAINT `fk_rfv_title` FOREIGN KEY (`title_id`) REFERENCES `title` (`title_id`) ON DELETE CASCADE,
					CONSTRAINT `fk_rfv_field` FOREIGN KEY (`field_id`) REFERENCES `record_field` (`field_id`) ON DELETE CASCADE
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `workflow_rule` (
					`rule_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`name` VARCHAR(150) NOT NULL DEFAULT '',
					`status_id` INT UNSIGNED NOT NULL,
					`date_source` VARCHAR(40) NOT NULL,
					`offset_days` INT NOT NULL DEFAULT 0,
					`to_status_id` INT UNSIGNED NULL DEFAULT NULL,
					`notify` TINYINT(1) NOT NULL DEFAULT 1,
					`notify_emails` VARCHAR(500) NOT NULL DEFAULT '',
					`active` TINYINT(1) NOT NULL DEFAULT 1,
					PRIMARY KEY (`rule_id`),
					CONSTRAINT `fk_wr_status` FOREIGN KEY (`status_id`) REFERENCES `record_status_option` (`status_id`) ON DELETE CASCADE,
					CONSTRAINT `fk_wr_to` FOREIGN KEY (`to_status_id`) REFERENCES `record_status_option` (`status_id`) ON DELETE SET NULL
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `workflow_rule_log` (
					`rule_id` INT UNSIGNED NOT NULL,
					`title_id` BIGINT(20) NOT NULL,
					`fired_for` DATE NOT NULL,
					`fired_at` DATETIME NOT NULL,
					PRIMARY KEY (`rule_id`, `title_id`, `fired_for`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `workflow_history` (
					`history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`title_id` BIGINT(20) NOT NULL,
					`from_status` VARCHAR(100) NULL DEFAULT NULL,
					`to_status` VARCHAR(100) NOT NULL,
					`staff_id` INT NULL DEFAULT NULL,
					`via` VARCHAR(20) NOT NULL DEFAULT 'staff',
					`comment` TEXT NULL,
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`history_id`),
					KEY `idx_wh_title` (`title_id`, `created_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `resource_request` (
					`request_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`title_id` BIGINT(20) NULL DEFAULT NULL,
					`name` VARCHAR(150) NOT NULL,
					`email` VARCHAR(255) NOT NULL,
					`department` VARCHAR(150) NOT NULL DEFAULT '',
					`justification` TEXT NULL,
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`request_id`),
					KEY `idx_rr_title` (`title_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			),
		),

		'2026_10_14_stats_records' => array(
			'Usage reports: link clicks matched to e-resource records, faster date queries',
			array(
				"ALTER TABLE `stats` ADD COLUMN `title_id` BIGINT NULL DEFAULT NULL",
				"ALTER TABLE `stats` ADD INDEX `idx_stats_date` (`date`)",
				"ALTER TABLE `stats` ADD INDEX `idx_stats_title` (`title_id`)",
			),
		),

		'2026_10_15_guide_features' => array(
			'Guides: box show/hide dates, review reminders',
			array(
				"CREATE TABLE IF NOT EXISTS `pluslet_schedule` (
					`pluslet_id` BIGINT NOT NULL,
					`show_from` DATE NULL DEFAULT NULL,
					`hide_after` DATE NULL DEFAULT NULL,
					`updated_by` INT NULL DEFAULT NULL,
					`updated_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`pluslet_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
				"CREATE TABLE IF NOT EXISTS `guide_review` (
					`subject_id` BIGINT NOT NULL,
					`interval_months` INT NULL DEFAULT NULL,
					`last_reviewed` DATE NULL DEFAULT NULL,
					`reviewed_by` INT NULL DEFAULT NULL,
					`last_reminded` DATE NULL DEFAULT NULL,
					PRIMARY KEY (`subject_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			),
		),

		'2026_11_13_record_vendor' => array(
			'Records: Vendor / Publisher field',
			array(
				"ALTER TABLE `title` ADD COLUMN `vendor` VARCHAR(255) NULL DEFAULT NULL",
				"ALTER TABLE `title` ADD INDEX `idx_title_vendor` (`vendor`(191))",
			),
		),

		'2026_11_13_user_type_settings' => array(
			'User types managed in Record Settings: description, order, shown in the public staff directory',
			array(
				"ALTER TABLE `user_type` ADD COLUMN `description` VARCHAR(255) NOT NULL DEFAULT '', ADD COLUMN `public_directory` TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0",
				// SubjectsPlus always listed only user type 1 (Staff) in the public directory
				"UPDATE `user_type` SET public_directory = 1 WHERE user_type_id = 1",
				"UPDATE `user_type` SET sort_order = user_type_id * 10",
			),
		),

		'2026_11_13_audit_log' => array(
			'Admin audit log (who changed what, when)',
			array(
				"CREATE TABLE IF NOT EXISTS `audit_log` (
					`audit_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`created_at` DATETIME NOT NULL,
					`staff_id` INT NULL DEFAULT NULL,
					`staff_email` VARCHAR(255) NOT NULL DEFAULT '',
					`ip` VARCHAR(45) NOT NULL DEFAULT '',
					`action` VARCHAR(60) NOT NULL,
					`object_type` VARCHAR(40) NOT NULL DEFAULT '',
					`object_id` VARCHAR(64) NOT NULL DEFAULT '',
					`summary` VARCHAR(500) NOT NULL DEFAULT '',
					`details` TEXT NULL,
					PRIMARY KEY (`audit_id`),
					KEY `idx_audit_time` (`created_at`),
					KEY `idx_audit_staff` (`staff_id`, `created_at`),
					KEY `idx_audit_object` (`object_type`, `object_id`),
					KEY `idx_audit_action` (`action`, `created_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			),
		),

		'2026_11_13_api_clients' => array(
			'REST API: per-client keys, rate limits and usage counts',
			array(
				"CREATE TABLE IF NOT EXISTS `api_client` (
					`client_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`name` VARCHAR(150) NOT NULL,
					`key_prefix` VARCHAR(12) NOT NULL,
					`key_hash` CHAR(64) NOT NULL,
					`rate_limit` INT NOT NULL DEFAULT 0,
					`services` VARCHAR(255) NOT NULL DEFAULT '',
					`active` TINYINT(1) NOT NULL DEFAULT 1,
					`created_by` INT NULL DEFAULT NULL,
					`created_at` DATETIME NOT NULL,
					`last_used_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`client_id`),
					UNIQUE KEY `uq_api_key_hash` (`key_hash`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
				"CREATE TABLE IF NOT EXISTS `rate_limit` (
					`bucket` VARCHAR(120) NOT NULL,
					`window_start` INT UNSIGNED NOT NULL,
					`hits` INT UNSIGNED NOT NULL DEFAULT 0,
					PRIMARY KEY (`bucket`, `window_start`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
				"CREATE TABLE IF NOT EXISTS `api_usage` (
					`day` DATE NOT NULL,
					`client_id` INT UNSIGNED NOT NULL DEFAULT 0,
					`service` VARCHAR(30) NOT NULL,
					`status` SMALLINT NOT NULL DEFAULT 200,
					`hits` INT UNSIGNED NOT NULL DEFAULT 0,
					PRIMARY KEY (`day`, `client_id`, `service`, `status`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			),
		),

		'2026_11_13_link_check' => array(
			'Scheduled link checker results (guides and A-Z records)',
			array(
				"CREATE TABLE IF NOT EXISTS `link_check` (
					`url_hash` CHAR(40) NOT NULL,
					`url` TEXT NOT NULL,
					`status` SMALLINT NOT NULL DEFAULT 0,
					`result` VARCHAR(20) NOT NULL DEFAULT 'pending',
					`message` VARCHAR(255) NOT NULL DEFAULT '',
					`final_url` TEXT NULL,
					`fail_count` INT NOT NULL DEFAULT 0,
					`first_failed_at` DATETIME NULL DEFAULT NULL,
					`checked_at` DATETIME NULL DEFAULT NULL,
					`ignored` TINYINT(1) NOT NULL DEFAULT 0,
					PRIMARY KEY (`url_hash`),
					KEY `idx_lc_result` (`result`, `checked_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
				"CREATE TABLE IF NOT EXISTS `link_check_source` (
					`url_hash` CHAR(40) NOT NULL,
					`source_type` VARCHAR(10) NOT NULL,
					`source_id` BIGINT NOT NULL,
					`detail` VARCHAR(255) NOT NULL DEFAULT '',
					PRIMARY KEY (`url_hash`, `source_type`, `source_id`),
					KEY `idx_lcs_source` (`source_type`, `source_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			),
		),

		'2026_11_13_system_state' => array(
			'Key/value store for scheduled-task heartbeats and upgrade state',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_state` (
					`name` VARCHAR(100) NOT NULL,
					`value` TEXT NULL,
					`updated_at` DATETIME NOT NULL,
					PRIMARY KEY (`name`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			),
		),

		'2026_11_20_platform_core' => array(
			'4.8 platform: institution/theme settings, plugin registry',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_setting` (
					`setting_key` VARCHAR(100) NOT NULL,
					`setting_value` MEDIUMTEXT NULL,
					`updated_by` INT NULL DEFAULT NULL,
					`updated_at` DATETIME NOT NULL,
					PRIMARY KEY (`setting_key`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
				"CREATE TABLE IF NOT EXISTS `sp_plugin` (
					`slug` VARCHAR(64) NOT NULL,
					`version` VARCHAR(32) NOT NULL,
					`enabled` TINYINT(1) NOT NULL DEFAULT 0,
					`checksum` CHAR(64) NOT NULL DEFAULT '',
					`settings` MEDIUMTEXT NULL,
					`enabled_by` INT NULL DEFAULT NULL,
					`enabled_at` DATETIME NULL DEFAULT NULL,
					`updated_at` DATETIME NOT NULL,
					PRIMARY KEY (`slug`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),

		'2026_11_21_events_recycle_bin' => array(
			'Events (categories, locations, recurrence, scheduling, cancellation) and the recycle bin',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_event_category` (
					`category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`name` VARCHAR(100) NOT NULL,
					`slug` VARCHAR(110) NOT NULL,
					PRIMARY KEY (`category_id`),
					UNIQUE KEY `uq_event_category_slug` (`slug`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
				"CREATE TABLE IF NOT EXISTS `sp_event` (
					`event_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`title` VARCHAR(200) NOT NULL,
					`slug` VARCHAR(220) NOT NULL,
					`summary` VARCHAR(500) NOT NULL DEFAULT '',
					`description` MEDIUMTEXT NULL,
					`category_id` INT UNSIGNED NULL DEFAULT NULL,
					`starts_at` DATETIME NOT NULL,
					`ends_at` DATETIME NULL DEFAULT NULL,
					`all_day` TINYINT(1) NOT NULL DEFAULT 0,
					`location_type` VARCHAR(10) NOT NULL DEFAULT 'physical',
					`location_name` VARCHAR(200) NOT NULL DEFAULT '',
					`location_address` VARCHAR(500) NOT NULL DEFAULT '',
					`online_url` VARCHAR(1000) NOT NULL DEFAULT '',
					`registration_url` VARCHAR(1000) NOT NULL DEFAULT '',
					`speakers` VARCHAR(1000) NOT NULL DEFAULT '',
					`capacity` INT UNSIGNED NULL DEFAULT NULL,
					`status` VARCHAR(10) NOT NULL DEFAULT 'draft',
					`publish_at` DATETIME NULL DEFAULT NULL,
					`recurrence` VARCHAR(10) NOT NULL DEFAULT 'none',
					`recurrence_until` DATE NULL DEFAULT NULL,
					`cancellation_note` VARCHAR(500) NOT NULL DEFAULT '',
					`created_by` INT NULL DEFAULT NULL,
					`updated_by` INT NULL DEFAULT NULL,
					`created_at` DATETIME NOT NULL,
					`updated_at` DATETIME NOT NULL,
					`deleted_at` DATETIME NULL DEFAULT NULL,
					`deleted_by` INT NULL DEFAULT NULL,
					PRIMARY KEY (`event_id`),
					UNIQUE KEY `uq_event_slug` (`slug`),
					KEY `idx_event_public` (`deleted_at`, `status`, `starts_at`),
					KEY `idx_event_category` (`category_id`),
					CONSTRAINT `fk_event_category` FOREIGN KEY (`category_id`) REFERENCES `sp_event_category` (`category_id`) ON DELETE SET NULL
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),

		'2026_11_22_neutral_defaults' => array(
			'Neutral defaults: custom money fields no longer default to one currency',
			array( "ALTER TABLE `record_field` ALTER `currency` SET DEFAULT ''" ),
		),
		'2026_11_23_recycle_snapshots' => array(
			'Recycle bin for guides, records, FAQs, videos and TalkBack (deleted items are kept as snapshots)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_recycle_item` (
					`item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`type` VARCHAR(30) NOT NULL,
					`object_id` INT NOT NULL,
					`title` VARCHAR(255) NOT NULL DEFAULT '',
					`summary` VARCHAR(255) NOT NULL DEFAULT '',
					`snapshot` LONGTEXT NOT NULL,
					`deleted_at` DATETIME NOT NULL,
					`deleted_by` INT NULL DEFAULT NULL,
					PRIMARY KEY (`item_id`),
					KEY `idx_recycle_type_object` (`type`, `object_id`),
					KEY `idx_recycle_deleted_at` (`deleted_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2026_11_24_guide_versions' => array(
			'Version history of guide content (tabs, sections, boxes)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_guide_version` (
					`version_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`subject_id` INT NOT NULL,
					`created_at` DATETIME NOT NULL,
					`staff_id` INT NULL DEFAULT NULL,
					`note` VARCHAR(255) NOT NULL DEFAULT '',
					`summary` VARCHAR(255) NOT NULL DEFAULT '',
					`content_hash` CHAR(64) NOT NULL,
					`snapshot` LONGTEXT NOT NULL,
					PRIMARY KEY (`version_id`),
					KEY `idx_guide_version_subject` (`subject_id`, `version_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2026_12_10_password_reset' => array(
			'Self-service password reset: single-use links (only a hash of each link is stored)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_password_reset` (
					`reset_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`staff_id` INT NOT NULL,
					`token_hash` CHAR(64) NOT NULL,
					`created_at` DATETIME NOT NULL,
					`expires_at` DATETIME NOT NULL,
					`ip` VARCHAR(45) NOT NULL DEFAULT '',
					PRIMARY KEY (`reset_id`),
					UNIQUE KEY `uniq_password_reset_token` (`token_hash`),
					KEY `idx_password_reset_staff` (`staff_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2026_12_20_utf8mb4' => array(
			'Store all text as utf8mb4 (emoji and every other Unicode character) in tables created before 4.7',
			array( 'sp_migration_utf8mb4' ),
		),
		'2026_12_30_rank_best_bet' => array(
			'Databases: "Best for this subject" (best bets) chosen by librarians',
			array(
				"ALTER TABLE `rank` ADD COLUMN `best_bet` TINYINT(1) NOT NULL DEFAULT 0",
			),
		),
		'2026_12_31_two_factor' => array(
			'Two-factor sign-in for staff (authenticator app codes and recovery codes)',
			array(
				"ALTER TABLE `staff` ADD COLUMN `totp_secret` VARCHAR(255) NULL DEFAULT NULL, ADD COLUMN `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN `totp_last_step` BIGINT NOT NULL DEFAULT 0",
				"CREATE TABLE IF NOT EXISTS `sp_recovery_code` (
					`code_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`staff_id` INT NOT NULL,
					`code_hash` CHAR(64) NOT NULL,
					`created_at` DATETIME NOT NULL,
					`used_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`code_id`),
					KEY `idx_recovery_staff` (`staff_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_01_05_retired_themes' => array(
			'Themes: sites on a theme removed in 4.8.5 switch to Mosaic',
			array(
				"UPDATE `sp_setting` SET `setting_value` = '\"mosaic\"', `updated_at` = NOW() WHERE `setting_key` = 'theme.active' AND `setting_value` IN ('\"modern-academic\"', '\"minimal-professional\"', '\"contemporary-library\"', '\"dark\"', '\"high-contrast\"', '\"campus-mega\"', '\"health-sciences\"', '\"feature-hero\"', '\"navigator\"', '\"discovery\"', '\"directory\"', '\"bento\"')",
			),
		),
		'2027_01_06_collections' => array(
			'Guide collections: cover image, librarian, featured, published/draft and their own order',
			array(
				"ALTER TABLE `collection` ADD COLUMN `cover` VARCHAR(40) NOT NULL DEFAULT '', ADD COLUMN `featured` TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN `published` TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN `sort` INT NOT NULL DEFAULT 0, ADD COLUMN `staff_id` INT NULL DEFAULT NULL, ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL",
				"SET @sp_n := 0",
				"UPDATE `collection` SET `sort` = (@sp_n := @sp_n + 1) ORDER BY `title`",
				"ALTER TABLE `collection_subject` ADD KEY `idx_cs_collection` (`collection_id`, `sort`), ADD KEY `idx_cs_subject` (`subject_id`)",
			),
		),
		'2027_01_07_indexes' => array(
			'Indexes for the public pages: guides by status and type, guide addresses, the A–Z list, databases by subject',
			array(
				"ALTER TABLE `subject` ADD KEY `idx_subject_active_type` (`active`, `type`), ADD KEY `idx_subject_shortform` (`shortform`)",
				"ALTER TABLE `location` ADD KEY `idx_location_eres_display` (`eres_display`)",
				"ALTER TABLE `rank` ADD KEY `idx_rank_subject_active` (`subject_id`, `dbbysub_active`)",
			),
		),
		'2027_02_01_form_events' => array(
			'Public form protection: refused and held submissions (Admin → Security → Forms counts them)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_form_event` (
					`event_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`form` VARCHAR(20) NOT NULL,
					`verdict` VARCHAR(10) NOT NULL,
					`reason` VARCHAR(20) NOT NULL DEFAULT '',
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`event_id`),
					KEY `idx_form_event_created` (`created_at`, `form`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_02_02_primary_location' => array(
			'Databases: the main link of a record with several locations (the others are listed as "Also available")',
			array(
				"ALTER TABLE `title` ADD COLUMN `primary_location_id` BIGINT NULL DEFAULT NULL",
			),
		),
		'2027_03_01_feedback' => array(
			'"Was this helpful?" votes on FAQs (no personal data)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_feedback` (
					`feedback_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`item_type` VARCHAR(20) NOT NULL,
					`item_id` INT NOT NULL,
					`helpful` TINYINT(1) NOT NULL,
					`note` VARCHAR(500) NOT NULL DEFAULT '',
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`feedback_id`),
					KEY `idx_feedback_item` (`item_type`, `item_id`, `created_at`),
					KEY `idx_feedback_created` (`created_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_03_02_search_log' => array(
			'Searches that found little or nothing, counted per day (words only, no visitor data)',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_search_log` (
					`term` VARCHAR(100) NOT NULL,
					`day` DATE NOT NULL,
					`searches` INT UNSIGNED NOT NULL DEFAULT 0,
					`results` INT UNSIGNED NOT NULL DEFAULT 0,
					PRIMARY KEY (`term`, `day`),
					KEY `idx_search_log_day` (`day`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_04_01_reading_lists' => array(
			'Course reading lists (Koha, Alma/Leganto or CSV) with cached availability',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_reading_list` (
					`list_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`title` VARCHAR(200) NOT NULL,
					`course_code` VARCHAR(60) NOT NULL DEFAULT '',
					`term` VARCHAR(60) NOT NULL DEFAULT '',
					`instructor` VARCHAR(150) NOT NULL DEFAULT '',
					`source` VARCHAR(10) NOT NULL DEFAULT 'csv',
					`external_id` VARCHAR(100) NOT NULL DEFAULT '',
					`visible` TINYINT(1) NOT NULL DEFAULT 1,
					`created_by` INT NOT NULL DEFAULT 0,
					`updated_at` DATETIME NOT NULL,
					`synced_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`list_id`),
					KEY `idx_reading_list_course` (`course_code`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
				"CREATE TABLE IF NOT EXISTS `sp_reading_item` (
					`item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`list_id` INT UNSIGNED NOT NULL,
					`position` INT NOT NULL DEFAULT 0,
					`section` VARCHAR(150) NOT NULL DEFAULT '',
					`title` VARCHAR(500) NOT NULL,
					`author` VARCHAR(300) NOT NULL DEFAULT '',
					`year` VARCHAR(20) NOT NULL DEFAULT '',
					`isbn` VARCHAR(20) NOT NULL DEFAULT '',
					`record_id` VARCHAR(40) NOT NULL DEFAULT '',
					`url` VARCHAR(1000) NOT NULL DEFAULT '',
					`note` VARCHAR(500) NOT NULL DEFAULT '',
					`required` TINYINT(1) NOT NULL DEFAULT 0,
					`avail_status` VARCHAR(12) NOT NULL DEFAULT '',
					`avail_text` VARCHAR(200) NOT NULL DEFAULT '',
					`avail_checked_at` DATETIME NULL DEFAULT NULL,
					PRIMARY KEY (`item_id`),
					KEY `idx_reading_item_list` (`list_id`, `position`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_04_02_chat' => array(
			'"Ask a librarian" chat: conversations, messages and who is answering',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_chat_session` (
					`session_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`token_hash` CHAR(64) NOT NULL,
					`visitor_name` VARCHAR(60) NOT NULL DEFAULT '',
					`visitor_email` VARCHAR(254) NOT NULL DEFAULT '',
					`page` VARCHAR(300) NOT NULL DEFAULT '',
					`status` VARCHAR(10) NOT NULL DEFAULT 'waiting',
					`staff_id` INT NOT NULL DEFAULT 0,
					`created_at` DATETIME NOT NULL,
					`visitor_seen_at` DATETIME NOT NULL,
					`closed_at` DATETIME NULL DEFAULT NULL,
					`rating` TINYINT NOT NULL DEFAULT 0,
					PRIMARY KEY (`session_id`),
					KEY `idx_chat_session_status` (`status`, `created_at`),
					KEY `idx_chat_session_created` (`created_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
				"CREATE TABLE IF NOT EXISTS `sp_chat_message` (
					`message_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
					`session_id` INT UNSIGNED NOT NULL,
					`sender` VARCHAR(8) NOT NULL,
					`staff_id` INT NOT NULL DEFAULT 0,
					`body` TEXT NOT NULL,
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`message_id`),
					KEY `idx_chat_message_session` (`session_id`, `message_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
				"CREATE TABLE IF NOT EXISTS `sp_chat_agent` (
					`staff_id` INT NOT NULL,
					`available` TINYINT(1) NOT NULL DEFAULT 0,
					`seen_at` DATETIME NOT NULL,
					PRIMARY KEY (`staff_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_05_01_sso_groups' => array(
			'Single sign-on groups mapped to SubjectsPlus permissions',
			array(
				"CREATE TABLE IF NOT EXISTS `sp_sso_group` (
					`map_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
					`provider` VARCHAR(40) NOT NULL DEFAULT '*',
					`group_value` VARCHAR(255) NOT NULL,
					`perms` VARCHAR(500) NOT NULL DEFAULT '',
					`note` VARCHAR(200) NOT NULL DEFAULT '',
					`created_at` DATETIME NOT NULL,
					PRIMARY KEY (`map_id`),
					KEY `idx_sso_group_value` (`group_value`(100))
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			),
		),
		'2027_05_02_link_alerts' => array(
			'Database link-status alerts: when a broken link was reported',
			array(
				"ALTER TABLE `link_check` ADD COLUMN `alerted_at` DATETIME NULL DEFAULT NULL",
			),
		),
	);
	return $migrations;
}

/**
 * Expand a migration's steps into SQL: plain strings are used as they are; a step that names a
 * function (sp_migration_*) is called with the connection and returns the statements needed for
 * this particular database (an empty list when nothing is needed).
 */
function sp_migrate_expand( PDO $pdo, array $steps ) {
	$out = array();
	foreach ( $steps as $step ) {
		if ( is_string( $step ) && strncmp( $step, 'sp_migration_', 13 ) === 0 && function_exists( $step ) ) {
			foreach ( (array) call_user_func( $step, $pdo ) as $sql ) {
				$out[] = $sql;
			}
		} else {
			$out[] = $step;
		}
	}

	return $out;
}

/**
 * Converts every table (and column) that is not yet utf8mb4_unicode_ci to it, so every text column
 * shares one character set and one collation (mixed collations break joins and comparisons). Indexes that would pass
 * InnoDB's 3072-byte key limit at 4 bytes per character (the old multi-column search indexes)
 * are rebuilt with shorter prefixes first. Foreign-key checks are off while the columns on both
 * sides of a key change; they are switched back on at the end.
 */
function sp_migration_utf8mb4( PDO $pdo ) {
	$tables = $pdo->query( "SELECT table_name FROM information_schema.tables
		WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
		AND ( table_collation IS NULL OR table_collation <> 'utf8mb4_unicode_ci'
			OR table_name IN ( SELECT DISTINCT table_name FROM information_schema.columns
				WHERE table_schema = DATABASE() AND collation_name IS NOT NULL AND collation_name <> 'utf8mb4_unicode_ci' ) )
		ORDER BY table_name" )->fetchAll( PDO::FETCH_COLUMN );
	if ( ! $tables ) {
		return array();
	}

	// old tables can carry '0000-00-00' defaults, which strict modes refuse to copy during the rebuild
	$sql = array(
		'SET @sp_utf8mb4_mode = @@SESSION.sql_mode',
		"SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_IN_DATE', ''), 'NO_ZERO_DATE', '')",
		'SET FOREIGN_KEY_CHECKS = 0',
	);
	foreach ( $tables as $table ) {
		$q = $pdo->prepare( "SELECT s.index_name, s.non_unique, s.seq_in_index, s.column_name, s.sub_part, s.index_type,
				c.character_maximum_length, c.data_type
			FROM information_schema.statistics s
			JOIN information_schema.columns c ON c.table_schema = s.table_schema AND c.table_name = s.table_name AND c.column_name = s.column_name
			WHERE s.table_schema = DATABASE() AND s.table_name = ? ORDER BY s.index_name, s.seq_in_index" );
		$q->execute( array( $table ) );
		$indexes = array();
		foreach ( $q->fetchAll( PDO::FETCH_ASSOC ) as $r ) {
			$r = array_change_key_case( $r, CASE_LOWER );
			$indexes[ $r['index_name'] ][] = $r;
		}
		foreach ( $indexes as $name => $cols ) {
			if ( $name === 'PRIMARY' || $cols[0]['index_type'] !== 'BTREE' ) {
				continue;
			}
			$bytes = 0;
			$text  = 0;
			foreach ( $cols as $c ) {
				if ( $c['character_maximum_length'] === null ) {
					$bytes += 8;
					continue;
				}
				$len    = $c['sub_part'] !== null ? (int) $c['sub_part'] : (int) $c['character_maximum_length'];
				$bytes += $len * 4;
				$text++;
			}
			if ( $bytes <= 3072 ) {
				continue;
			}
			if ( (int) $cols[0]['non_unique'] === 0 ) {
				throw new RuntimeException( "Unique index $table.$name would be longer than 3072 bytes in utf8mb4; shorten it by hand, then run the update again." );
			}
			// share the space between the text columns (191 characters at most each, like WordPress)
			$per   = max( 32, min( 191, intdiv( 3000 - 8 * ( count( $cols ) - $text ), 4 * max( 1, $text ) ) ) );
			$parts = array();
			foreach ( $cols as $c ) {
				$part = '`' . str_replace( '`', '``', $c['column_name'] ) . '`';
				if ( $c['character_maximum_length'] !== null ) {
					$len   = $c['sub_part'] !== null ? (int) $c['sub_part'] : (int) $c['character_maximum_length'];
					$part .= $len > $per ? "($per)" : ( $c['sub_part'] !== null ? '(' . (int) $c['sub_part'] . ')' : '' );
				}
				$parts[] = $part;
			}
			$sql[] = 'ALTER TABLE `' . $table . '` DROP INDEX `' . $name . '`, ADD INDEX `' . $name . '` (' . implode( ', ', $parts ) . ')';
		}
		$sql[] = 'ALTER TABLE `' . $table . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
	}
	$sql[] = 'SET FOREIGN_KEY_CHECKS = 1';
	$sql[] = 'SET SESSION sql_mode = @sp_utf8mb4_mode';

	return $sql;
}

/** Live column facts: lower(table) => column => [type, nullable, extra]. */
function sp_migrate_columns( PDO $pdo ) {
	$out = array();
	foreach ( $pdo->query( "SELECT LOWER(table_name), column_name, LOWER(column_type), is_nullable, LOWER(extra)
		FROM information_schema.columns WHERE table_schema = DATABASE()" )->fetchAll( PDO::FETCH_NUM ) as $r ) {
		$out[ $r[0] ][ $r[1] ] = array( 'type' => $r[2], 'nullable' => $r[3] === 'YES', 'extra' => $r[4] );
	}

	return $out;
}

/** Statements that bring an upstream 4.0 – 4.5 schema to the 4.6 layout (see the migration above). */
function sp_migration_upstream_alignment( PDO $pdo ) {
	$cols = sp_migrate_columns( $pdo );
	$sql  = array();
	$add  = array(
		// table => column => definition (4.6 installer)
		'title'         => array( 'internal_notes' => 'MEDIUMTEXT NULL DEFAULT NULL' ),
		'rank'          => array( 'dbbysub_active' => "TINYINT(1) NULL DEFAULT '1'" ),
		'location'      => array( 'record_status' => 'VARCHAR(255) NULL DEFAULT NULL', 'trial_start' => 'DATE NULL DEFAULT NULL', 'trial_end' => 'DATE NULL DEFAULT NULL' ),
		'subject'       => array( 'course_code' => 'VARCHAR(45) NULL DEFAULT NULL', 'instructor' => 'VARCHAR(255) NULL DEFAULT NULL' ),
		'staff_subject' => array( 'staff_guide_order' => "INT(11) NULL DEFAULT '0'" ),
		'stats'         => array( 'link_title' => 'VARCHAR(200) NULL DEFAULT NULL', 'in_tab' => 'VARCHAR(200) NULL DEFAULT NULL', 'in_pluslet' => 'VARCHAR(200) NULL DEFAULT NULL' ),
	);
	foreach ( $add as $table => $columns ) {
		if ( ! isset( $cols[ $table ] ) ) {
			continue;
		}
		$parts = array();
		foreach ( $columns as $c => $def ) {
			if ( ! isset( $cols[ $table ][ $c ] ) ) {
				$parts[] = "ADD COLUMN `$c` $def";
			}
		}
		if ( $parts ) {
			$sql[] = "ALTER TABLE `$table` " . implode( ', ', $parts );
		}
	}
	if ( isset( $cols['location']['location'] ) && strpos( $cols['location']['location']['type'], 'varchar' ) === 0 ) {
		$sql[] = 'ALTER TABLE `location` MODIFY `location` TEXT NULL DEFAULT NULL';
	}
	// 4.6 widened these keys to BIGINT. Every definition keeps NOT NULL: they are primary-key
	// (or foreign-key) columns. Foreign keys between them are checked again once all are widened.
	$widen = array(
		'pluslet'            => array( 'pluslet_id' => 'BIGINT(20) NOT NULL AUTO_INCREMENT' ),
		'tab'                => array( 'tab_id' => 'BIGINT(20) NOT NULL AUTO_INCREMENT' ),
		'section'            => array( 'section_id' => 'BIGINT(20) NOT NULL AUTO_INCREMENT', 'tab_id' => 'BIGINT(20) NOT NULL' ),
		'pluslet_section'    => array( 'pluslet_id' => "BIGINT(20) NOT NULL DEFAULT '0'", 'section_id' => 'BIGINT(20) NOT NULL' ),
		'collection_subject' => array( 'subject_id' => 'BIGINT(20) NOT NULL' ),
	);
	$widenSql = array();
	foreach ( $widen as $table => $columns ) {
		$parts = array();
		foreach ( $columns as $c => $def ) {
			if ( isset( $cols[ $table ][ $c ] ) && strpos( $cols[ $table ][ $c ]['type'], 'bigint' ) !== 0 ) {
				$parts[] = "MODIFY `$c` $def";
			}
		}
		if ( $parts ) {
			$widenSql[] = "ALTER TABLE `$table` " . implode( ', ', $parts );
		}
	}
	if ( isset( $cols['collection_subject']['sort'] ) && $cols['collection_subject']['sort']['nullable'] === false ) {
		$sql[] = "ALTER TABLE `collection_subject` MODIFY `sort` INT(11) NULL DEFAULT '0'";
	}
	// MySQL (3780) and MariaDB (1833) refuse to change the type of a column used in a foreign key,
	// even with foreign_key_checks off. Drop the foreign keys that involve a widened column, widen,
	// then add the foreign keys back. The keys SubjectsPlus itself defines are restored from the
	// definitions below whenever they are missing, so a run that stopped half-way is repaired by the
	// next run; any other foreign key found on these columns is restored from its live definition.
	$pinned = array(
		'fk_section_tab'   => array( 'section', 'tab_id', 'tab', 'tab_id', 'CASCADE', 'CASCADE' ),
		'fk_pt_section_id' => array( 'pluslet_section', 'section_id', 'section', 'section_id', 'CASCADE', 'CASCADE' ),
	);
	$liveFks = array();
	foreach ( $pdo->query( "SELECT k.constraint_name, LOWER(k.table_name), k.column_name, LOWER(k.referenced_table_name), k.referenced_column_name,
			r.delete_rule, r.update_rule
		FROM information_schema.key_column_usage k
		JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name
		WHERE k.table_schema = DATABASE() AND k.referenced_table_name IS NOT NULL" )->fetchAll( PDO::FETCH_NUM ) as $r ) {
		$liveFks[ $r[0] ] = array( $r[1], $r[2], $r[3], $r[4], $r[5], $r[6] );
	}
	if ( $widenSql ) {
		$touched = array();
		foreach ( $widen as $table => $columns ) {
			foreach ( $columns as $c => $def ) {
				$touched[ "$table.$c" ] = true;
			}
		}
		$dropped = array();
		foreach ( $liveFks as $name => $fk ) {
			if ( isset( $touched[ $fk[0] . '.' . $fk[1] ] ) || isset( $touched[ $fk[2] . '.' . $fk[3] ] ) ) {
				$sql[]            = "ALTER TABLE `{$fk[0]}` DROP FOREIGN KEY `$name`";
				$dropped[ $name ] = $fk;
			}
		}
		foreach ( $widenSql as $w ) {
			$sql[] = $w;
		}
		foreach ( $dropped as $name => $fk ) {
			if ( ! isset( $pinned[ $name ] ) ) {
				$sql[] = "ALTER TABLE `{$fk[0]}` ADD CONSTRAINT `$name` FOREIGN KEY (`{$fk[1]}`) REFERENCES `{$fk[2]}` (`{$fk[3]}`) ON DELETE {$fk[4]} ON UPDATE {$fk[5]}";
			}
		}
	}
	foreach ( $pinned as $name => $fk ) {
		$missing = ! isset( $liveFks[ $name ] ) || ( $widenSql && isset( $dropped[ $name ] ) );
		if ( $missing && isset( $cols[ $fk[0] ][ $fk[1] ], $cols[ $fk[2] ][ $fk[3] ] ) ) {
			$sql[] = "ALTER TABLE `{$fk[0]}` ADD CONSTRAINT `$name` FOREIGN KEY (`{$fk[1]}`) REFERENCES `{$fk[2]}` (`{$fk[3]}`) ON DELETE {$fk[4]} ON UPDATE {$fk[5]}";
		}
	}

	return $sql;
}

/** Opens a PDO connection from the values in config.php (exceptions on). */
function sp_migrate_connect( $hname, $uname, $pword, $dbName_SPlus, $db_port = '', $db_cert_path = '' ) {
	$port = ( $db_port !== '' && $db_port !== null ) ? $db_port : '3306';
	$dsn  = 'mysql:dbname=' . $dbName_SPlus . ';host=' . $hname . ';port=' . $port . ';charset=utf8mb4';
	$opts = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION );
	if ( ! empty( $db_cert_path ) ) {
		$opts[ PDO::MYSQL_ATTR_SSL_CA ] = $db_cert_path;
	}
	return new PDO( $dsn, $uname, $pword, $opts );
}

/** id => applied_at (or null when pending), in order. */
function sp_migrate_status( PDO $pdo ) {
	$pdo->exec( "CREATE TABLE IF NOT EXISTS `jgu_schema_migration` (
		`id` VARCHAR(191) NOT NULL PRIMARY KEY,
		`description` VARCHAR(255) NOT NULL,
		`applied_at` DATETIME NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8" );
	$applied = $pdo->query( 'SELECT id, applied_at FROM jgu_schema_migration' )->fetchAll( PDO::FETCH_KEY_PAIR );
	$out = array();
	foreach ( sp_migrations() as $id => $m ) {
		$out[ $id ] = array( 'description' => $m[0], 'applied_at' => isset( $applied[ $id ] ) ? $applied[ $id ] : null );
	}
	return $out;
}

/** Number of migrations not yet applied (0 if the check itself fails). */
function sp_migrate_pending_count( PDO $pdo ) {
	try {
		$n = 0;
		foreach ( sp_migrate_status( $pdo ) as $s ) {
			if ( $s['applied_at'] === null ) {
				$n++;
			}
		}
		return $n;
	} catch ( Exception $e ) {
		return 0;
	}
}

/**
 * Applies pending migrations. $log receives progress lines. Returns the number applied.
 * Throws on the first real error (after logging it); earlier migrations stay applied.
 */
function sp_migrate_apply( PDO $pdo, $log ) {
	// "already done" errors: duplicate column / key / table / foreign key / unknown key to drop
	$already = array( 1050, 1060, 1061, 1826, 1091 );
	$count   = 0;
	$status  = sp_migrate_status( $pdo );
	foreach ( sp_migrations() as $id => $m ) {
		if ( $status[ $id ]['applied_at'] !== null ) {
			continue;
		}
		call_user_func( $log, "Applying $id: {$m[0]} ..." );
		// MySQL DDL auto-commits, so each statement is applied individually; the migration
		// is only recorded once all of its statements have succeeded.
		$statements = sp_migrate_expand( $pdo, $m[1] );
		if ( function_exists( 'sp_schema_nullable_pk_problems' ) ) {
			$pkProblems = sp_schema_nullable_pk_problems( $pdo, $statements );
			if ( $pkProblems ) {
				foreach ( $pkProblems as $p ) {
					call_user_func( $log, "  REFUSED: $p" );
				}
				throw new RuntimeException( "Migration $id would make a primary-key column nullable; nothing was changed." );
			}
		}
		foreach ( $statements as $sql ) {
			try {
				$pdo->exec( $sql );
			} catch ( PDOException $e ) {
				$code = isset( $e->errorInfo[1] ) ? (int) $e->errorInfo[1] : 0;
				if ( in_array( $code, $already, true ) ) {
					call_user_func( $log, "  (already in place, skipped: " . $e->errorInfo[2] . ")" );
					continue;
				}
				call_user_func( $log, "  FAILED: " . $e->getMessage() );
				throw $e;
			}
		}
		$stmt = $pdo->prepare( 'INSERT INTO jgu_schema_migration (id, description, applied_at) VALUES (?, ?, NOW())' );
		$stmt->execute( array( $id, $m[0] ) );
		call_user_func( $log, "  done" );
		$count++;
	}
	return $count;
}
