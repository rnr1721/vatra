<script setup lang="ts">
import { ref, watch } from 'vue'
import { ApiError, type Me, get, keepToken, post } from './api'
import Invited from './Invited.vue'
import { refusal, route } from './store'
import { type Language, language, languages, setLanguage, t } from './i18n'

const emit = defineEmits<{ done: [] }>()
const way = ref<'token' | 'invitation' | 'saved'>(route.value.invitation ? 'invitation' : 'token')
const token = ref('')
const code = ref(route.value.invitation ?? '')
const name = ref('')
const remember = ref(true)
const problem = ref('')
const isBusy = ref(false)
const isCopied = ref(false)

// The link may be opened in a window that is already here.
watch(() => route.value.invitation, (invitation) => {
  if (invitation) [way.value, code.value] = ['invitation', invitation]
})

function explain(error: unknown): string {
  if (!(error instanceof ApiError)) return String(error)
  if (error.status === 401) return t('wrongToken')
  return error.code === 'offline' ? t('offline') : refusal(error)
}

async function signIn(): Promise<void> {
  problem.value = ''
  isBusy.value = true
  keepToken(token.value.trim(), remember.value)
  try {
    await get<Me>('/me')
    emit('done')
  } catch (error) {
    keepToken(null)
    problem.value = explain(error)
  } finally {
    isBusy.value = false
  }
}

async function join(): Promise<void> {
  problem.value = ''
  isBusy.value = true
  keepToken(null)
  try {
    token.value = (await post<{ token: string }>('/invitations/accept', { code: code.value.trim(), name: name.value })).token
    way.value = 'saved'
    location.hash = '' // The invitation has been used.
  } catch (error) {
    problem.value = explain(error)
  } finally {
    isBusy.value = false
  }
}

async function copy(): Promise<void> {
  // Outside https the browser gives no clipboard; the field can still be selected by hand.
  await navigator.clipboard?.writeText(token.value)
  isCopied.value = navigator.clipboard !== undefined
}
</script>

<template>
  <main class="door">
    <svg class="fire" viewBox="0 0 24 26" aria-hidden="true"><path class="flame" d="M12 1c1 5 7 7 7 14a7 7 0 0 1-14 0c0-3 2-5 3-7 1 2 2 3 3 3 1-3 0-6 1-10z" /><path class="log" d="M3 24.5h18" /></svg>
    <h1>Vatra</h1>

    <form v-if="way === 'token'" @submit.prevent="signIn">
      <label>{{ t('token') }}<input v-model="token" type="password" autocomplete="current-password" required autofocus></label>
      <p class="hint">{{ t('signInHint') }}</p>
      <label class="check"><input v-model="remember" type="checkbox"> {{ t('remember') }}</label>
      <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
      <button class="main" :disabled="isBusy">{{ t('signIn') }}</button>
      <button type="button" class="quiet" @click="way = 'invitation'; problem = ''">{{ t('haveInvitation') }}</button>
    </form>

    <form v-else-if="way === 'invitation'" @submit.prevent="join">
      <Invited :code="code" />
      <label>{{ t('invitationCode') }}<input v-model="code" autocomplete="off" required></label>
      <label>{{ t('yourName') }}<input v-model="name" autocomplete="name" maxlength="120" required></label>
      <p class="hint">{{ t('invitationHint') }}</p>
      <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
      <button class="main" :disabled="isBusy">{{ t('join') }}</button>
      <button type="button" class="quiet" @click="way = 'token'; problem = ''">{{ t('haveToken') }}</button>
    </form>

    <form v-else @submit.prevent="signIn">
      <label>{{ t('yourToken') }}<input :value="token" readonly @focus="($event.target as HTMLInputElement).select()"></label>
      <p class="hint">{{ t('yourTokenHint') }}</p>
      <button type="button" class="plain" @click="copy">{{ isCopied ? t('copied') : t('copy') }}</button>
      <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
      <button class="main" :disabled="isBusy">{{ t('savedGoOn') }}</button>
    </form>

    <div class="languages">
      <button v-for="(title, key) in languages" :key="key" class="quiet" :aria-pressed="language === key" @click="setLanguage(key as Language)">{{ title }}</button>
    </div>
  </main>
</template>
