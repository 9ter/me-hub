import { ref, watch, type Ref } from 'vue'

/**
 * ตัดขอบว่างรอบลายเซ็น (canvas 600×200 มักมีที่ว่างเยอะ ทำให้พิมพ์ออกมาเล็ก)
 * ใช้ตอนแสดงผล จึงใช้ได้กับลายเซ็นที่บันทึกไว้แล้วทั้งหมด — ผลลัพธ์ cache ตามข้อมูลรูป
 */
const cache = new Map<string, Promise<string>>()

export function trimSignature(src: string, pad = 6): Promise<string> {
  let p = cache.get(src)
  if (!p) {
    p = new Promise<string>((resolve) => {
      const img = new Image()
      img.onload = () => {
        const w = img.naturalWidth
        const h = img.naturalHeight
        const c = document.createElement('canvas')
        c.width = w
        c.height = h
        const ctx = c.getContext('2d', { willReadFrequently: true })
        if (!ctx || !w || !h) return resolve(src)
        ctx.drawImage(img, 0, 0)
        const data = ctx.getImageData(0, 0, w, h).data
        let x0 = w, y0 = h, x1 = -1, y1 = -1
        for (let y = 0; y < h; y++) {
          for (let x = 0; x < w; x++) {
            const i = (y * w + x) * 4
            // หมึก = ไม่โปร่งใส และไม่ใช่สีขาว (รองรับทั้งพื้นโปร่งใสและพื้นขาว)
            if (data[i + 3] > 24 && data[i] + data[i + 1] + data[i + 2] < 690) {
              if (x < x0) x0 = x
              if (x > x1) x1 = x
              if (y < y0) y0 = y
              if (y > y1) y1 = y
            }
          }
        }
        if (x1 < 0) return resolve(src)
        x0 = Math.max(0, x0 - pad)
        y0 = Math.max(0, y0 - pad)
        x1 = Math.min(w - 1, x1 + pad)
        y1 = Math.min(h - 1, y1 + pad)
        const out = document.createElement('canvas')
        out.width = x1 - x0 + 1
        out.height = y1 - y0 + 1
        out.getContext('2d')!.drawImage(c, x0, y0, out.width, out.height, 0, 0, out.width, out.height)
        resolve(out.toDataURL('image/png'))
      }
      img.onerror = () => resolve(src)
      img.src = src
    })
    cache.set(src, p)
  }
  return p
}

/** ref ของรูปลายเซ็นที่ตัดขอบแล้ว (แสดงรูปเดิมไปก่อนระหว่างประมวลผล) */
export function useTrimmedSignature(source: () => string | null | undefined): Ref<string | null> {
  const out = ref<string | null>(null)
  watch(source, async (src) => {
    out.value = src ?? null
    if (src) {
      const trimmed = await trimSignature(src)
      if (source() === src) out.value = trimmed
    }
  }, { immediate: true })
  return out
}
