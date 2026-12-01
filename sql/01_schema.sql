-- Me Hub — โครงสร้างตาราง (รันใน database `me-hub`)
-- ใบแจ้งซ่อม FM-ME-005 ฝ่ายวิศวกรรมซ่อมบำรุง

SET NAMES utf8mb4;

-- ผู้ดูแลระบบ / เจ้าหน้าที่ซ่อมบำรุง (login แยกจาก ERP)
CREATE TABLE IF NOT EXISTS `admins` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`       VARCHAR(50)  NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL,
  `display_name`   VARCHAR(100) NOT NULL,
  `position`       VARCHAR(100) NULL COMMENT 'ตำแหน่งที่แสดงใต้ลายเซ็น',
  `signature_data` MEDIUMTEXT   NULL COMMENT 'PNG data URL — ใช้พิมพ์ลงช่องลงนาม',
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login_at`  DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- บันทึก login ผิด (กัน brute force)
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip`           VARCHAR(45)  NOT NULL,
  `username`     VARCHAR(50)  NULL,
  `attempted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_ip` (`ip`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ทะเบียนเครื่องจักร (ใช้ใน QR และช่อง "รหัสเครื่องจักร")
CREATE TABLE IF NOT EXISTS `machines` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `machine_code`     VARCHAR(40)  NOT NULL,
  `name`             VARCHAR(150) NOT NULL,
  `location`         VARCHAR(150) NULL COMMENT 'สถานที่ตั้ง',
  `department`       VARCHAR(150) NULL,
  `responsible_name` VARCHAR(150) NULL COMMENT 'ผู้รับผิดชอบเครื่องจักร',
  `brand_model`      VARCHAR(150) NULL,
  `serial_no`        VARCHAR(100) NULL,
  `notes`            TEXT         NULL,
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_machines_code` (`machine_code`),
  KEY `idx_machines_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รายชื่อช่าง (ใช้เลือกใน "กำหนดช่างผู้รับผิดชอบ")
CREATE TABLE IF NOT EXISTS `technicians` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `position`   VARCHAR(100) NULL,
  `phone`      VARCHAR(30)  NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_technicians_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ใบแจ้งซ่อม FM-ME-005 — คอลัมน์เรียงตามส่วนของแบบฟอร์ม
-- signoffs (JSON): {"requester"|"approver"|"receiver"|"assigner"|"repairer"|"owner"|"inspector": {name, at, admin_id}}
CREATE TABLE IF NOT EXISTS `tickets` (
  `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_no`            VARCHAR(20)  NOT NULL COMMENT 'เช่น ME-6912-0001',
  `work_type`            ENUM('repair','build','general') NOT NULL DEFAULT 'repair' COMMENT 'งานซ่อม / งานสร้าง / งานทั่วไป',
  `priority`             ENUM('normal','urgent') NOT NULL DEFAULT 'normal',
  `status`               ENUM('new','approved','in_progress','waiting','repaired','closed','rejected','cancelled') NOT NULL DEFAULT 'new',

  -- ผู้แจ้งกรอก
  `machine_id`           INT UNSIGNED NULL,
  `machine_name`         VARCHAR(150) NOT NULL COMMENT 'เครื่องจักรที่เสีย (snapshot)',
  `machine_code`         VARCHAR(40)  NULL,
  `location`             VARCHAR(150) NULL COMMENT 'สถานที่ตั้ง',
  `broken_at`            DATETIME     NULL COMMENT 'วันที่/เวลาเครื่องจักรเสีย',
  `symptom`              TEXT         NOT NULL COMMENT 'อาการที่เสีย / รายละเอียดของงาน',
  `requester_name`       VARCHAR(150) NOT NULL,
  `requester_dept`       VARCHAR(150) NULL,
  `requester_phone`      VARCHAR(30)  NULL,
  `requester_signature`  MEDIUMTEXT   NULL,
  `photo_path`           VARCHAR(255) NULL,

  -- ผู้อนุมัติ
  `approval`             ENUM('approved','rejected') NULL,
  `approval_note`        VARCHAR(255) NULL COMMENT 'เหตุผลไม่อนุมัติ',

  -- สาเหตุของปัญหา / กำหนดช่าง
  `causes`               JSON         NULL COMMENT '["no_maintenance","misuse","poor_parts","other"]',
  `cause_other`          VARCHAR(150) NULL,
  `cause_detail`         TEXT         NULL,
  `assigned_technicians` VARCHAR(255) NULL COMMENT 'กำหนดช่างผู้รับผิดชอบ',

  -- รายละเอียดในการแก้ไข
  `fix_method`           ENUM('outsource','internal') NULL,
  `outsource_vendor`     VARCHAR(150) NULL,
  `fix_detail`           TEXT         NULL,

  -- เป้าหมายการปฏิบัติงาน
  `repair_started_at`    DATETIME     NULL,
  `repair_finished_at`   DATETIME     NULL,
  `duration_text`        VARCHAR(100) NULL COMMENT 'ระยะเวลาดำเนินการ (ว่าง = คำนวณจากวันเริ่ม/เสร็จ)',

  -- ตรวจรับและส่งมอบงาน
  `inspection_result`    ENUM('usable','unusable') NULL,
  `inspection_note`      VARCHAR(255) NULL,

  `signoffs`             JSON         NULL,
  `internal_note`        TEXT         NULL COMMENT 'บันทึกภายใน ไม่พิมพ์ในฟอร์ม',
  `created_by`           INT UNSIGNED NULL COMMENT 'admin ที่บันทึกแทน (ว่าง = ผู้แจ้งกรอกเอง)',
  `created_ip`           VARCHAR(45)  NULL,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `closed_at`            DATETIME     NULL,
  `deleted_at`           DATETIME     NULL,
  `deleted_by`           INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tickets_no` (`ticket_no`),
  KEY `idx_tickets_status` (`status`, `deleted_at`),
  KEY `idx_tickets_machine` (`machine_id`),
  KEY `idx_tickets_created` (`created_at`),
  KEY `idx_tickets_ip` (`created_ip`, `created_at`),
  CONSTRAINT `fk_tickets_machine` FOREIGN KEY (`machine_id`) REFERENCES `machines` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประวัติการเปลี่ยนสถานะ/บันทึก
CREATE TABLE IF NOT EXISTS `ticket_logs` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`   INT UNSIGNED NOT NULL,
  `admin_id`    INT UNSIGNED NULL,
  `from_status` VARCHAR(20)  NULL,
  `to_status`   VARCHAR(20)  NULL,
  `note`        VARCHAR(500) NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_logs_ticket` (`ticket_id`),
  CONSTRAINT `fk_ticket_logs_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- เลขที่ใบแจ้งซ่อมรายเดือน (กันเลขซ้ำเมื่อบันทึกพร้อมกัน)
CREATE TABLE IF NOT EXISTS `ticket_counters` (
  `period`  CHAR(4)      NOT NULL COMMENT 'ปปดด พ.ศ.',
  `last_no` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
