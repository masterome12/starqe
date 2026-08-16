-- ============================================================
-- STARQE - EV Charging Station Locator & Booking System
-- Database Schema + Seed Data
-- Run this in phpMyAdmin after creating starqe_db
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+08:00";

CREATE DATABASE IF NOT EXISTS `starqe_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `starqe_db`;

-- --------------------------------------------------------
-- users
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id`         INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `fullname`        VARCHAR(120)     NOT NULL,
  `email`           VARCHAR(180)     NOT NULL,
  `password_hash`   VARCHAR(255)     NOT NULL,
  `role`            ENUM('admin','user','guest') NOT NULL DEFAULT 'user',
  `status`          ENUM('enabled','disabled')  NOT NULL DEFAULT 'enabled',
  `profile_picture` VARCHAR(255)     DEFAULT NULL,
  `created_at`      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_email` (`email`),
  KEY `idx_role`   (`role`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- stations
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stations` (
  `station_id`      INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `station_name`    VARCHAR(180)     NOT NULL,
  `address`         VARCHAR(255)     NOT NULL,
  `city`            VARCHAR(100)     NOT NULL,
  `latitude`        DECIMAL(10,8)    NOT NULL,
  `longitude`       DECIMAL(11,8)    NOT NULL,
  `status`          ENUM('available','busy','maintenance','full') NOT NULL DEFAULT 'available',
  `charging_type`   ENUM('AC','DC','AC/DC') NOT NULL DEFAULT 'AC',
  `power_capacity`  DECIMAL(6,2)     NOT NULL DEFAULT 7.40,
  `available_ports` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `total_ports`     TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `price_per_kwh`   DECIMAL(6,2)     NOT NULL DEFAULT 12.00,
  `operator`        VARCHAR(150)     DEFAULT NULL,
  `created_at`      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`station_id`),
  KEY `idx_status`       (`status`),
  KEY `idx_city`         (`city`),
  KEY `idx_charging_type`(`charging_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- bookings
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bookings` (
  `booking_id`     INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `user_id`        INT UNSIGNED     NOT NULL,
  `station_id`     INT UNSIGNED     NOT NULL,
  `booking_date`   DATE             NOT NULL,
  `booking_time`   TIME             NOT NULL,
  `duration_hours` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `total_amount`   DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
  `status`         ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
  `reference_no`   VARCHAR(20)      NOT NULL,
  `notes`          TEXT             DEFAULT NULL,
  `created_at`     TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  UNIQUE KEY `uq_reference` (`reference_no`),
  KEY `idx_user_id`    (`user_id`),
  KEY `idx_station_id` (`station_id`),
  KEY `idx_status`     (`status`),
  CONSTRAINT `fk_booking_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_station` FOREIGN KEY (`station_id`) REFERENCES `stations` (`station_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- favorites
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `favorites` (
  `favorite_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `station_id`  INT UNSIGNED NOT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`favorite_id`),
  UNIQUE KEY `uq_user_station` (`user_id`,`station_id`),
  CONSTRAINT `fk_fav_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_station` FOREIGN KEY (`station_id`) REFERENCES `stations` (`station_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- reports
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reports` (
  `report_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `station_id`  INT UNSIGNED NOT NULL,
  `report_type` ENUM('full','offline','damaged','wrong_info','other') NOT NULL DEFAULT 'other',
  `remarks`     TEXT         DEFAULT NULL,
  `status`      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `admin_note`  TEXT         DEFAULT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`report_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_report_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_report_station` FOREIGN KEY (`station_id`) REFERENCES `stations` (`station_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- history
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `history` (
  `history_id`  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `action`      VARCHAR(100) NOT NULL,
  `description` TEXT         NOT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`history_id`),
  KEY `idx_user_id` (`user_id`),
  CONSTRAINT `fk_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- settings
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `site_name`            VARCHAR(100) NOT NULL DEFAULT 'STARQE',
  `contact_email`        VARCHAR(180) NOT NULL DEFAULT 'support@starqe.ph',
  `default_price`        DECIMAL(6,2) NOT NULL DEFAULT 12.00,
  `maintenance_mode`     TINYINT(1)   NOT NULL DEFAULT 0,
  `booking_advance_days` TINYINT      NOT NULL DEFAULT 7,
  `max_booking_hours`    TINYINT      NOT NULL DEFAULT 8,
  `updated_at`           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Default users  (password = "password123")
INSERT INTO `users` (`fullname`,`email`,`password_hash`,`role`,`status`) VALUES
('STARQE Admin',  'admin@starqe.ph',    '$2y$12$eImiTXuWVxfM37uY4JANjQ==', 'admin', 'enabled'),
('Juan dela Cruz','juan@example.com',   '$2y$12$eImiTXuWVxfM37uY4JANjQ==', 'user',  'enabled'),
('Maria Santos',  'maria@example.com',  '$2y$12$eImiTXuWVxfM37uY4JANjQ==', 'user',  'enabled');

-- We regenerate proper hashes via PHP during install; for now use a known hash for "password123"
-- Run this in phpMyAdmin Query tab to fix:
-- UPDATE users SET password_hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi' WHERE 1;
-- That hash corresponds to the string: password

UPDATE `users` SET `password_hash` = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

-- Philippine EV Charging Stations
INSERT INTO `stations` (`station_name`,`address`,`city`,`latitude`,`longitude`,`status`,`charging_type`,`power_capacity`,`available_ports`,`total_ports`,`price_per_kwh`,`operator`) VALUES
('AC Mobility - Glorietta 4',         'Glorietta 4, Ayala Ave',               'Makati',      14.55153600, 121.02322100, 'available',   'AC',    22.00, 4, 4, 14.00, 'AC Mobility'),
('AC Mobility - Greenbelt 5',         'Greenbelt 5, Esperanza St',            'Makati',      14.55020000, 121.02120000, 'available',   'AC/DC', 50.00, 2, 4, 18.00, 'AC Mobility'),
('EVIDA Charging - Ayala Ave',        'Ayala Ave cor Paseo de Roxas',         'Makati',      14.55400000, 121.02480000, 'busy',        'DC',    60.00, 1, 2, 22.00, 'EVIDA'),
('Shell Recharge - Makati',           'Shell Station, Chino Roces Ave',       'Makati',      14.55800000, 121.01900000, 'available',   'AC',     7.40, 2, 2, 12.00, 'Shell Recharge'),
('AC Mobility - SM Aura Premier',     'SM Aura, McKinley Pkwy, BGC',          'Taguig',      14.54660000, 121.05280000, 'available',   'AC/DC', 50.00, 3, 6, 16.00, 'AC Mobility'),
('AC Mobility - One Bonifacio HS',    'One Bonifacio High St, BGC',           'Taguig',      14.54900000, 121.04800000, 'full',        'AC',    22.00, 0, 4, 14.00, 'AC Mobility'),
('Charge & Go - Market Market',       'Market! Market!, Fort Bonifacio',      'Taguig',      14.54100000, 121.05100000, 'available',   'DC',   100.00, 2, 2, 25.00, 'Charge & Go'),
('AC Mobility - Trinoma',             'Trinoma, North Ave',                   'Quezon City', 14.65600000, 121.03400000, 'available',   'AC/DC', 50.00, 4, 6, 15.00, 'AC Mobility'),
('AC Mobility - Vertis North',        'Ayala Malls Vertis North, Mindanao Ave','Quezon City', 14.66600000, 121.03200000, 'available',   'AC',    22.00, 2, 4, 14.00, 'AC Mobility'),
('EVIDA - SM North EDSA',             'SM North EDSA, North Ave',             'Quezon City', 14.65600000, 121.03200000, 'maintenance', 'DC',    60.00, 0, 2, 20.00, 'EVIDA'),
('Meralco EV Charge - QC Circle',     'Quezon Memorial Circle, Elliptical Rd','Quezon City', 14.65200000, 121.04400000, 'available',   'AC',    11.00, 3, 4, 12.00, 'Meralco EV Charge'),
('AC Mobility - Robinsons Galleria',  'Robinson Galleria, EDSA cor Ortigas',  'Pasig',       14.58700000, 121.05800000, 'available',   'AC/DC', 50.00, 3, 4, 16.00, 'AC Mobility'),
('Shell Recharge - Ortigas',          'Shell Station, Ortigas Ave',           'Pasig',       14.58500000, 121.06200000, 'busy',        'AC',     7.40, 0, 2, 12.00, 'Shell Recharge'),
('AC Mobility - SM Megamall',         'SM Megamall, EDSA',                    'Mandaluyong', 14.58600000, 121.05600000, 'available',   'AC/DC', 50.00, 4, 8, 15.00, 'AC Mobility'),
('EVIDA - The Podium',                'The Podium, ADB Ave',                  'Mandaluyong', 14.58200000, 121.06100000, 'available',   'DC',    60.00, 2, 2, 20.00, 'EVIDA'),
('AC Mobility - SM Mall of Asia',     'SM MOA, J.W. Diokno Blvd',            'Pasay',       14.53490000, 120.98230000, 'available',   'AC/DC', 50.00, 4, 8, 15.00, 'AC Mobility'),
('AC Mobility - Ayala Malls Bay',     'Ayala Malls Manila Bay, Diosdado Macapagal','Paranaque',14.52400000,120.99300000, 'available',  'AC/DC', 50.00, 3, 6, 16.00, 'AC Mobility'),
('NLEX Hub - South Luzon',            'Bicutan Exit, South Luzon Expressway', 'Paranaque',   14.49900000, 121.00800000, 'available',   'DC',   150.00, 2, 4, 30.00, 'NLEX Corp'),
('AC Mobility - Alabang Town Center', 'Alabang Town Center, Alabang',         'Muntinlupa',  14.41900000, 121.03800000, 'available',   'AC/DC', 50.00, 4, 6, 16.00, 'AC Mobility'),
('Shell Recharge - Filinvest',        'Filinvest City, Alabang',              'Muntinlupa',  14.41700000, 121.04200000, 'available',   'AC',    22.00, 2, 4, 14.00, 'Shell Recharge'),
('AC Mobility - SM Molino',           'SM City Molino, Molino Blvd, Bacoor',  'Bacoor',      14.41000000, 120.97500000, 'available',   'AC',    22.00, 2, 4, 13.00, 'AC Mobility'),
('AC Mobility - SM Calamba',          'SM City Calamba, National Rd',         'Calamba',     14.20800000, 121.16100000, 'available',   'AC/DC', 50.00, 3, 4, 15.00, 'AC Mobility'),
('NLEX Hub - SLEX Sta. Rosa',         'SLEX Southbound, Sta. Rosa Service Rd','Sta. Rosa',   14.28600000, 121.11700000, 'available',   'DC',   150.00, 2, 4, 28.00, 'NLEX Corp'),
('AC Mobility - SM Seaside Cebu',     'SM Seaside City, Antuwanga Ave',       'Cebu City',   10.28700000, 123.88100000, 'available',   'AC/DC', 50.00, 4, 6, 16.00, 'AC Mobility'),
('AC Mobility - Ayala Center Cebu',   'Ayala Center, Archbishop Reyes Ave',   'Cebu City',   10.31800000, 123.90400000, 'available',   'AC',    22.00, 2, 4, 14.00, 'AC Mobility'),
('AC Mobility - Abreeza Mall',        'Abreeza Mall, J.P. Laurel Ave',        'Davao City',   7.08200000, 125.61500000, 'available',   'AC/DC', 50.00, 3, 4, 15.00, 'AC Mobility'),
('ChargeNow - SM Lanang',             'SM City Lanang, JP Laurel Ave',        'Davao City',   7.10200000, 125.63900000, 'available',   'DC',    60.00, 2, 2, 22.00, 'ChargeNow PH');

-- Default settings
INSERT INTO `settings` (`site_name`,`contact_email`,`default_price`,`maintenance_mode`,`booking_advance_days`,`max_booking_hours`) VALUES
('STARQE','support@starqe.ph',12.00,0,7,8);

-- Sample bookings
INSERT INTO `bookings` (`user_id`,`station_id`,`booking_date`,`booking_time`,`duration_hours`,`total_amount`,`status`,`reference_no`) VALUES
(2,1,CURDATE(),'10:00:00',2,308.00,'confirmed','STQ-20240001'),
(3,14,DATE_SUB(CURDATE(),INTERVAL 2 DAY),'09:00:00',3,1155.00,'completed','STQ-20240003');

-- Sample history
INSERT INTO `history` (`user_id`,`action`,`description`) VALUES
(1,'LOGIN','Admin logged in'),
(2,'BOOKING_CREATED','Booking STQ-20240001 at AC Mobility - Glorietta 4');
