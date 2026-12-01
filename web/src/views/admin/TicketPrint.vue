<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, type Ticket } from '@/api'
import { loadMeta, meta } from '@/store'
import FormPrint from '@/components/FormPrint.vue'
import { trimSignature } from '@/signature'

const props = defineProps<{ id?: number }>()
const route = useRoute()
const ticket = ref<Ticket | null>(null)
const error = ref('')
const ready = ref(false)
const print = () => window.print()

onMounted(async () => {
  try {
    await loadMeta()
    if (props.id) {
      const t = await api.get<Ticket>(`/admin/tickets/${props.id}`)
      // ตัดขอบว่างรอบลายเซ็นก่อนแสดง ลายเซ็นจะเต็มช่องและพิมพ์ออกมาชัด
      await Promise.all(Object.values(t.signoffs).map(async (s) => {
        if (s?.signature) s.signature = await trimSignature(s.signature)
      }))
      ticket.value = t
    }
    document.title = ticket.value ? `${ticket.value.ticket_no} — FM-ME-005` : 'FM-ME-005 ใบแจ้งซ่อม (ฟอร์มเปล่า)'
    ready.value = true
    if (route.query.auto) {
      await nextTick()
      await document.fonts?.ready
      // รอรูปลายเซ็น/โลโก้โหลดครบก่อนเปิดหน้าต่างพิมพ์
      await Promise.all([...document.images].map((img) => (img.complete ? null : new Promise((r) => (img.onload = img.onerror = r)))))
      window.print()
    }
  } catch (e) {
    error.value = (e as Error).message
  }
})
</script>

<template>
  <div class="min-h-dvh bg-slate-200 py-6 print:bg-paper print:py-0">
    <div class="no-print mx-auto mb-4 flex max-w-[210mm] items-center justify-between gap-3 px-2">
      <button class="btn-secondary" @click="$router.back()">← กลับ</button>
      <div class="text-sm text-slate-600">ตั้งค่าเครื่องพิมพ์: A4 แนวตั้ง, ปิด “ส่วนหัวและท้ายกระดาษ”</div>
      <button class="btn-primary" :disabled="!ready" @click="print">พิมพ์ / บันทึก PDF</button>
    </div>
    <div v-if="error" class="no-print mx-auto max-w-md rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
    <div v-else-if="ready" class="page mx-auto bg-paper shadow-lg print:shadow-none">
      <FormPrint :ticket="ticket" :company-name="meta?.company_name" :form-code="meta?.form_code" />
    </div>
  </div>
</template>

<style scoped>
.page {
  width: 210mm;
  min-height: 297mm;
  padding: 10mm 10mm 8mm;
  box-sizing: border-box;
}
@media print {
  .page {
    width: auto;
    min-height: 0;
    padding: 0;
  }
}
</style>

<style>
@page {
  size: A4 portrait;
  margin: 10mm;
}
</style>
