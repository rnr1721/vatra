<script setup lang="ts">
import { computed, onMounted, reactive, watch } from 'vue'
import { type JournalEvent, type Page, get } from '../api'
import { isKnown, moment, t, tOr } from '../i18n'
import { complain, state } from '../store'
import { settings } from './store'

/** Who changed the project itself and the power in it. What happens to tasks is in the tasks. */
const ABOUT = 'member,role,rule,status,field,project'

interface Part { path: string; title: string; events: JournalEvent[]; next: number | null }
const project = reactive<Part>({ path: `/projects/${state.project!.id}/events?about=${ABOUT}&`, title: '', events: [], next: null })
const workspace = reactive<Part>({ path: `/workspaces/${state.project!.workspace_id}/events?`, title: '', events: [], next: null })
const parts = computed(() => [
  { ...project, title: t('inProject'), of: project },
  ...(settings.mayInvite ? [{ ...workspace, title: t('everybodyIn', { workspace: state.workspaces.find((w) => w.id === state.project!.workspace_id)?.name ?? '' }), of: workspace }] : []),
])

async function read(part: Part, isMore = false): Promise<void> {
  const page = await get<Page<JournalEvent>>(`${part.path}order=newest&limit=30${isMore ? '&after=' + part.next : ''}`)
  part.events = isMore ? [...part.events, ...page.items] : page.items
  part.next = page.next as number | null
}
const readAll = (): void => { Promise.all([read(project), ...(settings.mayInvite ? [read(workspace)] : [])]).catch(complain) }
onMounted(readAll)
watch(() => state.project?.last_event, readAll)

/** Things get deleted, so the name in the event itself comes first. */
function nameOf(event: JournalEvent): string {
  const { name, note } = event.changes
  const kept = name?.to ?? name?.from ?? note?.to ?? note?.from
  if (kept) return String(kept)
  return [...settings.roles, ...settings.rules, ...state.statuses, ...state.fields].find((thing) => thing.id === event.subject_id)?.name ?? '…'
}
function sentence(event: JournalEvent): string {
  const isOwn = event.member?.id === event.actor.id ? 'did.own.' + event.action : ''
  return tOr(isKnown(isOwn) ? isOwn : 'did.' + event.action, 'reason.other', { who: event.actor.name, whom: event.member?.name ?? '…', name: nameOf(event) })
}
const permissions = (names: unknown): string => (names as string[]).map((name) => { const key = 'can.' + name; return isKnown(key) ? t(key) : name }).join('; ')
/** What is worth knowing without opening the thing itself. */
function details(event: JournalEvent): string[] {
  const { roles, manager, permissions: may, name } = event.changes
  const lines: string[] = []
  if (Array.isArray(roles?.to)) lines.push(t('roleIs', { role: roles.to.join(', ') }) + (Array.isArray(roles.from) ? ' ' + t('was', { value: roles.from.join(', ') }) : ''))
  if (manager?.to === true) lines.push(t('isManager'))
  if (manager?.to === false && manager.from === true) lines.push(t('isManagerNoMore'))
  if (may && event.action === 'role.changed') {
    const [from, to] = [may.from as string[], may.to as string[]]
    const [given, taken] = [to.filter((p) => !from.includes(p)), from.filter((p) => !to.includes(p))]
    if (given.length > 0) lines.push(t('mayNow', { what: permissions(given) }))
    if (taken.length > 0) lines.push(t('mayNoMore', { what: permissions(taken) }))
  }
  if (name?.from && name.to) lines.push(t('was', { value: String(name.from) }))
  if (event.note) lines.push(event.note)
  return lines
}
</script>

<template>
  <section v-for="part in parts" :key="part.path">
    <h2>{{ part.title }}</h2>
    <ol class="rows past">
      <li v-for="event in part.events" :key="event.number">
        <p class="name">{{ sentence(event) }} <time class="hint" :datetime="event.created_at">{{ moment(event.created_at) }}</time></p>
        <p v-for="line in details(event)" :key="line" class="hint">{{ line }}</p>
      </li>
    </ol>
    <button v-if="part.next !== null" class="quiet" @click="read(part.of, true).catch(complain)">{{ t('showMore') }}</button>
  </section>
</template>
