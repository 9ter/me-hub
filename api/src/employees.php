<?php
declare(strict_types=1);

/** รายชื่อพนักงาน (ไม่ส่งรูปลายเซ็นออกไป) */
function employee_list(array $q = []): array
{
    $sql = 'SELECT id, full_name, email, phone, company, department, position, is_active, source_key,
        (signature_data IS NOT NULL) AS has_signature, created_at, updated_at FROM employees';
    if (!empty($q['active'])) {
        $sql .= ' WHERE is_active = 1';
    }
    return db()->query($sql . ' ORDER BY is_active DESC, department, full_name')->fetchAll();
}

function valid_email(?string $email): bool
{
    return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $email);
}

function employee_save(?int $id, array $body): array
{
    $in = new Input($body);
    $data = [
        'full_name' => $in->str('full_name', 150, true, 'ชื่อ-นามสกุล'),
        'email' => ($e = $in->str('email', 150)) === null ? null : mb_strtolower($e),
        'phone' => $in->str('phone', 50),
        'company' => $in->str('company', 255),
        'department' => $in->str('department', 255),
        'position' => $in->str('position', 255),
        'is_active' => $in->bool('is_active', true) ? 1 : 0,
    ];
    if ($data['email'] !== null && !valid_email($data['email'])) {
        $in->error('email', 'E-mail ไม่ถูกต้อง');
    }
    $in->check();
    if ($id === null) {
        db()->prepare('INSERT INTO employees (full_name, email, phone, company, department, position, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_values($data));
    } else {
        $stmt = db()->prepare('UPDATE employees SET full_name = ?, email = ?, phone = ?, company = ?, department = ?, position = ?, is_active = ? WHERE id = ?');
        $stmt->execute([...array_values($data), $id]);
    }
    return employee_list();
}

/** ลบได้เสมอ — คำขอลายเซ็นเดิมเก็บชื่อ/อีเมลแบบ snapshot ไว้แล้ว */
function employee_delete(int $id): array
{
    db()->prepare("UPDATE sign_requests SET status = 'cancelled', token_hash = NULL WHERE employee_id = ? AND status = 'pending'")->execute([$id]);
    db()->prepare('DELETE FROM employees WHERE id = ?')->execute([$id]);
    return employee_list();
}

function employee_clear_signature(int $id): array
{
    db()->prepare('UPDATE employees SET signature_data = NULL WHERE id = ?')->execute([$id]);
    return employee_list();
}
