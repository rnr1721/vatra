<script setup lang="ts">
import { ref, watch } from 'vue'
import { settings } from './store'

/** A text that is saved when the person leaves it or presses Enter. */
const props = defineProps<{ value: string | null; label: string; hint?: string; isLong?: boolean; isRequired?: boolean; isBare?: boolean; disabled?: boolean; max?: number }>()
const emit = defineEmits<{ change: [value: string] }>()
const input = ref<HTMLInputElement | HTMLTextAreaElement>()
const text = ref(props.value ?? '')
// Fresh data must not wipe what is being typed.
watch([() => props.value, () => settings.round], () => { if (document.activeElement !== input.value) text.value = props.value ?? '' })

/** Always sends, even what is on the screen: an earlier change may still be on its way, and then the screen is behind. */
function send(): void {
  const typed = text.value.trim()
  if (typed === '' && props.isRequired) text.value = props.value ?? ''
  else emit('change', typed)
}
</script>

<template>
  <label class="live">
    <span :class="{ hidden: isBare }">{{ label }}</span>
    <textarea v-if="isLong" ref="input" v-model="text" rows="4" :maxlength="max" :disabled="disabled" @change="send" />
    <input v-else ref="input" v-model="text" :maxlength="max ?? 120" :disabled="disabled" @change="send">
    <span v-if="hint" class="hint">{{ hint }}</span>
  </label>
</template>
