<script setup lang="ts">
import { t } from '../i18n'
import { state } from '../store'
import LiveInput from './LiveInput.vue'
import { applyHere } from './store'

defineProps<{ may: boolean }>()
const change = (body: object): Promise<unknown> => applyHere('PATCH', '', () => body)
</script>

<template>
  <div class="stack">
    <LiveInput :value="state.project!.name" :label="t('projectName')" is-required :disabled="!may" @change="(name) => change({ name })" />
    <LiveInput :value="state.project!.description" :label="t('description')" is-long :max="10000" :disabled="!may" @change="(text) => change({ description: text || null })" />
    <LiveInput :value="state.project!.responsible" :label="t('responsible')" :hint="t('responsibleHint')" :disabled="!may" @change="(text) => change({ responsible: text || null })" />
  </div>
</template>
