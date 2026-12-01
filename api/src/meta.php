<?php
declare(strict_types=1);

const WORK_TYPES = ['repair' => 'งานซ่อม', 'build' => 'งานสร้าง', 'general' => 'งานทั่วไป'];

const TICKET_STATUSES = [
    'new' => 'รออนุมัติ',
    'approved' => 'อนุมัติ รอดำเนินการ',
    'in_progress' => 'กำลังซ่อม',
    'waiting' => 'รออะไหล่/ผู้รับเหมา',
    'repaired' => 'ซ่อมเสร็จ รอตรวจรับ',
    'closed' => 'ปิดงาน',
    'rejected' => 'ไม่อนุมัติ',
    'cancelled' => 'ยกเลิก',
];
/** สถานะที่ถือว่างานยังไม่จบ */
const OPEN_STATUSES = ['new', 'approved', 'in_progress', 'waiting', 'repaired'];

const PRIORITIES = ['normal' => 'ปกติ', 'urgent' => 'ด่วน'];

const CAUSES = [
    'no_maintenance' => 'ขาดการบำรุงรักษา',
    'misuse' => 'ใช้งานผิดประเภท',
    'poor_parts' => 'อะไหล่ไม่มีคุณภาพ',
    'other' => 'อื่นๆ',
];

const FIX_METHODS = ['outsource' => 'ส่งซ่อมภายนอก', 'internal' => 'ซ่อมเองภายในบริษัท'];
const INSPECTION_RESULTS = ['usable' => 'ใช้งานได้', 'unusable' => 'ใช้งานไม่ได้'];

/** ช่องลงนามในแบบฟอร์ม FM-ME-005 */
const SIGNOFF_ROLES = [
    'requester' => 'ผู้แจ้ง',
    'approver' => 'ผู้อนุมัติ',
    'receiver' => 'ผู้รับแจ้ง',
    'assigner' => 'หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง (กำหนดช่าง)',
    'repairer' => 'ช่างผู้ดำเนินการซ่อม',
    'owner' => 'ผู้รับผิดชอบเครื่องจักร/แจ้งซ่อม (ตรวจรับ)',
    'inspector' => 'หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง (ตรวจรับ)',
];

function meta_payload(): array
{
    return [
        'app_url' => cfg('app_url'),
        'company_name' => cfg('company_name', ''),
        'form_code' => cfg('form_code', 'FM-ME-005'),
        'work_types' => WORK_TYPES,
        'statuses' => TICKET_STATUSES,
        'open_statuses' => OPEN_STATUSES,
        'priorities' => PRIORITIES,
        'causes' => CAUSES,
        'fix_methods' => FIX_METHODS,
        'inspection_results' => INSPECTION_RESULTS,
        'signoff_roles' => SIGNOFF_ROLES,
    ];
}
