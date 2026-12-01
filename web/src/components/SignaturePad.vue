<script setup lang="ts">
import { onMounted, ref } from 'vue'

const model = defineModel<string>({ default: '' })
const canvas = ref<HTMLCanvasElement | null>(null)
const W = 600
const H = 200
let drawing = false
let moved = false

function point(e: PointerEvent) {
  const r = canvas.value!.getBoundingClientRect()
  return [((e.clientX - r.left) * W) / r.width, ((e.clientY - r.top) * H) / r.height] as const
}
function start(e: PointerEvent) {
  if (e.button !== 0 || drawing) return
  e.preventDefault()
  canvas.value!.setPointerCapture(e.pointerId)
  const ctx = canvas.value!.getContext('2d')!
  ctx.beginPath()
  ctx.moveTo(...point(e))
  drawing = true
}
function move(e: PointerEvent) {
  if (!drawing) return
  const ctx = canvas.value!.getContext('2d')!
  ctx.lineTo(...point(e))
  ctx.stroke()
  moved = true
}
function finish() {
  if (!drawing) return
  drawing = false
  if (moved) model.value = canvas.value!.toDataURL('image/png')
}
function clear() {
  const ctx = canvas.value!.getContext('2d')!
  ctx.clearRect(0, 0, W, H)
  model.value = ''
  moved = false
  drawing = false
}
onMounted(() => {
  const ctx = canvas.value!.getContext('2d')!
  ctx.strokeStyle = '#0f172a'
  ctx.lineWidth = 2.5
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  if (model.value) {
    const img = new Image()
    img.onload = () => ctx.drawImage(img, 0, 0, W, H)
    img.src = model.value
  }
})
defineExpose({ clear })
</script>

<template>
  <div>
    <canvas
      ref="canvas"
      :width="W"
      :height="H"
      class="block w-full touch-none rounded-xl border border-dashed border-slate-300 bg-paper"
      aria-label="ช่องวาดลายเซ็นด้วยเมาส์หรือนิ้ว"
      @pointerdown="start"
      @pointermove="move"
      @pointerup="finish"
      @pointercancel="finish"
      @lostpointercapture="finish"
    />
    <div class="mt-2 flex items-center justify-between gap-3 text-xs text-slate-500">
      <span>วาดลายเซ็นด้วยเมาส์หรือนิ้วในช่องด้านบน</span>
      <button type="button" class="text-brand-700 underline" @click="clear">ล้างลายเซ็น</button>
    </div>
  </div>
</template>
