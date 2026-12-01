import { reactive, ref } from 'vue'
import { api, type Admin, type Meta } from './api'

export const meta = ref<Meta | null>(null)
let metaPromise: Promise<Meta> | null = null

export function loadMeta(): Promise<Meta> {
  metaPromise ??= api.get<Meta>('/meta').then((m) => (meta.value = m)).catch((e) => {
    metaPromise = null
    throw e
  })
  return metaPromise
}

export const auth = reactive<{ admin: Admin | null; checked: boolean }>({ admin: null, checked: false })

export async function checkAuth(): Promise<Admin | null> {
  if (!auth.checked) {
    try {
      auth.admin = (await api.get<{ admin: Admin | null }>('/auth/me')).admin
    } catch {
      auth.admin = null
    }
    auth.checked = true
  }
  return auth.admin
}

/** จำชื่อ/หน่วยงานผู้แจ้งไว้ในเครื่อง ให้แจ้งครั้งต่อไปเร็วขึ้น */
const REQUESTER_KEY = 'mehub.requester'
export function savedRequester(): { name: string; dept: string; phone: string } {
  try {
    return { name: '', dept: '', phone: '', ...JSON.parse(localStorage.getItem(REQUESTER_KEY) || '{}') }
  } catch {
    return { name: '', dept: '', phone: '' }
  }
}
export function saveRequester(v: { name: string; dept: string; phone: string }) {
  try {
    localStorage.setItem(REQUESTER_KEY, JSON.stringify(v))
  } catch {
    // ไม่มี storage ก็ใช้งานต่อได้
  }
}

const RECENT_KEY = 'mehub.recent'
export function recentTickets(): string[] {
  try {
    const v = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]')
    return Array.isArray(v) ? v.slice(0, 10) : []
  } catch {
    return []
  }
}
export function rememberTicket(no: string) {
  try {
    localStorage.setItem(RECENT_KEY, JSON.stringify([no, ...recentTickets().filter((x) => x !== no)].slice(0, 10)))
  } catch {
    // ignore
  }
}
