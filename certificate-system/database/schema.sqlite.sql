PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  full_name TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'viewer',
  permission_overrides_json TEXT,
  project_access_mode TEXT NOT NULL DEFAULT 'all',
  project_ids_json TEXT,
  status TEXT NOT NULL DEFAULT 'active',
  last_login_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT,
  value_type TEXT NOT NULL DEFAULT 'string',
  updated_by INTEGER,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS number_sequences (
  sequence_key TEXT PRIMARY KEY,
  prefix TEXT NOT NULL,
  padding INTEGER NOT NULL DEFAULT 6,
  next_value INTEGER NOT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS templates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  certificate_type TEXT NOT NULL,
  orientation TEXT NOT NULL,
  page_width_mm REAL NOT NULL,
  page_height_mm REAL NOT NULL,
  background_path TEXT NOT NULL,
  background_mime TEXT NOT NULL,
  fields_json TEXT NOT NULL DEFAULT '[]',
  version INTEGER NOT NULL DEFAULT 1,
  previous_version_id INTEGER,
  status TEXT NOT NULL DEFAULT 'active',
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS projects (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  project_code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  certificate_type TEXT NOT NULL,
  course_name TEXT NOT NULL,
  instructor_name TEXT,
  issue_date TEXT,
  default_template_id INTEGER,
  status TEXT NOT NULL DEFAULT 'draft',
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (default_template_id) REFERENCES templates(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS participants (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  project_id INTEGER NOT NULL,
  full_name TEXT NOT NULL,
  email TEXT,
  external_id TEXT,
  custom_data_json TEXT,
  template_id INTEGER,
  status TEXT NOT NULL DEFAULT 'ready',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY (template_id) REFERENCES templates(id),
  UNIQUE (project_id, external_id)
);

CREATE TABLE IF NOT EXISTS certificates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  cert_no TEXT NOT NULL UNIQUE,
  sequence_value INTEGER NOT NULL UNIQUE,
  project_id INTEGER NOT NULL,
  participant_id INTEGER,
  template_id INTEGER NOT NULL,
  learner_full_name TEXT NOT NULL,
  course_name TEXT NOT NULL,
  instructor_name TEXT,
  issue_date TEXT NOT NULL,
  certificate_type TEXT NOT NULL,
  status TEXT NOT NULL,
  source TEXT NOT NULL DEFAULT 'admin',
  api_client_id INTEGER,
  replacement_certificate_id INTEGER,
  metadata_json TEXT,
  issued_by INTEGER,
  issued_at TEXT,
  voided_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (participant_id) REFERENCES participants(id),
  FOREIGN KEY (template_id) REFERENCES templates(id),
  FOREIGN KEY (api_client_id) REFERENCES api_clients(id),
  FOREIGN KEY (replacement_certificate_id) REFERENCES certificates(id),
  FOREIGN KEY (issued_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS api_clients (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  key_prefix TEXT NOT NULL UNIQUE,
  key_hash TEXT NOT NULL,
  scopes_json TEXT NOT NULL,
  issue_mode TEXT NOT NULL,
  project_ids_json TEXT,
  rate_limit_per_minute INTEGER NOT NULL DEFAULT 120,
  status TEXT NOT NULL DEFAULT 'active',
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at TEXT,
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS api_idempotency (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  api_client_id INTEGER NOT NULL,
  idempotency_key TEXT NOT NULL,
  response_code INTEGER NOT NULL,
  response_json TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (api_client_id) REFERENCES api_clients(id),
  UNIQUE (api_client_id, idempotency_key)
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  actor_type TEXT NOT NULL,
  actor_id INTEGER,
  action TEXT NOT NULL,
  object_type TEXT NOT NULL,
  object_id TEXT,
  ip_address TEXT,
  payload_json TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_certificates_project ON certificates(project_id);
CREATE INDEX IF NOT EXISTS idx_certificates_status ON certificates(status);
CREATE INDEX IF NOT EXISTS idx_participants_project ON participants(project_id);
CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_logs(created_at);
CREATE UNIQUE INDEX IF NOT EXISTS uq_templates_previous_version ON templates(previous_version_id);

INSERT OR IGNORE INTO number_sequences (sequence_key, prefix, padding, next_value) VALUES ('certificate', 'CERT', 6, 913);
INSERT OR IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('issuer_name', 'SolutionsIMPACT Certificate', 'string');
INSERT OR IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('public_fields', '["full_name","course_name","issue_date","certificate_type","project","instructor_name"]', 'json');
INSERT OR IGNORE INTO settings (setting_key, setting_value, value_type) VALUES ('role_permissions', '{"admin":["projects.view","projects.manage","certificates.view","certificates.issue","certificates.import","certificates.void","certificates.print","templates.view","templates.manage","api.view","api.manage","settings.view","settings.manage","users.manage","roles.manage","audit.view"],"issuer":["projects.view","certificates.view","certificates.issue","certificates.import","certificates.print","templates.view"],"designer":["templates.view","templates.manage"],"viewer":["projects.view","certificates.view","templates.view"]}', 'json');
