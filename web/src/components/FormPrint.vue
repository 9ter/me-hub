<script setup lang="ts">
import { computed } from 'vue'
import type { Cause, Ticket, WorkType } from '@/api'
import { formParts } from '@/format'
import PrintSign from './PrintSign.vue'
import logo from '@/assets/logo.png'

/** แบบฟอร์ม FM-ME-005 ใบแจ้งซ่อม ขนาด A4 — ticket = null คือฟอร์มเปล่า */
const props = defineProps<{ ticket: Ticket | null; companyName?: string; formCode?: string }>()

const t = computed(() => props.ticket)
const s = computed(() => t.value?.signoffs ?? {})
const broken = computed(() => formParts(t.value?.broken_at))
const started = computed(() => formParts(t.value?.repair_started_at))
const finished = computed(() => formParts(t.value?.repair_finished_at))
const duration = computed(() => t.value?.duration_text || t.value?.duration_auto || '')
const isType = (w: WorkType) => t.value?.work_type === w
const hasCause = (c: Cause) => !!t.value?.causes?.includes(c)
const WORK: [WorkType, string][] = [['repair', 'งานซ่อม'], ['build', 'งานสร้าง'], ['general', 'งานทั่วไป']]
</script>

<template>
  <div class="fm">
    <!-- หัวกระดาษ -->
    <div class="head">
      <div class="logo">
        <img :src="logo" alt="" />
        <div v-if="companyName" class="company">{{ companyName }}</div>
      </div>
      <div class="title">ใบแจ้งซ่อม</div>
      <div class="logo"></div>
    </div>
    <div class="row top">
      <div class="row grow-0">ใบแจ้งซ่อม เลขที่ <span class="f w-130"><b class="val">{{ t?.ticket_no }}</b></span></div>
      <b class="ml-auto">ประเภทงาน</b>
      <span v-for="[k, label] in WORK" :key="k" class="opt"><span class="circle" :class="{ on: isType(k) }"></span>{{ label }}</span>
    </div>

    <!-- ส่วนที่ 1: ผู้แจ้งกรอก -->
    <div class="box">
      <div class="band">ผู้แจ้งกรอก</div>
      <div class="pad">
        <div class="row">
          <span>เครื่องจักรที่เสีย</span><span class="f grow"><span class="val">{{ t?.machine_name }}</span></span>
          <span>รหัสเครื่องจักร</span><span class="f grow"><span class="val">{{ t?.machine_code }}</span></span>
          <span>สถานที่ตั้ง</span><span class="f grow"><span class="val">{{ t?.location }}</span></span>
        </div>
        <div class="row">
          <span>วันที่เครื่องจักรเสีย</span>
          <span class="f w-180"><span class="val">{{ broken ? `${broken.d}/${broken.m}/${broken.y}` : '' }}</span></span>
          <span class="ml-6">เวลา</span><span class="f w-110"><span class="val">{{ broken?.time }}</span></span><span>น.</span>
        </div>
        <div class="lines l2"><span class="lead">อาการที่เสีย /รายละเอียดของงาน</span> <span class="val">{{ t?.symptom }}</span></div>
      </div>
      <div class="grid3">
        <div class="band sub">ผู้แจ้ง</div>
        <div class="band sub">ผู้อนุมัติ</div>
        <div class="band sub">ผู้รับแจ้ง</div>
        <div class="cell end"><PrintSign :signoff="s.requester" /></div>
        <div class="cell">
          <div class="checks">
            <div><span class="box-c" :class="{ on: t?.approval === 'approved' }"></span>อนุมัติ</div>
            <div class="row"><span class="box-c" :class="{ on: t?.approval === 'rejected' }"></span>ไม่อนุมัติ <span class="f grow"><span class="val">{{ t?.approval_note }}</span></span></div>
          </div>
          <PrintSign :signoff="s.approver" :show-time="false" />
        </div>
        <div class="cell end"><PrintSign :signoff="s.receiver" /></div>
      </div>
    </div>

    <!-- ส่วนที่ 2: สาเหตุของปัญหา / กำหนดช่าง -->
    <div class="box">
      <div class="pad">
        <div class="row">
          <b>สาเหตุของปัญหา</b>
          <span class="opt"><span class="box-c" :class="{ on: hasCause('no_maintenance') }"></span><b>ขาดการบำรุงรักษา</b></span>
          <span class="opt"><span class="box-c" :class="{ on: hasCause('misuse') }"></span><b>ใช้งานผิดประเภท</b></span>
          <span class="opt"><span class="box-c" :class="{ on: hasCause('poor_parts') }"></span><b>อะไหล่ไม่มีคุณภาพ</b></span>
          <span class="opt grow"><span class="box-c" :class="{ on: hasCause('other') }"></span><b>อื่นๆ</b><span class="f grow"><span class="val">{{ t?.cause_other }}</span></span></span>
        </div>
        <div class="lines l2 indent"><span class="val">{{ t?.cause_detail }}</span></div>
        <div class="row mt">
          <b>กำหนดช่างผู้รับผิดชอบ</b><span class="f grow"><span class="val">{{ t?.assigned_technicians }}</span></span>
        </div>
        <div class="sign-right"><PrintSign :signoff="s.assigner" title="หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง" /></div>
      </div>
    </div>

    <!-- ส่วนที่ 3: รายละเอียดในการแก้ไข / เป้าหมาย -->
    <div class="box">
      <div class="pad">
        <div class="fix">
          <b class="fix-label">รายละเอียดในการแก้ไข</b>
          <div class="fix-opts">
            <div class="row"><span class="box-c" :class="{ on: t?.fix_method === 'outsource' }"></span><b>ส่งซ่อมภายนอก บริษัทฯ</b><span class="f grow"><span class="val">{{ t?.outsource_vendor }}</span></span></div>
            <div class="row"><span class="box-c" :class="{ on: t?.fix_method === 'internal' }"></span><b>ซ่อมเองภายในบริษัท</b></div>
          </div>
        </div>
        <div class="lines l3 indent"><span class="val">{{ t?.fix_detail }}</span></div>
        <div class="mt"><b>เป้าหมายการปฏิบัติงาน</b></div>
        <div class="target">
          <div class="row">
            <span class="tl">วันที่เริ่มซ่อม</span>
            <span class="f w-50"><span class="val">{{ started?.d }}</span></span>/<span class="f w-50"><span class="val">{{ started?.m }}</span></span>/<span class="f w-60"><span class="val">{{ started?.y }}</span></span>
            <span class="ml-4">เวลา</span><span class="f w-130"><span class="val">{{ started?.time }}</span></span><span>น.</span>
          </div>
          <div class="row">
            <span class="tl">วันที่ซ่อมแล้ว</span>
            <span class="f w-50"><span class="val">{{ finished?.d }}</span></span>/<span class="f w-50"><span class="val">{{ finished?.m }}</span></span>/<span class="f w-60"><span class="val">{{ finished?.y }}</span></span>
            <span class="ml-4">เวลา</span><span class="f w-130"><span class="val">{{ finished?.time }}</span></span><span>น.</span>
          </div>
          <div class="row">
            <span class="tl">ระยะเวลาดำเนินการ</span><span class="f w-300"><span class="val">{{ duration }}</span></span>
          </div>
        </div>
        <div class="sign-right"><PrintSign :signoff="s.repairer" title="ช่างผู้ดำเนินการซ่อม" /></div>
      </div>
    </div>

    <!-- ส่วนที่ 4: ตรวจรับและส่งมอบงาน -->
    <div class="box">
      <div class="pad">
        <b>ตรวจรับและส่งมอบงาน</b>
        <div class="inspect">
          <div class="inspect-left">
            <div class="row"><span class="box-c" :class="{ on: t?.inspection_result === 'usable' }"></span><b>ใช้งานได้</b></div>
            <div class="row"><span class="box-c" :class="{ on: t?.inspection_result === 'unusable' }"></span><b>ใช้งานไม่ได้</b><span class="f grow"><span class="val">{{ t?.inspection_result === 'unusable' ? t?.inspection_note : '' }}</span></span></div>
            <div class="row"><span class="f grow ml-4"><span class="val">{{ t?.inspection_result === 'usable' ? t?.inspection_note : '' }}</span></span></div>
          </div>
          <PrintSign :signoff="s.owner" title="ผู้รับผิดชอบเครื่องจักร/แจ้งซ่อม" />
          <PrintSign :signoff="s.inspector" title="หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง" />
        </div>
      </div>
    </div>

    <div class="foot">{{ formCode || 'FM-ME-005, REV:00, DATE: 13/08/2569' }}</div>
  </div>
</template>

<style scoped>
.fm {
  --lh: 20px;
  font-family: var(--font-form);
  font-size: 13px;
  line-height: var(--lh);
  color: #000;
  background: #fff;
  width: 190mm;
  margin: 0 auto;
}
.head {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: end;
}
.logo {
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 90px;
}
.logo img {
  height: 34px;
  width: auto;
}
.company {
  font-size: 8.5px;
  line-height: 1.1;
  color: #8a6d3b;
  white-space: nowrap;
}
.title {
  font-size: 20px;
  font-weight: 700;
  padding-bottom: 8px;
}
.row {
  display: flex;
  align-items: flex-end;
  gap: 4px;
  min-width: 0;
}
.row.top {
  gap: 10px;
  margin: 2px 0 2px;
}
.grow-0 {
  flex: 0 0 auto;
}
.grow {
  flex: 1 1 0;
  min-width: 30px;
}
.ml-auto {
  margin-left: auto;
}
.ml-4 {
  margin-left: 14px;
}
.ml-6 {
  margin-left: 22px;
}
.mt {
  margin-top: 4px;
}
.box {
  border: 2px solid #000;
  margin-top: 3px;
}
.box + .box {
  margin-top: 3px;
}
.band {
  background: #e4e0f0;
  text-align: center;
  font-weight: 700;
  font-size: 16px;
  border-bottom: 1.5px solid #000;
  padding: 2px 0;
}
.band.sub {
  font-size: 13.5px;
  border-top: 2px solid #000;
}
.pad {
  padding: 3px 4px 5px;
}
/* ช่องกรอกแบบเส้นจุด */
.f {
  display: inline-block;
  border-bottom: 1px dotted #000;
  min-height: calc(var(--lh) - 2px);
  padding: 0 4px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.w-50 { width: 46px; text-align: center; }
.w-60 { width: 56px; text-align: center; }
.w-110 { width: 110px; }
.w-130 { width: 130px; }
.w-180 { width: 180px; }
.w-300 { width: 300px; }
.val {
  color: #1e3a8a;
}
/* ข้อความหลายบรรทัดบนเส้นจุด */
.lines {
  white-space: pre-wrap;
  word-break: break-word;
  overflow: hidden;
  background-image:
    linear-gradient(to right, #fff 50%, transparent 50%),
    linear-gradient(to bottom, transparent calc(var(--lh) - 1px), #000 calc(var(--lh) - 1px));
  background-size: 3px 100%, 100% var(--lh);
}
.lines.l2 { height: calc(var(--lh) * 2); }
.lines.l3 { height: calc(var(--lh) * 3); }
.indent {
  text-indent: 70px;
}
.lead {
  font-weight: 400;
}
.opt {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
}
.circle {
  display: inline-block;
  width: 16px;
  height: 12px;
  border: 1px solid #000;
  border-radius: 50%;
  position: relative;
}
.circle.on::after {
  content: '';
  position: absolute;
  inset: 2px 4px;
  border-radius: 50%;
  background: #1e3a8a;
}
.box-c {
  display: inline-block;
  flex: 0 0 auto;
  width: 13px;
  height: 13px;
  border: 1px solid #000;
  margin: 0 5px 3px 0;
  position: relative;
  align-self: center;
}
.box-c.on::after {
  content: '✓';
  position: absolute;
  left: 0;
  right: 0;
  top: -6px;
  text-align: center;
  font-size: 15px;
  font-weight: 700;
  color: #1e3a8a;
}
.grid3 {
  display: grid;
  grid-template-columns: 30% 34% 36%;
}
.grid3 > * + * {
  border-left: 1.5px solid #000;
}
.grid3 > :nth-child(4) {
  border-left: 0;
}
.cell {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 3px 6px 3px;
  min-height: 112px;
}
.cell.end {
  justify-content: flex-end;
}
.checks {
  padding-left: 40px;
}
.checks > div {
  display: flex;
  align-items: flex-end;
}
.sign-right {
  display: flex;
  justify-content: flex-end;
  padding-right: 60px;
  margin-top: 2px;
}
.fix {
  display: flex;
  gap: 40px;
  padding-left: 14px;
}
.fix-label {
  padding-top: 10px;
}
.fix-opts {
  flex: 1;
}
.target {
  padding-left: 76px;
}
.tl {
  width: 120px;
}
.inspect {
  display: grid;
  grid-template-columns: 31% 1fr 1.25fr;
  align-items: end;
  gap: 8px;
}
.inspect-left {
  padding-left: 14px;
}
.foot {
  margin-top: 4px;
  font-size: 11px;
}
</style>
