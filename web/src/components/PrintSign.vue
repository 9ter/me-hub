<script setup lang="ts">
import { computed } from 'vue'
import type { Signoff } from '@/api'
import { formParts } from '@/format'

/** ช่องลงนามในแบบฟอร์ม: ลายเซ็น / (ชื่อ) / วันที่ / เวลา / ตำแหน่ง */
// Boolean prop ที่ไม่ส่งมาจะเป็น false — ต้องตั้ง default true เอง
const props = withDefaults(defineProps<{ signoff?: Signoff | null; title?: string; showTime?: boolean }>(), { showTime: true })
const at = computed(() => formParts(props.signoff?.at))
</script>

<template>
  <div class="sign">
    <div class="sign-img">
      <img v-if="signoff?.signature" :src="signoff.signature" alt="" />
    </div>
    <div class="sign-line">
      <span v-if="signoff?.name" class="val">({{ signoff.name }})</span>
    </div>
    <div class="sign-date">
      <span class="dot w-10"><span class="val">{{ at?.d }}</span></span>/<span class="dot w-10"><span class="val">{{ at?.m }}</span></span>/<span class="dot w-12"><span class="val">{{ at?.y }}</span></span>
    </div>
    <div v-if="showTime" class="sign-date">
      เวลา <span class="dot w-20"><span class="val">{{ at?.time }}</span></span> น.
    </div>
    <div v-if="title" class="sign-title">{{ title }}</div>
  </div>
</template>

<style scoped>
.sign {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1px;
  text-align: center;
}
.sign-img {
  height: 24px;
  width: 150px;
  display: flex;
  align-items: flex-end;
  justify-content: center;
}
.sign-img img {
  max-height: 34px;
  max-width: 150px;
  object-fit: contain;
  margin-bottom: -10px;
}
.sign-line {
  width: 170px;
  min-height: 19px;
  border-bottom: 1px dotted #000;
  white-space: nowrap;
  overflow: hidden;
}
.sign-date {
  white-space: nowrap;
}
.sign-title {
  font-weight: 700;
  white-space: nowrap;
  margin-top: 1px;
}
.dot {
  display: inline-block;
  border-bottom: 1px dotted #000;
  min-height: 18px;
  line-height: 18px;
  text-align: center;
  vertical-align: bottom;
}
.w-10 { width: 34px; }
.w-12 { width: 42px; }
.w-20 { width: 64px; }
.val {
  color: #1e3a8a;
}
</style>
