<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { api, type MachineLite } from '@/api'

/**
 * ช่องชื่อเครื่องจักร — พิมพ์เองได้เลย หรือเลือกจากรายการทะเบียนที่ขึ้นมาให้ (ถ้ามี)
 * v-model = ชื่อเครื่องจักรที่พิมพ์, emit select เมื่อเลือกจากทะเบียน
 */
const model = defineModel<string>({ default: '' })
defineProps<{ id?: string; invalid?: boolean; placeholder?: string }>()
const emit = defineEmits<{ select: [MachineLite]; typed: [] }>()

const results = ref<MachineLite[]>([])
const open = ref(false)
const active = ref(-1)
let timer: ReturnType<typeof setTimeout> | undefined
let seq = 0

async function search() {
  const mine = ++seq
  try {
    const rows = await api.get<MachineLite[]>('/machines', { q: model.value.trim() })
    if (mine === seq) {
      results.value = rows.slice(0, 10)
      active.value = -1
    }
  } catch {
    if (mine === seq) results.value = []
  }
}
function onInput() {
  emit('typed')
  open.value = true
  clearTimeout(timer)
  timer = setTimeout(search, 200)
}
onBeforeUnmount(() => clearTimeout(timer))

function focus() {
  open.value = true
  search()
}
function blur() {
  setTimeout(() => (open.value = false), 150)
}
function pick(m: MachineLite) {
  emit('select', m)
  open.value = false
}
function key(e: KeyboardEvent) {
  if (!open.value || !results.value.length) return
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
    e.preventDefault()
    const n = results.value.length
    active.value = (active.value + (e.key === 'ArrowDown' ? 1 : n - 1)) % n
  } else if (e.key === 'Enter' && active.value >= 0) {
    e.preventDefault()
    pick(results.value[active.value])
  } else if (e.key === 'Escape') {
    open.value = false
  }
}
</script>

<template>
  <div class="relative">
    <input
      :id="id"
      v-model="model"
      class="input"
      :class="{ 'input-error': invalid }"
      maxlength="150"
      autocomplete="off"
      :placeholder="placeholder"
      @input="onInput"
      @focus="focus"
      @blur="blur"
      @keydown="key"
    />
    <div v-if="open && results.length" class="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-surface shadow-lg">
      <div class="px-4 pt-2 pb-1 text-xs text-slate-400">เลือกจากทะเบียน หรือพิมพ์ชื่อเองต่อได้เลย</div>
      <button
        v-for="(m, i) in results"
        :key="m.id"
        type="button"
        class="block w-full px-4 py-2.5 text-left hover:bg-brand-50"
        :class="{ 'bg-brand-50': i === active }"
        @mousedown.prevent="pick(m)"
      >
        <span class="font-mono text-sm font-semibold text-brand-800">{{ m.machine_code }}</span>
        <span class="ml-2">{{ m.name }}</span>
        <span v-if="m.location" class="block text-xs text-slate-500">{{ m.location }}</span>
      </button>
    </div>
  </div>
</template>
