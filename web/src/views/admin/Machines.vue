<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, type Machine, type Paged } from '@/api'
import { thaiDate } from '@/format'
import Modal from '@/components/Modal.vue'
import MachineForm from '@/components/MachineForm.vue'

const router = useRouter()
const q = ref('')
const active = ref('1')
const page = ref(1)
const result = ref<Paged<Machine> | null>(null)
const editing = ref<Machine | null | undefined>(undefined)
const selected = ref<Set<number>>(new Set())
const pages = computed(() => (result.value ? Math.max(1, Math.ceil(result.value.total / result.value.per_page)) : 1))

async function load() {
  result.value = await api.get<Paged<Machine>>('/admin/machines', { q: q.value, active: active.value, page: page.value, per_page: 50 })
}
let timer: ReturnType<typeof setTimeout> | undefined
watch([q, active], () => {
  page.value = 1
  clearTimeout(timer)
  timer = setTimeout(load, 250)
})
watch(page, load, { immediate: true })

function toggle(id: number) {
  const s = new Set(selected.value)
  s.has(id) ? s.delete(id) : s.add(id)
  selected.value = s
}
function printQr(ids?: number[]) {
  const query = ids?.length ? { ids: ids.join(',') } : { q: q.value, active: active.value }
  window.open(router.resolve({ name: 'machine-qr', query }).href, '_blank')
}
function saved() {
  editing.value = undefined
  load()
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-bold">ทะเบียนเครื่องจักร</h1>
      <div class="flex flex-wrap gap-2">
        <button class="btn-secondary" @click="printQr(selected.size ? [...selected] : undefined)">
          พิมพ์ QR {{ selected.size ? `(${selected.size} ที่เลือก)` : '(ตามตัวกรอง)' }}
        </button>
        <button class="btn-primary" @click="editing = null">+ เพิ่มเครื่องจักร</button>
      </div>
    </div>
    <div class="card flex flex-wrap gap-3 p-4">
      <input v-model="q" type="search" class="input max-w-md" placeholder="ค้นหารหัส ชื่อ สถานที่ หน่วยงาน ผู้รับผิดชอบ" />
      <select v-model="active" class="input w-auto">
        <option value="1">ใช้งานอยู่</option>
        <option value="0">เลิกใช้งาน</option>
        <option value="">ทั้งหมด</option>
      </select>
      <span class="ml-auto self-center text-sm text-slate-500">{{ result?.total ?? 0 }} เครื่อง</span>
    </div>
    <div class="card overflow-x-auto">
      <table class="table">
        <thead>
          <tr>
            <th class="w-8"></th>
            <th>รหัส</th>
            <th>ชื่อเครื่องจักร</th>
            <th>สถานที่ตั้ง / หน่วยงาน</th>
            <th>ผู้รับผิดชอบ</th>
            <th class="text-right">แจ้งซ่อม</th>
            <th>ล่าสุด</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in result?.data" :key="m.id" :class="{ 'opacity-50': !m.is_active }">
            <td><input type="checkbox" :checked="selected.has(m.id)" class="size-4" :aria-label="`เลือก ${m.machine_code}`" @change="toggle(m.id)" /></td>
            <td class="font-mono font-semibold whitespace-nowrap"><RouterLink :to="`/admin/machines/${m.id}`" class="text-brand-800 hover:underline">{{ m.machine_code }}</RouterLink></td>
            <td>{{ m.name }}<div class="text-xs text-slate-500">{{ m.brand_model }}</div></td>
            <td>{{ m.location || '-' }}<div class="text-xs text-slate-500">{{ m.department }}</div></td>
            <td>{{ m.responsible_name || '-' }}</td>
            <td class="text-right whitespace-nowrap">{{ m.ticket_count }}<span v-if="m.open_count" class="ml-1 rounded-full bg-amber-100 px-1.5 text-xs text-amber-800">ค้าง {{ m.open_count }}</span></td>
            <td class="text-sm whitespace-nowrap">{{ m.last_ticket_at ? thaiDate(m.last_ticket_at) : '-' }}</td>
            <td class="text-right whitespace-nowrap">
              <button class="btn-ghost btn-sm" @click="printQr([m.id])">QR</button>
              <button class="btn-ghost btn-sm" @click="editing = m">แก้ไข</button>
            </td>
          </tr>
          <tr v-if="result && !result.data.length"><td colspan="8" class="py-10 text-center text-slate-500">ยังไม่มีเครื่องจักร</td></tr>
        </tbody>
      </table>
    </div>
    <div v-if="pages > 1" class="flex items-center justify-center gap-2">
      <button class="btn-secondary btn-sm" :disabled="page <= 1" @click="page--">← ก่อนหน้า</button>
      <span class="text-sm text-slate-600">หน้า {{ page }} / {{ pages }}</span>
      <button class="btn-secondary btn-sm" :disabled="page >= pages" @click="page++">ถัดไป →</button>
    </div>

    <Modal v-if="editing !== undefined" :title="editing ? `แก้ไข ${editing.machine_code}` : 'เพิ่มเครื่องจักร'" wide @close="editing = undefined">
      <MachineForm :machine="editing" @saved="saved" @cancel="editing = undefined" />
    </Modal>
  </div>
</template>
