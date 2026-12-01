-- Me Hub — สร้างฐานข้อมูล `me-hub` (ชื่อมีขีด ต้องครอบด้วย backtick ทุกครั้ง)
-- วิธีที่แนะนำ: sudo bash /var/www/Me-Hub/deploy/setup-db.sh
--   (สร้าง DB + ผู้ใช้ mehub + สุ่มรหัสผ่าน + เขียน api/config.php + import 01_schema.sql ให้อัตโนมัติ)
-- ถ้าทำเองใน phpMyAdmin ด้วย root: รันไฟล์นี้ แล้วสร้างผู้ใช้และใส่รหัสผ่านใน api/config.php เอง

CREATE DATABASE IF NOT EXISTS `me-hub`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- CREATE USER IF NOT EXISTS 'mehub'@'localhost' IDENTIFIED BY '<รหัสผ่าน>';
-- GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON `me-hub`.* TO 'mehub'@'localhost';
-- FLUSH PRIVILEGES;
