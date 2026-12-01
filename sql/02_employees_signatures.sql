-- พนักงาน (ใช้เลือกผู้ลงนาม) + คำขอลายเซ็นทางอีเมล
-- รันซ้ำได้ (IF NOT EXISTS) — php api/bin/migrate.php

CREATE TABLE IF NOT EXISTS employees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) NULL,
  phone VARCHAR(50) NULL,
  company VARCHAR(255) NULL,
  department VARCHAR(255) NULL,
  position VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  -- ที่มาของข้อมูลตอนนำเข้าครั้งแรก เช่น ithub:12 (กันนำเข้าซ้ำ) — ไม่ sync ภายหลัง
  source_key VARCHAR(64) NULL,
  -- ลายเซ็นล่าสุดที่พนักงานวาดผ่านลิงก์อีเมล และเลือกให้จำไว้
  signature_data MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_employee_source (source_key),
  KEY idx_employee_email (email),
  KEY idx_employee_name (full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sign_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  role VARCHAR(20) NOT NULL,
  employee_id INT UNSIGNED NULL,
  -- snapshot ตอนส่ง — แก้ข้อมูลพนักงานภายหลังไม่กระทบเอกสารที่ลงนามแล้ว
  signer_name VARCHAR(150) NOT NULL,
  signer_email VARCHAR(150) NOT NULL,
  signer_position VARCHAR(255) NULL,
  token_hash CHAR(64) NULL,
  status ENUM('pending','signed','cancelled') NOT NULL DEFAULT 'pending',
  expires_at DATETIME NULL,
  mail_status ENUM('sent','failed') NULL,
  mail_attempts INT UNSIGNED NOT NULL DEFAULT 0,
  mail_sent_at DATETIME NULL,
  mail_error VARCHAR(255) NULL,
  requested_by INT UNSIGNED NULL,
  signature_data MEDIUMTEXT NULL,
  decision ENUM('approved','rejected') NULL,
  decision_note VARCHAR(255) NULL,
  signed_at DATETIME NULL,
  signed_ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sign_token (token_hash),
  KEY idx_sign_ticket (ticket_id, role),
  CONSTRAINT fk_sign_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id),
  CONSTRAINT fk_sign_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประวัติ: ชื่อผู้กระทำที่ไม่ใช่ admin (เช่น ผู้ลงนามผ่านอีเมล)
ALTER TABLE ticket_logs ADD COLUMN IF NOT EXISTS actor_name VARCHAR(150) NULL AFTER admin_id;
