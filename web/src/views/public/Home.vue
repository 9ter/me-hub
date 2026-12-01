<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { recentTickets } from '@/store'

const router = useRouter()
const no = ref('')
const recent = recentTickets()
function track() {
  if (no.value.trim()) router.push({ name: 'track', params: { no: no.value.trim().toUpperCase() } })
}
</script>

<template>
  <div class="space-y-5">
    <div class="rounded-2xl bg-gradient-to-br from-brand-700 to-brand-900 p-6 text-white shadow-sm">
      <h1 class="text-2xl font-bold">แจ้งซ่อมเครื่องจักร / งานวิศวกรรม</h1>
      <p class="mt-1 text-brand-100">ไม่ต้องเข้าสู่ระบบ กรอกข้อมูลแล้วส่งได้ทันที ทีมซ่อมบำรุงจะได้รับเรื่องทันที</p>
      <RouterLink to="/request" class="btn mt-5 bg-white text-brand-800 hover:bg-brand-50">+ แจ้งซ่อมใหม่</RouterLink>
    </div>

    <div class="card p-5">
      <h2 class="section-title">ติดตามสถานะใบแจ้งซ่อม</h2>
      <form class="flex gap-2" @submit.prevent="track">
        <input v-model="no" class="input font-mono uppercase" placeholder="ME-6912-0001" aria-label="เลขที่ใบแจ้งซ่อม" />
        <button class="btn-primary shrink-0">ค้นหา</button>
      </form>
      <div v-if="recent.length" class="mt-4">
        <div class="mb-2 text-xs text-slate-500">ใบแจ้งซ่อมที่ส่งจากเครื่องนี้</div>
        <div class="flex flex-wrap gap-2">
          <RouterLink v-for="r in recent" :key="r" :to="{ name: 'track', params: { no: r } }" class="rounded-lg bg-slate-100 px-3 py-1.5 font-mono text-sm hover:bg-brand-50">{{ r }}</RouterLink>
        </div>
      </div>
    </div>

    <div class="card p-5 text-sm text-slate-600">
      <h2 class="section-title">สแกน QR บนเครื่องจักร</h2>
      สแกน QR Code ที่ติดบนเครื่องจักรด้วยกล้องมือถือ ระบบจะใส่ชื่อเครื่องจักร รหัส และสถานที่ตั้งให้อัตโนมัติ (เครื่องที่ไม่มี QR กรอกเองได้)
    </div>
  </div>
</template>
