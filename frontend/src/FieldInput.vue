<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { Field, FieldValue } from './api'
import { t } from './i18n'

const props = defineProps<{ field: Field; value: FieldValue; disabled: boolean; round: number }>()
const emit = defineEmits<{ change: [value: FieldValue] }>()
const input = ref<HTMLElement>()

const current = computed(() => (Array.isArray(props.value) ? props.value.join(', ') : String(props.value ?? '')))
const text = ref(current.value)
// Someone else may change the task while a person is typing here. Their words must not disappear.
watch([current, () => props.round], () => { if (document.activeElement !== input.value || props.field.type === 'choice') text.value = current.value })

/** Always sends, even what is on the screen: an earlier change may still be on its way, and then the screen is behind. */
function send(): void {
  const typed = String(text.value).trim()
  emit('change', typed === '' ? null
    : props.field.type === 'number' ? Number(typed)
      : props.field.type === 'tags' ? typed.split(',').map((tag) => tag.trim()).filter((tag) => tag !== '')
        : typed)
}
</script>

<template>
  <label>
    {{ field.name }}
    <select v-if="field.type === 'choice'" ref="input" v-model="text" :disabled="disabled" @change="send">
      <option value="">{{ t('notSet') }}</option>
      <option v-for="option in field.options" :key="option">{{ option }}</option>
    </select>
    <input
      v-else ref="input" v-model="text" :type="{ number: 'number', date: 'date', text: 'text', tags: 'text' }[field.type]" step="any" :disabled="disabled"
      :placeholder="field.type === 'tags' ? t('tagsHint') : t('notSet')" :title="field.description ?? undefined" @change="send"
    >
  </label>
</template>
