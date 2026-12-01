<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

set_exception_handler(function (Throwable $e): void {
    if ($e instanceof HttpError) {
        json_out(['message' => $e->getMessage(), 'errors' => (object)$e->errors], $e->status);
    }
    error_log('[me-hub] ' . $e);
    json_out(['message' => cfg('debug') ? $e->getMessage() : 'เกิดข้อผิดพลาดในระบบ กรุณาลองใหม่'], 500);
});

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = '/' . ltrim(substr($path, (int)strpos($path, '/api/') + 4), '/');

// คำขอที่เปลี่ยนข้อมูลต้องมี header นี้ — เบราว์เซอร์ส่งข้ามโดเมนไม่ได้ถ้าไม่ผ่าน CORS (กัน CSRF)
if ($method !== 'GET' && ($_SERVER['HTTP_X_ME_HUB'] ?? '') !== '1') {
    fail('Forbidden', 403);
}

$r = new Router();

// ---------- สาธารณะ (ไม่ต้อง login) ----------
$r->get('/meta', fn() => meta_payload());
$r->get('/machines', fn() => machine_search_public($_GET));
$r->get('/machines/{code}', fn(string $code) => machine_public($code));
$r->post('/tickets', fn() => create_ticket(request_body(), $_FILES['photo'] ?? null));
$r->get('/track/{code}', fn(string $no) => ticket_public($no));

// ลงนามผ่านลิงก์ในอีเมล — token อยู่ใน body ไม่อยู่ใน URL
$r->post('/sign/view', fn() => sign_view(request_body()));
$r->post('/sign/submit', fn() => sign_submit(request_body()));

// ---------- เข้าสู่ระบบ ----------
$r->post('/auth/login', function () {
    $in = new Input(request_body());
    $username = $in->str('username', 50, true, 'ชื่อผู้ใช้');
    $password = $in->str('password', 200, true, 'รหัสผ่าน');
    $in->check();
    return login($username, $password);
});
$r->post('/auth/logout', function () {
    logout();
    return ['ok' => true];
});
$r->get('/auth/me', fn() => ['admin' => current_admin()]);
$r->post('/auth/password', fn() => change_own_password(request_body(), require_admin()));
$r->get('/auth/profile', fn() => profile_get(require_admin()));
$r->put('/auth/profile', fn() => profile_save(request_body(), require_admin()));

// ---------- ผู้ดูแล ----------
$r->get('/admin/dashboard', function () { require_admin(); return dashboard(); });
$r->get('/admin/pending-count', function () {
    require_admin();
    return ['new' => (int)db()->query("SELECT COUNT(*) FROM tickets WHERE status = 'new' AND deleted_at IS NULL")->fetchColumn()];
});

$r->get('/admin/tickets', function () { require_admin(); return ticket_list($_GET); });
$r->get('/admin/tickets/export', function () { require_admin(); ticket_export_csv($_GET); });
$r->post('/admin/tickets', fn() => create_ticket(request_body(), $_FILES['photo'] ?? null, require_admin()));
$r->post('/admin/tickets/bulk/{code}', function (string $action) {
    in_array($action, ['delete', 'restore', 'purge'], true) || fail('ไม่พบคำสั่งนี้', 404);
    return ticket_bulk($action, request_body(), require_admin());
});
$r->get('/admin/tickets/{id}', function (int $id) { require_admin(); return ticket_admin($id); });
$r->patch('/admin/tickets/{id}', fn(int $id) => update_ticket($id, request_body(), require_admin()));
$r->delete('/admin/tickets/{id}', fn(int $id) => ticket_delete($id, require_admin()));
$r->post('/admin/tickets/{id}/restore', fn(int $id) => ticket_restore($id, require_admin()));
$r->get('/admin/tickets/{id}/photo', function (int $id) { require_admin(); ticket_photo($id); });
$r->post('/admin/tickets/{id}/sign/{role}/request', fn(int $id, string $role) => sign_request($id, $role, request_body(), require_admin()));
$r->post('/admin/tickets/{id}/sign/{role}/self', fn(int $id, string $role) => sign_self($id, $role, request_body(), require_admin()));
$r->delete('/admin/tickets/{id}/sign/{role}', fn(int $id, string $role) => sign_clear($id, $role, require_admin()));
$r->post('/admin/sign-requests/{id}/resend', fn(int $id) => sign_resend($id, require_admin()));
$r->post('/admin/sign-requests/{id}/cancel', fn(int $id) => sign_cancel($id, require_admin()));

$r->get('/admin/employees', function () { require_admin(); return employee_list($_GET); });
$r->post('/admin/employees', function () { require_admin(); return employee_save(null, request_body()); });
$r->put('/admin/employees/{id}', function (int $id) { require_admin(); return employee_save($id, request_body()); });
$r->delete('/admin/employees/{id}', function (int $id) { require_admin(); return employee_delete($id); });
$r->delete('/admin/employees/{id}/signature', function (int $id) { require_admin(); return employee_clear_signature($id); });

$r->get('/admin/machines', function () { require_admin(); return machine_list($_GET); });
$r->post('/admin/machines', function () { require_admin(); return machine_save(null, request_body()); });
$r->get('/admin/machines/{id}', function (int $id) { require_admin(); return machine_detail($id); });
$r->put('/admin/machines/{id}', function (int $id) { require_admin(); return machine_save($id, request_body()); });
$r->delete('/admin/machines/{id}', function (int $id) { require_admin(); return machine_delete($id); });

$r->get('/admin/technicians', function () { require_admin(); return technician_list($_GET); });
$r->post('/admin/technicians', function () { require_admin(); return technician_save(null, request_body()); });
$r->put('/admin/technicians/{id}', function (int $id) { require_admin(); return technician_save($id, request_body()); });
$r->delete('/admin/technicians/{id}', function (int $id) { require_admin(); return technician_delete($id); });

$r->get('/admin/admins', function () { require_admin(); return admin_list(); });
$r->post('/admin/admins', fn() => admin_save(null, request_body(), require_admin()));
$r->put('/admin/admins/{id}', fn(int $id) => admin_save($id, request_body(), require_admin()));

$r->dispatch($method, $path);
