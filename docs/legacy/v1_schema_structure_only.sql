CREATE TABLE `academic_stages` (
  `id` int(11) NOT NULL,
  `stage_key` varchar(50) NOT NULL,
  `stage_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `academic_years` (
  `id` int(11) NOT NULL,
  `year_label` varchar(20) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_current` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `accountant_settings` (
  `user_id` int(11) NOT NULL,
  `signature_path` varchar(255) DEFAULT NULL,
  `signature_name` varchar(150) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `account_files` (
  `id` int(11) NOT NULL,
  `file_name` varchar(191) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `category` varchar(40) NOT NULL DEFAULT 'general',
  `size_bytes` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `student_id` int(11) DEFAULT NULL,
  `academic_year_label` varchar(20) DEFAULT NULL,
  `term` varchar(20) DEFAULT NULL,
  `report_status` varchar(12) DEFAULT NULL,
  `status_updated_by` int(11) DEFAULT NULL,
  `status_updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `account_messages` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `title` varchar(191) NOT NULL,
  `body` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `recipient_type` varchar(20) NOT NULL DEFAULT 'all',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `account_message_deliveries` (
  `id` int(11) NOT NULL,
  `message_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `parent_name` varchar(191) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `status` enum('sent','failed','skipped') NOT NULL DEFAULT 'sent',
  `provider` varchar(30) DEFAULT NULL,
  `ref` varchar(191) DEFAULT NULL,
  `error` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `admission_records` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admission_no` varchar(50) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `class_id` int(11) NOT NULL,
  `dob` date DEFAULT NULL,
  `gender` enum('M','F') DEFAULT NULL,
  `house` varchar(50) DEFAULT NULL,
  `parent_1_name` varchar(150) DEFAULT NULL,
  `parent_1_phone` varchar(30) DEFAULT NULL,
  `parent_1_whatsapp` varchar(30) DEFAULT NULL,
  `parent_1_email` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `student_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `admission_record_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admission_record_id` bigint(20) UNSIGNED NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) NOT NULL,
  `action` varchar(40) NOT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `occurred_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assessment_objective_links` (
  `id` int(11) NOT NULL,
  `objective_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `assessment_id` int(11) DEFAULT NULL,
  `achievement` enum('not_observed','developing','achieved') DEFAULT NULL,
  `evidence_note` text DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assessment_scores` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `cl1` decimal(5,2) DEFAULT NULL,
  `cl2` decimal(5,2) DEFAULT NULL,
  `cl3` decimal(5,2) DEFAULT NULL,
  `midterm_score` decimal(5,2) DEFAULT NULL,
  `endterm_score` decimal(5,2) DEFAULT NULL,
  `classwork_weight` decimal(5,2) DEFAULT NULL,
  `midterm_weight` decimal(5,2) DEFAULT NULL,
  `endterm_weight` decimal(5,2) DEFAULT NULL,
  `final_percentage` decimal(5,2) DEFAULT NULL,
  `letter_grade` varchar(5) DEFAULT NULL,
  `updated_by` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `academic_year_id` int(11) DEFAULT NULL,
  `enrollment_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assignment_history` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `kind` enum('subject','homeroom') NOT NULL DEFAULT 'subject',
  `action` varchar(20) NOT NULL,
  `old_class_id` int(11) DEFAULT NULL,
  `new_class_id` int(11) DEFAULT NULL,
  `old_subject_id` int(11) DEFAULT NULL,
  `new_subject_id` int(11) DEFAULT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) NOT NULL,
  `action` varchar(40) NOT NULL,
  `entity_type` varchar(40) NOT NULL,
  `entity_id` varchar(80) NOT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `occurred_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `stage_id` int(11) NOT NULL,
  `homeroom_teacher_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `comment_rules` (
  `id` int(11) NOT NULL,
  `stage_id` int(11) NOT NULL,
  `min_score` decimal(5,2) NOT NULL,
  `max_score` decimal(5,2) NOT NULL,
  `grade_label` varchar(5) NOT NULL,
  `template_text` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `daily_attendance` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `class_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `student_id` int(11) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'present',
  `note` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_delivery_log` (
  `id` int(11) NOT NULL,
  `recipient` varchar(191) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `kind` varchar(40) NOT NULL DEFAULT 'generic',
  `status` enum('accepted','failed','delivered','bounced') NOT NULL DEFAULT 'accepted',
  `provider` varchar(30) DEFAULT NULL,
  `provider_message_id` varchar(191) DEFAULT NULL,
  `error` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `examination_excuse_requests` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `examination_submissions` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `academic_year_id` int(11) DEFAULT NULL,
  `term` varchar(20) NOT NULL DEFAULT '',
  `file_path` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL DEFAULT '',
  `file_mime` varchar(120) NOT NULL DEFAULT '',
  `file_size` int(11) NOT NULL DEFAULT 0,
  `copies_required` int(11) NOT NULL DEFAULT 1,
  `status` enum('submitted','approved','rejected','printed') NOT NULL DEFAULT 'submitted',
  `submitted_by` int(11) NOT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewer_comment` text DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `printed_by` int(11) DEFAULT NULL,
  `printed_at` datetime DEFAULT NULL,
  `revision_of` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `printing_instructions` text DEFAULT NULL,
  `print_batch` varchar(40) DEFAULT NULL,
  `copies_printed` int(11) DEFAULT NULL,
  `print_count` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `examination_windows` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `academic_year_id` int(11) DEFAULT NULL,
  `term` varchar(20) NOT NULL DEFAULT '',
  `opens_at` datetime NOT NULL,
  `closes_at` datetime NOT NULL,
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_structures` (
  `id` int(11) NOT NULL,
  `academic_year_label` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `title` varchar(150) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `stage_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_structure_items` (
  `id` int(11) NOT NULL,
  `fee_structure_id` int(11) NOT NULL,
  `item_name` varchar(191) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_tuition` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `framework_codes` (
  `id` int(11) NOT NULL,
  `code` varchar(20) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `subject_scope` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `grade_weights` (
  `stage_id` int(11) NOT NULL,
  `class_work` decimal(5,2) NOT NULL DEFAULT 25.00,
  `mid_term` decimal(5,2) NOT NULL DEFAULT 25.00,
  `end_term` decimal(5,2) NOT NULL DEFAULT 50.00,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `homeroom_assignments` (
  `teacher_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `integration_settings` (
  `key` varchar(64) NOT NULL,
  `value` text NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_items` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `item_name` varchar(191) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_tuition` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `method` varchar(40) DEFAULT NULL,
  `reference` varchar(120) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_revisions` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `revision_no` int(11) NOT NULL DEFAULT 1,
  `edited_by` int(11) DEFAULT NULL,
  `edited_by_name` varchar(150) DEFAULT NULL,
  `change_summary` text DEFAULT NULL,
  `before_json` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_templates` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `school_name` varchar(191) DEFAULT NULL,
  `school_subtitle` varchar(191) DEFAULT NULL,
  `registration_no` varchar(120) DEFAULT NULL,
  `tel` varchar(60) DEFAULT NULL,
  `bank_details_json` longtext DEFAULT NULL,
  `footer_notes` text DEFAULT NULL,
  `accountant_name` varchar(150) DEFAULT NULL,
  `accountant_title` varchar(150) DEFAULT NULL,
  `accountant_signature_path` varchar(255) DEFAULT NULL,
  `primary_school` varchar(191) DEFAULT NULL,
  `primary_tagline` varchar(191) DEFAULT NULL,
  `secondary_school` varchar(191) DEFAULT NULL,
  `secondary_tagline` varchar(191) DEFAULT NULL,
  `umbrella_text` varchar(191) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lesson_plans` (
  `id` int(11) NOT NULL,
  `scheme_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL,
  `academic_year_id` int(11) DEFAULT NULL,
  `term` varchar(20) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `week_no` int(11) NOT NULL,
  `lesson_no` int(11) NOT NULL,
  `timing_minutes` int(11) DEFAULT NULL,
  `framework_ref` varchar(255) DEFAULT NULL,
  `learning_objectives` text DEFAULT NULL,
  `success_criteria` text DEFAULT NULL,
  `activities_whole` text DEFAULT NULL,
  `activities_group` text DEFAULT NULL,
  `activities_individual` text DEFAULT NULL,
  `resources` text DEFAULT NULL,
  `evidence_of_achievement` text DEFAULT NULL,
  `differentiation_notes` text DEFAULT NULL,
  `homework_extension` text DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `status` enum('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
  `approval_note` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `updated_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lesson_plan_framework_codes` (
  `lesson_plan_id` int(11) NOT NULL,
  `framework_code_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lesson_plan_objectives` (
  `id` int(11) NOT NULL,
  `lesson_plan_id` int(11) NOT NULL,
  `seq` int(11) NOT NULL DEFAULT 0,
  `kind` enum('objective','success_criteria') NOT NULL DEFAULT 'objective',
  `text` text NOT NULL,
  `framework_code_id` int(11) DEFAULT NULL,
  `is_assessable` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `marks_entry_sub_windows` (
  `id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `class_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `opens_at` datetime NOT NULL,
  `closes_at` datetime NOT NULL,
  `status` enum('active','closed') NOT NULL DEFAULT 'active',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parent_accounts` (
  `id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `force_password_change` tinyint(1) NOT NULL DEFAULT 1,
  `last_credentials_sent_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_login_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parent_student_relations` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `relation` varchar(40) DEFAULT 'Parent/Guardian',
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `report_attendance` (
  `student_id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `days_of_school` int(11) DEFAULT NULL,
  `days_absent` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `source` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `report_comments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `strengths` text DEFAULT NULL,
  `areas_for_improvement` text DEFAULT NULL,
  `auto_comment` text DEFAULT NULL,
  `form_teacher_notes` text DEFAULT NULL,
  `lesson_objective_ref` int(11) DEFAULT NULL,
  `framework_codes_json` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `report_dispatch_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `student_id` int(11) NOT NULL,
  `academic_year` varchar(9) NOT NULL,
  `term` varchar(10) NOT NULL,
  `dispatched_by` int(11) NOT NULL,
  `pdf_path` varchar(255) NOT NULL,
  `parent_email` varchar(255) DEFAULT NULL,
  `parent_phone` varchar(30) DEFAULT NULL,
  `email_sent` tinyint(1) NOT NULL DEFAULT 0,
  `whatsapp_sent` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('ok','error','skipped') NOT NULL DEFAULT 'ok',
  `sent_via` varchar(16) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `result_entry_control` (
  `id` tinyint(4) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT 'Term 1',
  `is_open` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `result_entry_requests` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `schemes_of_work` (
  `id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `academic_year_id` int(11) DEFAULT NULL,
  `term` varchar(20) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `week_no` int(11) NOT NULL,
  `week_start` date DEFAULT NULL,
  `week_end` date DEFAULT NULL,
  `topic_unit` varchar(255) NOT NULL,
  `objective` text DEFAULT NULL,
  `activities` text DEFAULT NULL,
  `resources_ref` text DEFAULT NULL,
  `remarks_reflection` text DEFAULT NULL,
  `status` enum('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
  `approval_note` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `updated_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `school_branding` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `favicon_path` varchar(255) DEFAULT NULL,
  `report_logo_path` varchar(255) DEFAULT NULL,
  `school_stamp_path` varchar(255) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sms_contacts` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `phone_normalized` varchar(20) NOT NULL COMMENT 'E.164 without leading +, e.g. 255712345678',
  `country_code` varchar(5) NOT NULL DEFAULT '255',
  `category` varchar(50) NOT NULL DEFAULT 'Custom' COMMENT 'Parent, Staff, Custom, ...',
  `student_id` int(11) DEFAULT NULL COMMENT 'FK to students.id when the contact is a parent',
  `class_name` varchar(50) DEFAULT NULL COMMENT 'Denormalized class for quick filtering',
  `is_valid` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = passes country-code/length validation',
  `validation_note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sms_departments` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sms_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `campaign_ref` varchar(40) DEFAULT NULL COMMENT 'RodSMS campaign id, e.g. cmp_7 (bulk sends)',
  `message_ref` varchar(40) DEFAULT NULL COMMENT 'RodSMS message id, e.g. msg_42 (single sends)',
  `request_id` varchar(100) DEFAULT NULL COMMENT 'RodSMS request_id for correlating logs',
  `idempotency_key` varchar(100) DEFAULT NULL COMMENT 'Stable idempotency key sent with the request (the SAME key spans every recipient row of a bulk send)',
  `department_name` varchar(100) NOT NULL COMMENT 'School department that originated the send',
  `sender_id` varchar(20) DEFAULT NULL,
  `recipient` varchar(30) DEFAULT NULL COMMENT 'Normalized recipient number',
  `recipient_name` varchar(150) DEFAULT NULL,
  `message_body` text DEFAULT NULL,
  `sms_type` enum('transactional','promotional','otp') NOT NULL DEFAULT 'transactional',
  `estimated_segments` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `reserved_credits` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `submission_status` enum('queued','submitting','submitted','rejected','failed','cancelled','unknown','scheduled') NOT NULL DEFAULT 'queued',
  `error_code` varchar(20) DEFAULT NULL COMMENT 'RodSMS error code (401, 402, 403, 422, 429, ...)',
  `error_message` varchar(255) DEFAULT NULL,
  `sent_by_user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sms_settings` (
  `id` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `api_key` varchar(255) DEFAULT NULL COMMENT 'Encrypted RodSMS send key (sms:send)',
  `read_api_key` varchar(255) DEFAULT NULL COMMENT 'Encrypted RodSMS read-only key (sms:read)',
  `base_url` varchar(255) NOT NULL DEFAULT 'https://rodsms.com/api/v1',
  `default_sender_id` varchar(11) DEFAULT NULL COMMENT 'Approved active Sender ID, max 11 letters/digits',
  `default_country_code` varchar(5) NOT NULL DEFAULT '255',
  `is_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `last_known_balance` int(11) DEFAULT NULL,
  `balance_checked_at` datetime DEFAULT NULL,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `stream_transfer_logs` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `academic_year_id` int(11) NOT NULL,
  `from_class_id` int(11) NOT NULL,
  `to_class_id` int(11) NOT NULL,
  `transferred_by` int(11) NOT NULL,
  `reason` text DEFAULT NULL,
  `transferred_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `admission_no` varchar(50) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `class_id` int(11) NOT NULL,
  `dob` date DEFAULT NULL,
  `gender` enum('M','F') DEFAULT NULL,
  `house` varchar(50) DEFAULT NULL,
  `parent_1_name` varchar(150) DEFAULT NULL,
  `parent_1_phone` varchar(30) DEFAULT NULL,
  `parent_1_whatsapp` varchar(30) DEFAULT NULL,
  `parent_1_email` varchar(150) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_enrollments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `academic_year_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `roll_no` varchar(50) DEFAULT NULL,
  `status` enum('Active','Promoted','Repeated','Transferred','Graduated') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_homework` (
  `id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `class_id` int(11) NOT NULL,
  `stream` varchar(50) DEFAULT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `instructions` text DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_type` varchar(20) NOT NULL,
  `due_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `student_invoices` (
  `id` int(11) NOT NULL,
  `invoice_no` varchar(40) NOT NULL,
  `student_id` int(11) NOT NULL,
  `academic_year_label` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('draft','issued','partially_paid','paid','void') NOT NULL DEFAULT 'issued',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `report_blocked` tinyint(1) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `annual_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `term_amount_due` decimal(12,2) NOT NULL DEFAULT 0.00,
  `term_amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `term_balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `hold_report_card` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_subjects` (
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_subject_assignments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_subject_audit` (
  `id` int(11) NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(100) DEFAULT NULL,
  `action` varchar(20) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `before_json` text DEFAULT NULL,
  `after_json` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `subject_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_attendance_summary` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `days_present` int(11) NOT NULL DEFAULT 0,
  `days_absent` int(11) NOT NULL DEFAULT 0,
  `days_late` int(11) NOT NULL DEFAULT 0,
  `attendance_percentage` decimal(5,2) GENERATED ALWAYS AS (case when `days_present` + `days_absent` = 0 then NULL else round(100.0 * `days_present` / (`days_present` + `days_absent`),2) end) VIRTUAL,
  `absence_percentage` decimal(5,2) GENERATED ALWAYS AS (case when `days_present` + `days_absent` = 0 then NULL else round(100.0 * `days_absent` / (`days_present` + `days_absent`),2) end) VIRTUAL,
  `recorded_by` int(11) DEFAULT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'manual',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) DEFAULT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'manual',
  `action` varchar(40) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` bigint(20) UNSIGNED DEFAULT NULL,
  `sis_student_id` bigint(20) UNSIGNED DEFAULT NULL,
  `summary` varchar(255) DEFAULT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `occurred_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_class_enrollments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `paper_tier` varchar(20) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_discipline_incidents` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `incident_date` date NOT NULL,
  `incident_type` varchar(20) NOT NULL DEFAULT 'conduct_note',
  `points` int(11) NOT NULL DEFAULT 0,
  `category` varchar(50) DEFAULT NULL,
  `title` varchar(150) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `follow_up` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_financial_clearance` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(20) NOT NULL DEFAULT '',
  `fee_status` varchar(20) NOT NULL DEFAULT 'pending',
  `invoice_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance` decimal(12,2) GENERATED ALWAYS AS (round(`invoice_total` - `amount_paid`,2)) VIRTUAL,
  `report_download_locked` tinyint(1) NOT NULL DEFAULT 0,
  `lock_reason` varchar(255) DEFAULT NULL,
  `cleared_at` datetime DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_guardians` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `guardian_key` varchar(30) NOT NULL DEFAULT '',
  `relation` varchar(30) NOT NULL DEFAULT 'parent',
  `full_name` varchar(150) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `preferred_channel` varchar(20) NOT NULL DEFAULT 'sms',
  `receive_reports` tinyint(1) NOT NULL DEFAULT 1,
  `portal_access` tinyint(1) NOT NULL DEFAULT 0,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `address` varchar(255) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'manual',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_students` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `admission_no` varchar(50) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `preferred_name` varchar(150) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `gender` enum('M','F') DEFAULT NULL,
  `curriculum_level` varchar(50) NOT NULL DEFAULT 'lower_secondary',
  `pathway` varchar(30) DEFAULT NULL,
  `house` varchar(50) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `notes` text DEFAULT NULL,
  `synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_student_health` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `blood_group` varchar(10) DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `medical_conditions` text DEFAULT NULL,
  `medication` text DEFAULT NULL,
  `medical_notes` text DEFAULT NULL,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_relation` varchar(50) DEFAULT NULL,
  `emergency_contact_phone` varchar(30) DEFAULT NULL,
  `emergency_contact_phone2` varchar(30) DEFAULT NULL,
  `doctor_name` varchar(150) DEFAULT NULL,
  `doctor_phone` varchar(30) DEFAULT NULL,
  `last_updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tbl_student_sen_accommodations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sis_student_id` bigint(20) UNSIGNED NOT NULL,
  `sen_flag` tinyint(1) NOT NULL DEFAULT 0,
  `aln_flag` tinyint(1) NOT NULL DEFAULT 0,
  `sen_category` varchar(50) DEFAULT NULL,
  `exam_arrangements` varchar(30) NOT NULL DEFAULT 'none',
  `extra_time_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `reader_allowed` tinyint(1) NOT NULL DEFAULT 0,
  `separate_room` tinyint(1) NOT NULL DEFAULT 0,
  `rest_breaks` tinyint(1) NOT NULL DEFAULT 0,
  `equipment` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `review_date` date DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `teacher_assignments` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `academic_year` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `terms` (
  `id` int(11) NOT NULL,
  `academic_year_id` int(11) NOT NULL,
  `term` varchar(20) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `results_released` tinyint(1) NOT NULL DEFAULT 0,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `unlock_until` datetime DEFAULT NULL,
  `allow_edit` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `test_mark_batches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `label` varchar(100) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL,
  `planned_rows` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `cleaned_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `test_mark_rows` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `batch_id` bigint(20) UNSIGNED NOT NULL,
  `score_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trash_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `entity_type` varchar(40) NOT NULL,
  `entity_id` varchar(80) NOT NULL,
  `label` varchar(255) NOT NULL,
  `payload_json` longtext DEFAULT NULL,
  `children_json` longtext DEFAULT NULL,
  `files_json` longtext DEFAULT NULL,
  `parent_ref` varchar(120) DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL,
  `deleted_by_name` varchar(150) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `deleted_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `restored_at` datetime DEFAULT NULL,
  `restored_by` int(11) DEFAULT NULL,
  `restore_state` enum('trashed','restored','purged','partial','blocked') NOT NULL DEFAULT 'trashed',
  `restore_error` text DEFAULT NULL,
  `child_row_count` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('super_admin','head_of_secondary','deputy_lower_secondary','deputy_upper_secondary','subject_teacher','form_teacher','admission_officer','accountant') NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `can_download` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `photo_path` varchar(255) DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `remember_token_issued_at` datetime DEFAULT NULL,
  `can_access_sms_center` tinyint(1) NOT NULL DEFAULT 0,
  `can_view_all_sms_audit` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_permissions` (
  `user_id` int(11) NOT NULL,
  `perm` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_signatures` (
  `user_id` int(11) NOT NULL,
  `signature_path` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

