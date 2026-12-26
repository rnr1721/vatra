<script setup lang="ts">
import { reactive, ref } from 'vue'
import type { Field } from '../api'
import { t } from '../i18n'
import { state } from '../store'
import LiveInput from './LiveInput.vue'
import Order from './Order.vue'
import Sure from './Sure.vue'
import { applyHere } from './store'

const props = defineProps<{ field: Field; may: boolean }>()
const option = ref('')
const heirs = reactive<Record<string, string>>({})

const now = (): string[] => state.fields.find((f) => f.id === props.field.id)?.options ?? []
const change = (options: (old: string[]) => string[], replace?: Record<string, string>): Promise<unknown> =>
  applyHere('PATCH', '/fields/' + props.field.id, () => ({ options: options(now()), ...(replace && { replace_options: replace }) }))
const rename = async (old: string, name: string): Promise<unknown> => name !== old && change((all) => all.map((o) => (o === old ? name : o)), { [old]: name })
const move = (name: string, to: number): Promise<unknown> => change((all) => { const rest = all.filter((o) => o !== name); rest.splice(to, 0, name); return rest })
const others = (name: string): string[] => (props.field.options ?? []).filter((o) => o !== name)
const heir = (name: string): string => heirs[name] ?? others(name)[0] ?? ''
const remove = (name: string): Promise<unknown> => change((all) => all.filter((o) => o !== name), { [name]: heir(name) })
async function add(): Promise<void> {
  if (await change((all) => [...all, option.value.trim()])) option.value = ''
}
</script>

<template>
  <fieldset class="options" :aria-label="t('options')">
    <legend>{{ t('options') }}</legend>
    <ul>
      <li v-for="(name, i) in field.options" :key="name">
        <div class="line">
          <LiveInput :value="name" :label="t('optionName')" is-bare is-required :disabled="!may" @change="(value) => rename(name, value)" />
          <Order v-if="may" :name="name" :index="i" :count="field.options!.length" @move="(to) => move(name, to)" />
          <Sure v-if="may && field.options!.length > 1" :label="t('delete')" :about="t('deleteOption', { name })" :question="t('deleteOption', { name }) + '?'" @yes="remove(name)">
            <label>{{ t('tasksGet') }}<select :value="heir(name)" @change="heirs[name] = ($event.target as HTMLSelectElement).value"><option v-for="o in others(name)" :key="o">{{ o }}</option></select></label>
          </Sure>
        </div>
      </li>
    </ul>
    <form v-if="may" class="inline" @submit.prevent="add"><input v-model="option" maxlength="60" required :aria-label="t('newOption')" :placeholder="t('newOption')"><button class="plain">{{ t('add') }}</button></form>
    <p v-if="field.key === 'priority'" class="hint">{{ t('optionsHint') }}</p>
  </fieldset>
</template>
