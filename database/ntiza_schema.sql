-- ============================================================
-- NTIZA Agricultural Platform
-- Database Schema - Complete with all constraints
-- Version: 1.1
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = "+00:00";

-- ============================================================
-- TABLE: users
-- Central identity table for all roles.
-- ============================================================

CREATE TABLE `users` (
  `id`                INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name`         VARCHAR(150) NOT NULL,
  `email`             VARCHAR(150) NOT NULL,
  `phone`             VARCHAR(20) DEFAULT NULL,
  `password_hash`     VARCHAR(255) NOT NULL,
  `role`              ENUM('farmer','owner','agent','expert','admin') NOT NULL,
  `status`            ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `email_verified`    TINYINT(1) NOT NULL DEFAULT 0,
  `profile_photo`     VARCHAR(255) DEFAULT NULL,
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Unique constraints
  UNIQUE KEY `uq_users_email` (`email`),

  -- Performance indexes for frequent filter queries
  KEY `idx_users_role`   (`role`),
  KEY `idx_users_status` (`status`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: farmer_profiles
-- Role-specific details for farmers.
-- ============================================================

CREATE TABLE `farmer_profiles` (
  `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT(11) UNSIGNED NOT NULL,
  `district`    VARCHAR(100) DEFAULT NULL,
  `sector`      VARCHAR(100) DEFAULT NULL,
  `farm_size`   DECIMAL(10,2) DEFAULT NULL COMMENT 'Size in hectares',
  `crop_types`  VARCHAR(255) DEFAULT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One profile per user
  UNIQUE KEY `uq_farmer_user_id` (`user_id`),

  -- Foreign key
  CONSTRAINT `fk_farmer_profiles_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: applications
-- Pre-approval submissions from equipment owners and experts.
-- A user account is only created after admin approval.
-- ============================================================

CREATE TABLE `applications` (
  `id`              INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `applicant_type`  ENUM('owner','expert') NOT NULL,
  `full_name`       VARCHAR(150) NOT NULL,
  `email`           VARCHAR(150) NOT NULL,
  `phone`           VARCHAR(20) NOT NULL,
  `district`        VARCHAR(100) DEFAULT NULL,
  `details`         TEXT DEFAULT NULL,
  `document_path`   VARCHAR(255) DEFAULT NULL,
  `status`          ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `admin_notes`     TEXT DEFAULT NULL,
  `reviewed_by`     INT(11) UNSIGNED DEFAULT NULL,
  `reviewed_at`     DATETIME DEFAULT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Prevent the same email from submitting the same role twice
  UNIQUE KEY `uq_application_email_type` (`email`, `applicant_type`),

  -- Performance indexes
  KEY `idx_applications_status`         (`status`),
  KEY `idx_applications_type`           (`applicant_type`),
  KEY `idx_applications_reviewed_by`    (`reviewed_by`),

  -- Foreign key: admin who reviewed
  CONSTRAINT `fk_applications_reviewed_by`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: owner_profiles
-- Extra details for approved equipment owners.
-- ============================================================

CREATE TABLE `owner_profiles` (
  `id`                    INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`               INT(11) UNSIGNED NOT NULL,
  `business_name`         VARCHAR(150) DEFAULT NULL,
  `district`              VARCHAR(100) DEFAULT NULL,
  `mobile_money_no`       VARCHAR(20) DEFAULT NULL,
  `mobile_money_network`  VARCHAR(50) DEFAULT NULL,
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One profile per user
  UNIQUE KEY `uq_owner_user_id` (`user_id`),

  -- Foreign key
  CONSTRAINT `fk_owner_profiles_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: agent_profiles
-- Booking agents with unique agent codes.
-- ============================================================

CREATE TABLE `agent_profiles` (
  `id`                    INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`               INT(11) UNSIGNED NOT NULL,
  `agent_code`            VARCHAR(20) NOT NULL,
  `district`              VARCHAR(100) DEFAULT NULL,
  `area_of_operation`     VARCHAR(150) DEFAULT NULL,
  `mobile_money_no`       VARCHAR(20) DEFAULT NULL,
  `mobile_money_network`  VARCHAR(50) DEFAULT NULL,
  `total_earnings`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One profile per user
  UNIQUE KEY `uq_agent_user_id`   (`user_id`),

  -- Agent codes must be globally unique
  UNIQUE KEY `uq_agent_code`      (`agent_code`),

  -- Foreign key
  CONSTRAINT `fk_agent_profiles_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: expert_profiles
-- Approved agricultural professionals.
-- ============================================================

CREATE TABLE `expert_profiles` (
  `id`                INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT(11) UNSIGNED NOT NULL,
  `specialization`    VARCHAR(150) NOT NULL,
  `qualifications`    TEXT DEFAULT NULL,
  `years_experience`  INT(3) DEFAULT NULL,
  `district`          VARCHAR(100) DEFAULT NULL,
  `hourly_rate`       DECIMAL(10,2) DEFAULT NULL,
  `bio`               TEXT DEFAULT NULL,
  `is_available`      TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One profile per user
  UNIQUE KEY `uq_expert_user_id` (`user_id`),

  -- Performance indexes
  KEY `idx_expert_specialization` (`specialization`),
  KEY `idx_expert_available`      (`is_available`),

  -- Foreign key
  CONSTRAINT `fk_expert_profiles_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: equipment
-- Agricultural machinery listed by approved owners.
-- ============================================================

CREATE TABLE `equipment` (
  `id`                  INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `owner_id`            INT(11) UNSIGNED NOT NULL,
  `name`                VARCHAR(150) NOT NULL,
  `type`                VARCHAR(100) NOT NULL,
  `description`         TEXT DEFAULT NULL,
  `price_per_hour`      DECIMAL(10,2) DEFAULT NULL,
  `price_per_hectare`   DECIMAL(10,2) DEFAULT NULL,
  `pricing_unit`        ENUM('hour','hectare','day') NOT NULL DEFAULT 'hour',
  `district`            VARCHAR(100) NOT NULL,
  `sector`              VARCHAR(100) DEFAULT NULL,
  `status`              ENUM('available','booked','maintenance','inactive') NOT NULL DEFAULT 'available',
  `photo`               VARCHAR(255) DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Performance indexes
  KEY `idx_equipment_owner_id`  (`owner_id`),
  KEY `idx_equipment_status`    (`status`),
  KEY `idx_equipment_type`      (`type`),

  -- Location-based search index
  KEY `idx_equipment_district`  (`district`),

  -- Foreign key
  CONSTRAINT `fk_equipment_owner_id`
    FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: bookings
-- Core transaction table for both equipment and expert bookings.
-- ============================================================

CREATE TABLE `bookings` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_ref`   VARCHAR(30) NOT NULL COMMENT 'e.g. NTZ-2026-00001',
  `booking_type`  ENUM('equipment','expert') NOT NULL,
  `farmer_id`     INT(11) UNSIGNED NOT NULL,
  `agent_id`      INT(11) UNSIGNED DEFAULT NULL COMMENT 'NULL if farmer booked directly',
  `equipment_id`  INT(11) UNSIGNED DEFAULT NULL,
  `expert_id`     INT(11) UNSIGNED DEFAULT NULL,
  `service_date`  DATE NOT NULL,
  `service_time`  TIME DEFAULT NULL,
  `duration`      DECIMAL(5,2) DEFAULT NULL COMMENT 'Hours or hectares',
  `district`      VARCHAR(100) DEFAULT NULL,
  `sector`        VARCHAR(100) DEFAULT NULL,
  `notes`         TEXT DEFAULT NULL,
  `status`        ENUM('pending','confirmed','in_progress','completed','cancelled','paid') NOT NULL DEFAULT 'pending',
  `total_amount`  DECIMAL(12,2) DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Booking references must be globally unique
  UNIQUE KEY `uq_bookings_ref` (`booking_ref`),

  -- Performance indexes
  KEY `idx_bookings_farmer_id`    (`farmer_id`),
  KEY `idx_bookings_agent_id`     (`agent_id`),
  KEY `idx_bookings_equipment_id` (`equipment_id`),
  KEY `idx_bookings_expert_id`    (`expert_id`),
  KEY `idx_bookings_status`       (`status`),
  KEY `idx_bookings_type`         (`booking_type`),

  -- Date-range query index
  KEY `idx_bookings_service_date` (`service_date`),

  -- Foreign keys
  CONSTRAINT `fk_bookings_farmer_id`
    FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT `fk_bookings_agent_id`
    FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,

  CONSTRAINT `fk_bookings_equipment_id`
    FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,

  CONSTRAINT `fk_bookings_expert_id`
    FOREIGN KEY (`expert_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: booking_status_log
-- Full audit trail of every status change on every booking.
-- ============================================================

CREATE TABLE `booking_status_log` (
  `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`  INT(11) UNSIGNED NOT NULL,
  `old_status`  VARCHAR(30) DEFAULT NULL,
  `new_status`  VARCHAR(30) NOT NULL,
  `changed_by`  INT(11) UNSIGNED DEFAULT NULL,
  `note`        VARCHAR(255) DEFAULT NULL,
  `changed_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Performance indexes
  KEY `idx_status_log_booking_id`   (`booking_id`),
  KEY `idx_status_log_changed_by`   (`changed_by`),

  -- Foreign keys
  CONSTRAINT `fk_status_log_booking_id`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,

  CONSTRAINT `fk_status_log_changed_by`
    FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: payments
-- One verified payment record per completed booking.
-- A payment is only trusted after server-side Flutterwave
-- webhook verification. The verified column must be 1
-- before any booking is marked paid.
-- ============================================================

CREATE TABLE `payments` (
  `id`                  INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`          INT(11) UNSIGNED NOT NULL,
  `payer_id`            INT(11) UNSIGNED NOT NULL,
  `amount`              DECIMAL(12,2) NOT NULL,
  `currency`            VARCHAR(10) NOT NULL DEFAULT 'RWF',
  `payment_method`      VARCHAR(50) DEFAULT NULL,
  `flutterwave_ref`     VARCHAR(150) DEFAULT NULL,
  `flutterwave_tx_id`   VARCHAR(150) DEFAULT NULL,
  `status`              ENUM('pending','successful','failed','refunded') NOT NULL DEFAULT 'pending',
  `verified`            TINYINT(1) NOT NULL DEFAULT 0,
  `paid_at`             DATETIME DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Prevent duplicate Flutterwave transaction records
  UNIQUE KEY `uq_payments_flw_tx_id` (`flutterwave_tx_id`),

  -- Performance indexes
  KEY `idx_payments_booking_id`   (`booking_id`),
  KEY `idx_payments_payer_id`     (`payer_id`),
  KEY `idx_payments_status`       (`status`),
  KEY `idx_payments_verified`     (`verified`),

  -- Foreign keys
  CONSTRAINT `fk_payments_booking_id`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT `fk_payments_payer_id`
    FOREIGN KEY (`payer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: commissions
-- Auto-calculated when an agent-linked booking is completed
-- and payment is verified.
-- ============================================================

CREATE TABLE `commissions` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`    INT(11) UNSIGNED NOT NULL,
  `agent_id`      INT(11) UNSIGNED NOT NULL,
  `amount`        DECIMAL(12,2) NOT NULL,
  `rate_percent`  DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `status`        ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  `paid_at`       DATETIME DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One commission record per booking maximum
  UNIQUE KEY `uq_commissions_booking_id` (`booking_id`),

  -- Performance indexes
  KEY `idx_commissions_agent_id`  (`agent_id`),
  KEY `idx_commissions_status`    (`status`),

  -- Foreign keys
  CONSTRAINT `fk_commissions_booking_id`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT `fk_commissions_agent_id`
    FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: notifications
-- In-app notification records. Email is handled separately.
-- ============================================================

CREATE TABLE `notifications` (
  `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT(11) UNSIGNED NOT NULL,
  `title`       VARCHAR(255) NOT NULL,
  `message`     TEXT NOT NULL,
  `type`        VARCHAR(50) NOT NULL DEFAULT 'general',
  `is_read`     TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Performance indexes
  KEY `idx_notifications_user_id`   (`user_id`),
  KEY `idx_notifications_is_read`   (`is_read`),
  KEY `idx_notifications_type`      (`type`),

  -- Foreign key
  CONSTRAINT `fk_notifications_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: reviews
-- Farmers rate services after booking completion.
-- One review per booking.
-- ============================================================

CREATE TABLE `reviews` (
  `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`  INT(11) UNSIGNED NOT NULL,
  `farmer_id`   INT(11) UNSIGNED NOT NULL,
  `rating`      TINYINT(1) UNSIGNED NOT NULL COMMENT '1 to 5',
  `comment`     TEXT DEFAULT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- One review per booking
  UNIQUE KEY `uq_reviews_booking_id` (`booking_id`),

  -- Performance indexes
  KEY `idx_reviews_farmer_id` (`farmer_id`),
  KEY `idx_reviews_rating`    (`rating`),

  -- Foreign keys
  CONSTRAINT `fk_reviews_booking_id`
    FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT `fk_reviews_farmer_id`
    FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: training_materials
-- Educational resources managed by admin and experts.
-- ============================================================

CREATE TABLE `training_materials` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`         VARCHAR(255) NOT NULL,
  `description`   TEXT DEFAULT NULL,
  `type`          ENUM('video','document','workshop') NOT NULL DEFAULT 'document',
  `file_path`     VARCHAR(255) DEFAULT NULL,
  `external_url`  VARCHAR(500) DEFAULT NULL,
  `uploaded_by`   INT(11) UNSIGNED DEFAULT NULL,
  `is_active`     TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Performance indexes
  KEY `idx_training_type`       (`type`),
  KEY `idx_training_is_active`  (`is_active`),
  KEY `idx_training_uploader`   (`uploaded_by`),

  -- Foreign key
  CONSTRAINT `fk_training_uploaded_by`
    FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: admin_logs
-- Immutable audit trail of all admin actions.
-- ============================================================

CREATE TABLE `admin_logs` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id`      INT(11) UNSIGNED NOT NULL,
  `action`        VARCHAR(255) NOT NULL,
  `target_type`   VARCHAR(50) DEFAULT NULL,
  `target_id`     INT(11) DEFAULT NULL,
  `details`       TEXT DEFAULT NULL,
  `ip_address`    VARCHAR(45) DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Performance indexes
  KEY `idx_admin_logs_admin_id`     (`admin_id`),
  KEY `idx_admin_logs_target_type`  (`target_type`),
  KEY `idx_admin_logs_created_at`   (`created_at`),

  -- Foreign key
  CONSTRAINT `fk_admin_logs_admin_id`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: password_resets
-- Secure time-limited tokens for the forgot password flow.
-- ============================================================

CREATE TABLE `password_resets` (
  `id`          INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`       VARCHAR(150) NOT NULL,
  `token`       VARCHAR(255) NOT NULL,
  `expires_at`  DATETIME NOT NULL,
  `used`        TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Primary key
  PRIMARY KEY (`id`),

  -- Token must be globally unique
  UNIQUE KEY `uq_password_resets_token` (`token`),

  -- Performance indexes
  KEY `idx_password_resets_email`       (`email`),
  KEY `idx_password_resets_expires_at`  (`expires_at`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
-- DEFAULT ADMIN ACCOUNT
-- Email:    admin@ntiza.com
-- Password: Admin@2026
-- Change this immediately after first login.
-- ============================================================

INSERT INTO `users`
  (`full_name`, `email`, `phone`, `password_hash`, `role`, `status`, `email_verified`)
VALUES (
  'NTIZA Admin',
  'admin@ntiza.com',
  '+250788000000',
  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'admin',
  'active',
  1
);