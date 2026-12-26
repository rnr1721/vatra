<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { t } from '../i18n'

/** What cannot be undone asks once more, right where it was pressed. */
defineProps<{ label: string; about?: string; question: string }>()
const emit = defineEmits<{ yes: [] }>()
const isAsking = ref(false)
const form = ref<HTMLFormElement>()
async function ask(): Promise<void> {
  isAsking.value = true
  await nextTick()
  form.value?.querySelector<HTMLElement>('select, button')?.focus()
}
</script>

<template>
  <form v-if="isAsking" ref="form" class="sure" @submit.prevent="isAsking = false; emit('yes')" @keydown.esc.stop="isAsking = false">
    <p>{{ question }}</p>
    <slot />
    <div class="buttons"><button class="plain">{{ label }}</button><button type="button" class="quiet" @click="isAsking = false">{{ t('cancel') }}</button></div>
  </form>
  <button v-else type="button" class="quiet" :aria-label="about ?? label" @click="ask">{{ label }}</button>
</template>
