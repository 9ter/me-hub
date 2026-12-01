#!/usr/bin/env bash
# สร้างฐานข้อมูล `me-hub` + ผู้ใช้ mehub@localhost + เขียน api/config.php + import schema
# ใช้: sudo bash /var/www/Me-Hub/deploy/setup-db.sh
# รันซ้ำได้: ถ้ามี config.php อยู่แล้วจะใช้รหัสผ่านเดิม และ schema ใช้ CREATE TABLE IF NOT EXISTS
set -Eeuo pipefail

root=/var/www/Me-Hub
config=$root/api/config.php
db='me-hub'
user='mehub'

[[ ${EUID} -eq 0 ]] || { echo 'ต้องรันด้วย sudo' >&2; exit 1; }

if [[ -f $config ]] && grep -q "'pass' => '[^']\+'" "$config"; then
    pass=$(php -r "echo (require '$config')['db']['pass'];")
    echo "ใช้รหัสผ่านเดิมจาก $config"
else
    pass=$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-32)
    sed "s/'pass' => ''/'pass' => '$pass'/" "$root/api/config.example.php" > "$config"
    echo "เขียน $config แล้ว"
fi
chown erp:www-data "$config"
chmod 640 "$config"

mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$user'@'localhost' IDENTIFIED BY '$pass';
ALTER USER '$user'@'localhost' IDENTIFIED BY '$pass';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`$db\`.* TO '$user'@'localhost';
FLUSH PRIVILEGES;
SQL
echo "สร้างฐานข้อมูล $db และผู้ใช้ $user แล้ว"

mysql "$db" < "$root/sql/01_schema.sql"
echo 'import 01_schema.sql แล้ว'
sudo -u erp php "$root/api/bin/migrate.php"

install -d -o erp -g www-data -m 2775 "$root/storage/uploads"

php -r "require '$root/api/src/bootstrap.php'; echo 'ทดสอบเชื่อมต่อ: ', db()->query('SELECT COUNT(*) FROM tickets')->fetchColumn(), \" ใบแจ้งซ่อม\n\";"
echo
echo 'ขั้นต่อไป: สร้างผู้ดูแลคนแรก'
echo "  php $root/api/bin/create-admin.php <username> \"<ชื่อที่แสดง>\""
