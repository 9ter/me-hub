<?php
declare(strict_types=1);

/**
 * ลงนามในช่องของแบบฟอร์ม FM-ME-005
 * - ขอลายเซ็นทางอีเมล: เลือกพนักงาน → ส่งลิงก์ (ใช้ได้ครั้งเดียว 7 วัน) → พนักงานเปิดลิงก์ วาด/ใช้ลายเซ็นเดิม แล้วยืนยัน
 * - เซ็นที่หน้านี้: admin วาดลายเซ็น / ใช้ลายเซ็นของบัญชีตัวเอง (เก็บสำเนาใน sign_requests)
 * signoffs[role] = {name, at, request_id?, employee_id?, admin_id?}
 */

const SIGN_LINK_DAYS = 7;

function sign_role(string $role): string
{
    isset(SIGNOFF_ROLES[$role]) || fail('ไม่พบช่องลงนามนี้', 404);
    return $role;
}

/** ส่วนของแบบฟอร์มที่ผู้ลงนามแต่ละช่องรับรอง (ใช้ในอีเมลและหน้าลงนาม) */
const SIGN_ROLE_SECTION = [
    'requester' => 'ผู้แจ้งกรอก',
    'approver' => 'ผู้อนุมัติ',
    'receiver' => 'ผู้รับแจ้ง',
    'assigner' => 'สาเหตุของปัญหา / กำหนดช่างผู้รับผิดชอบ',
    'repairer' => 'รายละเอียดในการแก้ไข',
    'owner' => 'ตรวจรับและส่งมอบงาน',
    'inspector' => 'ตรวจรับและส่งมอบงาน',
];

function thai_datetime(?string $dt): string
{
    if (!$dt || ($ts = strtotime($dt)) === false) {
        return '-';
    }
    $months = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    return sprintf('%d %s %d %s น.', (int)date('j', $ts), $months[(int)date('n', $ts)], (int)date('Y', $ts) + 543, date('H:i', $ts));
}

function sign_save_signoffs(int $ticketId, array $signoffs, array $extra = []): void
{
    $data = ['signoffs' => json_encode($signoffs, JSON_UNESCAPED_UNICODE), ...$extra];
    $set = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($data)));
    db()->prepare("UPDATE tickets SET $set WHERE id = ?")->execute([...array_values($data), $ticketId]);
}

function sign_cancel_pending(int $ticketId, string $role): void
{
    db()->prepare("UPDATE sign_requests SET status = 'cancelled', token_hash = NULL WHERE ticket_id = ? AND role = ? AND status = 'pending'")
        ->execute([$ticketId, $role]);
}

function sign_has_signoff(array $t, string $role): bool
{
    $s = decode_signoffs($t['signoffs'])[$role] ?? null;
    if ($role === 'requester') {
        // ช่องผู้แจ้งมีชื่อตั้งแต่ส่งใบ — ถือว่าลงนามแล้วเมื่อมีรูปลายเซ็น
        return $t['requester_signature'] !== null;
    }
    return is_array($s) && trim((string)($s['name'] ?? '')) !== '';
}

/** คำขอลายเซ็นที่ยังรออยู่ของแต่ละช่อง (แนบไปกับ ticket_admin) */
function sign_pending_for_ticket(int $ticketId): array
{
    $stmt = db()->prepare("SELECT id, role, employee_id, signer_name, signer_email, mail_status, mail_error, mail_sent_at, expires_at, created_at,
            (expires_at IS NOT NULL AND expires_at < NOW()) AS expired
        FROM sign_requests WHERE ticket_id = ? AND status = 'pending' ORDER BY id");
    $stmt->execute([$ticketId]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $r['expired'] = (bool)$r['expired'];
        $out[$r['role']] = $r;
    }
    return $out;
}

/** รูปลายเซ็นของแต่ละช่อง: ผ่านอีเมล → sign_requests, ลงนามโดยฉัน → admins, ผู้แจ้ง → requester_signature */
function sign_attach_images(array $signoffs, ?string $requesterSignature): array
{
    $requestIds = array_values(array_filter(array_map(fn($s) => (int)($s['request_id'] ?? 0), $signoffs)));
    $adminIds = array_values(array_unique(array_filter(array_map(fn($s) => (int)($s['admin_id'] ?? 0), $signoffs))));
    $fromRequests = $fromAdmins = [];
    if ($requestIds) {
        $stmt = db()->prepare('SELECT id, signature_data, signer_position FROM sign_requests WHERE id IN (' . implode(',', array_fill(0, count($requestIds), '?')) . ')');
        $stmt->execute($requestIds);
        foreach ($stmt->fetchAll() as $r) $fromRequests[(int)$r['id']] = $r;
    }
    if ($adminIds) {
        $stmt = db()->prepare('SELECT id, signature_data FROM admins WHERE id IN (' . implode(',', array_fill(0, count($adminIds), '?')) . ')');
        $stmt->execute($adminIds);
        foreach ($stmt->fetchAll() as $r) $fromAdmins[(int)$r['id']] = $r;
    }
    foreach ($signoffs as $role => &$s) {
        if (!is_array($s)) continue;
        if (!empty($s['request_id'])) {
            $s['signature'] = $fromRequests[(int)$s['request_id']]['signature_data'] ?? null;
            $s['method'] = empty($s['admin_id']) ? 'email' : 'admin';
        } elseif (!empty($s['admin_id'])) {
            $s['signature'] = $fromAdmins[(int)$s['admin_id']]['signature_data'] ?? null;
            $s['method'] = 'admin';
        } else {
            $s['signature'] = null;
            $s['method'] = 'name';
        }
        if ($role === 'requester' && $requesterSignature !== null) {
            // วาดตอนส่งใบแจ้งซ่อม หรือลงนามผ่านอีเมล (เก็บซ้ำไว้ใน requester_signature)
            $s['signature'] = $requesterSignature;
            if ($s['method'] === 'name') $s['method'] = 'drawn';
        }
    }
    unset($s);
    return $signoffs;
}

// ---------- admin ----------

function sign_request(int $ticketId, string $role, array $body, array $admin): array
{
    sign_role($role);
    $t = ticket_row($ticketId, false);
    if (sign_has_signoff($t, $role)) fail('ช่องนี้ลงนามแล้ว — กด “ล้าง” ก่อนถ้าต้องการขอลายเซ็นใหม่', 409);

    $in = new Input($body);
    $employeeId = $in->int('employee_id', 1, PHP_INT_MAX, true, 'พนักงานผู้ลงนาม');
    $in->check();
    $stmt = db()->prepare('SELECT * FROM employees WHERE id = ? AND is_active = 1');
    $stmt->execute([$employeeId]);
    $e = $stmt->fetch() ?: fail('ไม่พบพนักงาน หรือพนักงานถูกปิดใช้งาน', 422, ['employee_id' => 'ไม่พบพนักงาน']);
    if (!valid_email($e['email'])) fail('พนักงานคนนี้ยังไม่มี E-mail — เพิ่มได้ที่หน้า “พนักงาน”', 422, ['employee_id' => 'ไม่มี E-mail']);

    sign_cancel_pending($ticketId, $role);
    db()->prepare('INSERT INTO sign_requests (ticket_id, role, employee_id, signer_name, signer_email, signer_position, requested_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$ticketId, $role, $e['id'], $e['full_name'], $e['email'], $e['position'], $admin['id']]);
    sign_send((int)db()->lastInsertId(), $admin);
    return ticket_admin($ticketId);
}

function sign_resend(int $requestId, array $admin): array
{
    $r = sign_request_row($requestId);
    if ($r['status'] !== 'pending') fail('คำขอนี้ไม่ได้รอลงนามแล้ว', 409);
    if ($r['mail_sent_at'] && strtotime($r['mail_sent_at']) > time() - 60) fail('กรุณารอ 1 นาทีก่อนส่งอีกครั้ง', 429);
    sign_send($requestId, $admin);
    return ticket_admin((int)$r['ticket_id']);
}

function sign_cancel(int $requestId, array $admin): array
{
    $r = sign_request_row($requestId);
    if ($r['status'] === 'pending') {
        db()->prepare("UPDATE sign_requests SET status = 'cancelled', token_hash = NULL WHERE id = ?")->execute([$requestId]);
        add_log((int)$r['ticket_id'], $admin['id'], null, null, 'ยกเลิกคำขอลายเซ็น ' . SIGNOFF_ROLES[$r['role']] . ' (' . $r['signer_name'] . ')');
    }
    return ticket_admin((int)$r['ticket_id']);
}

function sign_request_row(int $id): array
{
    $stmt = db()->prepare('SELECT * FROM sign_requests WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: fail('ไม่พบคำขอลายเซ็น', 404);
}

/** สร้างลิงก์ใหม่ (ลิงก์เก่าใช้ไม่ได้ทันที) แล้วส่งอีเมล */
function sign_send(int $requestId, array $admin): void
{
    $r = sign_request_row($requestId);
    $t = ticket_row((int)$r['ticket_id'], false);
    $token = bin2hex(random_bytes(32));
    $url = rtrim((string)cfg('app_url'), '/') . '/sign#' . $token;
    $label = SIGNOFF_ROLES[$r['role']];

    $lines = [
        "เรียน คุณ{$r['signer_name']}",
        '',
        "ขอลงนามในช่อง “{$label}” ของใบแจ้งซ่อม " . cfg('form_code', 'FM-ME-005'),
        "เลขที่: {$t['ticket_no']}",
        'ประเภทงาน: ' . (WORK_TYPES[$t['work_type']] ?? '') . ($t['priority'] === 'urgent' ? ' (ด่วน)' : ''),
        "เครื่องจักร / งาน: {$t['machine_name']}" . ($t['machine_code'] ? " ({$t['machine_code']})" : ''),
        "อาการ / รายละเอียด: {$t['symptom']}",
        "ผู้แจ้ง: {$t['requester_name']}" . ($t['requester_dept'] ? " — {$t['requester_dept']}" : ''),
        'วันที่แจ้ง: ' . thai_datetime($t['created_at']),
        '',
        'เปิดลิงก์เพื่อตรวจสอบรายละเอียดและลงลายเซ็น:',
        $url,
        '',
        'ลิงก์ใช้ได้ ' . SIGN_LINK_DAYS . ' วัน และใช้ลงนามได้ครั้งเดียว กรุณาอย่าส่งต่อลิงก์นี้',
        'การเปิดอีเมลหรือลิงก์ยังไม่ถือว่าลงนาม ต้องลงลายเซ็นและกดยืนยันในหน้าเว็บ',
        '',
        '— Me Hub ฝ่ายวิศวกรรมซ่อมบำรุง',
    ];
    $status = 'sent';
    $error = null;
    try {
        send_mail($r['signer_email'], $r['signer_name'], "[Me Hub] ขอลงนาม {$label} ใบแจ้งซ่อม {$t['ticket_no']}", implode("\n", $lines));
    } catch (Throwable $e) {
        // ไม่เก็บข้อความจาก SMTP server (อาจมีข้อมูลบัญชี)
        error_log('[me-hub] mail failed for sign request ' . $requestId . ': ' . get_class($e));
        $status = 'failed';
        $error = 'ส่งอีเมลไม่สำเร็จ กรุณาตรวจการตั้งค่าอีเมลแล้วกดส่งใหม่';
    }
    db()->prepare('UPDATE sign_requests SET token_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL ' . SIGN_LINK_DAYS . ' DAY),
            mail_status = ?, mail_error = ?, mail_attempts = mail_attempts + 1, mail_sent_at = ? WHERE id = ?')
        ->execute([hash('sha256', $token), $status, $error, $status === 'sent' ? now() : null, $requestId]);
    add_log((int)$r['ticket_id'], $admin['id'], null, null, $status === 'sent'
        ? "ส่งอีเมลขอลายเซ็น {$label} ถึง {$r['signer_name']}"
        : "ส่งอีเมลขอลายเซ็น {$label} ถึง {$r['signer_name']} ไม่สำเร็จ");
}

/**
 * admin เซ็นเองที่หน้าใบแจ้งซ่อม: วาดลายเซ็นใหม่ หรือใช้ลายเซ็นของบัญชีตัวเอง
 * เก็บสำเนาลายเซ็นไว้ใน sign_requests (status signed, ไม่มี token) — เปลี่ยนลายเซ็นในโปรไฟล์ภายหลังไม่กระทบเอกสาร
 */
function sign_self(int $ticketId, string $role, array $body, array $admin): array
{
    sign_role($role);
    if ($role === 'requester') fail('ช่องผู้แจ้งต้องให้ผู้แจ้งลงนามเอง', 422);
    $in = new Input($body);
    $useAccount = $in->bool('use_account_signature');
    $drawn = $useAccount ? null : validate_signature($in, 'signature_data', true, 'ลายเซ็น');
    $saveToProfile = $in->bool('save_to_profile');
    $in->check();

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$ticketId]);
        $t = $stmt->fetch() ?: fail('ไม่พบใบแจ้งซ่อม', 404);
        if (sign_has_signoff($t, $role)) fail('ช่องนี้ลงนามแล้ว — กด “ล้าง” ก่อน', 409);

        $stmt = $pdo->prepare('SELECT display_name, position, signature_data FROM admins WHERE id = ?');
        $stmt->execute([$admin['id']]);
        $me = $stmt->fetch();
        $signature = $drawn ?? ($me['signature_data'] ?: fail('บัญชีของคุณยังไม่มีลายเซ็น กรุณาวาดลายเซ็น', 422, ['signature_data' => 'กรุณาวาดลายเซ็น']));

        sign_cancel_pending($ticketId, $role);
        $pdo->prepare("INSERT INTO sign_requests (ticket_id, role, signer_name, signer_email, signer_position, status, requested_by, signature_data, signed_at, signed_ip)
            VALUES (?, ?, ?, '', ?, 'signed', ?, ?, NOW(), ?)")
            ->execute([$ticketId, $role, $me['display_name'], $me['position'], $admin['id'], $signature, client_ip()]);
        $requestId = (int)$pdo->lastInsertId();
        if ($saveToProfile && $drawn !== null) {
            $pdo->prepare('UPDATE admins SET signature_data = ? WHERE id = ?')->execute([$drawn, $admin['id']]);
        }
        $signoffs = decode_signoffs($t['signoffs']);
        $signoffs[$role] = ['name' => $me['display_name'], 'at' => now(), 'request_id' => $requestId, 'admin_id' => $admin['id']];
        sign_save_signoffs($ticketId, $signoffs);
        add_log($ticketId, $admin['id'], null, null, 'ลงนาม ' . SIGNOFF_ROLES[$role] . ' (เซ็นที่หน้าเว็บ)');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ticket_admin($ticketId);
}

function sign_clear(int $ticketId, string $role, array $admin): array
{
    sign_role($role);
    $t = ticket_row($ticketId, false);
    sign_cancel_pending($ticketId, $role);
    $signoffs = decode_signoffs($t['signoffs']);
    $extra = [];
    if ($role === 'requester') {
        // ชื่อผู้แจ้งยังคงอยู่ ล้างเฉพาะลายเซ็น
        $signoffs['requester'] = ['name' => $t['requester_name'], 'at' => $signoffs['requester']['at'] ?? $t['created_at']];
        $extra['requester_signature'] = null;
    } else {
        unset($signoffs[$role]);
    }
    sign_save_signoffs($ticketId, $signoffs, $extra);
    add_log($ticketId, $admin['id'], null, null, 'ล้างลายเซ็น ' . SIGNOFF_ROLES[$role]);
    return ticket_admin($ticketId);
}

// ---------- ผู้ลงนาม (ลิงก์จากอีเมล ไม่ต้อง login) ----------

/** token ส่งมาใน body (POST) เท่านั้น ไม่อยู่ใน URL ของ access log */
function sign_by_token(mixed $token, bool $lock = false): array
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) fail('ลิงก์ไม่ถูกต้องหรือหมดอายุ', 404);
    $stmt = db()->prepare('SELECT * FROM sign_requests WHERE token_hash = ?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([hash('sha256', $token)]);
    $r = $stmt->fetch() ?: fail('ลิงก์ไม่ถูกต้อง หรือถูกแทนที่ด้วยลิงก์ใหม่แล้ว', 404);
    if ($r['status'] === 'signed') fail('ลงนามเรียบร้อยแล้ว ลิงก์นี้ใช้ซ้ำไม่ได้', 409);
    if ($r['status'] !== 'pending') fail('คำขอลายเซ็นนี้ถูกยกเลิกแล้ว', 410);
    if (!$r['expires_at'] || strtotime($r['expires_at']) < time()) fail('ลิงก์หมดอายุ กรุณาติดต่อฝ่ายวิศวกรรมซ่อมบำรุงเพื่อส่งใหม่', 410);
    $t = ticket_row((int)$r['ticket_id'], false);
    return [$r, $t];
}

function sign_view(array $body): array
{
    [$r, $t] = sign_by_token($body['token'] ?? null);
    $saved = null;
    if ($r['employee_id']) {
        $stmt = db()->prepare('SELECT signature_data FROM employees WHERE id = ? AND is_active = 1');
        $stmt->execute([$r['employee_id']]);
        $saved = $stmt->fetchColumn() ?: null;
    }
    $causes = array_map(fn($c) => CAUSES[$c] ?? $c, $t['causes'] ? (json_decode($t['causes'], true) ?: []) : []);
    return [
        'role' => $r['role'],
        'role_label' => SIGNOFF_ROLES[$r['role']],
        'section_label' => SIGN_ROLE_SECTION[$r['role']],
        'signer_name' => $r['signer_name'],
        'signer_position' => $r['signer_position'],
        'expires_at' => $r['expires_at'],
        'needs_decision' => $r['role'] === 'approver',
        'saved_signature' => $saved,
        'form_code' => cfg('form_code', 'FM-ME-005'),
        'ticket' => [
            'ticket_no' => $t['ticket_no'],
            'work_type' => WORK_TYPES[$t['work_type']] ?? '',
            'urgent' => $t['priority'] === 'urgent',
            'machine_name' => $t['machine_name'],
            'machine_code' => $t['machine_code'],
            'location' => $t['location'],
            'broken_at' => $t['broken_at'],
            'symptom' => $t['symptom'],
            'requester_name' => $t['requester_name'],
            'requester_dept' => $t['requester_dept'],
            'created_at' => $t['created_at'],
            'approval' => $t['approval'],
            'approval_note' => $t['approval_note'],
            'causes' => $causes,
            'cause_other' => $t['cause_other'],
            'cause_detail' => $t['cause_detail'],
            'assigned_technicians' => $t['assigned_technicians'],
            'fix_method' => FIX_METHODS[$t['fix_method'] ?? ''] ?? null,
            'outsource_vendor' => $t['outsource_vendor'],
            'fix_detail' => $t['fix_detail'],
            'repair_started_at' => $t['repair_started_at'],
            'repair_finished_at' => $t['repair_finished_at'],
            'duration' => $t['duration_text'] ?: duration_label($t['repair_started_at'], $t['repair_finished_at']),
            'inspection_result' => INSPECTION_RESULTS[$t['inspection_result'] ?? ''] ?? null,
            'inspection_note' => $t['inspection_note'],
        ],
    ];
}

function sign_submit(array $body): array
{
    $in = new Input($body);
    if (!$in->bool('consent')) $in->error('consent', 'กรุณายืนยันการลงนาม');
    $useSaved = $in->bool('use_saved_signature');
    $drawn = $useSaved ? null : validate_signature($in, 'signature_data', true, 'ลายเซ็น');
    $remember = $in->bool('remember_signature');
    $decision = $in->enum('decision', ['approved', 'rejected'], false, 'ผลการอนุมัติ');
    $note = $in->str('decision_note', 255);
    $in->check();

    $pdo = db();
    $pdo->beginTransaction();
    try {
        [$r, $t] = sign_by_token($body['token'] ?? null, true); // ล็อกแถว — กดยืนยันพร้อมกัน 2 ครั้งสำเร็จได้ครั้งเดียว
        $role = $r['role'];
        if ($role === 'approver') {
            if ($decision === null) fail('กรุณาเลือก อนุมัติ หรือ ไม่อนุมัติ', 422, ['decision' => 'กรุณาเลือกผลการอนุมัติ']);
            if ($decision === 'rejected' && $note === null) fail('กรุณาระบุเหตุผลที่ไม่อนุมัติ', 422, ['decision_note' => 'กรุณาระบุเหตุผล']);
        }
        $signature = $drawn;
        if ($useSaved) {
            $stmt = $pdo->prepare('SELECT signature_data FROM employees WHERE id = ? AND is_active = 1');
            $stmt->execute([$r['employee_id']]);
            $signature = $stmt->fetchColumn() ?: fail('ไม่พบลายเซ็นที่บันทึกไว้ กรุณาวาดลายเซ็นใหม่', 409);
        }

        $pdo->prepare("UPDATE sign_requests SET status = 'signed', signature_data = ?, decision = ?, decision_note = ?, signed_at = NOW(), signed_ip = ? WHERE id = ?")
            ->execute([$signature, $role === 'approver' ? $decision : null, $role === 'approver' ? $note : null, client_ip(), $r['id']]);
        if ($remember && $drawn !== null && $r['employee_id']) {
            $pdo->prepare('UPDATE employees SET signature_data = ? WHERE id = ?')->execute([$drawn, $r['employee_id']]);
        }

        $signoffs = decode_signoffs($t['signoffs']);
        $signoffs[$role] = ['name' => $r['signer_name'], 'at' => now(), 'request_id' => (int)$r['id'], 'employee_id' => $r['employee_id'] ? (int)$r['employee_id'] : null];
        $extra = $role === 'requester' ? ['requester_signature' => $signature] : [];

        // ผู้อนุมัติเลือกผลในหน้าลงนาม → บันทึกผลอนุมัติ + สถานะอัตโนมัติแบบเดียวกับหลังบ้าน
        $from = $t['status'];
        $to = $from;
        if ($role === 'approver') {
            $extra['approval'] = $decision;
            $extra['approval_note'] = $decision === 'rejected' ? $note : null;
            if (in_array($from, ['new', 'approved', 'rejected'], true)) {
                $to = $decision === 'approved' ? 'approved' : 'rejected';
            }
            if ($to !== $from) {
                $extra['status'] = $to;
                $extra['closed_at'] = null;
            }
        }
        sign_save_signoffs((int)$t['id'], $signoffs, $extra);

        $label = SIGNOFF_ROLES[$role];
        $what = $role === 'approver' ? ($decision === 'approved' ? ' — อนุมัติ' : ' — ไม่อนุมัติ: ' . $note) : '';
        add_log((int)$t['id'], null, $to !== $from ? $from : null, $to !== $from ? $to : null,
            "ลงนาม {$label} ผ่านอีเมล{$what}", $r['signer_name']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['ok' => true, 'ticket_no' => $t['ticket_no'], 'role_label' => SIGNOFF_ROLES[$role], 'decision' => $role === 'approver' ? $decision : null];
}
