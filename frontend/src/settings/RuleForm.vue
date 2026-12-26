<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { Condition, Rule, StatusClass } from '../api'
import { t } from '../i18n'
import { state } from '../store'
import { conditions, subjectName, subjects } from './describe'
import { applyHere, settings } from './store'

const props = defineProps<{ rule?: Rule }>()
const emit = defineEmits<{ close: [] }>()
const classes: StatusClass[] = ['not_started', 'in_progress', 'done']

// Through the API a rule can have several conditions at once. The form changes one, so others are kept or replaced whole.
const when = ref<'status' | 'field' | 'changed' | 'kept'>(props.rule ? 'kept' : 'status')
const status = ref(state.statuses.find((s) => s.class === 'done')?.id ?? '')
const field = ref(state.fields[0]?.key ?? '')
const value = ref('')
const subject = ref('*')
const byRoles = ref<string[]>([...(props.rule?.by_role_ids ?? [])])
const effect = ref<Rule['effect']>(props.rule?.effect ?? 'approval')
/** Those who approve already, otherwise those who may do everything. */
const usual = settings.rules.find((r) => r.approver_role_id)?.approver_role_id ?? settings.roles.find((r) => r.permissions.includes('*'))?.id ?? ''
const approver = ref(props.rule?.approver_role_id ?? usual)
const own = ref(props.rule?.own_approval ?? true)
const name = ref(props.rule?.name ?? '')
const isNameOwn = ref(props.rule !== undefined)

const type = computed(() => state.fields.find((f) => f.key === field.value))
watch(type, (now) => { value.value = now?.options?.at(-1) ?? '' }, { immediate: true })

const condition = computed<{ becomes: Condition; changed: string[] }>(() => {
  if (when.value === 'kept') return { becomes: props.rule!.becomes, changed: props.rule!.changed }
  if (when.value === 'changed') return { becomes: {}, changed: [subject.value] }
  if (when.value === 'field') return { becomes: { fields: { [field.value]: type.value?.type === 'number' ? Number(value.value) : value.value } }, changed: [] }
  return { becomes: status.value.startsWith('class:') ? { status_class: status.value.slice(6) as StatusClass } : { status_id: status.value }, changed: [] }
})
// A rule is seen by its name in every refusal. Until a person gives one, it says what the rule is about.
watch(condition, () => { if (!isNameOwn.value) name.value = conditions(condition.value).slice(0, 120) }, { immediate: true })

async function save(): Promise<void> {
  const body = {
    name: name.value, effect: effect.value, approver_role_id: effect.value === 'approval' ? approver.value : null,
    own_approval: effect.value === 'approval' && own.value, by_role_ids: byRoles.value, ...condition.value,
  }
  if (await applyHere(props.rule ? 'PATCH' : 'POST', '/rules' + (props.rule ? '/' + props.rule.id : ''), () => body)) emit('close')
}
</script>

<template>
  <form class="adding rule" @submit.prevent="save" @keydown.esc.stop="emit('close')">
    <h2>{{ rule ? rule.name : t('newRule') }}</h2>
    <div class="pair">
      <label>{{ t('ruleWhen') }}<select v-model="when">
        <option v-if="rule" value="kept">{{ t('whenKept') }}: {{ conditions(rule) }}</option>
        <option value="status">{{ t('whenStatus') }}</option>
        <option v-if="state.fields.length > 0" value="field">{{ t('whenField') }}</option>
        <option value="changed">{{ t('whenChanged') }}</option>
      </select></label>
      <label v-if="when === 'status'">{{ t('status') }}<select v-model="status">
        <option v-for="s in state.statuses" :key="s.id" :value="s.id">{{ s.name }}</option>
        <option v-for="c in classes" :key="c" :value="'class:' + c">{{ t('anyStatusOf', { class: t(`class.${c}`) }) }}</option>
      </select></label>
      <template v-if="when === 'field'">
        <label>{{ t('field') }}<select v-model="field"><option v-for="f in state.fields" :key="f.id" :value="f.key">{{ f.name }}</option></select></label>
        <label>{{ t('value') }}
          <select v-if="type?.options" v-model="value"><option v-for="option in type.options" :key="option">{{ option }}</option></select>
          <input v-else v-model="value" :type="type?.type === 'number' || type?.type === 'date' ? type.type : 'text'" step="any" required>
        </label>
      </template>
      <label v-if="when === 'changed'">{{ t('value') }}<select v-model="subject">
        <option v-for="s in [...subjects, ...state.fields.map((f) => 'fields.' + f.key)]" :key="s" :value="s">{{ subjectName(s) }}</option>
      </select></label>
    </div>
    <fieldset>
      <legend>{{ t('ruleWho') }}</legend>
      <div class="checks"><label v-for="role in settings.roles" :key="role.id" class="check"><input v-model="byRoles" type="checkbox" :value="role.id"> {{ role.name }}</label></div>
      <p v-if="byRoles.length === 0" class="hint">{{ t('ruleWhoHint') }}</p>
    </fieldset>
    <div class="pair">
      <label>{{ t('ruleThen') }}<select v-model="effect"><option value="approval">{{ t('needsApproval') }}</option><option value="deny">{{ t('notAllowed') }}</option></select></label>
      <label v-if="effect === 'approval'">{{ t('whoseApproval') }}<select v-model="approver"><option v-for="role in settings.roles" :key="role.id" :value="role.id">{{ role.name }}</option></select></label>
    </div>
    <label v-if="effect === 'approval'" class="check"><input v-model="own" type="checkbox"> {{ t('ownApproval') }}</label>
    <label>{{ t('ruleName') }}<input v-model="name" maxlength="120" required @input="isNameOwn = true"></label>
    <div class="buttons"><button class="main">{{ t('save') }}</button><button type="button" class="quiet" @click="emit('close')">{{ t('cancel') }}</button></div>
  </form>
</template>
