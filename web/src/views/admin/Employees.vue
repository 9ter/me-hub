<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api, ApiError, type Employee } from '@/api'
import Modal from '@/components/Modal.vue'

const list = ref<Employee[]>([])
const q = ref('')
const showInactive = ref(false)
const editing = ref(false)
const form = reactive({ id: 0, full_name: '', email: '', phone: '', company: '', department: '', position: '', is_active: true })
const errors = ref<Record<string, string>>({})
const message = ref('')
const saving = ref(false)

onMounted(async () => (list.value = await api.get<Employee[]>('/admin/employees')))

const shown = computed(() => {
  const term = q.value.trim().toLowerCase()
  return list.value.filter((e) => (showInactive.value || e.is_active) && (!term
    || [e.full_name, e.email, e.department, e.position, e.company, e.phone].some((v) => v?.toLowerCase().includes(term))))
})
const counts = computed(() => ({
  active: list.value.filter((e) => e.is_active).length,
  noEmail: list.value.filter((e) => e.is_active && !e.email).length,
}))

function open(e?: Employee) {
  Object.assign(form, e
    ? { id: e.id, full_name: e.full_name, email: e.email ?? '', phone: e.phone ?? '', company: e.company ?? '', department: e.department ?? '', position: e.position ?? '', is_active: !!e.is_active }
    : { id: 0, full_name: '', email: '', phone: '', company: '', department: '', position: '', is_active: true })
  errors.value = {}
  message.value = ''
  editing.value = true
}
async function save() {
  saving.value = true
  errors.value = {}
  message.value = ''
  try {
    list.value = form.id ? await api.put<Employee[]>(`/admin/employees/${form.id}`, form) : await api.post<Employee[]>('/admin/employees', form)
    editing.value = false
  } catch (e) {
    message.value = (e as ApiError).message
    errors.value = (e as ApiError).errors ?? {}
  } finally {
    saving.value = false
  }
}
async function remove() {
  if (!confirm(`ลบ ${form.full_name}? (เอกสารที่ลงนามแล้วยังเก็บชื่อ/ลายเซ็นไว้ คำขอที่รออยู่จะถูกยกเลิก)`)) return
  list.value = await api.del<Employee[]>(`/admin/employees/${form.id}`)
  editing.value = false
}
async function clearSignature(e: Employee) {
  if (!confirm(`ลบลายเซ็นที่บันทึกไว้ของ ${e.full_name}? (ครั้งต่อไปต้องวาดใหม่)`)) return
  list.value = await api.del<Employee[]>(`/admin/employees/${e.id}/signature`)
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold">พนักงาน</h1>
        <p class="text-sm text-slate-500">รายชื่อผู้ลงนามในใบแจ้งซ่อม (ส่งขอลายเซ็นทางอีเมล) — ข้อมูลแก้ไขที่นี่ ไม่ sync กับ E-Procurement / IT Hub</p>
      </div>
      <button class="btn-primary" @click="open()">+ เพิ่มพนักงาน</button>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <input v-model="q" type="search" class="input max-w-sm" placeholder="ค้นหาชื่อ / E-mail / แผนก / ตำแหน่ง" />
      <label class="inline-flex items-center gap-2 text-sm"><input v-model="showInactive" type="checkbox" class="accent-brand-700" />แสดงที่ปิดใช้งาน</label>
      <span class="text-sm text-slate-500">ใช้งาน {{ counts.active }} คน<template v-if="counts.noEmail"> · <span class="text-amber-700">ไม่มี E-mail {{ counts.noEmail }} คน</span></template></span>
    </div>

    <div class="card overflow-x-auto">
      <table class="table">
        <thead><tr><th>ชื่อ-นามสกุล</th><th>ตำแหน่ง</th><th>แผนก</th><th>บริษัท</th><th>E-mail</th><th>โทร</th><th>ลายเซ็นที่จำไว้</th><th></th></tr></thead>
        <tbody>
          <tr v-for="e in shown" :key="e.id" :class="{ 'opacity-50': !e.is_active }">
            <td class="font-medium">{{ e.full_name }}<span v-if="!e.is_active" class="ml-1 text-xs text-slate-500">(ปิดใช้งาน)</span></td>
            <td>{{ e.position || '-' }}</td>
            <td>{{ e.department || '-' }}</td>
            <td class="max-w-48 truncate" :title="e.company ?? ''">{{ e.company || '-' }}</td>
            <td><span v-if="e.email">{{ e.email }}</span><span v-else class="text-amber-700">ไม่มี</span></td>
            <td>{{ e.phone || '-' }}</td>
            <td>
              <template v-if="e.has_signature">✓ <button class="text-xs text-red-600 underline" @click="clearSignature(e)">ลบ</button></template>
              <span v-else class="text-slate-400">-</span>
            </td>
            <td class="text-right"><button class="btn-ghost btn-sm" @click="open(e)">แก้ไข</button></td>
          </tr>
          <tr v-if="!shown.length"><td colspan="8" class="py-8 text-center text-slate-500">ไม่พบพนักงาน</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="editing" :title="form.id ? 'แก้ไขพนักงาน' : 'เพิ่มพนักงาน'" @close="editing = false">
      <form class="space-y-3" @submit.prevent="save">
        <div v-if="message" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</div>
        <div>
          <label class="label">ชื่อ-นามสกุล <span class="text-red-600">*</span></label>
          <input v-model="form.full_name" class="input" :class="{ 'input-error': errors.full_name }" maxlength="150" required />
        </div>
        <div>
          <label class="label">E-mail (ใช้รับลิงก์ขอลายเซ็น)</label>
          <input v-model="form.email" type="email" class="input" :class="{ 'input-error': errors.email }" maxlength="150" />
          <p v-if="errors.email" class="field-error">{{ errors.email }}</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div><label class="label">ตำแหน่ง</label><input v-model="form.position" class="input" maxlength="255" /></div>
          <div><label class="label">แผนก</label><input v-model="form.department" class="input" maxlength="255" /></div>
          <div><label class="label">บริษัท</label><input v-model="form.company" class="input" maxlength="255" /></div>
          <div><label class="label">โทร</label><input v-model="form.phone" class="input" maxlength="50" /></div>
        </div>
        <label class="inline-flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="accent-brand-700" />ใช้งาน (แสดงในรายชื่อผู้ลงนาม)</label>
        <div class="flex flex-wrap justify-between gap-2 pt-2">
          <button v-if="form.id" type="button" class="btn-ghost text-red-600" @click="remove">ลบ</button>
          <span v-else />
          <div class="flex gap-2">
            <button type="button" class="btn-secondary" @click="editing = false">ยกเลิก</button>
            <button class="btn-primary" :disabled="saving">บันทึก</button>
          </div>
        </div>
      </form>
    </Modal>
  </div>
</template>
