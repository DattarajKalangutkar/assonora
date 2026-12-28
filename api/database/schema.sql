CREATE DATABASE IF NOT EXISTS assonora CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE assonora;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NULL,
  phone VARCHAR(30) NULL,
  google_subject VARCHAR(255) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','provider','customer') NOT NULL DEFAULT 'customer',
  status ENUM('pending','active','suspended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_google_subject (google_subject),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS provider_profiles (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  provider_category_id BIGINT UNSIGNED NULL,
  business_name VARCHAR(160) NULL,
  bio TEXT NULL,
  experience_years TINYINT UNSIGNED NOT NULL DEFAULT 0,
  service_area VARCHAR(180) NOT NULL,
  address VARCHAR(255) NULL,
  profile_image_path VARCHAR(255) NULL,
  verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  availability_status ENUM('available','busy','unavailable') NOT NULL DEFAULT 'available',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_provider_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY idx_provider_search (verification_status, availability_status, service_area),
  KEY idx_provider_category (provider_category_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(110) NOT NULL,
  description VARCHAR(255) NULL,
  icon VARCHAR(40) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_category_slug (slug),
  KEY idx_categories_active_sort (is_active, sort_order)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_services_category FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_service_name_category (category_id, name),
  KEY idx_services_active (is_active, category_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS provider_services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  rate DECIMAL(10,2) NOT NULL,
  rate_type ENUM('fixed','starting_from','inspection_required') NOT NULL DEFAULT 'fixed',
  notes VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_provider_services_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_provider_services_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_provider_service (provider_id, service_id),
  KEY idx_provider_services_active (service_id, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_code VARCHAR(24) NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  provider_id BIGINT UNSIGNED NOT NULL,
  provider_service_id BIGINT UNSIGNED NOT NULL,
  problem_description TEXT NOT NULL,
  service_address VARCHAR(255) NOT NULL,
  preferred_at DATETIME NOT NULL,
  agreed_rate DECIMAL(10,2) NULL,
  status ENUM('requested','accepted','declined','on_the_way','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
  customer_photo_path VARCHAR(255) NULL,
  provider_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_bookings_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_provider_service FOREIGN KEY (provider_service_id) REFERENCES provider_services(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_booking_code (booking_code),
  KEY idx_booking_customer (customer_id, created_at),
  KEY idx_booking_provider (provider_id, status, preferred_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id BIGINT UNSIGNED NOT NULL,
  provider_service_id BIGINT UNSIGNED NOT NULL,
  service_name VARCHAR(120) NOT NULL,
  rate DECIMAL(10,2) NOT NULL,
  rate_type ENUM('fixed','starting_from','inspection_required') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_booking_services_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_services_provider_service FOREIGN KEY (provider_service_id) REFERENCES provider_services(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_booking_provider_service (booking_id, provider_service_id),
  KEY idx_booking_services_booking (booking_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  provider_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  review_text VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reviews_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reviews_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(user_id) ON DELETE CASCADE,
  UNIQUE KEY uq_review_booking (booking_id),
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
  KEY idx_reviews_provider (provider_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS provider_profile_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  viewer_user_id BIGINT UNSIGNED NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_profile_views_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_profile_views_viewer FOREIGN KEY (viewer_user_id) REFERENCES users(id) ON DELETE SET NULL,
  KEY idx_profile_views_provider_date (provider_id, viewed_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS community_reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  report_code VARCHAR(24) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  category ENUM('streetlight','water_supply','garbage','roads','other') NOT NULL,
  title VARCHAR(140) NOT NULL,
  description TEXT NOT NULL,
  location VARCHAR(255) NOT NULL,
  photo_path VARCHAR(255) NULL,
  status ENUM('submitted','in_progress','resolved','closed') NOT NULL DEFAULT 'submitted',
  admin_update VARCHAR(500) NULL,
  estimated_resolution_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_report_code (report_code),
  KEY idx_reports_status_date (status, created_at),
  KEY idx_reports_user (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(140) NOT NULL,
  message VARCHAR(500) NOT NULL,
  notification_type VARCHAR(40) NOT NULL,
  reference_id BIGINT UNSIGNED NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY idx_notifications_inbox (user_id, read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS api_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_api_token_hash (token_hash),
  KEY idx_api_tokens_user (user_id, revoked_at, expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS uploads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id BIGINT UNSIGNED NOT NULL,
  purpose ENUM('provider_profile','service_request','community_report','business_document') NOT NULL,
  stored_name CHAR(64) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_uploads_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_upload_stored_name (stored_name),
  KEY idx_upload_owner_purpose (owner_id, purpose, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(254) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_attempt_email_date (email, attempted_at),
  KEY idx_login_attempt_ip_date (ip_address, attempted_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO service_categories (name, slug, description, icon, sort_order) VALUES
('Electrician', 'electrician', 'Wiring, lighting, installations and electrical repairs.', '⚡', 1),
('Plumber', 'plumber', 'Pipes, taps, water systems and plumbing repairs.', '🔧', 2),
('Carpenter', 'carpenter', 'Furniture, fittings and custom woodwork.', '🪚', 3),
('Mechanic', 'mechanic', 'Vehicle servicing, maintenance and repairs.', '⚙️', 4),
('Tailor', 'tailor', 'Clothing alterations, repairs and custom tailoring.', '🧵', 5),
('Painter', 'painter', 'Interior and exterior painting services.', '🖌️', 6),
('Cleaning', 'cleaning', 'Home and deep cleaning services.', '🧹', 7),
('Gardening', 'gardening', 'Garden care, planting and landscaping.', '🌿', 8),
('Other services', 'other-services', 'Other useful services available in the community.', '✦', 9);
