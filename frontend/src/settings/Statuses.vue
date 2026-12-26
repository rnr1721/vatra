<script setup lang="ts">
import { reactive, ref } from 'vue'
import type { Status, StatusClass } from '../api'
import { t } from '../i18n'
import { state } from '../store'
import LiveInput from './LiveInput.vue'
import Order from './Order.vue'
import Sure from './Sure.vue'
import { applyHere, settle } from './store'

defineProps<{ may: boolean }>()
const classes: StatusClass[] = ['not_started', 'in_progress', 'done']
const name = ref('')
const kind = ref<StatusClass>('in_progress')
const heirs = reactive<Record<string, string>>({})

const change = (status: Status, body: object): Promise<unknown> => applyHere('PATCH', '/statuses/' + status.id, () => body)
const others = (status: Status): Status[] => state.statuses.filter((s) => s.id !== status.id)
/** Where tasks go by themselves: to the nearest status of the same kind, or just to the first other one. */
const heir = (status: Status): string => heirs[status.id] ?? (others(status).find((s) => s.class === status.class) ?? others(status)[0])?.id ?? ''
async function add(): Promise<void> {
  // A new status stands after the last one of its kind, so that "Done" stays last.
  const after = state.statuses.findLastIndex((s) => classes.indexOf(s.class) <= classes.indexOf(kind.value))
  if (await applyHere('POST', '/statuses', () => ({ name: name.value, class: kind.value, position: after + 1 }))) name.value = ''
}
</script>

<template>
  <p class="hint lead">{{ t('statusesHint') }}</p>
  <ul class="rows">
    <li v-for="(status, i) in state.statuses" :key="status.id" :data-name="status.name">
      <div class="line">
        <LiveInput :value="status.name" :label="t('statusName')" is-bare is-required :disabled="!may" @change="(name) => change(status, { name })" />
        <select :value="status.class" :aria-label="t('statusKind')" :disabled="!may" @change="settle($event, change(status, { class: ($event.target as HTMLSelectElement).value }), () => state.statuses.find((s) => s.id === status.id)?.class ?? '')">
          <option v-for="c in classes" :key="c" :value="c">{{ t(`class.${c}`) }}</option>
        </select>
        <Order v-if="may" :name="status.name" :index="i" :count="state.statuses.length" @move="(position) => change(status, { position })" />
      </div>
      <Sure v-if="may && state.statuses.length > 1" :label="t('delete')" :about="t('deleteStatus', { name: status.name })" :question="t('deleteStatus', { name: status.name }) + '?'" @yes="applyHere('DELETE', `/statuses/${status.id}?replace_with=${heir(status)}`)">
        <label>{{ t('tasksGoTo') }}<select :value="heir(status)" @change="heirs[status.id] = ($event.target as HTMLSelectElement).value"><option v-for="s in others(status)" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      </Sure>
    </li>
  </ul>
  <form v-if="may" class="adding" @submit.prevent="add">
    <h2>{{ t('newStatus') }}</h2>
    <div class="pair">
      <label>{{ t('statusName') }}<input v-model="name" maxlength="60" required></label>
      <label>{{ t('statusKind') }}<select v-model="kind"><option v-for="c in classes" :key="c" :value="c">{{ t(`class.${c}`) }}</option></select></label>
    </div>
    <button class="main">{{ t('add') }}</button>
  </form>
</template>
