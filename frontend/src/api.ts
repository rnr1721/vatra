/** The only door to Vatra: the same public API that everyone else uses. */

export interface Person { id: string; name: string; label: string | null }
export interface Me extends Person { can_create_workspaces: boolean }
export interface Workspace { id: string; name: string; manager: boolean; suspended: boolean }
export interface Project {
  id: string
  workspace_id: string
  key: string
  name: string
  description: string | null
  responsible: string | null
  last_event: number
  my_permissions: string[]
}
export type StatusClass = 'not_started' | 'in_progress' | 'done'
export interface Status { id: string; name: string; class: StatusClass; position: number }
export type FieldType = 'text' | 'number' | 'date' | 'choice' | 'tags'
export type FieldValue = string | number | string[] | null
export interface Field { id: string; key: string; name: string; type: FieldType; description: string | null; options: string[] | null }
export interface Member { actor: Person; role_ids: string[]; suspended: boolean }
export interface Colleague { actor: Person; manager: boolean; suspended_at: string | null }
export interface Invited { invited_by: { name: string }; workspace: { name: string }; project: { name: string; description: string | null } | null; roles: string[] }
export interface Token { id: string; title: string; created_at: string; expires_at: string | null; last_used_at: string | null; current: boolean }
export interface Invitation { id: string; works: boolean; project_id: string | null; note: string | null; manager: boolean; expires_at: string }
export interface Role { id: string; name: string; permissions: string[] }
export interface Condition { status_id?: string; status_class?: StatusClass; fields?: Record<string, string | number> }
export interface Rule {
  id: string
  name: string
  effect: 'approval' | 'deny'
  approver_role_id: string | null
  own_approval: boolean
  by_role_ids: string[]
  becomes: Condition
  changed: string[]
}
export interface Task {
  id: string
  key: string
  project_id: string
  number: number
  title: string
  description: string | null
  status: { id: string; name: string; class: StatusClass }
  assignee: Person | null
  parent_id: string | null
  fields: Record<string, FieldValue>
  version: number
  created_by: Person
  created_at: string
  updated_at: string
}
export interface Change { from: unknown; to: unknown }
export interface JournalEvent {
  number: number
  action: string
  actor: Person
  subject_id: string
  /** Only in the journals of a project and of a workspace, and only about members. */
  member?: Person
  task_id: string | null
  changes: Record<string, Change>
  note: string | null
  approval_id: string | null
  created_at: string
}
export interface Approval {
  id: string
  state: 'pending' | 'approved' | 'rejected' | 'cancelled' | 'outdated'
  project_id: string
  task: { id: string; key: string; title: string }
  requested_by: Person
  changes: Record<string, Change>
  note: string | null
  waits_for: { rule: string; role_id: string; role: string; members: number }[]
  created_at: string
}
export interface Decision {
  id: string
  key: string
  project_id: string
  task: { id: string; key: string; title: string } | null
  state: 'proposed' | 'accepted' | 'rejected' | 'withdrawn' | 'replaced'
  what: string
  why: string
  proposed_by: Person
  answered_by: Person | null
  created_at: string
}
export interface Comment { id: string; author: Person; body: string; created_at: string; edited_at: string | null }
export interface Attachment { id: string; name: string; media_type: string; size: number; added_by: Person; created_at: string }
export interface InboxItem {
  id: string
  reason: string
  project: { id: string; key: string }
  task: { id: string; key: string; title: string } | null
  event: JournalEvent
}
export interface ShortTask { id: string; key: string; title: string; status: Task['status']; assignee: Person | null }
export interface Context {
  task: Task
  my_permissions: string[]
  above: Task[]
  subtasks: ShortTask[]
  decisions: Decision[]
  proposed_decisions: Decision[]
  waiting_approvals: Approval[]
  attachments: Attachment[]
  comments: Comment[]
  events: JournalEvent[]
  incomplete: Record<string, string>
}
export interface Page<T> { items: T[]; next: string | number | null }

/** A refusal with a stable code, or code "offline" when there was no answer at all. */
export class ApiError extends Error {
  constructor(readonly status: number, readonly code: string, message: string, readonly current?: Task) {
    super(message)
  }
}

const STORAGE = 'vatra.token'
let token = localStorage.getItem(STORAGE) ?? sessionStorage.getItem(STORAGE)

export const hasToken = (): boolean => token !== null

export function keepToken(value: string | null, remember = false): void {
  token = value
  localStorage.removeItem(STORAGE)
  sessionStorage.removeItem(STORAGE)
  if (value !== null) (remember ? localStorage : sessionStorage).setItem(STORAGE, value)
}

async function send(method: string, path: string, headers: Record<string, string>, body: unknown): Promise<Response> {
  return fetch('/api/v1' + path, { method, headers, body: body === undefined ? undefined : body instanceof Blob ? body : JSON.stringify(body) })
}

export async function request<T>(method: string, path: string, body?: unknown): Promise<{ status: number; data: T }> {
  const headers: Record<string, string> = {}
  if (token !== null) headers.Authorization = 'Bearer ' + token
  if (method !== 'GET') headers['Idempotency-Key'] = randomKey()
  let response: Response
  try {
    response = await send(method, path, headers, body)
  } catch {
    // The connection broke, and nobody knows whether the change went through. With the same key it cannot happen twice.
    await new Promise((resolve) => setTimeout(resolve, 1000))
    try {
      response = await send(method, path, headers, body)
    } catch {
      throw new ApiError(0, 'offline', 'offline')
    }
  }
  const text = await response.text()
  let data: any = null
  try {
    data = text === '' ? null : JSON.parse(text)
  } catch {
    throw new ApiError(response.status, 'offline', 'offline')
  }
  if (!response.ok) throw new ApiError(response.status, data?.code ?? 'unknown', data?.detail ?? String(response.status), data?.current)
  return { status: response.status, data }
}

/** crypto.randomUUID exists only on https and localhost, and Vatra may live in a local network. */
function randomKey(): string {
  return Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('')
}

export const get = async <T>(path: string): Promise<T> => (await request<T>('GET', path)).data
export const post = async <T>(path: string, body: unknown = {}): Promise<T> => (await request<T>('POST', path, body)).data

/** A file can only be read with the token, so a plain link to it would not work. */
export async function getFile(id: string): Promise<Blob> {
  const response = await fetch(`/api/v1/attachments/${id}/content`, { headers: { Authorization: 'Bearer ' + token } }).catch(() => { throw new ApiError(0, 'offline', 'offline') })
  if (response.ok) return response.blob()
  const data = await response.json().catch(() => null)
  throw new ApiError(response.status, data?.code ?? 'unknown', data?.detail ?? String(response.status))
}

/** Reads all pages, but not without end. */
export async function getAll<T>(path: string, max = 1000): Promise<T[]> {
  const items: T[] = []
  let after: string | number | null = null
  do {
    const page: Page<T> = await get(path + (path.includes('?') ? '&' : '?') + 'limit=200' + (after === null ? '' : '&after=' + after))
    items.push(...page.items)
    after = page.next
  } while (after !== null && items.length < max)
  return items
}
