-- Migration 001: Upgrade techaid database (non-destructive, idempotent)
-- Preserves all existing tables and records.

CREATE TABLE IF NOT EXISTS `job_applications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id` INT UNSIGNED NULL,
    `position` VARCHAR(191) NOT NULL DEFAULT 'General Application',
    `name` VARCHAR(191) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `phone` VARCHAR(64) NOT NULL,
    `resume_path` VARCHAR(255) NULL,
    `cover_letter` TEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'new',
    `admin_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_job_applications_job_id` (`job_id`),
    KEY `idx_job_applications_status` (`status`),
    KEY `idx_job_applications_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `recipient` VARCHAR(191) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `email_type` VARCHAR(64) NOT NULL DEFAULT 'general',
    `status` ENUM('sent', 'failed') NOT NULL DEFAULT 'sent',
    `error_category` VARCHAR(64) NULL,
    `error_message` TEXT NULL,
    `related_type` VARCHAR(64) NULL,
    `related_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_email_logs_type` (`email_type`),
    KEY `idx_email_logs_status` (`status`),
    KEY `idx_email_logs_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_templates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `template_key` VARCHAR(64) NOT NULL,
    `name` VARCHAR(191) NOT NULL,
    `subject_en` VARCHAR(255) NOT NULL,
    `subject_bn` VARCHAR(255) NOT NULL DEFAULT '',
    `body_en` TEXT NOT NULL,
    `body_bn` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_email_templates_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default chatbot_settings if missing
INSERT IGNORE INTO `chatbot_settings` (`setting_key`, `setting_value`) VALUES
('chatbot_enabled', '1'),
('lead_collection_enabled', '1'),
('gemini_model', 'gemini-2.5-flash'),
('temperature', '0.4'),
('max_output_tokens', '600'),
('request_timeout', '20'),
('welcome_message_en', 'Hello! Welcome to TechAid Technology. How can I help you with your IT, networking, server, or software needs today?'),
('welcome_message_bn', 'হ্যালো! TechAid Technology-তে স্বাগতম। আপনার অফিসের IT সাপোর্ট, নেটওয়ার্কিং, সার্ভার বা সফটওয়্যার নিয়ে কীভাবে সাহায্য করতে পারি?'),
('system_instructions', '');

-- Seed default email templates if missing
INSERT IGNORE INTO `email_templates` (`template_key`, `name`, `subject_en`, `subject_bn`, `body_en`, `body_bn`) VALUES
('contact_acknowledgement', 'Contact Inquiry Acknowledgement', 'Thank you for contacting TechAid Technology', 'TechAid Technology-তে যোগাযোগ করার জন্য ধন্যবাদ',
 '<p>Dear {{name}},</p><p>Thank you for reaching out to <strong>TechAid Technology</strong> regarding <strong>{{service}}</strong>. We have received your message and our team will contact you shortly.</p><p>Best regards,<br>TechAid Technology</p>',
 '<p>প্রিয় {{name}},</p><p><strong>TechAid Technology</strong>-তে যোগাযোগ করার জন্য ধন্যবাদ। আপনার বার্তাটি আমরা পেয়েছি এবং আমাদের টিম শীঘ্রই আপনার সাথে যোগাযোগ করবে।</p><p>শুভেচ্ছাসহ,<br>TechAid Technology</p>'),
('quotation_acknowledgement', 'Quotation Request Acknowledgement', 'Quotation Request Received ({{reference}})', 'কোটেশন অনুরোধ গৃহীত হয়েছে ({{reference}})',
 '<p>Dear {{name}},</p><p>We have received your quotation request (Reference: <strong>{{reference}}</strong>) for <strong>{{service}}</strong>. Our consultant will review your requirements and get back to you.</p><p>Best regards,<br>TechAid Technology</p>',
 '<p>প্রিয় {{name}},</p><p>আপনার কোটেশন অনুরোধ (রেফারেন্স: <strong>{{reference}}</strong>) আমরা পেয়েছি। আমাদের কনসালট্যান্ট শীঘ্রই আপনার সাথে যোগাযোগ করবেন।</p><p>শুভেচ্ছাসহ,<br>TechAid Technology</p>');
