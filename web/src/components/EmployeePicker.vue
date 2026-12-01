<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { Employee } from '@/api'

/** dropdown เลือกพนักงาน (พิมพ์ค้นหาชื่อ / แผนก / ตำแหน่งได้) — v-model = id พนักงาน */
const props = defineProps<{ employees: Employee[]; placeholder?: string }>()
const model = defineModel<number | null>({ default: null })

const q = ref('')
const open = ref(false)
const active = ref(-1)

const selected = computed(() => props.employees.find((e) => e.id === model.value) ?? null)
watch(selected, (e) => (q.value = e ? e.full_name : q.value), { immediate: true })

const results = computed(() => {
  const term = q.value.trim().toLowerCase()
  const list = selected.value && q.value === selected.value.full_name ? props.employees : props.employees.filter((e) =>
    [e.full_name, e.department, e.position, e.email].some((v) => v?.toLowerCase().includes(term)))
  return list.slice(0, 50)
})

function onInput() {
  open.value = true
  active.value = -1
  if (selected.value && q.value !== selected.value.full_name) model.value = null
}
function pick(e: Employee) {
  if (!e.email) return
  model.value = e.id
  q.value = e.full_name
  open.value = false
}
function blur() {
  setTimeout(() => {
    open.value = false
    if (!selected.value) q.value = ''
  }, 150)
}
function key(ev: KeyboardEvent) {
  if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
    ev.preventDefault()
    open.value = true
    const n = results.value.length
    if (n) active.value = (active.value + (ev.key === 'ArrowDown' ? 1 : n - 1)) % n
  } else if (ev.key === 'Enter' && open.value && active.value >= 0) {
    ev.preventDefault()
    pick(results.value[active.value])
  } else if (ev.key === 'Escape') {
    open.value = false
  }
}
</script>

<template>
  <div class="relative min-w-48 flex-1">
    <input
      v-model="q"
      class="input pr-8"
      :placeholder="placeholder ?? 'เลือกพนักงานผู้ลงนาม'"
      autocomplete="off"
      role="combobox"
      :aria-expanded="open"
      @input="onInput"
      @focus="open = true"
      @blur="blur"
      @keydown="key"
    />
    <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-slate-400">▾</span>
    <div v-if="open" class="absolute inset-x-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-surface shadow-lg" role="listbox">
      <div v-if="!employees.length" class="px-4 py-3 text-sm text-slate-500">ยังไม่มีรายชื่อพนักงาน — เพิ่มได้ที่เมนู “พนักงาน”</div>
      <div v-else-if="!results.length" class="px-4 py-3 text-sm text-slate-500">ไม่พบพนักงาน</div>
      <button
        v-for="(e, i) in results"
        :key="e.id"
        type="button"
        role="option"
        class="block w-full px-4 py-2 text-left"
        :class="[e.email ? 'hover:bg-brand-50' : 'cursor-not-allowed opacity-50', { 'bg-brand-50': i === active, 'font-semibold': e.id === model }]"
        :aria-selected="e.id === model"
        :title="e.email ? e.email : 'ไม่มี E-mail — ขอลายเซ็นทางอีเมลไม่ได้'"
        @mousedown.prevent="pick(e)"
      >
        <span class="text-sm">{{ e.full_name }}</span>
        <span class="block text-xs text-slate-500">
          {{ [e.position, e.department].filter(Boolean).join(' · ') || '-' }}
          <span v-if="!e.email" class="text-amber-700"> · ไม่มี E-mail</span>
        </span>
      </button>
    </div>
  </div>
</template>
