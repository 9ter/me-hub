<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, ApiError, type Technician } from '@/api'

const list = ref<Technician[]>([])
const form = reactive({ id: 0, name: '', position: '', phone: '', is_active: true })
const error = ref('')

onMounted(async () => (list.value = await api.get<Technician[]>('/admin/technicians')))

function edit(t: Technician) {
  Object.assign(form, { id: t.id, name: t.name, position: t.position ?? '', phone: t.phone ?? '', is_active: !!t.is_active })
}
function reset() {
  Object.assign(form, { id: 0, name: '', position: '', phone: '', is_active: true })
  error.value = ''
}
async function save() {
  error.value = ''
  try {
    list.value = form.id ? await api.put<Technician[]>(`/admin/technicians/${form.id}`, form) : await api.post<Technician[]>('/admin/technicians', form)
    reset()
  } catch (e) {
    error.value = (e as ApiError).message + ' ' + Object.values((e as ApiError).errors ?? {}).join(' ')
  }
}
async function remove(t: Technician) {
  if (!confirm(`ลบ ${t.name}? (ใบแจ้งซ่อมเดิมยังเก็บชื่อไว้)`)) return
  list.value = await api.del<Technician[]>(`/admin/technicians/${t.id}`)
}
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="text-2xl font-bold">รายชื่อช่าง</h1>
      <p class="text-sm text-slate-500">ใช้เลือกในช่อง “กำหนดช่างผู้รับผิดชอบ” ของใบแจ้งซ่อม</p>
    </div>
    <form class="card grid gap-3 p-4 sm:grid-cols-[2fr_1.5fr_1fr_auto_auto]" @submit.prevent="save">
      <input v-model="form.name" class="input" placeholder="ชื่อ-นามสกุล" maxlength="150" required />
      <input v-model="form.position" class="input" placeholder="ตำแหน่ง / ความชำนาญ" maxlength="100" />
      <input v-model="form.phone" class="input" placeholder="โทร" maxlength="30" />
      <label class="inline-flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="accent-brand-700" />ใช้งาน</label>
      <div class="flex gap-2">
        <button class="btn-primary">{{ form.id ? 'บันทึก' : '+ เพิ่ม' }}</button>
        <button v-if="form.id" type="button" class="btn-secondary" @click="reset">ยกเลิก</button>
      </div>
      <p v-if="error" class="text-sm text-red-600 sm:col-span-5">{{ error }}</p>
    </form>
    <div class="card overflow-x-auto">
      <table class="table">
        <thead><tr><th>ชื่อ</th><th>ตำแหน่ง</th><th>โทร</th><th>สถานะ</th><th></th></tr></thead>
        <tbody>
          <tr v-for="t in list" :key="t.id" :class="{ 'opacity-50': !t.is_active }">
            <td class="font-medium">{{ t.name }}</td>
            <td>{{ t.position || '-' }}</td>
            <td>{{ t.phone || '-' }}</td>
            <td>{{ t.is_active ? 'ใช้งาน' : 'ปิดใช้งาน' }}</td>
            <td class="text-right whitespace-nowrap">
              <button class="btn-ghost btn-sm" @click="edit(t)">แก้ไข</button>
              <button class="btn-ghost btn-sm text-red-600" @click="remove(t)">ลบ</button>
            </td>
          </tr>
          <tr v-if="!list.length"><td colspan="5" class="py-8 text-center text-slate-500">ยังไม่มีรายชื่อช่าง</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
