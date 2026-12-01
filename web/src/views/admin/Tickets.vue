<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, exportUrl, type Paged, type TicketRow } from '@/api'
import { meta } from '@/store'
import { thaiDateTime } from '@/format'
import StatusBadge from '@/components/StatusBadge.vue'

const route = useRoute()
const router = useRouter()
const str = (v: unknown) => (typeof v === 'string' ? v : '')
const f = reactive({
  q: str(route.query.q),
  status: str(route.query.status),
  work_type: str(route.query.work_type),
  priority: str(route.query.priority),
  from: str(route.query.from),
  to: str(route.query.to),
  deleted: str(route.query.deleted),
  page: Number(route.query.page) || 1,
})
const result = ref<Paged<TicketRow> | null>(null)
const loading = ref(false)
const error = ref('')
const pages = computed(() => (result.value ? Math.max(1, Math.ceil(result.value.total / result.value.per_page)) : 1))

async function load() {
  loading.value = true
  error.value = ''
  try {
    result.value = await api.get<Paged<TicketRow>>('/admin/tickets', { ...f, per_page: 25 })
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(
  () => ({ ...f }),
  (now, before) => {
    if (before && now.page === before.page && now.q === before.q) f.page = 1
    router.replace({ query: Object.fromEntries(Object.entries(f).filter(([k, v]) => v && !(k === 'page' && v === 1))) })
    clearTimeout(timer)
    timer = setTimeout(load, now.q !== before?.q ? 300 : 0)
  },
  { immediate: true },
)
// คลิกลิงก์จาก dashboard/เมนูขณะอยู่หน้านี้
watch(() => route.query.status, (s) => { if (str(s) !== f.status) f.status = str(s) })

function reset() {
  Object.assign(f, { q: '', status: '', work_type: '', priority: '', from: '', to: '', deleted: '', page: 1 })
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-bold">ใบแจ้งซ่อม</h1>
      <div class="flex flex-wrap gap-2">
        <a :href="exportUrl({ ...f, page: undefined })" class="btn-secondary">ส่งออก Excel (CSV)</a>
        <RouterLink to="/admin/print/blank" class="btn-secondary">พิมพ์ฟอร์มเปล่า</RouterLink>
        <RouterLink to="/admin/tickets/new" class="btn-primary">+ บันทึกใบแจ้งซ่อม</RouterLink>
      </div>
    </div>

    <div class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
      <input v-model="f.q" type="search" class="input lg:col-span-2" placeholder="ค้นหาเลขที่ เครื่องจักร ผู้แจ้ง อาการ ช่าง" />
      <select v-model="f.status" class="input">
        <option value="">ทุกสถานะ</option>
        <option value="open">งานค้าง (ยังไม่ปิด)</option>
        <option v-for="(label, k) in meta?.statuses" :key="k" :value="k">{{ label }}</option>
      </select>
      <select v-model="f.work_type" class="input">
        <option value="">ทุกประเภทงาน</option>
        <option v-for="(label, k) in meta?.work_types" :key="k" :value="k">{{ label }}</option>
      </select>
      <input v-model="f.from" type="date" class="input" aria-label="ตั้งแต่วันที่" title="แจ้งตั้งแต่วันที่" />
      <input v-model="f.to" type="date" class="input" aria-label="ถึงวันที่" title="ถึงวันที่" />
      <div class="flex flex-wrap items-center gap-4 text-sm lg:col-span-6">
        <label class="inline-flex items-center gap-2"><input v-model="f.priority" type="checkbox" true-value="urgent" false-value="" class="accent-red-600" />เฉพาะงานด่วน</label>
        <label class="inline-flex items-center gap-2"><input v-model="f.deleted" type="checkbox" true-value="1" false-value="" />ดูรายการที่ลบแล้ว</label>
        <button class="text-brand-700 underline" @click="reset">ล้างตัวกรอง</button>
        <span class="ml-auto text-slate-500">{{ result?.total ?? 0 }} รายการ</span>
      </div>
    </div>

    <div v-if="error" class="rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
    <div class="card overflow-x-auto" :class="{ 'opacity-60': loading }">
      <table class="table">
        <thead>
          <tr>
            <th>เลขที่</th>
            <th>เครื่องจักร</th>
            <th>อาการ / รายละเอียด</th>
            <th>ผู้แจ้ง</th>
            <th>ช่าง</th>
            <th>แจ้งเมื่อ</th>
            <th>สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="t in result?.data" :key="t.id" class="cursor-pointer" @click="router.push(`/admin/tickets/${t.id}`)">
            <td class="whitespace-nowrap">
              <RouterLink :to="`/admin/tickets/${t.id}`" class="font-mono font-semibold text-brand-800" @click.stop>{{ t.ticket_no }}</RouterLink>
              <div class="text-xs text-slate-500">
                {{ meta?.work_types[t.work_type] }}
                <span v-if="t.priority === 'urgent'" class="ml-1 rounded bg-red-600 px-1.5 text-white">ด่วน</span>
              </div>
            </td>
            <td>
              <div class="font-medium">{{ t.machine_name }}</div>
              <div class="text-xs text-slate-500"><span class="font-mono">{{ t.machine_code }}</span> {{ t.location }}</div>
            </td>
            <td class="max-w-xs"><div class="line-clamp-2">{{ t.symptom }}</div></td>
            <td>{{ t.requester_name }}<div class="text-xs text-slate-500">{{ t.requester_dept }}</div></td>
            <td class="text-sm">{{ t.assigned_technicians || '-' }}</td>
            <td class="whitespace-nowrap text-sm">{{ thaiDateTime(t.created_at) }}</td>
            <td><StatusBadge :status="t.status" /></td>
          </tr>
          <tr v-if="result && !result.data.length">
            <td colspan="7" class="py-10 text-center text-slate-500">ไม่พบใบแจ้งซ่อม</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="pages > 1" class="flex items-center justify-center gap-2">
      <button class="btn-secondary btn-sm" :disabled="f.page <= 1" @click="f.page--">← ก่อนหน้า</button>
      <span class="text-sm text-slate-600">หน้า {{ f.page }} / {{ pages }}</span>
      <button class="btn-secondary btn-sm" :disabled="f.page >= pages" @click="f.page++">ถัดไป →</button>
    </div>
  </div>
</template>
