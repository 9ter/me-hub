<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, ApiError, type AdminRow } from '@/api'
import { auth } from '@/store'
import { thaiDateTime } from '@/format'
import Modal from '@/components/Modal.vue'

const list = ref<AdminRow[]>([])
const editing = ref<AdminRow | null | undefined>(undefined)
const form = reactive({ username: '', display_name: '', position: '', password: '', is_active: true })
const errors = ref<Record<string, string>>({})
const message = ref('')

onMounted(async () => (list.value = await api.get<AdminRow[]>('/admin/admins')))

function open(a: AdminRow | null) {
  editing.value = a
  errors.value = {}
  message.value = ''
  Object.assign(form, { username: a?.username ?? '', display_name: a?.display_name ?? '', position: a?.position ?? '', password: '', is_active: a ? !!a.is_active : true })
}
async function save() {
  errors.value = {}
  message.value = ''
  const body = { ...form, password: form.password || undefined }
  try {
    list.value = editing.value ? await api.put<AdminRow[]>(`/admin/admins/${editing.value.id}`, body) : await api.post<AdminRow[]>('/admin/admins', body)
    editing.value = undefined
  } catch (e) {
    message.value = (e as ApiError).message
    errors.value = (e as ApiError).errors ?? {}
  }
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold">ผู้ใช้งานระบบ</h1>
        <p class="text-sm text-slate-500">เจ้าหน้าที่ซ่อมบำรุง / หัวหน้าฝ่าย / ผู้อนุมัติ ที่เข้าหลังบ้านได้</p>
      </div>
      <button class="btn-primary" @click="open(null)">+ เพิ่มผู้ใช้</button>
    </div>
    <div class="card overflow-x-auto">
      <table class="table">
        <thead><tr><th>ชื่อ</th><th>ชื่อผู้ใช้</th><th>ตำแหน่ง</th><th>ลายเซ็น</th><th>เข้าระบบล่าสุด</th><th></th></tr></thead>
        <tbody>
          <tr v-for="a in list" :key="a.id" :class="{ 'opacity-50': !a.is_active }">
            <td class="font-medium">{{ a.display_name }} <span v-if="a.id === auth.admin?.id" class="text-xs text-brand-700">(คุณ)</span></td>
            <td class="font-mono">{{ a.username }}</td>
            <td>{{ a.position || '-' }}</td>
            <td>{{ a.has_signature ? '✓ มี' : '-' }}</td>
            <td class="text-sm">{{ thaiDateTime(a.last_login_at) }}</td>
            <td class="text-right"><button class="btn-ghost btn-sm" @click="open(a)">แก้ไข</button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="editing !== undefined" :title="editing ? `แก้ไข ${editing.username}` : 'เพิ่มผู้ใช้'" @close="editing = undefined">
      <form class="space-y-3" @submit.prevent="save">
        <div v-if="message" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</div>
        <div>
          <label class="label">ชื่อผู้ใช้ (login)</label>
          <input v-model="form.username" class="input font-mono" :disabled="!!editing" autocomplete="off" />
          <p v-if="errors.username" class="field-error">{{ errors.username }}</p>
        </div>
        <div>
          <label class="label">ชื่อ-นามสกุล (ใช้ลงนามในฟอร์ม)</label>
          <input v-model="form.display_name" class="input" />
          <p v-if="errors.display_name" class="field-error">{{ errors.display_name }}</p>
        </div>
        <div><label class="label">ตำแหน่ง</label><input v-model="form.position" class="input" /></div>
        <div>
          <label class="label">{{ editing ? 'ตั้งรหัสผ่านใหม่ (เว้นว่าง = ใช้รหัสเดิม)' : 'รหัสผ่าน' }}</label>
          <input v-model="form.password" type="password" class="input" autocomplete="new-password" />
          <p v-if="errors.password" class="field-error">{{ errors.password }}</p>
        </div>
        <label class="inline-flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="accent-brand-700" />เปิดใช้งาน</label>
        <p v-if="errors.is_active" class="field-error">{{ errors.is_active }}</p>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-secondary" @click="editing = undefined">ยกเลิก</button>
          <button class="btn-primary">บันทึก</button>
        </div>
      </form>
    </Modal>
  </div>
</template>
