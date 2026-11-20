# Physical database reference

Base schema: samaritan_laravel.sql. Apply the dated alignment migration after importing the base. These are physical names; the chapter diagrams remain conceptual.


## account_lockouts

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| locked_until | datetime NOT NULL |
| reason | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'too_many_failed_logins' |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## addresses

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| owner_type | enum('user','member','beneficiary') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| owner_id | int unsigned NOT NULL |
| address_type | enum('home','work','billing','permanent') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'home' |
| street | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| barangay | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| city | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| province | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| region | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| zip_code | varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| is_primary | tinyint(1) DEFAULT '1' |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## agent_remittances

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| reference_code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| agent_id | int unsigned NOT NULL |
| payment_count | smallint unsigned NOT NULL DEFAULT '0' |
| total_collected | decimal(12,2) NOT NULL DEFAULT '0.00' |
| total_incentive | decimal(12,2) NOT NULL DEFAULT '0.00' |
| net_to_remit | decimal(12,2) NOT NULL DEFAULT '0.00' |
| payment_method | enum('paymongo_gcash','paymongo_card','gcash','bank_transfer','cash') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'paymongo_gcash' |
| paymongo_session_id | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| paymongo_checkout_url | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| online_reference | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| status | enum('draft','pending_payment','submitted','verified','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft' |
| submitted_at | datetime DEFAULT NULL |
| verified_by | int unsigned DEFAULT NULL |
| verified_at | datetime DEFAULT NULL |
| rejection_reason | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |
| branch_manager_id | int DEFAULT NULL |
| manager_remittance_id | int DEFAULT NULL |

## ai_agent_actions

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| task_id | bigint unsigned NOT NULL |
| requested_by | int unsigned NOT NULL |
| requested_role | varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| tool_name | varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| summary | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| input_json | json NOT NULL |
| result_json | json DEFAULT NULL |
| status | enum('proposed','approved','rejected','executed','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'proposed' |
| approved_by | int unsigned DEFAULT NULL |
| decision_note | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| decided_at | timestamp NULL DEFAULT NULL |
| created_at | timestamp NULL DEFAULT NULL |
| updated_at | timestamp NULL DEFAULT NULL |

## ai_agent_tasks

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned NOT NULL |
| conversation_id | bigint unsigned DEFAULT NULL |
| message_id | bigint unsigned DEFAULT NULL |
| goal | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| status | enum('running','waiting','done','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'running' |
| created_at | timestamp NULL DEFAULT NULL |
| updated_at | timestamp NULL DEFAULT NULL |

## ai_knowledge_articles

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| title | varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| category | enum('plan','policy','faq','service') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| body | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| is_public | tinyint(1) NOT NULL DEFAULT '1' |
| updated_by | int unsigned DEFAULT NULL |
| created_at | timestamp NULL DEFAULT NULL |
| updated_at | timestamp NULL DEFAULT NULL |

## assistance_requests

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| reference_code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| member_id | int unsigned NOT NULL |
| type_id | int unsigned NOT NULL |
| amount_requested | decimal(10,2) NOT NULL |
| amount_approved | decimal(10,2) DEFAULT NULL |
| status | enum('pending','approved','rejected','paid') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' |
| request_year | smallint unsigned NOT NULL |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| attachment_path | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| rejection_reason | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| source | enum('birthday_auto','member_request','staff_create') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member_request' |
| processed_by | int unsigned DEFAULT NULL |
| processed_at | datetime DEFAULT NULL |
| paid_at | datetime DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## assistance_types

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| name | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| default_amount | decimal(10,2) NOT NULL |
| per_year_limit | tinyint unsigned NOT NULL DEFAULT '1' |
| requires_attachment | tinyint(1) NOT NULL DEFAULT '0' |
| description | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| is_active | tinyint(1) NOT NULL DEFAULT '1' |
| display_order | smallint NOT NULL DEFAULT '0' |
| updated_by | int unsigned DEFAULT NULL |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## audit_logs

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned DEFAULT NULL |
| user_email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| user_role | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| action | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| table_name | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| record_id | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| old_values | longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin |
| new_values | longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin |
| ip_address | varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| user_agent | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## beneficiaries

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| full_name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| relationship | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_phone | varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| share_percentage | decimal(5,2) DEFAULT '100.00' |
| is_primary | tinyint(1) DEFAULT '0' |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## branches

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| name | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| address | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| city | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| province | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_phone | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_person | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| is_active | tinyint(1) NOT NULL DEFAULT '1' |
| display_order | smallint NOT NULL DEFAULT '0' |
| created_by | int unsigned DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## certificates

| Column | Base definition |
|---|---|
| id | int NOT NULL AUTO_INCREMENT |
| member_id | int NOT NULL |
| certificate_no | varchar(40) NOT NULL |
| token | varchar(64) NOT NULL |
| issued_by | int DEFAULT NULL |
| issued_at | datetime NOT NULL |

## chat_conversations

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned DEFAULT NULL |
| session_id | char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| channel | enum('member','staff','public') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| mode | enum('ai','waiting','human') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ai' |
| branch_id | int unsigned DEFAULT NULL |
| title | varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| handed_off_to | int unsigned DEFAULT NULL |
| started_at | timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP |
| last_message_at | timestamp NULL DEFAULT NULL |
| handoff_requested_at | timestamp NULL DEFAULT NULL |

## chat_messages

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| conversation_id | bigint unsigned NOT NULL |
| role | enum('user','assistant','tool','staff','system') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| sender_name | varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| content | mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| flagged | tinyint(1) NOT NULL DEFAULT '0' |
| created_at | timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP |

## claims

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| claim_type | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'death_benefit' |
| deceased_name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| date_of_death | date DEFAULT NULL |
| source_type | enum('claim','assistance') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'claim' |
| assistance_request_id | int unsigned DEFAULT NULL |
| reference_code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| attachment_path | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| attachment_name | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| attachment_mime | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| rejection_reason | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| amount_requested | decimal(10,2) DEFAULT NULL |
| amount_approved | decimal(10,2) DEFAULT NULL |
| status | enum('pending','under_review','approved','rejected','paid') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending' |
| submitted_at | datetime DEFAULT CURRENT_TIMESTAMP |
| processed_at | datetime DEFAULT NULL |
| paid_at | datetime DEFAULT NULL |
| processed_by | int unsigned DEFAULT NULL |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| admin_notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |
| filed_by | int DEFAULT NULL |
| reviewed_by | int DEFAULT NULL |
| reviewed_at | datetime DEFAULT NULL |
| review_note | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| released_by | int DEFAULT NULL |

## due_reminders_sent

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| schedule_id | int unsigned NOT NULL |
| reminder_type | enum('month_before','week_before','three_days','one_day','overdue') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| sent_at | datetime DEFAULT CURRENT_TIMESTAMP |

## email_log

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| to_email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| subject | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| template | varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| status | enum('queued','sent','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'queued' |
| sent_at | datetime DEFAULT NULL |
| error_message | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| related_member_id | int unsigned DEFAULT NULL |
| related_payment_id | int unsigned DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## login_attempts

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| ip_address | varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| success | tinyint(1) NOT NULL DEFAULT '0' |
| attempted_at | datetime DEFAULT CURRENT_TIMESTAMP |

## manager_remittances

| Column | Base definition |
|---|---|
| id | int NOT NULL AUTO_INCREMENT |
| manager_id | int NOT NULL |
| reference_code | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| payment_method | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bank_transfer' |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| remittance_count | int NOT NULL DEFAULT '0' |
| total_collected | decimal(12,2) NOT NULL DEFAULT '0.00' |
| total_incentive | decimal(12,2) NOT NULL DEFAULT '0.00' |
| net_to_remit | decimal(12,2) NOT NULL DEFAULT '0.00' |
| status | enum('submitted','verified','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'submitted' |
| verified_by | int DEFAULT NULL |
| verified_at | datetime DEFAULT NULL |
| rejection_reason | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| created_at | datetime NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## member_id_counters

| Column | Base definition |
|---|---|
| branch_key | varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| year | smallint unsigned NOT NULL |
| seq | int unsigned NOT NULL DEFAULT '0' |

## member_penalties

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| amount | decimal(10,2) NOT NULL |
| reason | varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '3_months_delayed' |
| months_overdue | smallint unsigned DEFAULT '0' |
| applied_at | datetime DEFAULT CURRENT_TIMESTAMP |
| applied_by | int unsigned DEFAULT NULL |
| cleared_at | datetime DEFAULT NULL |
| cleared_payment_id | int unsigned DEFAULT NULL |
| notes | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |

## member_personal_info

| Column | Base definition |
|---|---|
| member_id | int unsigned NOT NULL |
| date_of_birth | date DEFAULT NULL |
| age | tinyint unsigned DEFAULT NULL |
| gender | enum('male','female','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| civil_status | enum('single','married','widowed','separated','divorced') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| occupation | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| education | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| religion | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| nationality | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Filipino' |

## members

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned NOT NULL |
| plan_id | int unsigned NOT NULL |
| agent_id | int unsigned DEFAULT NULL |
| membership_number | varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| area | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| branch_id | int unsigned DEFAULT NULL |
| package_label | varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| status | enum('active','inactive','suspended','fully_paid','transferred','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active' |
| enrollment_date | date NOT NULL |
| start_date | date NOT NULL |
| monthly_amount | decimal(10,2) NOT NULL |
| custom_monthly_amount | decimal(10,2) DEFAULT NULL |
| duration_months | smallint unsigned NOT NULL |
| months_paid | smallint unsigned DEFAULT '0' |
| total_amount | decimal(12,2) NOT NULL |
| total_paid | decimal(12,2) DEFAULT '0.00' |
| balance | decimal(12,2) NOT NULL |
| penalty_amount | decimal(10,2) NOT NULL DEFAULT '0.00' |
| activation_fee_due | decimal(10,2) NOT NULL DEFAULT '0.00' |
| penalty_applied_at | datetime DEFAULT NULL |
| inactive_since | datetime DEFAULT NULL |
| next_due_date | date DEFAULT NULL |
| signature_data_url | mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |
| is_walk_in | tinyint(1) NOT NULL DEFAULT '0' |
| manager_id | int unsigned DEFAULT NULL |
| birthday_notified_year | smallint unsigned DEFAULT NULL |

## migrations

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| migration | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| batch | int NOT NULL |

## notifications

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| type | varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| title | varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| message | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| target_role_id | tinyint unsigned DEFAULT NULL |
| target_user_id | int unsigned DEFAULT NULL |
| related_table | varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| related_id | int unsigned DEFAULT NULL |
| is_read | tinyint(1) DEFAULT '0' |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## payment_methods

| Column | Base definition |
|---|---|
| id | tinyint unsigned NOT NULL AUTO_INCREMENT |
| code | varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| name | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| requires_proof | tinyint(1) DEFAULT '0' |
| requires_verification | tinyint(1) DEFAULT '0' |
| is_active | tinyint(1) DEFAULT '1' |

## payment_proofs

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| payment_id | int unsigned NOT NULL |
| file_path | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| file_name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| mime_type | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| uploaded_at | datetime DEFAULT CURRENT_TIMESTAMP |

## payment_reminders

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| user_id | int unsigned NOT NULL |
| remind_on | date NOT NULL |
| note | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| agent_action_id | bigint unsigned DEFAULT NULL |
| sent_at | timestamp NULL DEFAULT NULL |
| created_at | timestamp NULL DEFAULT NULL |
| updated_at | timestamp NULL DEFAULT NULL |

## payment_schedules

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| month_number | smallint unsigned NOT NULL |
| due_date | date NOT NULL |
| expected_amount | decimal(10,2) NOT NULL |
| paid_amount | decimal(10,2) DEFAULT '0.00' |
| status | enum('pending','paid','partial','overdue','waived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending' |
| payment_id | int unsigned DEFAULT NULL |
| paid_at | datetime DEFAULT NULL |

## payments

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| amount | decimal(10,2) NOT NULL |
| payment_method_id | tinyint unsigned NOT NULL |
| status | enum('pending','awaiting_verification','paid','failed','cancelled','refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending' |
| reference_number | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| transaction_id | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| receipt_number | varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| payment_date | datetime DEFAULT NULL |
| due_date | date DEFAULT NULL |
| paymongo_session_id | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| created_by | int unsigned DEFAULT NULL |
| verified_by | int unsigned DEFAULT NULL |
| verified_at | datetime DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |
| incentive_amount | decimal(10,2) NOT NULL DEFAULT '0.00' |
| remittance_id | int unsigned DEFAULT NULL |
| is_ledger_import | tinyint(1) NOT NULL DEFAULT '0' |

## personal_access_tokens

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| tokenable_type | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| tokenable_id | bigint unsigned NOT NULL |
| name | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| token | varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| abilities | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| last_used_at | timestamp NULL DEFAULT NULL |
| expires_at | timestamp NULL DEFAULT NULL |
| created_at | timestamp NULL DEFAULT NULL |
| updated_at | timestamp NULL DEFAULT NULL |

## plan_features

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| plan_id | int unsigned NOT NULL |
| feature | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| display_order | smallint DEFAULT '0' |

## plan_incentives

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| plan_id | int unsigned NOT NULL |
| incentive_type | enum('percent','fixed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'percent' |
| incentive_value | decimal(10,2) NOT NULL DEFAULT '0.00' |
| applies_to | enum('per_payment','per_enrollment') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'per_payment' |
| notes | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| updated_by | int unsigned DEFAULT NULL |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## plan_transfers

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| from_user_id | int unsigned DEFAULT NULL |
| to_user_id | int unsigned NOT NULL |
| reason | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| status | enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'approved' |
| transferred_by | int unsigned DEFAULT NULL |
| transferred_at | datetime DEFAULT CURRENT_TIMESTAMP |

## plans

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| slug | varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| description | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| monthly_amount | decimal(10,2) NOT NULL |
| duration_months | smallint unsigned NOT NULL DEFAULT '60' |
| burial_assistance_min | decimal(10,2) DEFAULT '0.00' |
| burial_assistance_max | decimal(10,2) DEFAULT '0.00' |
| is_customizable | tinyint(1) DEFAULT '0' |
| is_senior_promo | tinyint(1) DEFAULT '0' |
| image_url | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| image_path | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| display_order | smallint DEFAULT '0' |
| status | enum('active','inactive','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active' |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## roles

| Column | Base definition |
|---|---|
| id | tinyint unsigned NOT NULL AUTO_INCREMENT |
| code | varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| name | varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| level | tinyint NOT NULL DEFAULT '1' |
| description | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |

## schedules

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| member_id | int unsigned NOT NULL |
| driver_id | int unsigned DEFAULT NULL |
| service_type | enum('pickup','wake','funeral','burial','delivery') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'funeral' |
| scheduled_date | datetime NOT NULL |
| location | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_person | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| contact_phone | varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| status | enum('scheduled','in_progress','completed','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'scheduled' |
| notes | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| completed_at | datetime DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## secondary_accounts

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned NOT NULL |
| email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| password_hash | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| full_name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| phone | varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| relationship | varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| has_access | tinyint(1) NOT NULL DEFAULT '0' |
| granted_at | datetime DEFAULT NULL |
| granted_by | int unsigned DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## sessions

| Column | Base definition |
|---|---|
| id | bigint unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned NOT NULL |
| token_hash | varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| is_secondary | tinyint(1) DEFAULT '0' |
| ip_address | varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| user_agent | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| expires_at | datetime NOT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |

## system_settings

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| setting_key | varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| setting_value | text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci |
| setting_type | enum('string','number','boolean','json') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'string' |
| description | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| updated_by | int unsigned DEFAULT NULL |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |

## user_phones

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| user_id | int unsigned NOT NULL |
| phone | varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| label | varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'mobile' |
| is_primary | tinyint(1) DEFAULT '0' |

## users

| Column | Base definition |
|---|---|
| id | int unsigned NOT NULL AUTO_INCREMENT |
| role_id | tinyint unsigned NOT NULL DEFAULT '5' |
| branch_id | int unsigned DEFAULT NULL |
| email | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| password_hash | varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL |
| first_name | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| last_name | varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| full_name | varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |
| is_active | tinyint(1) NOT NULL DEFAULT '1' |
| last_login_at | datetime DEFAULT NULL |
| created_at | datetime DEFAULT CURRENT_TIMESTAMP |
| updated_at | datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP |
| avatar_path | varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL |

## Alignment migration extensions

- users: auth_version invalidates prior JWTs after account changes.
- branches: manager_id references users.
- sessions: last_active_at stores the heartbeat; token_hash identifies the JWT without storing it.
- schedules: claim_id references claims; pickup_venue distinguishes the pickup from the service location.
- beneficiaries: user_id can link the named beneficiary to their member account.
- plan_transfers: beneficiary_id, decision_reason, requested_at, decided_at extend existing from/to ownership and decision fields.
- certificates: pdf_path and document_hash hold the private file and its SHA-256 digest.
- two_factor_secrets: user_id primary key, encrypted secret, recovery code hashes, confirmed_at and last_counter for replay protection.
- auth_challenges: token_hash primary key, user_id foreign key, expires_at.
- auth_failures: email primary key, attempts, locked_until.
- notification_reads: composite notification_id/user_id primary key and read_at.
- scheduled_notice_deliveries: kind, member_id and notice_date form a unique delivery key.

The migration is authoritative for exact Laravel column declarations. The SQL base contains legacy support tables that are not all used by current routes, including account_lockouts and login_attempts; current authentication uses auth_failures. No database records are removed by the upgrade. Fully paid plans keep the status fully_paid when transferred because payment standing and ownership are separate concepts; plan_transfers retains ownership history.
