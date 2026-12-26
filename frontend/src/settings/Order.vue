<script setup lang="ts">
import { t } from '../i18n'

defineProps<{ name: string; index: number; count: number }>()
const emit = defineEmits<{ move: [to: number] }>()
</script>

<template>
  <span class="order">
    <button type="button" :disabled="index === 0" :aria-label="t('moveUp', { name })" @click="emit('move', index - 1)">↑</button>
    <button type="button" :disabled="index === count - 1" :aria-label="t('moveDown', { name })" @click="emit('move', index + 1)">↓</button>
  </span>
</template>
