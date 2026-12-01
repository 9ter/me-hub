<?php
declare(strict_types=1);

/**
 * รัน sql/02_*.sql ขึ้นไป (เปลี่ยนโครงสร้างที่รันซ้ำได้) ด้วยผู้ใช้ DB ใน config.php
 * ใช้: php api/bin/migrate.php
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../src/bootstrap.php';

$files = glob(__DIR__ . '/../../sql/0[2-9]_*.sql');
sort($files);
foreach ($files as $file) {
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        db()->exec($stmt);
    }
    echo 'OK ', basename($file), "\n";
}
