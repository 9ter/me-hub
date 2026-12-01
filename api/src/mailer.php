<?php
declare(strict_types=1);

/**
 * ค่า SMTP: ใช้ 'smtp' ใน config.php ถ้ามี ไม่งั้นอ่าน 'smtp' จาก config ของ IT Hub (smtp_config_file)
 * จึงใช้บัญชีอีเมลเดียวกับ IT Hub โดยไม่ต้องคัดลอกรหัสผ่านมาไว้อีกที่
 */
function smtp_settings(): array
{
    $smtp = cfg('smtp');
    if (is_array($smtp) && $smtp) {
        return $smtp;
    }
    $file = cfg('smtp_config_file');
    if (is_string($file) && is_readable($file)) {
        $other = require $file;
        if (is_array($other['smtp'] ?? null)) {
            return $other['smtp'];
        }
    }
    return [];
}

/** ส่งอีเมลข้อความล้วน — โยน RuntimeException ถ้าส่งไม่ได้ (ข้อความ error ของ SMTP ห้ามเก็บลง DB) */
function send_mail(string $toEmail, string $toName, string $subject, string $body): void
{
    $s = smtp_settings();
    if (($s['transport'] ?? '') === 'log') {
        // โหมดทดสอบ: เขียนอีเมลลงไฟล์แทนการส่งจริง
        file_put_contents($s['log_file'], json_encode(['to' => $toEmail, 'name' => $toName, 'subject' => $subject, 'body' => $body],
            JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        return;
    }
    if (empty($s['enabled']) || empty($s['host'])) {
        throw new RuntimeException('SMTP_DISABLED');
    }
    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $s['host'];
    $mail->Port = (int)($s['port'] ?? 465);
    $mail->SMTPAuth = true;
    $mail->Username = $s['username'] ?? '';
    $mail->Password = $s['password'] ?? '';
    $mail->SMTPSecure = $s['encryption'] ?? 'ssl';
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($s['from_email'], cfg('mail_from_name', 'Me Hub'));
    $mail->addAddress($toEmail, $toName);
    $mail->Subject = $subject;
    $mail->Body = $body;
    $mail->send();
}
