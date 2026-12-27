<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { ApiError, type Comment, type Context, type FieldValue, type JournalEvent, get, post } from './api'
import Answer from './Answer.vue'
import Changes from './Changes.vue'
import { Rich, RichPage } from './Rich'
import FieldInput from './FieldInput.vue'
import Files from './Files.vue'
import { moment, t, tOr } from './i18n'
import { answer, can, changeTask, closeTask, complain, createTask, markRead, openTask, place, refresh, state } from './store'

const props = defineProps<{ id: string }>()
const panel = ref<HTMLElement>()
const context = ref<Context | null>(null)
const view = ref<'discussion' | 'history'>('discussion')
const editing = ref<'title' | 'description' | null>(null)
const draft = ref('')
const base = ref(0)
/** Grows after every attempt, so that inputs show what is, not what was wished. */
const round = ref(0)
const comment = ref('')
const mentions = ref<string[]>([])
const subtask = ref('')
const isDeciding = ref(false)
const what = ref('')
const why = ref('')
const source = ref<string | null>(null)

const task = computed(() => context.value!.task)
const mayChange = computed(() => can('tasks.change'))
const others = computed(() => state.members.filter((m) => m.actor.id !== state.me!.id))

let asked = 0
let shown = 0
async function read(): Promise<void> {
  const turn = ++asked
  try {
    const fresh = await get<Context>(`/tasks/${props.id}/context`)
    if (turn < shown) return // Answers may overtake each other, and an old one must not hide a new one.
    shown = turn
    context.value = fresh
    place(fresh.task)
  } catch (error) {
    complain(error)
    if (error instanceof ApiError && error.status === 404) closeTask()
  }
}
const close = (event: KeyboardEvent): void => {
  if (event.key === 'Escape' && !event.defaultPrevented && !(event.target as HTMLElement).closest('input, textarea, select, dialog')) closeTask()
}
onMounted(async () => {
  document.addEventListener('keydown', close)
  await read()
  await nextTick()
  panel.value?.focus()
  // Whoever has opened the task has seen its news.
  const seen = state.inbox.filter((i) => i.task?.id === props.id && !i.reason.endsWith('_needed')).map((i) => i.id)
  if (seen.length > 0) await markRead(seen)
})
onUnmounted(() => document.removeEventListener('keydown', close))
watch(() => state.touched, read)

let onTheWay = 0
async function change(body: Record<string, unknown>): Promise<void> {
  onTheWay++
  await changeTask(props.id, body)
  // After several quick changes only the last answer matters, those before it would show old values for a moment.
  if (--onTheWay > 0) return
  await read()
  if (onTheWay === 0) round.value++
}
/** If someone was faster, the text stays here: look at theirs above and save again, or let it go. */
async function save(): Promise<void> {
  const isTaken = await changeTask(props.id, { [editing.value!]: draft.value }, base.value)
  await read()
  if (isTaken) editing.value = null
  else base.value = task.value.version
}
async function edit(what: 'title' | 'description'): Promise<void> {
  if (!mayChange.value) return
  draft.value = task.value[what] ?? ''
  base.value = task.value.version
  editing.value = what
  await nextTick()
  panel.value?.querySelector<HTMLElement>('.draft')?.focus()
}
const setField = (key: string, value: FieldValue): Promise<void> => change({ fields: { [key]: value } })

async function speak(): Promise<void> {
  try {
    await post(`/tasks/${props.id}/comments`, { body: comment.value, ...(mentions.value.length > 0 ? { mentions: mentions.value } : {}) })
    comment.value = ''
    mentions.value = []
    await read()
  } catch (error) {
    complain(error)
  }
}
async function split(): Promise<void> {
  if (subtask.value.trim() === '') return
  if (await createTask({ title: subtask.value, parent_id: props.id })) {
    subtask.value = ''
    await read()
  }
}
async function decide(from: Comment | null = null): Promise<void> {
  isDeciding.value = true
  source.value = from?.id ?? null
  what.value = from?.body ?? ''
  await nextTick()
  panel.value?.querySelector<HTMLElement>('.deciding textarea')?.focus()
}
async function propose(): Promise<void> {
  try {
    await post(`/projects/${state.project!.id}/decisions`, { what: what.value, why: why.value, task_id: props.id, ...(source.value ? { source_comment_ids: [source.value] } : {}) })
    isDeciding.value = false
    what.value = why.value = ''
    await Promise.all([read(), refresh()])
  } catch (error) {
    complain(error)
  }
}
function sentence(event: JournalEvent): string {
  const key = event.action === 'task.created' ? 'created' : event.action === 'task.changed' ? 'changed' : 'event.' + event.action
  return tOr(key, 'reason.other', { who: event.actor.name })
}
const mayAnswer = (list: { id: string }[], id: string): boolean => list.some((item) => item.id === id)
</script>

<template>
  <section ref="panel" class="panel" tabindex="-1" :aria-label="context?.task.title">
    <button class="quiet close" @click="closeTask">{{ t('close') }}</button>
    <template v-if="context">
      <p v-if="context.above.length > 0" class="above">{{ t('partOf') }} <template v-for="(parent, i) in [...context.above].reverse()" :key="parent.id"><template v-if="i > 0">, </template><a :href="`#/${parent.project_id}/${parent.id}`">{{ parent.title }}</a></template></p>
      <p class="key">{{ task.key }}</p>
      <form v-if="editing === 'title'" @submit.prevent="save">
        <p v-if="task.version !== base">{{ task.title }}</p>
        <input v-model="draft" class="draft big" maxlength="255" required :aria-label="t('title')" @keydown.esc.prevent="editing = null">
        <div class="buttons"><button class="main">{{ t('save') }}</button><button type="button" class="quiet" @click="editing = null">{{ t('cancel') }}</button></div>
      </form>
      <h1 v-else><button :disabled="!mayChange" @click="edit('title')">{{ task.title }}</button></h1>

      <article v-for="approval in context.waiting_approvals" :key="approval.id" class="waits" :class="{ lit: mayAnswer(state.approvals, approval.id) }">
        <p>{{ t('waitingChange', { who: approval.requested_by.name, role: approval.waits_for.map((w) => w.role).join(', ') }) }}</p>
        <p v-for="wait in approval.waits_for.filter((w) => w.members === 0)" :key="wait.role_id" class="problem">{{ t('nobodyHasRole', { role: wait.role }) }}</p>
        <Changes :changes="approval.changes" />
        <blockquote v-if="approval.note"><Rich :text="approval.note" /></blockquote>
        <Answer v-if="mayAnswer(state.approvals, approval.id)" :path="'/approvals/' + approval.id" yes="approve" :who="approval.requested_by.name" />
        <button v-else-if="approval.requested_by.id === state.me!.id" class="plain" @click="answer(`/approvals/${approval.id}/cancel`)">{{ t('takeBack') }}</button>
      </article>

      <div class="fields">
        <label>{{ t('status') }}<select :key="'s' + round" :value="task.status.id" :disabled="!mayChange" @change="change({ status_id: ($event.target as HTMLSelectElement).value })"><option v-for="status in state.statuses" :key="status.id" :value="status.id">{{ status.name }}</option></select></label>
        <label>{{ t('assignee') }}<select :key="'a' + round" :value="task.assignee?.id ?? ''" :disabled="!mayChange" @change="change({ assignee_id: ($event.target as HTMLSelectElement).value || null })"><option value="">{{ t('nobody') }}</option><option v-for="member in state.members.filter((m) => !m.suspended || m.actor.id === task.assignee?.id)" :key="member.actor.id" :value="member.actor.id">{{ member.actor.name }}</option></select></label>
        <FieldInput v-for="field in state.fields" :key="field.id" :round="round" :field="field" :value="task.fields[field.key] ?? null" :disabled="!mayChange" @change="setField(field.key, $event)" />
      </div>

      <h2>{{ t('description') }}</h2>
      <form v-if="editing === 'description'" @submit.prevent="save">
        <p v-if="task.version !== base" class="text">{{ task.description }}</p>
        <textarea v-model="draft" class="draft" rows="8" :aria-label="t('description')" @keydown.esc.prevent="editing = null" @keydown.ctrl.enter="save" />
        <p class="hint">{{ t('markdown') }}</p>
        <div class="buttons"><button class="main">{{ t('save') }}</button><button type="button" class="quiet" @click="editing = null">{{ t('cancel') }}</button></div>
      </form>
      <template v-else-if="task.description">
        <RichPage :text="task.description" />
        <button v-if="mayChange" class="quiet" @click="edit('description')">{{ t('edit') }}</button>
      </template>
      <button v-else class="text hint" :disabled="!mayChange" @click="edit('description')">{{ t('noDescription') }}</button>

      <Files :task="id" :files="context.attachments" @change="read" />

      <template v-if="context.subtasks.length > 0 || can('tasks.create')">
        <h2>{{ t('subtasks') }}</h2>
        <ul class="subtasks">
          <li v-for="child in context.subtasks" :key="child.id"><button class="link" @click="openTask(child.id)"><svg class="stage" viewBox="0 0 16 16" :data-class="child.status.class" aria-hidden="true"><circle cx="8" cy="8" r="6" /><path d="M8 2a6 6 0 0 1 0 12z" /></svg><span>{{ child.title }}</span><span class="hint">{{ child.status.name }}</span></button></li>
        </ul>
        <form v-if="can('tasks.create')" class="inline" @submit.prevent="split"><input v-model="subtask" :placeholder="t('addSubtask')" :aria-label="t('addSubtask')" maxlength="255"><button v-if="subtask.trim() !== ''" class="plain">{{ t('add') }}</button></form>
      </template>

      <h2>{{ t('decisions') }}</h2>
      <ul class="decisions">
        <li v-for="decision in context.decisions" :key="decision.id"><p class="what"><Rich :text="decision.what" /></p><p class="why"><Rich :text="t('because', { why: decision.why })" /></p></li>
        <li v-for="decision in context.proposed_decisions" :key="decision.id" class="proposed">
          <p class="what"><Rich :text="decision.what" /></p><p class="why"><Rich :text="t('because', { why: decision.why })" /></p><p class="hint">{{ t('proposedNotAccepted') }}</p>
          <Answer v-if="mayAnswer(state.decisions, decision.id)" :path="'/decisions/' + decision.id" yes="accept" :who="decision.proposed_by.name" />
          <button v-else-if="decision.proposed_by.id === state.me!.id" class="plain" @click="answer(`/decisions/${decision.id}/withdraw`)">{{ t('takeBack') }}</button>
        </li>
      </ul>
      <form v-if="isDeciding" class="deciding" @submit.prevent="propose">
        <label>{{ t('whatDecided') }}<textarea v-model="what" rows="2" maxlength="2000" required /></label>
        <label>{{ t('whyDecided') }}<textarea v-model="why" rows="2" maxlength="10000" required /></label>
        <div class="buttons"><button class="main">{{ t('propose') }}</button><button type="button" class="quiet" @click="isDeciding = false">{{ t('cancel') }}</button></div>
      </form>
      <button v-else-if="can('decisions.propose')" class="quiet" @click="decide()">{{ t('writeDecision') }}</button>

      <div class="views">
        <button :aria-pressed="view === 'discussion'" @click="view = 'discussion'">{{ t('discussion') }}</button>
        <button :aria-pressed="view === 'history'" @click="view = 'history'">{{ t('history') }}</button>
      </div>
      <template v-if="view === 'discussion'">
        <p v-if="context.incomplete.comments" class="hint">{{ t('earlierHidden') }}</p>
        <p v-if="context.comments.length === 0" class="hint">{{ t('noComments') }}</p>
        <ol class="talk">
          <li v-for="said in context.comments" :key="said.id">
            <p class="said"><b>{{ said.author.name }}</b> <time :datetime="said.created_at">{{ moment(said.created_at) }}</time> <span v-if="said.edited_at">{{ t('edited') }}</span></p>
            <RichPage class="body" :text="said.body" />
            <button v-if="can('decisions.propose')" class="quiet" @click="decide(said)">{{ t('writeDecision') }}</button>
          </li>
        </ol>
        <form v-if="can('tasks.comment')" class="speaking" @submit.prevent="speak">
          <textarea v-model="comment" rows="3" maxlength="50000" :placeholder="t('writeComment')" :aria-label="t('writeComment')" @keydown.ctrl.enter="speak" />
          <template v-if="comment.trim() !== ''">
            <fieldset v-if="others.length > 0"><legend>{{ t('notify') }}</legend><label v-for="member in others" :key="member.actor.id" class="check"><input v-model="mentions" type="checkbox" :value="member.actor.id"> {{ member.actor.name }}</label></fieldset>
            <button class="main">{{ t('send') }}</button>
          </template>
        </form>
      </template>
      <template v-else>
        <ol class="history">
          <li v-for="event in [...context.events].reverse()" :key="event.number">
            <p class="said">{{ sentence(event) }} <time :datetime="event.created_at">{{ moment(event.created_at) }}</time></p>
            <p v-if="event.action.startsWith('attachment.')">{{ event.changes.name?.to ?? event.changes.name?.from }}</p>
            <Changes v-else-if="event.action !== 'task.created'" :changes="event.changes" />
            <blockquote v-if="event.note"><Rich :text="event.note" /></blockquote>
          </li>
        </ol>
        <p v-if="context.incomplete.events" class="hint">{{ t('earlierHidden') }}</p>
      </template>
    </template>
  </section>
</template>
