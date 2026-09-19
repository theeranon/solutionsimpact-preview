SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  full_name VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL DEFAULT 'viewer',
  permission_overrides_json JSON NULL,
  project_access_mode VARCHAR(30) NOT NULL DEFAULT 'all',
  project_ids_json JSON NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(120) PRIMARY KEY,
  setting_value LONGTEXT NULL,
  value_type VARCHAR(20) NOT NULL DEFAULT 'string',
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS number_sequences (
  sequence_key VARCHAR(50) PRIMARY KEY,
  prefix VARCHAR(20) NOT NULL,
  padding INT UNSIGNED NOT NULL DEFAULT 6,
  next_value BIGINT UNSIGNED NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS templates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  certificate_type VARCHAR(80) NOT NULL,
  orientation VARCHAR(20) NOT NULL,
  page_width_mm DECIMAL(8,2) NOT NULL,
  page_height_mm DECIMAL(8,2) NOT NULL,
  background_path VARCHAR(255) NOT NULL,
  background_mime VARCHAR(80) NOT NULL,
  fields_json JSON NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  previous_version_id BIGINT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_templates_user FOREIGN KEY (created_by) REFERENCES users(id),
  UNIQUE KEY uq_templates_previous_version (previous_version_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_code VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  certificate_type VARCHAR(80) NOT NULL,
  course_name VARCHAR(255) NOT NULL,
  instructor_name VARCHAR(190) NULL,
  issue_date DATE NULL,
  default_template_id BIGINT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'draft',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_projects_template FOREIGN KEY (default_template_id) REFERENCES templates(id),
  CONSTRAINT fk_projects_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS participants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id BIGINT UNSIGNED NOT NULL,
  full_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NULL,
  external_id VARCHAR(190) NULL,
  custom_data_json JSON NULL,
  template_id BIGINT UNSIGNED NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ready',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_participants_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_participants_template FOREIGN KEY (template_id) REFERENCES templates(id),
  UNIQUE KEY uq_participant_external (project_id, external_id),
  KEY idx_participants_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_clients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  key_prefix VARCHAR(32) NOT NULL UNIQUE,
  key_hash VARCHAR(255) NOT NULL,
  scopes_json JSON NOT NULL,
  issue_mode VARCHAR(40) NOT NULL,
  project_ids_json JSON NULL,
  rate_limit_per_minute INT UNSIGNED NOT NULL DEFAULT 120,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  CONSTRAINT fk_api_clients_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cert_no VARCHAR(80) NOT NULL UNIQUE,
  sequence_value BIGINT UNSIGNED NOT NULL UNIQUE,
  project_id BIGINT UNSIGNED NOT NULL,
  participant_id BIGINT UNSIGNED NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  learner_full_name VARCHAR(190) NOT NULL,
  course_name VARCHAR(255) NOT NULL,
  instructor_name VARCHAR(190) NULL,
  issue_date DATE NOT NULL,
  certificate_type VARCHAR(80) NOT NULL,
  status VARCHAR(40) NOT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'admin',
  api_client_id BIGINT UNSIGNED NULL,
  replacement_certificate_id BIGINT UNSIGNED NULL,
  metadata_json JSON NULL,
  issued_by BIGINT UNSIGNED NULL,
  issued_at DATETIME NULL,
  voided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_cert_project FOREIGN KEY (project_id) REFERENCES projects(id),
  CONSTRAINT fk_cert_participant FOREIGN KEY (participant_id) REFERENCES participants(id),
  CONSTRAINT fk_cert_template FOREIGN KEY (template_id) REFERENCES templates(id),
  CONSTRAINT fk_cert_api FOREIGN KEY (api_client_id) REFERENCES api_clients(id),
  CONSTRAINT fk_cert_replacement FOREIGN KEY (replacement_certificate_id) REFERENCES certificates(id),
  CONSTRAINT fk_cert_user FOREIGN KEY (issued_by) REFERENCES users(id),
  KEY idx_cert_project (project_id),
  KEY idx_cert_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_idempotency (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(190) NOT NULL,
  response_code INT NOT NULL,
  response_json LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_idempotency_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id),
  UNIQUE KEY uq_api_idempotency (api_client_id, idempotency_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_type VARCHAR(30) NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  object_type VARCHAR(80) NOT NULL,
  object_id VARCHAR(190) NULL,
  ip_address VARCHAR(64) NULL,
  payload_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO number_sequences (sequence_key, prefix, padding, next_value) VALUES ('certificate', 'CERT', 6, 913);
INSERT IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('issuer_name', 'SolutionsIMPACT Certificate', 'string');
INSERT IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('public_fields', '["full_name","course_name","issue_date","certificate_type","project","instructor_name"]', 'json');
INSERT IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('role_permissions', '{"admin":["projects.view","projects.manage","certificates.view","certificates.issue","certificates.import","certificates.void","certificates.print","templates.view","templates.manage","api.view","api.manage","settings.view","settings.manage","users.manage","roles.manage","audit.view"],"issuer":["projects.view","certificates.view","certificates.issue","certificates.import","certificates.print","templates.view"],"designer":["templates.view","templates.manage"],"viewer":["projects.view","certificates.view","templates.view"]}', 'json');

SET FOREIGN_KEY_CHECKS = 1;
