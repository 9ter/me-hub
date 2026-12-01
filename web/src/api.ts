export const BASE = `${import.meta.env.BASE_URL}api`

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors: Record<string, string> = {},
  ) {
    super(message)
  }
}

type Query = Record<string, string | number | boolean | null | undefined>

export function buildQuery(query?: Query): string {
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v !== null && v !== undefined && v !== '' && v !== false) qs.set(k, String(v))
  }
  const s = qs.toString()
  return s ? '?' + s : ''
}

async function request<T>(method: string, path: string, body?: unknown, query?: Query): Promise<T> {
  const url = BASE + path + buildQuery(query)
  const headers: Record<string, string> = { Accept: 'application/json' }
  let payload: BodyInit | undefined
  if (body instanceof FormData) {
    payload = body
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }
  // server ต้องเห็น header นี้ในทุกคำขอที่ไม่ใช่ GET (กัน CSRF)
  if (method !== 'GET') headers['X-Me-Hub'] = '1'

  let res: Response
  try {
    res = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' })
  } catch {
    throw new ApiError('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจสอบอินเทอร์เน็ต', 0)
  }
  const data = await res.json().catch(() => null)
  if (!res.ok) {
    if (res.status === 401 && path !== '/auth/login') onUnauthorized?.()
    throw new ApiError(data?.message ?? `เกิดข้อผิดพลาด (${res.status})`, res.status, data?.errors ?? {})
  }
  return data as T
}

let onUnauthorized: (() => void) | null = null
export function setUnauthorizedHandler(fn: () => void) {
  onUnauthorized = fn
}

export const api = {
  get: <T>(path: string, query?: Query) => request<T>('GET', path, undefined, query),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body ?? {}),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, body),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, body),
  del: <T>(path: string, body?: unknown) => request<T>('DELETE', path, body),
}

export const photoUrl = (ticketId: number) => `${BASE}/admin/tickets/${ticketId}/photo`
export const exportUrl = (query: Query) => `${BASE}/admin/tickets/export${buildQuery(query)}`

// ---------- Types ----------
export type WorkType = 'repair' | 'build' | 'general'
export type Status = 'new' | 'approved' | 'in_progress' | 'waiting' | 'repaired' | 'closed' | 'rejected' | 'cancelled'
export type Priority = 'normal' | 'urgent'
export type Cause = 'no_maintenance' | 'misuse' | 'poor_parts' | 'other'
export type SignoffRole = 'requester' | 'approver' | 'receiver' | 'assigner' | 'repairer' | 'owner' | 'inspector'

export interface Meta {
  app_url: string
  company_name: string
  form_code: string
  work_types: Record<WorkType, string>
  statuses: Record<Status, string>
  open_statuses: Status[]
  priorities: Record<Priority, string>
  causes: Record<Cause, string>
  fix_methods: Record<'outsource' | 'internal', string>
  inspection_results: Record<'usable' | 'unusable', string>
  signoff_roles: Record<SignoffRole, string>
}

export interface Admin {
  id: number
  username: string
  display_name: string
  position: string | null
  has_signature: boolean
}

export interface AdminRow extends Omit<Admin, 'has_signature'> {
  has_signature: number
  is_active: number
  last_login_at: string | null
  created_at: string
}

export interface MachineLite {
  id: number
  machine_code: string
  name: string
  location: string | null
  department: string | null
}

export interface Machine extends MachineLite {
  responsible_name: string | null
  brand_model: string | null
  serial_no: string | null
  notes: string | null
  is_active: number
  created_at: string
  updated_at: string
  ticket_count?: number
  open_count?: number
  last_ticket_at?: string | null
}

export interface Technician {
  id: number
  name: string
  position: string | null
  phone: string | null
  is_active: number
}

export interface Signoff {
  name: string
  at: string | null
  admin_id?: number | null
  request_id?: number | null
  employee_id?: number | null
  signature?: string | null
  /** email = ลงนามผ่านลิงก์อีเมล, admin = ลงนามโดยผู้ดูแล, drawn = ผู้แจ้งวาดตอนส่งใบ, name = มีเฉพาะชื่อ (ข้อมูลเดิม) */
  method?: 'email' | 'admin' | 'drawn' | 'name'
}

export interface SignRequest {
  id: number
  role: SignoffRole
  employee_id: number | null
  signer_name: string
  signer_email: string
  mail_status: 'sent' | 'failed' | null
  mail_error: string | null
  mail_sent_at: string | null
  expires_at: string | null
  expired: boolean
  created_at: string
}

export interface Employee {
  id: number
  full_name: string
  email: string | null
  phone: string | null
  company: string | null
  department: string | null
  position: string | null
  is_active: number
  source_key: string | null
  has_signature: number
  created_at: string
  updated_at: string
}

export interface SignView {
  role: SignoffRole
  role_label: string
  section_label: string
  signer_name: string
  signer_position: string | null
  expires_at: string
  needs_decision: boolean
  saved_signature: string | null
  form_code: string
  ticket: {
    ticket_no: string
    work_type: string
    urgent: boolean
    machine_name: string
    machine_code: string | null
    location: string | null
    broken_at: string | null
    symptom: string
    requester_name: string
    requester_dept: string | null
    created_at: string
    approval: 'approved' | 'rejected' | null
    approval_note: string | null
    causes: string[]
    cause_other: string | null
    cause_detail: string | null
    assigned_technicians: string | null
    fix_method: string | null
    outsource_vendor: string | null
    fix_detail: string | null
    repair_started_at: string | null
    repair_finished_at: string | null
    duration: string | null
    inspection_result: string | null
    inspection_note: string | null
  }
}

export interface TicketRow {
  id: number
  ticket_no: string
  work_type: WorkType
  priority: Priority
  status: Status
  machine_id: number | null
  machine_name: string
  machine_code: string | null
  location: string | null
  symptom: string
  requester_name: string
  requester_dept: string | null
  assigned_technicians: string | null
  broken_at: string | null
  repair_started_at: string | null
  repair_finished_at: string | null
  closed_at: string | null
  created_at: string
  updated_at: string
  deleted_at: string | null
}

export interface TicketLog {
  id: number
  from_status: Status | null
  to_status: Status | null
  note: string | null
  admin_name: string | null
  actor_name: string | null
  created_at: string
}

export interface Ticket extends TicketRow {
  requester_phone: string | null
  approval: 'approved' | 'rejected' | null
  approval_note: string | null
  causes: Cause[]
  cause_other: string | null
  cause_detail: string | null
  fix_method: 'outsource' | 'internal' | null
  outsource_vendor: string | null
  fix_detail: string | null
  duration_text: string | null
  duration_auto: string | null
  inspection_result: 'usable' | 'unusable' | null
  inspection_note: string | null
  internal_note: string | null
  signoffs: Partial<Record<SignoffRole, Signoff>>
  sign_requests: Partial<Record<SignoffRole, SignRequest>>
  has_photo: boolean
  created_by: number | null
  logs: TicketLog[]
}

export interface PublicTicket {
  ticket_no: string
  work_type: WorkType
  priority: Priority
  status: Status
  machine_name: string
  machine_code: string | null
  location: string | null
  approval: 'approved' | 'rejected' | null
  repair_started_at: string | null
  repair_finished_at: string | null
  closed_at: string | null
  created_at: string
  timeline: { to_status: Status; created_at: string }[]
}

export interface Paged<T> {
  data: T[]
  total: number
  page: number
  per_page: number
}

export interface Dashboard {
  counts: Record<Status, number>
  open: number
  urgent_open: number
  this_month: number
  closed_this_month: number
  avg_repair_minutes: number | null
  top_machines: { machine_code: string; machine_name: string; c: number }[]
  by_month: { ym: string; c: number }[]
  recent_open: TicketRow[]
}
