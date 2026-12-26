<script setup lang="ts">
import { ref, watch } from 'vue'
import { t } from './i18n'

const props = defineProps<{ label: string; value: string; isLong?: boolean }>()
const isCopied = ref(false)
watch(() => props.value, () => (isCopied.value = false))
async function copy(): Promise<void> {
  // Outside https the browser gives no clipboard; the field can still be selected by hand.
  await navigator.clipboard?.writeText(props.value)
  isCopied.value = navigator.clipboard !== undefined
}
const select = (event: Event): void => (event.target as HTMLInputElement).select()
</script>

<template>
  <div class="copying">
    <label>{{ label }}<textarea v-if="isLong" :value="value" rows="7" readonly @focus="select" /><input v-else :value="value" readonly @focus="select"></label>
    <button type="button" class="plain" @click="copy">{{ t(isCopied ? 'copied' : 'copy') }}</button>
  </div>
</template>
