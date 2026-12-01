<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, ApiError, photoUrl, type Cause, type Employee, type MachineLite, type SignoffRole, type Status, type Technician, type Ticket } from '@/api'
import { meta } from '@/store'
import { nowLocalInput, thaiDateTime, toLocalInput } from '@/format'
import StatusBadge from '@/components/StatusBadge.vue'
import SignoffEditor from '@/components/SignoffEditor.vue'
import Modal from '@/components/Modal.vue'
import MachinePicker from '@/components/MachinePicker.vue'

const props = defineProps<{ id: number }>()
const router = useRouter()
const t = ref<Ticket | null>(null)
const error = ref('')
const saving = ref('')
const flash = ref('')
const errors = ref<Record<string, string>>({})
const technicians = ref<Technician[]>([])
const employees = ref<Employee[]>([])
const editRequester = ref(false)
const showPhoto = ref(false)

const draft = reactive({
  work_type: 'repair', priority: 'normal', machine_id: null as number | null, machine_name: '', machine_code: '', location: '',
  broken_at: '', symptom: '', requester_name: '', requester_dept: '', requester_phone: '',
  approval: '' as '' | 'approved' | 'rejected', approval_note: '',
  causes: [] as Cause[], cause_other: '', cause_detail: '', assigned_technicians: '',
  fix_method: '' as '' | 'outsource' | 'internal', outsource_vendor: '', fix_detail: '',
  repair_started_at: '', repair_finished_at: '', duration_text: '',
  inspection_result: '' as '' | 'usable' | 'unusable', inspection_note: '',
  internal_note: '', status: '' as Status | '', note: '',
})

const SECTIONS: Record<string, (keyof typeof draft)[]> = {
  requester: ['work_type', 'priority', 'machine_id', 'machine_name', 'machine_code', 'location', 'broken_at', 'symptom', 'requester_name', 'requester_dept', 'requester_phone'],
  approval: ['approval', 'approval_note'],
  cause: ['causes', 'cause_other', 'cause_detail', 'assigned_technicians'],
  fix: ['fix_method', 'outsource_vendor', 'fix_detail', 'repair_started_at', 'repair_finished_at', 'duration_text'],
  inspection: ['inspection_result', 'inspection_note'],
  status: ['note'],
  internal: ['internal_note'],
}

/** section = ส่วนที่เพิ่งบันทึก → รีเฟรชเฉพาะส่วนนั้น (ส่วนอื่นที่กำลังพิมพ์ค้างไว้ไม่หาย) */
function fill(ticket: Ticket, section?: string) {
  t.value = ticket
  const fresh = draftFrom(ticket)
  const only = section ? SECTIONS[section] : null
  for (const k of only ? [...only, 'status' as const] : (Object.keys(fresh) as (keyof typeof draft)[])) {
    ;(draft as Record<string, unknown>)[k] = fresh[k]
  }
}

/**
 * ข้อมูลเปลี่ยนจากที่อื่น (ลงนาม / ผู้อนุมัติตอบทางอีเมล) → อัปเดตเฉพาะช่องที่ผู้ใช้ยังไม่ได้แก้ค้างไว้
 */
function softFill(ticket: Ticket) {
  const before = t.value ? draftFrom(t.value) : null
  const fresh = draftFrom(ticket)
  t.value = ticket
  for (const k of Object.keys(fresh) as (keyof typeof draft)[]) {
    if (!before || JSON.stringify(draft[k]) === JSON.stringify(before[k])) (draft as Record<string, unknown>)[k] = fresh[k]
  }
}

// มีคำขอลายเซ็นรออยู่ → ตรวจใหม่ทุก 20 วินาที ให้เห็นเมื่อผู้ลงนามตอบทางอีเมล
const hasPending = computed(() => !!t.value && Object.keys(t.value.sign_requests ?? {}).length > 0)
const poller = setInterval(async () => {
  if (!hasPending.value || document.hidden || saving.value) return
  try {
    softFill(await api.get<Ticket>(`/admin/tickets/${props.id}`))
  } catch {
    /* ลองใหม่รอบหน้า */
  }
}, 20000)
onBeforeUnmount(() => clearInterval(poller))

function draftFrom(ticket: Ticket): typeof draft {
  return {
    work_type: ticket.work_type, priority: ticket.priority, machine_id: ticket.machine_id, machine_name: ticket.machine_name,
    machine_code: ticket.machine_code ?? '', location: ticket.location ?? '', broken_at: toLocalInput(ticket.broken_at),
    symptom: ticket.symptom, requester_name: ticket.requester_name, requester_dept: ticket.requester_dept ?? '',
    requester_phone: ticket.requester_phone ?? '', approval: ticket.approval ?? '', approval_note: ticket.approval_note ?? '',
    causes: [...ticket.causes], cause_other: ticket.cause_other ?? '', cause_detail: ticket.cause_detail ?? '',
    assigned_technicians: ticket.assigned_technicians ?? '', fix_method: ticket.fix_method ?? '',
    outsource_vendor: ticket.outsource_vendor ?? '', fix_detail: ticket.fix_detail ?? '',
    repair_started_at: toLocalInput(ticket.repair_started_at), repair_finished_at: toLocalInput(ticket.repair_finished_at),
    duration_text: ticket.duration_text ?? '', inspection_result: ticket.inspection_result ?? '',
    inspection_note: ticket.inspection_note ?? '', internal_note: ticket.internal_note ?? '', status: ticket.status, note: '',
  }
}

async function load() {
  error.value = ''
  try {
    fill(await api.get<Ticket>(`/admin/tickets/${props.id}`))
  } catch (e) {
    error.value = (e as Error).message
  }
}
watch(() => props.id, load, { immediate: true })
api.get<Technician[]>('/admin/technicians', { active: 1 }).then((r) => (technicians.value = r)).catch(() => {})
api.get<Employee[]>('/admin/employees', { active: 1 }).then((r) => (employees.value = r)).catch(() => {})
const nul = (v: string) => (v === '' ? null : v)

async function save(section: string, body: Record<string, unknown>) {
  saving.value = section
  errors.value = {}
  flash.value = ''
  try {
    const before = t.value?.status
    fill(await api.patch<Ticket>(`/admin/tickets/${props.id}`, body), section)
    editRequester.value = false
    flash.value = before !== t.value?.status ? `บันทึกแล้ว — สถานะเปลี่ยนเป็น “${meta.value?.statuses[t.value!.status]}”` : 'บันทึกแล้ว'
    setTimeout(() => (flash.value = ''), 4000)
  } catch (e) {
    const err = e as ApiError
    errors.value = err.errors ?? {}
    flash.value = ''
    alert(err.message + (Object.keys(errors.value).length ? '\n- ' + Object.values(errors.value).join('\n- ') : ''))
  } finally {
    saving.value = ''
  }
}

const saveRequester = () => save('requester', {
  work_type: draft.work_type, priority: draft.priority, machine_id: draft.machine_id,
  machine_name: draft.machine_name, machine_code: draft.machine_code,
  location: draft.location, broken_at: nul(draft.broken_at), symptom: draft.symptom,
  requester_name: draft.requester_name, requester_dept: draft.requester_dept, requester_phone: draft.requester_phone,
})
const saveApproval = () => save('approval', {
  approval: nul(draft.approval), approval_note: draft.approval === 'rejected' ? draft.approval_note : '',
})
const saveCause = () => save('cause', {
  causes: draft.causes, cause_other: draft.causes.includes('other') ? draft.cause_other : '', cause_detail: draft.cause_detail,
  assigned_technicians: draft.assigned_technicians,
})
const saveFix = () => save('fix', {
  fix_method: nul(draft.fix_method), outsource_vendor: draft.fix_method === 'outsource' ? draft.outsource_vendor : '',
  fix_detail: draft.fix_detail, repair_started_at: nul(draft.repair_started_at), repair_finished_at: nul(draft.repair_finished_at),
  duration_text: draft.duration_text,
})
const saveInspection = () => save('inspection', {
  inspection_result: nul(draft.inspection_result), inspection_note: draft.inspection_note,
})
const saveStatus = () => save('status', { status: draft.status, note: draft.note || null })
const saveNote = () => save('internal', { internal_note: draft.internal_note })

function pickMachine(m: MachineLite) {
  Object.assign(draft, { machine_id: m.id, machine_name: m.name, machine_code: m.machine_code, location: m.location ?? draft.location })
}
function addTech(name: string) {
  const list = draft.assigned_technicians.split(',').map((s) => s.trim()).filter(Boolean)
  if (!list.includes(name)) draft.assigned_technicians = [...list, name].join(', ')
}

/** props ร่วมของช่องลงนาม */
const slot = (role: SignoffRole) => ({
  ticketId: props.id, role, current: t.value?.signoffs[role] ?? null, pending: t.value?.sign_requests?.[role] ?? null, employees: employees.value,
})

const isDeleted = computed(() => !!t.value?.deleted_at)
function openPrint() {
  window.open(router.resolve({ name: 'ticket-print', params: { id: props.id }, query: { auto: '1' } }).href, '_blank')
}
async function remove() {
  if (!confirm(`ลบใบแจ้งซ่อม ${t.value?.ticket_no}? (กู้คืนได้จากตัวกรอง “ดูรายการที่ลบแล้ว”)`)) return
  try {
    await api.del(`/admin/tickets/${props.id}`)
    router.replace('/admin/tickets')
  } catch (e) {
    alert((e as Error).message)
  }
}
async function purge() {
  if (!confirm(`ลบถาวร ${t.value?.ticket_no}?\n\nข้อมูล รูปแนบ ลายเซ็น และประวัติจะถูกลบทั้งหมด กู้คืนไม่ได้`)) return
  if (prompt('พิมพ์คำว่า ลบถาวร เพื่อยืนยัน') !== 'ลบถาวร') return
  try {
    await api.post('/admin/tickets/bulk/purge', { ids: [props.id] })
    router.replace({ path: '/admin/tickets', query: { deleted: '1' } })
  } catch (e) {
    alert((e as Error).message)
  }
}
async function restore() {
  try {
    fill(await api.post<Ticket>(`/admin/tickets/${props.id}/restore`))
  } catch (e) {
    alert((e as Error).message)
  }
}
</script>

<template>
  <div v-if="error" class="rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
  <div v-else-if="t" class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <RouterLink to="/admin/tickets" class="text-sm text-slate-500 hover:text-slate-700">← ใบแจ้งซ่อม</RouterLink>
        <h1 class="flex flex-wrap items-center gap-3 text-2xl font-bold">
          <span class="font-mono">{{ t.ticket_no }}</span>
          <StatusBadge :status="t.status" />
          <span v-if="t.priority === 'urgent'" class="rounded bg-red-600 px-2 py-0.5 text-sm text-white">ด่วน</span>
        </h1>
        <div class="text-sm text-slate-500">{{ meta?.work_types[t.work_type] }} · แจ้งเมื่อ {{ thaiDateTime(t.created_at) }}</div>
      </div>
      <div class="flex flex-wrap gap-2">
        <button class="btn-primary" @click="openPrint">🖨 พิมพ์ FM-ME-005</button>
        <button v-if="!isDeleted" class="btn-secondary text-red-600" @click="remove">ลบ</button>
        <button v-else class="btn-secondary" @click="restore">กู้คืน</button>
        <button v-if="isDeleted" class="btn-secondary text-red-600" @click="purge">ลบถาวร</button>
      </div>
    </div>
    <div v-if="isDeleted" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">ใบแจ้งซ่อมนี้ถูกลบแล้ว — กดกู้คืนก่อนแก้ไข</div>
    <div v-if="flash" class="fixed right-4 bottom-4 z-50 rounded-xl bg-emerald-600 px-4 py-3 text-sm text-white shadow-lg">{{ flash }}</div>

    <div class="grid gap-5 xl:grid-cols-[1fr_340px]">
      <fieldset class="min-w-0 space-y-5" :disabled="isDeleted">
        <!-- 1. ผู้แจ้งกรอก -->
        <section class="card p-5">
          <div class="mb-4 flex items-center justify-between">
            <h2 class="section-title !mb-0"><span class="rounded bg-brand-100 px-2 text-brand-800">1</span> ผู้แจ้งกรอก</h2>
            <button v-if="!editRequester" class="btn-ghost btn-sm" @click="editRequester = true">แก้ไข</button>
          </div>
          <dl v-if="!editRequester" class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
            <div><dt class="text-slate-500">เครื่องจักรที่เสีย</dt><dd class="font-medium">
              <RouterLink v-if="t.machine_id" :to="`/admin/machines/${t.machine_id}`" class="text-brand-700 hover:underline">{{ t.machine_name }}</RouterLink>
              <template v-else>{{ t.machine_name }}</template>
            </dd></div>
            <div><dt class="text-slate-500">รหัสเครื่องจักร</dt><dd class="font-mono">{{ t.machine_code || '-' }}</dd></div>
            <div><dt class="text-slate-500">สถานที่ตั้ง</dt><dd>{{ t.location || '-' }}</dd></div>
            <div><dt class="text-slate-500">วันที่/เวลาเครื่องจักรเสีย</dt><dd>{{ thaiDateTime(t.broken_at) }}</dd></div>
            <div><dt class="text-slate-500">ผู้แจ้ง</dt><dd>{{ t.requester_name }} <span class="text-slate-500">{{ t.requester_dept }}</span></dd></div>
            <div><dt class="text-slate-500">โทร</dt><dd>{{ t.requester_phone || '-' }}</dd></div>
            <div class="sm:col-span-3"><dt class="text-slate-500">อาการที่เสีย / รายละเอียดของงาน</dt><dd class="whitespace-pre-wrap">{{ t.symptom }}</dd></div>
            <div v-if="t.has_photo" class="sm:col-span-3"><dt class="text-slate-500">รูปถ่าย</dt><dd><img :src="photoUrl(t.id)" alt="รูปที่แนบ" class="h-24 cursor-zoom-in rounded-lg border border-slate-200 object-cover" @click="showPhoto = true" /></dd></div>
            <div class="sm:col-span-3 md:max-w-xl">
              <SignoffEditor v-bind="slot('requester')" label="ผู้แจ้ง" :allow-self="false" signed-when-signature :suggest="t.requester_name" @updated="softFill" />
            </div>
          </dl>
          <div v-else class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
              <select v-model="draft.work_type" class="input"><option v-for="(l, k) in meta?.work_types" :key="k" :value="k">{{ l }}</option></select>
              <select v-model="draft.priority" class="input"><option v-for="(l, k) in meta?.priorities" :key="k" :value="k">{{ l }}</option></select>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
              <div><label class="label">เครื่องจักรที่เสีย</label><MachinePicker v-model="draft.machine_name" @select="pickMachine" @typed="draft.machine_id = null" /></div>
              <div><label class="label">รหัสเครื่องจักร</label>
                <input v-model="draft.machine_code" class="input" @input="draft.machine_id = null" />
                <p v-if="draft.machine_id" class="mt-1 text-xs text-emerald-700">✓ จากทะเบียนเครื่องจักร</p>
              </div>
              <div><label class="label">สถานที่ตั้ง</label><input v-model="draft.location" class="input" /></div>
              <div><label class="label">วันที่/เวลาเสีย</label><input v-model="draft.broken_at" type="datetime-local" class="input" /></div>
              <div><label class="label">ผู้แจ้ง</label><input v-model="draft.requester_name" class="input" /></div>
              <div><label class="label">หน่วยงาน</label><input v-model="draft.requester_dept" class="input" /></div>
              <div><label class="label">โทร</label><input v-model="draft.requester_phone" class="input" /></div>
            </div>
            <div><label class="label">อาการที่เสีย / รายละเอียดของงาน</label><textarea v-model="draft.symptom" rows="3" class="input"></textarea></div>
            <div class="flex justify-end gap-2">
              <button class="btn-secondary" @click="fill(t, 'requester'); editRequester = false">ยกเลิก</button>
              <button class="btn-primary" :disabled="saving === 'requester'" @click="saveRequester">บันทึก</button>
            </div>
          </div>
        </section>

        <!-- 2. ผู้อนุมัติ / ผู้รับแจ้ง -->
        <section class="card space-y-4 p-5">
          <h2 class="section-title !mb-0"><span class="rounded bg-brand-100 px-2 text-brand-800">2</span> ผู้อนุมัติ / ผู้รับแจ้ง</h2>
          <div class="flex flex-wrap gap-2">
            <label class="choice"><input v-model="draft.approval" type="radio" value="approved" />อนุมัติ</label>
            <label class="choice"><input v-model="draft.approval" type="radio" value="rejected" />ไม่อนุมัติ</label>
            <label class="choice"><input v-model="draft.approval" type="radio" value="" />ยังไม่พิจารณา</label>
          </div>
          <input v-if="draft.approval === 'rejected'" v-model="draft.approval_note" class="input" placeholder="เหตุผลที่ไม่อนุมัติ" maxlength="255" />
          <div class="grid gap-3 md:grid-cols-2">
            <SignoffEditor v-bind="slot('approver')" label="ผู้อนุมัติ" @updated="softFill" />
            <SignoffEditor v-bind="slot('receiver')" label="ผู้รับแจ้ง" @updated="softFill" />
          </div>
          <p class="text-xs text-slate-500">ผู้อนุมัติที่ลงนามผ่านอีเมลจะเลือก อนุมัติ / ไม่อนุมัติ ในหน้าลงนามเอง — ผลจะมาแสดงที่นี่อัตโนมัติ</p>
          <div class="flex justify-end"><button class="btn-primary" :disabled="saving === 'approval'" @click="saveApproval">บันทึกส่วนที่ 2</button></div>
        </section>

        <!-- 3. สาเหตุ / กำหนดช่าง -->
        <section class="card space-y-4 p-5">
          <h2 class="section-title !mb-0"><span class="rounded bg-brand-100 px-2 text-brand-800">3</span> สาเหตุของปัญหา / กำหนดช่างผู้รับผิดชอบ</h2>
          <div class="grid gap-2 sm:grid-cols-4">
            <label v-for="(l, k) in meta?.causes" :key="k" class="choice"><input v-model="draft.causes" type="checkbox" :value="k" />{{ l }}</label>
          </div>
          <input v-if="draft.causes.includes('other')" v-model="draft.cause_other" class="input" placeholder="สาเหตุอื่นๆ (ระบุ)" maxlength="150" />
          <textarea v-model="draft.cause_detail" rows="2" class="input" placeholder="รายละเอียดสาเหตุ"></textarea>
          <div>
            <label class="label">กำหนดช่างผู้รับผิดชอบ</label>
            <input v-model="draft.assigned_technicians" class="input" maxlength="255" placeholder="ชื่อช่าง (คั่นด้วย ,)" />
            <div v-if="technicians.length" class="mt-2 flex flex-wrap gap-1.5">
              <button v-for="tech in technicians" :key="tech.id" type="button" class="rounded-full border border-slate-300 px-2.5 py-0.5 text-xs hover:border-brand-500 hover:bg-brand-50" @click="addTech(tech.name)">+ {{ tech.name }}</button>
            </div>
          </div>
          <SignoffEditor v-bind="slot('assigner')" label="หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง" @updated="softFill" />
          <div class="flex justify-end"><button class="btn-primary" :disabled="saving === 'cause'" @click="saveCause">บันทึกส่วนที่ 3</button></div>
        </section>

        <!-- 4. รายละเอียดการแก้ไข / เป้าหมาย -->
        <section class="card space-y-4 p-5">
          <h2 class="section-title !mb-0"><span class="rounded bg-brand-100 px-2 text-brand-800">4</span> รายละเอียดในการแก้ไข / เป้าหมายการปฏิบัติงาน</h2>
          <div class="grid gap-2 sm:grid-cols-2">
            <label class="choice"><input v-model="draft.fix_method" type="radio" value="outsource" />ส่งซ่อมภายนอก</label>
            <label class="choice"><input v-model="draft.fix_method" type="radio" value="internal" />ซ่อมเองภายในบริษัท</label>
          </div>
          <input v-if="draft.fix_method === 'outsource'" v-model="draft.outsource_vendor" class="input" placeholder="ชื่อบริษัทภายนอก" maxlength="150" />
          <textarea v-model="draft.fix_detail" rows="3" class="input" placeholder="รายละเอียดการแก้ไข อะไหล่ที่เปลี่ยน"></textarea>
          <div class="grid gap-3 sm:grid-cols-3">
            <div>
              <label class="label">วันที่/เวลาเริ่มซ่อม</label>
              <div class="flex gap-1"><input v-model="draft.repair_started_at" type="datetime-local" class="input" /><button type="button" class="btn-ghost btn-sm" @click="draft.repair_started_at = nowLocalInput()">ตอนนี้</button></div>
            </div>
            <div>
              <label class="label">วันที่/เวลาซ่อมแล้ว</label>
              <div class="flex gap-1"><input v-model="draft.repair_finished_at" type="datetime-local" class="input" :class="{ 'input-error': errors.repair_finished_at }" /><button type="button" class="btn-ghost btn-sm" @click="draft.repair_finished_at = nowLocalInput()">ตอนนี้</button></div>
            </div>
            <div>
              <label class="label">ระยะเวลาดำเนินการ</label>
              <input v-model="draft.duration_text" class="input" :placeholder="t.duration_auto ? `อัตโนมัติ: ${t.duration_auto}` : 'คำนวณอัตโนมัติ'" maxlength="100" />
            </div>
          </div>
          <SignoffEditor v-bind="slot('repairer')" label="ช่างผู้ดำเนินการซ่อม" @updated="softFill" />
          <div class="flex justify-end"><button class="btn-primary" :disabled="saving === 'fix'" @click="saveFix">บันทึกส่วนที่ 4</button></div>
        </section>

        <!-- 5. ตรวจรับและส่งมอบงาน -->
        <section class="card space-y-4 p-5">
          <h2 class="section-title !mb-0"><span class="rounded bg-brand-100 px-2 text-brand-800">5</span> ตรวจรับและส่งมอบงาน</h2>
          <div class="grid gap-2 sm:grid-cols-3">
            <label class="choice"><input v-model="draft.inspection_result" type="radio" value="usable" />ใช้งานได้</label>
            <label class="choice"><input v-model="draft.inspection_result" type="radio" value="unusable" />ใช้งานไม่ได้</label>
            <label class="choice"><input v-model="draft.inspection_result" type="radio" value="" />ยังไม่ตรวจรับ</label>
          </div>
          <input v-model="draft.inspection_note" class="input" placeholder="หมายเหตุการตรวจรับ" maxlength="255" />
          <div class="grid gap-3 md:grid-cols-2">
            <SignoffEditor v-bind="slot('owner')" label="ผู้รับผิดชอบเครื่องจักร/แจ้งซ่อม" :suggest="t.requester_name" @updated="softFill" />
            <SignoffEditor v-bind="slot('inspector')" label="หัวหน้าฝ่ายวิศวกรรมซ่อมบำรุง/จนท.ซ่อมบำรุง" @updated="softFill" />
          </div>
          <p class="text-xs text-slate-500">เลือก “ใช้งานได้” แล้วบันทึก = ปิดงานอัตโนมัติ, “ใช้งานไม่ได้” = ส่งกลับไปกำลังซ่อม</p>
          <div class="flex justify-end"><button class="btn-primary" :disabled="saving === 'inspection'" @click="saveInspection">บันทึกส่วนที่ 5</button></div>
        </section>
      </fieldset>

      <!-- แถบข้าง -->
      <aside class="space-y-5">
        <fieldset class="card space-y-3 p-5" :disabled="isDeleted">
          <h2 class="font-semibold">สถานะงาน</h2>
          <select v-model="draft.status" class="input">
            <option v-for="(l, k) in meta?.statuses" :key="k" :value="k">{{ l }}</option>
          </select>
          <input v-model="draft.note" class="input" placeholder="บันทึกเพิ่มเติม (ไม่บังคับ)" maxlength="500" />
          <button class="btn-primary w-full" :disabled="saving === 'status' || (draft.status === t.status && !draft.note)" @click="saveStatus">อัปเดตสถานะ</button>
          <p class="text-xs text-slate-500">สถานะเปลี่ยนเองเมื่อบันทึกการอนุมัติ วันเริ่มซ่อม วันซ่อมเสร็จ และผลตรวจรับ</p>
        </fieldset>

        <fieldset class="card space-y-3 p-5" :disabled="isDeleted">
          <h2 class="font-semibold">บันทึกภายใน <span class="text-xs font-normal text-slate-500">(ไม่พิมพ์ในฟอร์ม)</span></h2>
          <textarea v-model="draft.internal_note" rows="3" class="input"></textarea>
          <button class="btn-secondary w-full" :disabled="saving === 'internal'" @click="saveNote">บันทึก</button>
        </fieldset>

        <div class="card p-5">
          <h2 class="mb-3 font-semibold">ประวัติ</h2>
          <ol class="space-y-3 text-sm">
            <li v-for="l in [...t.logs].reverse()" :key="l.id" class="border-l-2 border-slate-200 pl-3">
              <div v-if="l.to_status" class="font-medium">
                <template v-if="l.from_status">{{ meta?.statuses[l.from_status] }} → </template>{{ meta?.statuses[l.to_status] }}
              </div>
              <div v-if="l.note" class="text-slate-600">{{ l.note }}</div>
              <div class="text-xs text-slate-400">{{ thaiDateTime(l.created_at) }} · {{ l.admin_name || l.actor_name || 'ผู้แจ้ง' }}</div>
            </li>
          </ol>
        </div>
      </aside>
    </div>

    <Modal v-if="showPhoto" title="รูปที่แนบ" wide @close="showPhoto = false">
      <img :src="photoUrl(t.id)" alt="รูปที่แนบ" class="mx-auto max-h-[75dvh] rounded-lg" />
    </Modal>
  </div>
  <div v-else class="text-slate-500">กำลังโหลด…</div>
</template>
