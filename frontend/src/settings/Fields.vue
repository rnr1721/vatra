<script setup lang="ts">
import { ref, watch } from 'vue'
import type { Field, FieldType } from '../api'
import { t } from '../i18n'
import { state } from '../store'
import LiveInput from './LiveInput.vue'
import Options from './Options.vue'
import Order from './Order.vue'
import Sure from './Sure.vue'
import { applyHere } from './store'

defineProps<{ may: boolean }>()
const types: FieldType[] = ['text', 'number', 'date', 'choice', 'tags']
const name = ref('')
const type = ref<FieldType>('text')
const key = ref('')
const isKeyOwn = ref(false)
const options = ref('')

const change = (field: Field, body: object): Promise<unknown> => applyHere('PATCH', '/fields/' + field.id, () => body)
// Suggests a key from the name until someone writes their own. A name without Latin letters gets a number.
watch(name, (value) => {
  if (isKeyOwn.value) return
  const latin = value.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^[_0-9]+|_+$/g, '').slice(0, 40)
  let n = state.fields.length + 1
  while (state.fields.some((f) => f.key === 'field_' + n)) n++
  key.value = value.trim() === '' ? '' : latin || 'field_' + n
})
async function add(): Promise<void> {
  const body = { key: key.value, name: name.value, type: type.value, ...(type.value === 'choice' && { options: options.value.split('\n').map((o) => o.trim()).filter((o) => o !== '') }) }
  if (!await applyHere('POST', '/fields', () => body)) return
  isKeyOwn.value = false
  name.value = options.value = key.value = ''
}
</script>

<template>
  <p class="hint lead">{{ t('fieldsHint') }}</p>
  <ul class="rows">
    <li v-for="(field, i) in state.fields" :key="field.id" :data-name="field.name">
      <div class="line">
        <LiveInput :value="field.name" :label="t('fieldName')" is-bare is-required :disabled="!may" @change="(name) => change(field, { name })" />
        <span class="hint">{{ t(`type.${field.type}`) }}, <code>{{ field.key }}</code></span>
        <Order v-if="may" :name="field.name" :index="i" :count="state.fields.length" @move="(position) => change(field, { position })" />
      </div>
      <LiveInput :value="field.description" :label="t('description')" :max="1000" :disabled="!may" @change="(text) => change(field, { description: text || null })" />
      <Options v-if="field.options" :field="field" :may="may" />
      <Sure v-if="may" :label="t('deleteField', { name: field.name })" :question="t('deleteFieldSure')" @yes="applyHere('DELETE', `/fields/${field.id}?with_values=true`)" />
    </li>
  </ul>
  <form v-if="may" class="adding" @submit.prevent="add">
    <h2>{{ t('newField') }}</h2>
    <div class="pair">
      <label>{{ t('fieldName') }}<input v-model="name" maxlength="60" required></label>
      <label>{{ t('fieldType') }}<select v-model="type"><option v-for="one in types" :key="one" :value="one">{{ t(`type.${one}`) }}</option></select></label>
      <label>{{ t('fieldKey') }}<input v-model="key" maxlength="40" pattern="[a-z][a-z0-9_]*" required autocapitalize="off" @input="isKeyOwn = true"></label>
    </div>
    <p class="hint">{{ t('fieldKeyHint') }}</p>
    <label v-if="type === 'choice'">{{ t('options') }}<textarea v-model="options" rows="4" required /></label>
    <button class="main">{{ t('add') }}</button>
  </form>
</template>
