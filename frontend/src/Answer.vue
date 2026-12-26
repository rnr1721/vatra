<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { t } from './i18n'
import { answer } from './store'

/** Yes in one press, no with a reason: whoever asked must know what to do next. */
const props = defineProps<{ path: string; yes: 'approve' | 'accept'; who: string }>()
const isRefusing = ref(false)
const isBusy = ref(false)
const reason = ref('')
const field = ref<HTMLTextAreaElement>()

async function send(what: string, body: Record<string, unknown> = {}): Promise<void> {
  isBusy.value = true
  await answer(props.path + '/' + what, body)
  isBusy.value = false
}
async function refuse(): Promise<void> {
  isRefusing.value = true
  await nextTick()
  field.value?.focus()
}
</script>

<template>
  <form v-if="isRefusing" class="refuse" @submit.prevent="send('reject', { note: reason })">
    <label>{{ t('whyReject', { who }) }}<textarea ref="field" v-model="reason" rows="2" maxlength="5000" required @keydown.esc.stop="isRefusing = false" /></label>
    <div class="buttons">
      <button class="plain" :disabled="isBusy || reason.trim() === ''">{{ t('sendRejection') }}</button>
      <button type="button" class="quiet" @click="isRefusing = false">{{ t('cancel') }}</button>
    </div>
  </form>
  <div v-else class="buttons">
    <button class="main" :disabled="isBusy" @click="send(yes)">{{ t(yes) }}</button>
    <button class="plain" :disabled="isBusy" @click="refuse">{{ t('reject') }}</button>
  </div>
</template>
