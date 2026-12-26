<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ApiError, post } from './api'
import { t } from './i18n'
import { refusal, route, start, state } from './store'

/** Someone who is already here has opened a link with an invitation. */
const dialog = ref<HTMLDialogElement>()
const problem = ref('')
const isBusy = ref(false)
const close = (): void => { location.hash = '' }
onMounted(() => dialog.value?.showModal())

async function join(): Promise<void> {
  isBusy.value = true
  try {
    await post('/invitations/accept', { code: route.value.invitation })
    await start()
    close()
  } catch (error) {
    problem.value = error instanceof ApiError && error.code !== 'offline' ? refusal(error) : t('offline')
  } finally {
    isBusy.value = false
  }
}
</script>

<template>
  <dialog ref="dialog" @close="close">
    <form @submit.prevent="join">
      <h2>{{ t('invitedTo') }}</h2>
      <p>{{ t('joinAs', { who: state.me!.name }) }}</p>
      <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
      <div class="buttons"><button class="main" :disabled="isBusy">{{ t('join') }}</button><button type="button" class="quiet" @click="dialog?.close()">{{ t('cancel') }}</button></div>
    </form>
  </dialog>
</template>
