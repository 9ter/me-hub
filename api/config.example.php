<?php
// คัดลอกเป็น config.php แล้วแก้ค่าให้ตรงกับเซิร์ฟเวอร์ (deploy/setup-db.sh ทำให้อัตโนมัติ)
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'me-hub',
        'user' => 'mehub',
        'pass' => '',
    ],

    // URL เต็มที่มือถือใช้เปิดหน้า Me Hub (ใช้สร้าง QR Code เครื่องจักร)
    'app_url' => 'https://abms.ddns.net:8445/me-hub',

    // path ที่ Apache ตั้ง Alias ไว้ (ใช้กับ cookie)
    'base_path' => '/me-hub',

    'upload_dir' => __DIR__ . '/../storage/uploads',
    'upload_max_mb' => 8,

    // หัวเอกสาร FM-ME-005
    'company_name' => 'บริษัท อัตถสาร จำกัด',
    'form_code' => 'FM-ME-005, REV:00, DATE: 13/08/2569',
    // คำนำหน้าเลขที่ใบแจ้งซ่อม → ME-ปปดด-#### (ปี พ.ศ. 2 หลัก + เดือน)
    'ticket_prefix' => 'ME',

    // จำกัดจำนวนใบแจ้งซ่อมจากผู้ใช้ทั่วไปต่อ IP ใน 10 นาที
    'public_submit_limit' => 10,

    // อีเมลขอลายเซ็น: ใช้บัญชี SMTP เดียวกับ IT Hub (อ่าน 'smtp' จาก config ของ IT Hub ตอนส่ง)
    // ถ้าจะใช้บัญชีอื่น ใส่ 'smtp' => ['enabled' => true, 'host' => ..., 'port' => 465, 'encryption' => 'ssl',
    //   'username' => ..., 'password' => ..., 'from_email' => ...] แทน
    'smtp_config_file' => '/var/www/IT-Hub/api/config.php',
    'mail_from_name' => 'Me Hub',
    // นำเข้าพนักงานครั้งแรก (api/bin/import-ithub-employees.php) อ่าน DB ของ IT Hub จาก config นี้
    'ithub_config_file' => '/var/www/IT-Hub/api/config.php',

    'debug' => false,
];
