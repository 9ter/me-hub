<?php
declare(strict_types=1);

function admin_list(): array
{
    return db()->query('SELECT id, username, display_name, position, is_active, last_login_at, created_at,
        (signature_data IS NOT NULL) AS has_signature FROM admins ORDER BY is_active DESC, display_name')->fetchAll();
}

function admin_save(?int $id, array $body, array $me): array
{
    $in = new Input($body);
    $username = $in->str('username', 50, $id === null, 'ชื่อผู้ใช้');
    $displayName = $in->str('display_name', 100, true, 'ชื่อที่แสดง');
    $position = $in->str('position', 100);
    $active = $in->bool('is_active', true);
    $password = validate_password($in, 'password', $id === null);
    if ($username !== null && !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
        $in->error('username', 'ชื่อผู้ใช้ใช้ได้เฉพาะ a-z 0-9 . _ - อย่างน้อย 3 ตัว');
    }
    if ($id !== null && $id === $me['id'] && !$active) {
        $in->error('is_active', 'ปิดการใช้งานบัญชีตัวเองไม่ได้');
    }
    $in->check();

    try {
        if ($id === null) {
            db()->prepare('INSERT INTO admins (username, password_hash, display_name, position, is_active) VALUES (?, ?, ?, ?, ?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $displayName, $position, $active ? 1 : 0]);
        } else {
            db()->prepare('UPDATE admins SET display_name = ?, position = ?, is_active = ? WHERE id = ?')
                ->execute([$displayName, $position, $active ? 1 : 0, $id]);
            if ($password !== null) {
                db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('ชื่อผู้ใช้นี้มีอยู่แล้ว', 422, ['username' => 'ชื่อผู้ใช้นี้มีอยู่แล้ว']);
        }
        throw $e;
    }
    return admin_list();
}

/** โปรไฟล์ของตัวเอง: ชื่อ ตำแหน่ง ลายเซ็น */
function profile_get(array $me): array
{
    $stmt = db()->prepare('SELECT id, username, display_name, position, signature_data FROM admins WHERE id = ?');
    $stmt->execute([$me['id']]);
    return $stmt->fetch();
}

function profile_save(array $body, array $me): array
{
    $in = new Input($body);
    $displayName = $in->str('display_name', 100, true, 'ชื่อที่แสดง');
    $position = $in->str('position', 100);
    $fields = ['display_name = ?', 'position = ?'];
    $params = [$displayName, $position];
    if ($in->has('signature_data')) {
        $fields[] = 'signature_data = ?';
        $params[] = $in->value('signature_data') ? validate_signature($in, 'signature_data', true) : null;
    }
    $in->check();
    db()->prepare('UPDATE admins SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute([...$params, $me['id']]);
    return profile_get($me);
}

function change_own_password(array $body, array $me): array
{
    $in = new Input($body);
    $current = $in->str('current_password', 200, true, 'รหัสผ่านปัจจุบัน');
    $new = validate_password($in, 'new_password');
    $in->check();
    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$me['id']]);
    if (!password_verify((string)$current, (string)$stmt->fetchColumn())) {
        fail('รหัสผ่านปัจจุบันไม่ถูกต้อง', 422, ['current_password' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง']);
    }
    db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash((string)$new, PASSWORD_DEFAULT), $me['id']]);
    return ['ok' => true];
}
