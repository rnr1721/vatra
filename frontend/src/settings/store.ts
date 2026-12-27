import { reactive } from 'vue'
import { type Colleague, type Field, type Invitation, type Member, type Page, type Project, type Role, type Rule, type Status, get, request } from '../api'
import { t } from '../i18n'
import { complain, forgetProject, say, state } from '../store'

export const settings = reactive({
  /** Whose settings are here. Until it is the open project, there is nothing to show. */
  of: null as string | null,
  roles: [] as Role[],
  rules: [] as Rule[],
  colleagues: [] as Colleague[],
  invitations: [] as Invitation[],
  mayInvite: false,
  /** Every permission this Vatra knows, with a description for those the page has no words for. */
  permissions: [] as { name: string; description: string }[],
  /** Grows after every attempt, so that inputs show what is, not what was wished. */
  round: 0,
})

export async function readSettings(): Promise<void> {
  const known = state.project
  if (!known) return
  const base = '/projects/' + known.id
  const items = async <T>(path: string): Promise<T[]> => (await get<Page<T>>(path)).items
  const [project, statuses, fields, members, roles, rules, permissions] = await Promise.all([
    get<Project>(base), items<Status>(base + '/statuses'), items<Field>(base + '/fields'), items<Member>(base + '/members'),
    items<Role>(base + '/roles'), items<Rule>(base + '/rules'), settings.permissions.length > 0 ? settings.permissions : items<{ name: string; description: string }>('/permissions'),
    readColleagues(),
  ])
  if (state.project?.id !== known.id) return
  // The number of the last event stays: the board has yet to read what has happened to tasks since then.
  Object.assign(state, { project: { ...project, last_event: state.project.last_event }, statuses, fields, members })
  Object.assign(settings, { of: known.id, roles, rules, permissions })
}

/** Only managers may read the journal of a workspace, so everyone finds those who have joined by asking again. */
export async function readColleagues(): Promise<void> {
  const workspace = '/workspaces/' + state.project!.workspace_id
  settings.colleagues = (await get<Page<Colleague>>(workspace + '/members')).items
  settings.mayInvite = settings.colleagues.some((c) => c.manager && c.actor.id === state.me!.id)
  settings.invitations = settings.mayInvite ? (await get<Page<Invitation>>(workspace + '/invitations')).items : []
}

let last: Promise<unknown> = Promise.resolve()

/**
 * Changes go one after another, and each is made from what the previous one has left. That is why the body is a function:
 * two quick clicks on two roles of one person must give both roles.
 *
 * @returns the answer, or null when it was refused
 */
export function apply<T = object>(method: string, path: string, body: () => unknown = () => undefined): Promise<T | null> {
  const next = last.then(async () => {
    let answer: T | null = null
    try {
      answer = (await request<T>(method, path, body())).data ?? ({} as T)
      say(t('saved'))
    } catch (error) {
      complain(error)
    }
    try {
      await readSettings()
    } catch (error) {
      complain(error)
    }
    settings.round++
    return answer
  })
  last = next
  return next
}
export const applyHere = <T = object>(method: string, path: string, body?: () => unknown): Promise<T | null> => apply<T>(method, `/projects/${state.project!.id}${path}`, body)

export async function leave(): Promise<void> {
  try {
    await request('DELETE', `/projects/${state.project!.id}/members/${state.me!.id}`)
    await forgetProject()
  } catch (error) {
    complain(error)
  }
}

/** A box or a list shows the wish of the person at once. After the answer it must show the truth, without losing the focus. */
export async function settle(event: Event, attempt: Promise<unknown>, truth: () => boolean | string): Promise<void> {
  await attempt
  const input = event.target as HTMLInputElement | HTMLSelectElement
  const value = truth()
  if (typeof value === 'boolean') (input as HTMLInputElement).checked = value
  else input.value = value
}

export const roleName = (id: string): string => settings.roles.find((role) => role.id === id)?.name ?? '…'
