<?php
declare(strict_types=1);

const MACHINE_PUBLIC_COLUMNS = 'id, machine_code, name, location, department';

function normalize_machine_code(?string $code): ?string
{
    return $code === null ? null : mb_strtoupper(trim($code));
}

/** ค้นหาสำหรับช่องเลือกเครื่องจักรในฟอร์มแจ้งซ่อม (สาธารณะ) */
function machine_search_public(array $q): array
{
    $term = trim((string)($q['q'] ?? ''));
    $sql = 'SELECT ' . MACHINE_PUBLIC_COLUMNS . ' FROM machines WHERE is_active = 1';
    $params = [];
    if ($term !== '') {
        $sql .= ' AND (machine_code LIKE ? OR name LIKE ? OR location LIKE ?)';
        array_push($params, like($term), like($term), like($term));
    }
    $stmt = db()->prepare($sql . ' ORDER BY machine_code LIMIT 30');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** หน้าที่เปิดจาก QR บนเครื่องจักร */
function machine_public(string $code): array
{
    $stmt = db()->prepare('SELECT ' . MACHINE_PUBLIC_COLUMNS . ' FROM machines WHERE machine_code = ? AND is_active = 1');
    $stmt->execute([normalize_machine_code($code)]);
    $machine = $stmt->fetch() ?: fail('ไม่พบเครื่องจักรรหัสนี้', 404);

    $placeholders = implode(',', array_fill(0, count(OPEN_STATUSES), '?'));
    $stmt = db()->prepare("SELECT ticket_no, status, symptom, created_at FROM tickets
        WHERE machine_id = ? AND deleted_at IS NULL AND status IN ($placeholders) ORDER BY id DESC LIMIT 10");
    $stmt->execute([$machine['id'], ...OPEN_STATUSES]);
    $machine['open_tickets'] = array_map(function ($t) {
        $t['symptom'] = mb_strimwidth((string)$t['symptom'], 0, 80, '…');
        return $t;
    }, $stmt->fetchAll());
    return $machine;
}

function machine_list(array $q): array
{
    $where = ['1=1'];
    $params = [];
    if (($term = trim((string)($q['q'] ?? ''))) !== '') {
        $where[] = '(m.machine_code LIKE ? OR m.name LIKE ? OR m.location LIKE ? OR m.department LIKE ? OR m.responsible_name LIKE ?)';
        array_push($params, ...array_fill(0, 5, like($term)));
    }
    if (($q['active'] ?? '') !== '') {
        $where[] = 'm.is_active = ?';
        $params[] = (int)(bool)$q['active'];
    }
    $open = implode(',', array_map(fn($s) => db()->quote($s), OPEN_STATUSES));
    $sql = "SELECT m.*,
            (SELECT COUNT(*) FROM tickets t WHERE t.machine_id = m.id AND t.deleted_at IS NULL) AS ticket_count,
            (SELECT COUNT(*) FROM tickets t WHERE t.machine_id = m.id AND t.deleted_at IS NULL AND t.status IN ($open)) AS open_count,
            (SELECT MAX(t.created_at) FROM tickets t WHERE t.machine_id = m.id AND t.deleted_at IS NULL) AS last_ticket_at
        FROM machines m WHERE " . implode(' AND ', $where) . ' ORDER BY m.machine_code';
    if (!empty($q['all'])) {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return ['data' => $stmt->fetchAll()];
    }
    return paginate($sql, $params, (int)($q['page'] ?? 1), (int)($q['per_page'] ?? 50));
}

function machine_detail(int $id): array
{
    $stmt = db()->prepare('SELECT * FROM machines WHERE id = ?');
    $stmt->execute([$id]);
    $machine = $stmt->fetch() ?: fail('ไม่พบเครื่องจักร', 404);
    $stmt = db()->prepare('SELECT id, ticket_no, work_type, status, symptom, requester_name, created_at, repair_started_at, repair_finished_at, closed_at
        FROM tickets WHERE machine_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 200');
    $stmt->execute([$id]);
    $machine['tickets'] = $stmt->fetchAll();
    return $machine;
}

function machine_save(?int $id, array $body): array
{
    $in = new Input($body);
    $code = normalize_machine_code($in->str('machine_code', 40, true, 'รหัสเครื่องจักร'));
    $data = [
        'machine_code' => $code,
        'name' => $in->str('name', 150, true, 'ชื่อเครื่องจักร'),
        'location' => $in->str('location', 150),
        'department' => $in->str('department', 150),
        'responsible_name' => $in->str('responsible_name', 150),
        'brand_model' => $in->str('brand_model', 150),
        'serial_no' => $in->str('serial_no', 100),
        'notes' => $in->str('notes', 5000),
        'is_active' => $in->bool('is_active', true) ? 1 : 0,
    ];
    if ($code !== null && !preg_match('/^[A-Z0-9][A-Z0-9._\-\/]*$/u', $code)) {
        $in->error('machine_code', 'รหัสใช้ได้เฉพาะ A-Z 0-9 . _ - /');
    }
    if ($code !== null) {
        $stmt = db()->prepare('SELECT id FROM machines WHERE machine_code = ? AND id <> ?');
        $stmt->execute([$code, $id ?? 0]);
        if ($stmt->fetchColumn()) {
            $in->error('machine_code', 'รหัสเครื่องจักรนี้มีอยู่แล้ว');
        }
    }
    $in->check();

    try {
        if ($id === null) {
            $cols = array_keys($data);
            db()->prepare('INSERT INTO machines (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($data));
            $id = (int)db()->lastInsertId();
        } else {
            machine_detail($id);
            $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
            db()->prepare("UPDATE machines SET $set WHERE id = ?")->execute([...array_values($data), $id]);
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('รหัสเครื่องจักรนี้มีอยู่แล้ว', 422, ['machine_code' => 'รหัสเครื่องจักรนี้มีอยู่แล้ว']);
        }
        throw $e;
    }
    return machine_detail($id);
}

function machine_delete(int $id): array
{
    machine_detail($id);
    $stmt = db()->prepare('SELECT COUNT(*) FROM tickets WHERE machine_id = ?');
    $stmt->execute([$id]);
    if ((int)$stmt->fetchColumn() > 0) {
        fail('เครื่องจักรนี้มีประวัติแจ้งซ่อมแล้ว ลบไม่ได้ — ให้ปิดการใช้งานแทน', 409);
    }
    db()->prepare('DELETE FROM machines WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}
