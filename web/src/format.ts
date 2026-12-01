/** วันที่จากฐานข้อมูล "YYYY-MM-DD HH:MM:SS" (เวลาไทย) */
function parts(value: string | null | undefined) {
  const m = value?.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/)
  if (!m) return null
  return { y: +m[1], mo: +m[2], d: +m[3], h: m[4] ?? '', mi: m[5] ?? '' }
}

const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.']

/** 1 ธ.ค. 2569 */
export function thaiDate(value: string | null | undefined): string {
  const p = parts(value)
  return p ? `${p.d} ${MONTHS[p.mo - 1]} ${p.y + 543}` : '-'
}

/** 1 ธ.ค. 2569 09:30 น. */
export function thaiDateTime(value: string | null | undefined): string {
  const p = parts(value)
  if (!p) return '-'
  return `${p.d} ${MONTHS[p.mo - 1]} ${p.y + 543}${p.h ? ` ${p.h}:${p.mi} น.` : ''}`
}

/** สำหรับแบบฟอร์มพิมพ์: { d: '01', m: '12', y: '2569', time: '09:30' } */
export function formParts(value: string | null | undefined) {
  const p = parts(value)
  if (!p) return null
  return { d: String(p.d).padStart(2, '0'), m: String(p.mo).padStart(2, '0'), y: String(p.y + 543), time: p.h ? `${p.h}:${p.mi}` : '' }
}

/** ค่า input type=datetime-local */
export function toLocalInput(value: string | null | undefined): string {
  const p = parts(value)
  if (!p) return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${p.y}-${pad(p.mo)}-${pad(p.d)}T${p.h || '00'}:${p.mi || '00'}`
}

export function nowLocalInput(): string {
  const d = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function minutesLabel(min: number | null | undefined): string {
  if (min === null || min === undefined) return '-'
  const d = Math.floor(min / 1440)
  const h = Math.floor((min % 1440) / 60)
  const m = min % 60
  return [d && `${d} วัน`, h && `${h} ชม.`, (m || (!d && !h)) && `${m} นาที`].filter(Boolean).join(' ')
}

export function thaiMonthLabel(ym: string): string {
  const [y, m] = ym.split('-').map(Number)
  return `${MONTHS[m - 1]} ${String((y + 543) % 100).padStart(2, '0')}`
}
