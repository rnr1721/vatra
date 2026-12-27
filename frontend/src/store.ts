import { computed, reactive, ref, shallowRef } from 'vue'
import {
  ApiError, type Approval, type Change, type Decision, type Field, type InboxItem, type JournalEvent, type Me, type Member,
  type Page, type Project, type Status, type Task, type Workspace, get, getAll, hasToken, keepToken, post, request,
} from './api'
import { day, isKnown, language, t } from './i18n'

const DONE_AT_ONCE = 30
const EVERY = 5000

export const state = reactive({
  isSignedIn: hasToken(),
  isLoading: true,
  isOffline: false,
  me: null as Me | null,
  workspaces: [] as Workspace[],
  /** Those where I may create projects. */
  managed: [] as Workspace[],
  projects: [] as Project[],
  project: null as Project | null,
  statuses: [] as Status[],
  fields: [] as Field[],
  members: [] as Member[],
  tasks: new Map<string, Task>(),
  /** Finished tasks come newest first and not all at once. */
  moreDone: null as string | null,
  pending: [] as Approval[],
  approvals: [] as Approval[],
  decisions: [] as Decision[],
  inbox: [] as InboxItem[],
  onlyMine: false,
  isAccessOpen: false,
  /** Grows when the open task has changed somewhere else, so that the panel reads it again. */
  touched: 0,
})

export const toast = ref<{ text: string; isBad: boolean } | null>(null)
let toastTimer = 0
export function say(text: string, isBad = false): void {
  toast.value = { text, isBad }
  clearTimeout(toastTimer)
  toastTimer = window.setTimeout(() => (toast.value = null), isBad ? 8000 : 4000)
}

/** Every refusal goes through here, so that none of them is silent. */
export function complain(error: unknown): void {
  if (error instanceof ApiError) {
    if (error.status === 401) return signOut()
    if (error.code === 'offline') {
      state.isOffline = true
      return
    }
    say(refusal(error), true)
  } else {
    console.error(error)
    say(String(error), true)
  }
}

/** The server explains refusals in English. Common ones are said in the language of the person. */
export function refusal(error: ApiError): string {
  const key = 'error.' + error.code
  return isKnown(key) ? t(key, { name: /"(.+)"/.exec(error.message)?.[1] ?? '' }) : error.message
}

// The address says what is open, so a link to a task can be sent to someone else.
export const route = shallowRef(readRoute())
function readRoute(): { project: string | null; task: string | null; settings: string | null; invitation: string | null } {
  const [, first, second, third] = location.hash.split('/')
  const nothing = { project: null, task: null, settings: null, invitation: null }
  if (first === 'join') return { ...nothing, invitation: second || null }
  if (second === 'settings') return { ...nothing, project: first || null, settings: third || 'people' }
  return { ...nothing, project: first || null, task: second || null }
}
window.addEventListener('hashchange', () => {
  route.value = readRoute()
  void followRoute()
})
export const openTask = (task: string, project = state.project?.id ?? ''): void => { location.hash = `#/${project}/${task}` }
export const closeTask = (): void => { location.hash = `#/${state.project?.id ?? ''}` }
export const closeAccess = (): void => { state.isAccessOpen = false }
export const openProject = (project: string): void => { location.hash = `#/${project}` }

export const can = (permission: string): boolean => {
  const mine = state.project?.my_permissions ?? []
  return mine.includes('*') || mine.includes(permission)
}

/** Where a manager has suspended me. */
export const closed = computed(() => state.workspaces.filter((w) => w.suspended).map((w) => w.name).join(', '))

export const waiting = computed(() => state.approvals.length + state.decisions.length)

/** What is new, without the requests that are already shown above with their buttons. */
export const news = computed(() => {
  const shown = new Set([...state.approvals.map((a) => a.id), ...state.decisions.map((d) => d.id)])
  return state.inbox.filter((i) => !shown.has(i.event.subject_id)).reverse()
})

export function tasksOf(status: Status): Task[] {
  const found = [...state.tasks.values()].filter((task) => task.status.id === status.id && (!state.onlyMine || task.assignee?.id === state.me?.id))
  return found.sort((a, b) => (status.class === 'done' ? b.number - a.number : urgency(b) - urgency(a) || a.number - b.number))
}

/** The project sets the order of priorities itself: the last option is the most urgent. */
function urgency(task: Task): number {
  const options = state.fields.find((f) => f.key === 'priority')?.options
  const value = task.fields.priority
  return options && typeof value === 'string' ? options.indexOf(value) : -1
}

export async function start(): Promise<void> {
  state.isLoading = true
  try {
    await Promise.all([get<Me>('/me').then((me) => (state.me = me)), readProjects()])
    state.isSignedIn = true
    await Promise.all([followRoute(), readMine()])
  } finally {
    state.isLoading = false
  }
  schedule()
}

async function readProjects(): Promise<void> {
  const [workspaces, projects] = await Promise.all([get<Page<Workspace>>('/workspaces'), get<Page<Project>>('/projects')])
  Object.assign(state, { workspaces: workspaces.items, managed: workspaces.items.filter((w) => w.manager), projects: projects.items })
}

export function signOut(): void {
  keepToken(null)
  clearTimeout(timer)
  location.hash = ''
  Object.assign(state, { isSignedIn: false, isAccessOpen: false, me: null, project: null, projects: [], workspaces: [], managed: [], tasks: new Map(), approvals: [], decisions: [], inbox: [], pending: [] })
}

export async function forgetProject(): Promise<void> {
  await readProjects()
  state.project = null
  location.hash = ''
  await followRoute()
}

export async function followRoute(): Promise<void> {
  if (!state.isSignedIn || state.projects.length === 0) return
  const wanted = route.value.project ?? localStorage.getItem('vatra.project')
  const project = state.projects.find((p) => p.id === wanted) ?? state.projects[0]!
  if (project.id !== state.project?.id) {
    try {
      await loadProject(project.id)
    } catch (error) {
      complain(error)
    }
  }
}

export async function loadProject(id: string): Promise<void> {
  const base = '/projects/' + id
  // The project first: its last_event is the point from which we follow the journal, so nothing falls in between.
  const project = await get<Project>(base)
  const [statuses, fields, members, waitingTasks, activeTasks, done, pending] = await Promise.all([
    get<Page<Status>>(base + '/statuses'), get<Page<Field>>(base + '/fields'), get<Page<Member>>(base + '/members'),
    getAll<Task>(base + '/tasks?status_class=not_started'), getAll<Task>(base + '/tasks?status_class=in_progress'),
    get<Page<Task>>(`${base}/tasks?status_class=done&order=newest&limit=${DONE_AT_ONCE}`), getAll<Approval>(`/approvals?project=${id}&state=pending`),
  ])
  Object.assign(state, {
    project, statuses: statuses.items, fields: fields.items, members: members.items, pending,
    tasks: new Map([...waitingTasks, ...activeTasks, ...done.items].map((task) => [task.id, task])), moreDone: done.next,
  })
  state.projects = state.projects.map((p) => (p.id === id ? project : p))
  localStorage.setItem('vatra.project', id)
}

export async function loadMoreDone(): Promise<void> {
  if (!state.project || state.moreDone === null) return
  const page = await get<Page<Task>>(`/projects/${state.project.id}/tasks?status_class=done&order=newest&limit=${DONE_AT_ONCE}&after=${state.moreDone}`)
  page.items.forEach((task) => state.tasks.set(task.id, task))
  state.moreDone = page.next as string | null
}

export async function readMine(): Promise<void> {
  const [approvals, decisions, inbox] = await Promise.all([
    get<Page<Approval>>('/approvals?waiting_for=me'), get<Page<Decision>>('/decisions?waiting_for=me'), getAll<InboxItem>('/inbox', 200),
  ])
  Object.assign(state, { approvals: approvals.items, decisions: decisions.items, inbox })
  // Someone has just added me to a project I do not know yet, or may have let me back.
  if (closed.value !== '' || inbox.some((item) => item.reason === 'membership' && !state.projects.some((p) => p.id === item.project.id))) {
    await readProjects()
    await followRoute()
  }
}

let timer = 0
function schedule(): void {
  clearTimeout(timer)
  timer = window.setTimeout(tick, EVERY)
}
document.addEventListener('visibilitychange', () => { if (!document.hidden && state.isSignedIn) void tick() })

let isTicking = false
async function tick(): Promise<void> {
  if (isTicking) return
  clearTimeout(timer)
  // A hidden page asks nothing. It catches up when someone looks at it again.
  if (document.hidden || !state.isSignedIn) return
  isTicking = true
  try {
    await Promise.all([follow(), readMine()])
    state.isOffline = false
  } catch (error) {
    complain(error)
  } finally {
    isTicking = false
    if (state.isSignedIn) schedule()
  }
}

/** Reads the journal from where we stopped and refreshes only what has changed. */
async function follow(): Promise<void> {
  const project = state.project
  if (!project) return
  let events: JournalEvent[]
  try {
    events = await getAll<JournalEvent>(`/projects/${project.id}/events?after=${project.last_event}`)
  } catch (error) {
    if (!(error instanceof ApiError) || (error.status !== 404 && error.code !== 'suspended')) throw error
    // I am not in this project any more, or not for now.
    await forgetProject()
    return
  }
  if (events.length === 0 || state.project?.id !== project.id) return
  const ids = [...new Set(events.filter((e) => e.action.startsWith('task.')).map((e) => e.task_id!))]
  if (ids.length > 20 || events.some((e) => /^(status|field|member|role|project)\./.test(e.action))) {
    await loadProject(project.id)
  } else {
    const tasks = await Promise.all(ids.map((id) => get<Task>('/tasks/' + id)))
    if (events.some((e) => e.action.startsWith('approval.') || e.action.startsWith('task.'))) {
      state.pending = await getAll<Approval>(`/approvals?project=${project.id}&state=pending`)
    }
    if (state.project?.id !== project.id) return
    tasks.forEach(place)
    state.project.last_event = events.at(-1)!.number
  }
  if (events.some((e) => e.task_id === route.value.task)) state.touched++
}

export const refresh = (): Promise<void> => tick()

/** An answer may come late, after a newer one. */
export function place(task: Task): void {
  const known = state.tasks.get(task.id)
  if (!known || known.version <= task.version) state.tasks.set(task.id, task)
}

const queue = new Map<string, Promise<unknown>>()

/**
 * Changes of one task go one after another, otherwise two fields filled in quickly would argue with each other.
 *
 * @param base the version a text was written for; without it the last known one, enough when one field is set
 * @returns whether the server took it, at once or for approval
 */
export function changeTask(id: string, change: Record<string, unknown>, base?: number): Promise<boolean> {
  const next = (queue.get(id) ?? Promise.resolve()).then(() => send(id, change, base))
  queue.set(id, next)
  return next
}

async function send(id: string, change: Record<string, unknown>, base?: number): Promise<boolean> {
  // What was on the screen when we asked. Another answer may replace it while we wait.
  const known = state.tasks.get(id)
  try {
    const { status, data } = await request<Task>('PATCH', '/tasks/' + id, { version: base ?? known?.version, ...change })
    if (status === 202) {
      say(t('sentForApproval'))
      void refresh()
    } else {
      place(data)
    }
    return true
  } catch (error) {
    if (error instanceof ApiError && error.current) {
      place(error.current)
      // Someone changed another part of the task: there is nothing to argue about.
      if (base === undefined && known && known.version < error.current.version && isUntouched(change, known, error.current)) return send(id, change, error.current.version)
      say(t('conflict'), true)
    } else {
      complain(error)
    }
    return false
  }
}

/** Whether everything I want to change is still as I saw it. */
function isUntouched(change: Record<string, unknown>, known: Task, current: Task): boolean {
  const part = (task: Task): unknown[] => Object.keys(change).map((key) => {
    if (key === 'status_id') return task.status.id
    if (key === 'assignee_id') return task.assignee?.id ?? null
    if (key === 'fields') return Object.keys(change.fields as object).map((field) => task.fields[field] ?? null)
    return task[key as keyof Task]
  })
  return JSON.stringify(part(known)) === JSON.stringify(part(current))
}

export async function createTask(body: Record<string, unknown>): Promise<Task | null> {
  try {
    const task = await post<Task>(`/projects/${state.project!.id}/tasks`, body)
    place(task)
    return task
  } catch (error) {
    complain(error)
    return null
  }
}

/** Answers a request or a proposal, then reads everything that could have moved because of it. */
export async function answer(path: string, body: Record<string, unknown> = {}): Promise<boolean> {
  try {
    await post(path, body)
    return true
  } catch (error) {
    complain(error)
    return false
  } finally {
    await refresh()
    state.touched++
  }
}

export async function markRead(ids: string[]): Promise<void> {
  try {
    for (let i = 0; i < ids.length; i += 200) await post('/inbox/read', { ids: ids.slice(i, i + 200) })
    state.inbox = state.inbox.filter((item) => !ids.includes(item.id))
  } catch (error) {
    complain(error)
  }
}

/** Changes in human words: what became what. */
export function explain(changes: Record<string, Change>): { name: string; to: string; from: string | null }[] {
  return Object.entries(changes).filter(([key, change]) => key !== 'mentions' && !(change.from === null && change.to === null)).map(([key, change]) => ({
    name: label(key),
    to: shown(key, change.to),
    from: change.from === null ? null : shown(key, change.from),
  }))
}

function label(key: string): string {
  if (key.startsWith('fields.')) return state.fields.find((f) => f.key === key.slice(7))?.name ?? key.slice(7)
  const names: Record<string, string> = {
    title: t('title'), description: t('description'), status: t('status'), assignee_id: t('assignee'), parent_id: t('parent'),
    what: t('whatDecided'), why: t('whyDecided'), body: t('discussion'),
  }
  return names[key] ?? key
}

function shown(key: string, value: unknown): string {
  if (value === null || value === undefined) return t('empty')
  if (key === 'status') return (value as { name: string }).name
  if (key === 'assignee_id') return state.members.find((m) => m.actor.id === value)?.actor.name ?? '…'
  if (key === 'parent_id') return state.tasks.get(String(value))?.key ?? '…'
  if (Array.isArray(value)) return value.join(', ')
  if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) return day(value)
  if (typeof value === 'number') return value.toLocaleString(language.value)
  return String(value)
}
