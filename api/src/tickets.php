<?php
declare(strict_types=1);

/** เลขที่ใบแจ้งซ่อม ME-ปปดด-#### — counter ในตาราง ticket_counters จึงไม่ซ้ำแม้บันทึกพร้อมกัน */
function next_ticket_no(): string
{
    $period = thai_year_month();
    db()->prepare('INSERT INTO ticket_counters (period, last_no) VALUES (?, LAST_INSERT_ID(1))
        ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)')->execute([$period]);
    $n = (int)db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return sprintf('%s-%s-%04d', cfg('ticket_prefix', 'ME'), $period, $n);
}

function find_machine(?int $id): ?array
{
    if (!$id) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM machines WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** ส่วน "ผู้แจ้งกรอก" — ใช้ทั้งตอนสร้างและตอน admin แก้ไข */
function requester_fields(Input $in, bool $partial): array
{
    $data = [];
    $need = fn(string $k) => !$partial || $in->has($k);

    if ($need('work_type')) $data['work_type'] = $in->enum('work_type', array_keys(WORK_TYPES), true, 'ประเภทงาน', 'repair');
    if ($need('priority')) $data['priority'] = $in->enum('priority', array_keys(PRIORITIES), false, 'ความเร่งด่วน', 'normal');

    if ($need('machine_id') || $need('machine_name')) {
        $machine = find_machine($in->int('machine_id', 1));
        if ($in->value('machine_id') && !$machine) {
            $in->error('machine_id', 'ไม่พบเครื่องจักรที่เลือก');
        }
        $data['machine_id'] = $machine['id'] ?? null;
        $data['machine_name'] = $in->str('machine_name', 150, !$machine, 'เครื่องจักรที่เสีย') ?? $machine['name'] ?? null;
        $data['machine_code'] = normalize_machine_code($in->str('machine_code', 40)) ?? $machine['machine_code'] ?? null;
        if ($machine) {
            $data['machine_code'] = $machine['machine_code'];
        }
        $data['location'] = $in->str('location', 150) ?? $machine['location'] ?? null;
    } elseif ($in->has('location')) {
        $data['location'] = $in->str('location', 150);
    }
    if ($need('broken_at')) $data['broken_at'] = $in->datetime('broken_at', false, 'วันที่เครื่องจักรเสีย');
    if ($need('symptom')) $data['symptom'] = $in->str('symptom', 5000, true, 'อาการที่เสีย / รายละเอียดของงาน');
    if ($need('requester_name')) $data['requester_name'] = $in->str('requester_name', 150, true, 'ชื่อผู้แจ้ง');
    if ($need('requester_dept')) $data['requester_dept'] = $in->str('requester_dept', 150);
    if ($need('requester_phone')) $data['requester_phone'] = $in->str('requester_phone', 30);

    if (isset($data['broken_at']) && strtotime($data['broken_at']) > time() + 3600) {
        $in->error('broken_at', 'วันที่เครื่องจักรเสียต้องไม่อยู่ในอนาคต');
    }
    return $data;
}

function create_ticket(array $body, ?array $photo, ?array $admin = null): array
{
    if ($admin === null) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM tickets WHERE created_ip = ? AND created_by IS NULL AND created_at > NOW() - INTERVAL 10 MINUTE');
        $stmt->execute([client_ip()]);
        if ((int)$stmt->fetchColumn() >= (int)cfg('public_submit_limit', 10)) {
            fail('ส่งใบแจ้งซ่อมบ่อยเกินไป กรุณารอสักครู่', 429);
        }
    }

    $in = new Input($body);
    $data = requester_fields($in, false);
    $data['requester_signature'] = validate_signature($in, 'requester_signature', false, 'ลายเซ็นผู้แจ้ง');
    $reportedAt = $admin ? ($in->datetime('reported_at', false, 'วันที่แจ้ง') ?? now()) : now();
    $in->check();

    $data['signoffs'] = json_encode(['requester' => ['name' => $data['requester_name'], 'at' => $reportedAt, 'admin_id' => null]], JSON_UNESCAPED_UNICODE);
    $data['photo_path'] = ($photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? store_upload($photo) : null;
    $data['ticket_no'] = next_ticket_no();
    $data['created_by'] = $admin['id'] ?? null;
    $data['created_ip'] = client_ip();
    $data['created_at'] = $reportedAt;

    $cols = array_keys($data);
    db()->prepare('INSERT INTO tickets (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
        ->execute(array_values($data));
    $id = (int)db()->lastInsertId();
    add_log($id, $admin['id'] ?? null, null, 'new', $admin ? 'บันทึกใบแจ้งซ่อมแทนผู้แจ้ง' : 'ผู้แจ้งส่งใบแจ้งซ่อม');

    return ['id' => $id, 'ticket_no' => $data['ticket_no']];
}

function add_log(int $ticketId, ?int $adminId, ?string $from, ?string $to, ?string $note, ?string $actor = null): void
{
    db()->prepare('INSERT INTO ticket_logs (ticket_id, admin_id, actor_name, from_status, to_status, note) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$ticketId, $adminId, $actor === null ? null : mb_substr($actor, 0, 150), $from, $to, $note === null ? null : mb_substr($note, 0, 500)]);
}

function ticket_row(int $id, bool $withDeleted = true): array
{
    $stmt = db()->prepare('SELECT * FROM tickets WHERE id = ?' . ($withDeleted ? '' : ' AND deleted_at IS NULL'));
    $stmt->execute([$id]);
    return $stmt->fetch() ?: fail('ไม่พบใบแจ้งซ่อม', 404);
}

function decode_signoffs(?string $json): array
{
    $value = $json ? json_decode($json, true) : [];
    return is_array($value) ? $value : [];
}

/** ระยะเวลาดำเนินการจากวันเริ่ม–เสร็จ เช่น "1 วัน 3 ชม. 20 นาที" */
function duration_label(?string $from, ?string $to): ?string
{
    if (!$from || !$to || ($s = strtotime($to) - strtotime($from)) < 0) {
        return null;
    }
    $m = intdiv($s, 60);
    $parts = [];
    if ($d = intdiv($m, 1440)) $parts[] = "$d วัน";
    if ($h = intdiv($m % 1440, 60)) $parts[] = "$h ชม.";
    if (($mm = $m % 60) || !$parts) $parts[] = "$mm นาที";
    return implode(' ', $parts);
}

function ticket_admin(int $id): array
{
    $t = ticket_row($id);
    $t['causes'] = $t['causes'] ? (json_decode($t['causes'], true) ?: []) : [];
    $t['signoffs'] = (object)sign_attach_images(decode_signoffs($t['signoffs']), $t['requester_signature']);
    $t['sign_requests'] = (object)sign_pending_for_ticket($id);
    unset($t['requester_signature'], $t['created_ip']);
    $t['has_photo'] = $t['photo_path'] !== null;
    unset($t['photo_path']);
    $t['duration_auto'] = duration_label($t['repair_started_at'], $t['repair_finished_at']);

    $stmt = db()->prepare('SELECT l.*, a.display_name AS admin_name FROM ticket_logs l LEFT JOIN admins a ON a.id = l.admin_id WHERE l.ticket_id = ? ORDER BY l.id');
    $stmt->execute([$id]);
    $t['logs'] = $stmt->fetchAll();
    return $t;
}

function ticket_public(string $no): array
{
    $stmt = db()->prepare('SELECT id, ticket_no, work_type, priority, status, machine_name, machine_code, location, approval,
            repair_started_at, repair_finished_at, closed_at, created_at
        FROM tickets WHERE ticket_no = ? AND deleted_at IS NULL');
    $stmt->execute([mb_strtoupper(trim($no))]);
    $t = $stmt->fetch() ?: fail('ไม่พบเลขที่ใบแจ้งซ่อมนี้', 404);
    $stmt = db()->prepare('SELECT to_status, created_at FROM ticket_logs WHERE ticket_id = ? AND to_status IS NOT NULL ORDER BY id');
    $stmt->execute([$t['id']]);
    $t['timeline'] = $stmt->fetchAll();
    unset($t['id']);
    return $t;
}

function ticket_filters(array $q): array
{
    $where = [];
    $params = [];
    $where[] = !empty($q['deleted']) ? 't.deleted_at IS NOT NULL' : 't.deleted_at IS NULL';
    if (($term = trim((string)($q['q'] ?? ''))) !== '') {
        $where[] = '(t.ticket_no LIKE ? OR t.machine_name LIKE ? OR t.machine_code LIKE ? OR t.requester_name LIKE ? OR t.symptom LIKE ? OR t.assigned_technicians LIKE ?)';
        array_push($params, ...array_fill(0, 6, like($term)));
    }
    $status = (string)($q['status'] ?? '');
    if ($status === 'open') {
        $where[] = 't.status IN (' . implode(',', array_fill(0, count(OPEN_STATUSES), '?')) . ')';
        array_push($params, ...OPEN_STATUSES);
    } elseif (isset(TICKET_STATUSES[$status])) {
        $where[] = 't.status = ?';
        $params[] = $status;
    }
    if (isset(WORK_TYPES[$q['work_type'] ?? ''])) {
        $where[] = 't.work_type = ?';
        $params[] = $q['work_type'];
    }
    if (isset(PRIORITIES[$q['priority'] ?? ''])) {
        $where[] = 't.priority = ?';
        $params[] = $q['priority'];
    }
    if (!empty($q['machine_id'])) {
        $where[] = 't.machine_id = ?';
        $params[] = (int)$q['machine_id'];
    }
    foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
        $d = (string)($q[$key] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            $where[] = "t.created_at $op ?";
            $params[] = $key === 'to' ? date('Y-m-d', strtotime($d . ' +1 day')) : $d;
        }
    }
    return [implode(' AND ', $where), $params];
}

const TICKET_LIST_COLUMNS = 't.id, t.ticket_no, t.work_type, t.priority, t.status, t.machine_id, t.machine_name, t.machine_code, t.location,
    t.symptom, t.requester_name, t.requester_dept, t.assigned_technicians, t.broken_at, t.repair_started_at, t.repair_finished_at,
    t.closed_at, t.created_at, t.updated_at, t.deleted_at';

function ticket_list(array $q): array
{
    [$where, $params] = ticket_filters($q);
    $sql = 'SELECT ' . TICKET_LIST_COLUMNS . " FROM tickets t WHERE $where ORDER BY (t.status = 'new') DESC, t.id DESC";
    return paginate($sql, $params, (int)($q['page'] ?? 1), (int)($q['per_page'] ?? 25));
}

function ticket_export_csv(array $q): never
{
    [$where, $params] = ticket_filters($q);
    $stmt = db()->prepare('SELECT ' . TICKET_LIST_COLUMNS . ", t.cause_detail, t.fix_method, t.outsource_vendor, t.fix_detail, t.inspection_result
        FROM tickets t WHERE $where ORDER BY t.id DESC LIMIT 20000");
    $stmt->execute($params);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="me-hub-tickets-' . date('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // ให้ Excel อ่านภาษาไทยถูก
    fputcsv($out, ['เลขที่', 'วันที่แจ้ง', 'ประเภทงาน', 'ความเร่งด่วน', 'สถานะ', 'รหัสเครื่องจักร', 'เครื่องจักร', 'สถานที่ตั้ง',
        'วันเวลาที่เสีย', 'อาการ/รายละเอียด', 'ผู้แจ้ง', 'หน่วยงาน', 'ช่างผู้รับผิดชอบ', 'สาเหตุ', 'วิธีแก้ไข', 'บริษัทภายนอก',
        'รายละเอียดการแก้ไข', 'เริ่มซ่อม', 'ซ่อมเสร็จ', 'ระยะเวลา', 'ผลตรวจรับ', 'ปิดงาน'], escape: '');
    while ($r = $stmt->fetch()) {
        // กันสูตร Excel จากข้อความที่ผู้ใช้พิมพ์ (CSV injection)
        $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
        fputcsv($out, array_map($safe, [
            $r['ticket_no'], $r['created_at'], WORK_TYPES[$r['work_type']] ?? '', PRIORITIES[$r['priority']] ?? '',
            TICKET_STATUSES[$r['status']] ?? '', $r['machine_code'], $r['machine_name'], $r['location'], $r['broken_at'],
            $r['symptom'], $r['requester_name'], $r['requester_dept'], $r['assigned_technicians'], $r['cause_detail'],
            FIX_METHODS[$r['fix_method'] ?? ''] ?? '', $r['outsource_vendor'], $r['fix_detail'], $r['repair_started_at'],
            $r['repair_finished_at'], duration_label($r['repair_started_at'], $r['repair_finished_at']),
            INSPECTION_RESULTS[$r['inspection_result'] ?? ''] ?? '', $r['closed_at'],
        ]), escape: '');
    }
    fclose($out);
    exit;
}

/**
 * บันทึกส่วนต่างๆ ของใบแจ้งซ่อม (ส่งเฉพาะ field ที่ต้องการแก้)
 * ช่องลงนามอยู่ใน signatures.php
 */
function update_ticket(int $id, array $body, array $admin): array
{
    $t = ticket_row($id, false);
    $in = new Input($body);
    $data = requester_fields($in, true);

    if ($in->has('approval')) $data['approval'] = $in->enum('approval', ['approved', 'rejected'], false, 'ผลการอนุมัติ');
    if ($in->has('approval_note')) $data['approval_note'] = $in->str('approval_note', 255);
    if ($in->has('causes')) $data['causes'] = json_encode($in->set('causes', array_keys(CAUSES)));
    if ($in->has('cause_other')) $data['cause_other'] = $in->str('cause_other', 150);
    if ($in->has('cause_detail')) $data['cause_detail'] = $in->str('cause_detail', 5000);
    if ($in->has('assigned_technicians')) $data['assigned_technicians'] = $in->str('assigned_technicians', 255);
    if ($in->has('fix_method')) $data['fix_method'] = $in->enum('fix_method', array_keys(FIX_METHODS), false, 'วิธีแก้ไข');
    if ($in->has('outsource_vendor')) $data['outsource_vendor'] = $in->str('outsource_vendor', 150);
    if ($in->has('fix_detail')) $data['fix_detail'] = $in->str('fix_detail', 5000);
    if ($in->has('repair_started_at')) $data['repair_started_at'] = $in->datetime('repair_started_at', false, 'วันที่เริ่มซ่อม');
    if ($in->has('repair_finished_at')) $data['repair_finished_at'] = $in->datetime('repair_finished_at', false, 'วันที่ซ่อมแล้ว');
    if ($in->has('duration_text')) $data['duration_text'] = $in->str('duration_text', 100);
    if ($in->has('inspection_result')) $data['inspection_result'] = $in->enum('inspection_result', array_keys(INSPECTION_RESULTS), false, 'ผลตรวจรับ');
    if ($in->has('inspection_note')) $data['inspection_note'] = $in->str('inspection_note', 255);
    if ($in->has('internal_note')) $data['internal_note'] = $in->str('internal_note', 5000);

    $start = $data['repair_started_at'] ?? $t['repair_started_at'];
    $finish = $data['repair_finished_at'] ?? $t['repair_finished_at'];
    if ($start && $finish && strtotime($finish) < strtotime($start)) {
        $in->error('repair_finished_at', 'วันที่ซ่อมแล้วต้องไม่ก่อนวันที่เริ่มซ่อม');
    }

    // ช่องลงนามแก้ผ่าน signatures.php เท่านั้น (ขอลายเซ็นทางอีเมล / ลงนามโดยฉัน / ล้าง)

    $explicit = $in->has('status') ? $in->enum('status', array_keys(TICKET_STATUSES), false, 'สถานะ') : null;
    $note = $in->str('note', 500);
    $in->check();

    // สถานะอัตโนมัติจากส่วนที่เพิ่งกรอก (ถ้าไม่ได้เลือกสถานะเอง)
    $from = $t['status'];
    $to = $from;
    $auto = null;
    if ($explicit !== null && $explicit !== $from) {
        $to = $explicit;
    } elseif ($from !== 'cancelled') {
        $changed = fn(string $k) => array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== $t[$k];
        if ($changed('approval') && in_array($to, ['new', 'approved', 'rejected'], true)) {
            $to = $data['approval'] === 'approved' ? 'approved' : 'rejected';
            $auto = $data['approval'] === 'approved' ? 'อนุมัติ' : 'ไม่อนุมัติ';
        }
        if ($changed('repair_started_at') && in_array($to, ['new', 'approved'], true)) {
            [$to, $auto] = ['in_progress', 'บันทึกวันที่เริ่มซ่อม'];
        }
        if ($changed('repair_finished_at') && in_array($to, ['new', 'approved', 'in_progress', 'waiting'], true)) {
            [$to, $auto] = ['repaired', 'บันทึกวันที่ซ่อมแล้ว'];
        }
        if ($changed('inspection_result') && in_array($to, OPEN_STATUSES, true)) {
            [$to, $auto] = $data['inspection_result'] === 'usable' ? ['closed', 'ตรวจรับ: ใช้งานได้'] : ['in_progress', 'ตรวจรับ: ใช้งานไม่ได้ ส่งกลับซ่อม'];
        } elseif ($changed('inspection_result') && $to === 'closed' && $data['inspection_result'] === 'unusable') {
            [$to, $auto] = ['in_progress', 'ตรวจรับ: ใช้งานไม่ได้ ส่งกลับซ่อม'];
        }
    }
    if ($to !== $from) {
        $data['status'] = $to;
        $data['closed_at'] = $to === 'closed' ? now() : null;
    }

    if ($data) {
        $set = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($data)));
        db()->prepare("UPDATE tickets SET $set WHERE id = ?")->execute([...array_values($data), $id]);
    }
    if ($to !== $from) {
        add_log($id, $admin['id'], $from, $to, $note ?? ($auto ? "อัตโนมัติ: $auto" : null));
    } elseif ($note !== null) {
        add_log($id, $admin['id'], null, null, $note);
    }
    return ticket_admin($id);
}

function ticket_delete(int $id, array $admin): array
{
    $t = ticket_row($id, false);
    db()->prepare('UPDATE tickets SET deleted_at = NOW(), deleted_by = ? WHERE id = ?')->execute([$admin['id'], $id]);
    db()->prepare("UPDATE sign_requests SET status = 'cancelled', token_hash = NULL WHERE status = 'pending' AND ticket_id = ?")->execute([$id]);
    add_log($id, $admin['id'], null, null, 'ลบใบแจ้งซ่อม ' . $t['ticket_no']);
    return ['ok' => true];
}

function ticket_restore(int $id, array $admin): array
{
    ticket_row($id);
    db()->prepare('UPDATE tickets SET deleted_at = NULL, deleted_by = NULL WHERE id = ?')->execute([$id]);
    add_log($id, $admin['id'], null, null, 'กู้คืนใบแจ้งซ่อม');
    return ticket_admin($id);
}

/**
 * จัดการหลายใบพร้อมกันจากหน้ารายการ
 * delete = ย้ายไปถังขยะ (กู้คืนได้), restore = กู้คืน, purge = ลบถาวร (เฉพาะใบที่อยู่ในถังขยะแล้ว — ลบรูปแนบ ลายเซ็น และประวัติด้วย)
 */
function ticket_bulk(string $action, array $body, array $admin): array
{
    $in = new Input($body);
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($body['ids'] ?? null) ? $body['ids'] : []), fn($v) => $v > 0)));
    if (!$ids) $in->error('ids', 'กรุณาเลือกใบแจ้งซ่อม');
    if (count($ids) > 500) $in->error('ids', 'เลือกได้ครั้งละไม่เกิน 500 ใบ');
    $in->check();
    $place = implode(',', array_fill(0, count($ids), '?'));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $where = ['delete' => 'deleted_at IS NULL', 'restore' => 'deleted_at IS NOT NULL', 'purge' => 'deleted_at IS NOT NULL'][$action];
        $stmt = $pdo->prepare("SELECT id, ticket_no, photo_path FROM tickets WHERE id IN ($place) AND $where FOR UPDATE");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
        $found = array_map(fn($r) => (int)$r['id'], $rows);
        if ($found) {
            $in2 = implode(',', array_fill(0, count($found), '?'));
            if ($action === 'delete') {
                $pdo->prepare("UPDATE tickets SET deleted_at = NOW(), deleted_by = ? WHERE id IN ($in2)")->execute([$admin['id'], ...$found]);
                // ลิงก์ขอลายเซ็นที่ค้างอยู่ใช้ไม่ได้อีก
                $pdo->prepare("UPDATE sign_requests SET status = 'cancelled', token_hash = NULL WHERE status = 'pending' AND ticket_id IN ($in2)")->execute($found);
                foreach ($rows as $r) add_log((int)$r['id'], $admin['id'], null, null, 'ลบใบแจ้งซ่อม ' . $r['ticket_no']);
            } elseif ($action === 'restore') {
                $pdo->prepare("UPDATE tickets SET deleted_at = NULL, deleted_by = NULL WHERE id IN ($in2)")->execute($found);
                foreach ($rows as $r) add_log((int)$r['id'], $admin['id'], null, null, 'กู้คืนใบแจ้งซ่อม');
            } else {
                $pdo->prepare("DELETE FROM sign_requests WHERE ticket_id IN ($in2)")->execute($found);
                $pdo->prepare("DELETE FROM ticket_logs WHERE ticket_id IN ($in2)")->execute($found);
                $pdo->prepare("DELETE FROM tickets WHERE id IN ($in2)")->execute($found);
                error_log('[me-hub] admin ' . $admin['id'] . ' purged tickets: ' . implode(',', array_column($rows, 'ticket_no')));
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($action === 'purge') {
        foreach ($rows as $r) delete_upload($r['photo_path']); // ลบไฟล์หลัง commit สำเร็จ
    }
    return ['ok' => true, 'count' => count($rows)];
}

function ticket_photo(int $id): never
{
    $stmt = db()->prepare('SELECT photo_path FROM tickets WHERE id = ?');
    $stmt->execute([$id]);
    send_upload((string)($stmt->fetchColumn() ?: fail('ไม่มีรูป', 404)));
}

function dashboard(): array
{
    $counts = array_fill_keys(array_keys(TICKET_STATUSES), 0);
    foreach (db()->query('SELECT status, COUNT(*) c FROM tickets WHERE deleted_at IS NULL GROUP BY status') as $r) {
        $counts[$r['status']] = (int)$r['c'];
    }
    $open = implode(',', array_map(fn($s) => db()->quote($s), OPEN_STATUSES));
    $month = date('Y-m-01');
    $one = fn(string $sql, array $p = []) => (function () use ($sql, $p) {
        $s = db()->prepare($sql);
        $s->execute($p);
        return $s->fetchColumn();
    })();

    $topMachines = db()->query("SELECT COALESCE(machine_code, '') AS machine_code, machine_name, COUNT(*) AS c
        FROM tickets WHERE deleted_at IS NULL AND created_at >= NOW() - INTERVAL 90 DAY
        GROUP BY COALESCE(machine_id, machine_name), machine_code, machine_name ORDER BY c DESC LIMIT 8")->fetchAll();

    $byMonth = db()->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c FROM tickets
        WHERE deleted_at IS NULL AND created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 11 MONTH)
        GROUP BY ym ORDER BY ym")->fetchAll();

    $recent = db()->query('SELECT ' . TICKET_LIST_COLUMNS . " FROM tickets t WHERE t.deleted_at IS NULL AND t.status IN ($open)
        ORDER BY (t.priority = 'urgent') DESC, t.id DESC LIMIT 10")->fetchAll();

    return [
        'counts' => $counts,
        'open' => array_sum(array_intersect_key($counts, array_flip(OPEN_STATUSES))),
        'urgent_open' => (int)$one("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND priority = 'urgent' AND status IN ($open)"),
        'this_month' => (int)$one('SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND created_at >= ?', [$month]),
        'closed_this_month' => (int)$one('SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND closed_at >= ?', [$month]),
        'avg_repair_minutes' => ($v = $one('SELECT AVG(TIMESTAMPDIFF(MINUTE, repair_started_at, repair_finished_at)) FROM tickets
            WHERE deleted_at IS NULL AND repair_finished_at >= NOW() - INTERVAL 90 DAY AND repair_started_at IS NOT NULL
            AND repair_finished_at >= repair_started_at')) === null ? null : (int)round((float)$v),
        'top_machines' => $topMachines,
        'by_month' => $byMonth,
        'recent_open' => $recent,
    ];
}
