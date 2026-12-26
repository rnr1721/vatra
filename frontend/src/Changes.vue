<script setup lang="ts">
import type { Change } from './api'
import { t } from './i18n'
import { explain } from './store'

defineProps<{ changes: Record<string, Change> }>()
</script>

<template>
  <dl class="changes">
    <div v-for="change in explain(changes)" :key="change.name">
      <dt>{{ change.name }}</dt>
      <dd>{{ change.to }}<span v-if="change.from !== null" class="was">{{ t('was', { value: change.from }) }}</span></dd>
    </div>
  </dl>
</template>
