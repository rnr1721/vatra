<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import type { Colleague, Invitation, Member } from '../api'
import CopyField from '../CopyField.vue'
import { day, t } from '../i18n'
import { complain, state } from '../store'
import Sure from './Sure.vue'
import { apply, applyHere, leave, readColleagues, settings, settle } from './store'

const props = defineProps<{ may: boolean }>()
const workspace = computed(() => state.workspaces.find((w) => w.id === state.project!.workspace_id))
const note = ref('')
const asManager = ref(false)
/** The role in this project, or nothing to let someone only into Vatra. */
const place = ref<string | null>(null)
const made = ref<{ code: string; link: string } | null>(null)
/** The role with which someone will be added. By default not the one that may do everything. */
const wished = reactive<Record<string, string>>({})
const usual = computed(() => (settings.roles.find((r) => r.permissions.includes('tasks.change')) ?? settings.roles.find((r) => !r.permissions.includes('*')) ?? settings.roles[0])?.id ?? '')

watch(usual, (role) => { place.value ??= props.may ? role : '' }, { immediate: true })

const rolesOf = (id: string): string[] => state.members.find((m) => m.actor.id === id)?.role_ids ?? []
const isIn = (person: Colleague): boolean => state.members.some((m) => m.actor.id === person.actor.id)
const isManager = (id: string): boolean => settings.colleagues.some((c) => c.actor.id === id && c.manager)

function toggle(event: Event, member: Member, role: string): void {
  const id = member.actor.id
  const isWished = (event.target as HTMLInputElement).checked
  void settle(event, applyHere('PUT', '/members/' + id, () => ({ role_ids: [...rolesOf(id).filter((r) => r !== role), ...(isWished ? [role] : [])] })), () => rolesOf(id).includes(role))
}
const add = (person: Colleague): Promise<unknown> => applyHere('PUT', '/members/' + person.actor.id, () => ({ role_ids: [wished[person.actor.id] ?? usual.value] }))
const inWorkspace = (path: string): string => `/workspaces/${state.project!.workspace_id}${path}`
function manage(event: Event, id: string): void {
  const manager = (event.target as HTMLInputElement).checked
  void settle(event, apply('PATCH', inWorkspace('/members/' + id), () => ({ manager })), () => isManager(id))
}
const why = reactive<Record<string, string>>({})
async function suspend(id: string, suspended: boolean): Promise<void> {
  if (await apply('PATCH', inWorkspace('/members/' + id), () => ({ suspended, note: (suspended && why[id]?.trim()) || null }))) why[id] = ''
}
async function invite(): Promise<void> {
  const answer = await apply<{ code: string }>('POST', inWorkspace('/invitations'), () => ({ note: note.value.trim() || null, manager: asManager.value, ...(place.value ? { project_id: state.project!.id, role_ids: [place.value] } : {}) }))
  if (!answer) return
  made.value = { code: answer.code, link: `${location.origin}/#/join/${answer.code}` }
  note.value = ''
  asManager.value = false
}
const revoke = (invitation: Invitation): Promise<unknown> => apply('DELETE', inWorkspace('/invitations/' + invitation.id))

let timer = 0
onMounted(() => { timer = window.setInterval(() => { if (!document.hidden && !state.isOffline) readColleagues().catch(complain) }, 5000) })
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <section>
    <h2>{{ t('inProject') }}</h2>
    <ul class="rows">
      <li v-for="member in state.members" :key="member.actor.id">
        <p class="name">{{ member.actor.name }} <span v-if="member.actor.label" class="hint">{{ member.actor.label }}</span> <span v-if="member.suspended" class="hint">{{ t('isSuspended') }}</span></p>
        <fieldset class="checks" :disabled="!may" :aria-label="member.actor.name">
          <label v-for="role in settings.roles" :key="role.id" class="check"><input type="checkbox" :checked="member.role_ids.includes(role.id)" @change="toggle($event, member, role.id)"> {{ role.name }}</label>
        </fieldset>
        <Sure v-if="member.actor.id === state.me!.id" :label="t('leave')" :question="t('leaveSure')" @yes="leave" />
        <Sure v-else-if="may" :label="t('removeFromProject')" :question="t('removeSure', { who: member.actor.name })" @yes="applyHere('DELETE', '/members/' + member.actor.id)" />
      </li>
    </ul>
  </section>

  <section v-if="settings.mayInvite">
    <h2>{{ t('invite') }}</h2>
    <p class="hint">{{ t('inviteHint') }}</p>
    <form class="adding" @submit.prevent="invite">
      <label>{{ t('inviteFor') }}<input v-model="note" maxlength="120"></label>
      <label>{{ t('inviteTo') }}<select v-model="place">
        <template v-if="may"><option v-for="role in settings.roles" :key="role.id" :value="role.id">{{ state.project!.name }}: {{ role.name }}</option></template>
        <option value="">{{ t('onlyWorkspace') }}</option>
      </select></label>
      <label class="check"><input v-model="asManager" type="checkbox"> {{ t('isManager') }}</label>
      <button class="main">{{ t('createInvitation') }}</button>
    </form>
    <div v-if="made" class="made">
      <CopyField :label="t('invitationLink')" :value="made.link" />
      <CopyField :label="t('invitationForProgram')" :value="made.code" />
      <p>{{ t('shownOnce') }}</p>
    </div>
    <template v-if="settings.invitations.length > 0">
      <h3>{{ t('openInvitations') }}</h3>
      <ul class="rows">
        <li v-for="invitation in settings.invitations" :key="invitation.id">
          <p class="name">{{ invitation.note ?? t('withoutNote') }} <span class="hint"><template v-if="invitation.project_id">{{ t('leadsTo', { project: state.projects.find((p) => p.id === invitation.project_id)?.name ?? '…' }) }}, </template>{{ invitation.works ? t('worksUntil', { date: day(new Date(invitation.expires_at).toLocaleDateString('sv')) }) : t('worksNot') }}</span></p>
          <Sure :label="t('revoke')" :question="t('revokeSure')" @yes="revoke(invitation)" />
        </li>
      </ul>
    </template>
  </section>

  <section v-if="settings.mayInvite || may">
    <h2>{{ t('everybodyIn', { workspace: workspace?.name ?? '' }) }}</h2>
    <ul class="rows">
      <li v-for="person in settings.colleagues" :key="person.actor.id">
        <p class="name">{{ person.actor.name }} <span v-if="!isIn(person)" class="hint">{{ t('notInProject') }}</span> <span v-if="person.suspended_at" class="hint">{{ t('suspendedSince', { date: day(new Date(person.suspended_at).toLocaleDateString('sv')) }) }}</span></p>
        <form v-if="may && !isIn(person) && !person.suspended_at" class="inline" @submit.prevent="add(person)">
          <select :value="wished[person.actor.id] ?? usual" :aria-label="t('asRole')" @change="wished[person.actor.id] = ($event.target as HTMLSelectElement).value"><option v-for="role in settings.roles" :key="role.id" :value="role.id">{{ role.name }}</option></select>
          <button class="main">{{ t('addToProject') }}</button>
        </form>
        <template v-if="settings.mayInvite">
          <label class="check"><input type="checkbox" :checked="person.manager" @change="manage($event, person.actor.id)"> {{ t('isManager') }}</label>
          <button v-if="person.suspended_at" class="quiet" @click="suspend(person.actor.id, false)">{{ t('resume') }}</button>
          <Sure v-else-if="person.actor.id !== state.me!.id" :label="t('suspend')" :question="t('suspendSure', { who: person.actor.name, workspace: workspace?.name ?? '' })" @yes="suspend(person.actor.id, true)">
            <label>{{ t('suspendWhy') }}<input v-model="why[person.actor.id]" maxlength="500"></label>
          </Sure>
          <Sure v-if="person.actor.id !== state.me!.id" :label="t('removeFromAll')" :question="t('removeFromAllSure', { who: person.actor.name, workspace: workspace?.name ?? '' })" @yes="apply('DELETE', inWorkspace('/members/' + person.actor.id))" />
        </template>
      </li>
    </ul>
  </section>
</template>
