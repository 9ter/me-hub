<?php
declare(strict_types=1);

/**
 * นำเข้าพนักงานจาก IT Hub ครั้งแรก (อ่านอย่างเดียว ไม่เขียนกลับ และไม่ sync ภายหลัง)
 * - IT Hub เก็บ 1 แถวต่อ 1 บริษัทที่สังกัด → รวมเป็น 1 คนต่อ source_user_id
 * - ข้ามคนที่มีอยู่แล้วใน Me Hub (source_key เดิม หรือ E-mail ซ้ำ) จึงรันซ้ำได้โดยไม่ทับข้อมูลที่แก้ไว้
 * ใช้: php api/bin/import-ithub-employees.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../src/bootstrap.php';

$dry = in_array('--dry-run', $argv, true);
$file = cfg('ithub_config_file', '/var/www/IT-Hub/api/config.php');
if (!is_readable($file)) {
    fwrite(STDERR, "อ่าน config ของ IT Hub ไม่ได้: $file\n");
    exit(1);
}
$c = (require $file)['db'];
$src = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'] ?? 3306, $c['name']), $c['user'], $c['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$rows = $src->query('SELECT id, source_user_id, full_name, email, phone, company, department, position, is_active
    FROM employees ORDER BY is_active DESC, id')->fetchAll();

$people = [];
foreach ($rows as $r) {
    $key = $r['source_user_id'] ? 'ithub:u' . $r['source_user_id'] : 'ithub:m' . $r['id'];
    if (!isset($people[$key])) {
        $people[$key] = $r + ['companies' => []];
    }
    $p = &$people[$key];
    if ($r['company'] && !in_array($r['company'], $p['companies'], true)) $p['companies'][] = $r['company'];
    if ($r['is_active']) $p['is_active'] = 1;
    unset($p);
}

$existsKey = db()->prepare('SELECT COUNT(*) FROM employees WHERE source_key = ?');
$existsEmail = db()->prepare('SELECT COUNT(*) FROM employees WHERE email = ?');
$insert = db()->prepare('INSERT INTO employees (full_name, email, phone, company, department, position, is_active, source_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$added = $skipped = 0;
foreach ($people as $key => $p) {
    $email = $p['email'] ? mb_strtolower(trim($p['email'])) : null;
    if (!valid_email($email)) $email = null;
    $existsKey->execute([$key]);
    $dup = (int)$existsKey->fetchColumn();
    if (!$dup && $email) {
        $existsEmail->execute([$email]);
        $dup = (int)$existsEmail->fetchColumn();
    }
    if ($dup) {
        $skipped++;
        continue;
    }
    if (!$dry) {
        $insert->execute([mb_substr(trim($p['full_name']), 0, 150), $email, $p['phone'] ?: null, mb_substr(implode(', ', $p['companies']), 0, 255) ?: null,
            $p['department'] ?: null, $p['position'] ?: null, (int)$p['is_active'], $key]);
    }
    $added++;
}
printf("%sIT Hub: %d แถว = %d คน → เพิ่ม %d คน, ข้าม (มีอยู่แล้ว) %d คน\n", $dry ? '[dry-run] ' : '', count($rows), count($people), $added, $skipped);
