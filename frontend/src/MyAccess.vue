<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ApiError, type Page, type Token, get, post, request } from './api'
import CopyField from './CopyField.vue'
import { type Language, day, language, languages, setLanguage, t } from './i18n'
import Sure from './settings/Sure.vue'
import { closeAccess, complain, refusal, signOut, state } from './store'

const dialog = ref<HTMLDialogElement>()
const tokens = ref<Token[]>([])
const title = ref('')
const days = ref<number | null>(null)
const made = ref('')
const problem = ref('')
/** The usual message at the bottom would be behind this window. */
function explain(error: unknown): void {
  if (error instanceof ApiError && error.status !== 401 && error.code !== 'offline') problem.value = refusal(error)
  else complain(error)
}
const forAgent = computed(() => JSON.stringify({ mcpServers: { vatra: { type: 'http', url: location.origin + '/mcp', headers: { Authorization: 'Bearer ' + made.value } } } }, null, 2))

const date = (time: string): string => day(new Date(time).toLocaleDateString('sv'))
/** What helps to decide whether a token is still needed. */
const facts = (token: Token): string => [
  t('tokenSince', { date: date(token.created_at) }),
  ...(token.expires_at ? [t('worksUntil', { date: date(token.expires_at) })] : []),
  token.current ? t('thisToken') : token.last_used_at ? t('tokenUsed', { date: date(token.last_used_at) }) : t('tokenUnused'),
].join(', ')
const read = async (): Promise<void> => { tokens.value = (await get<Page<Token>>('/me/tokens')).items }
const version = ref('')
onMounted(() => {
  dialog.value?.showModal()
  get<{ version: string }>('/health').then((health) => { version.value = health.version }).catch(complain)
  read().catch(complain)
})
async function issue(): Promise<void> {
  problem.value = ''
  try {
    made.value = (await post<{ token: string }>('/me/tokens', { title: title.value, expires_in_days: days.value })).token
    title.value = ''
    await read()
  } catch (error) {
    explain(error)
  }
}
async function revoke(token: Token): Promise<void> {
  problem.value = ''
  try {
    await request('DELETE', '/me/tokens/' + token.id)
    if (token.current) signOut()
    else await read()
  } catch (error) {
    explain(error)
  }
}
</script>

<template>
  <dialog ref="dialog" class="access" @close="closeAccess">
    <h2>{{ state.me!.name }}</h2>
    <label class="own-language">{{ t('language') }}<select :value="language" @change="setLanguage(($event.target as HTMLSelectElement).value as Language)">
      <option v-for="(name, code) in languages" :key="code" :value="code">{{ name }}</option>
    </select></label>
    <h2>{{ t('myTokens') }}</h2>
    <p class="hint">{{ t('myTokensHint') }}</p>
    <ul class="rows">
      <li v-for="token in tokens" :key="token.id">
        <p class="name">{{ token.title }} <span class="hint">{{ facts(token) }}</span></p>
        <Sure :label="t('revoke')" :question="t('revokeTokenSure')" @yes="revoke(token)" />
      </li>
    </ul>
    <div v-if="made" class="made">
      <CopyField :label="t('newToken')" :value="made" />
      <CopyField :label="t('forAgent')" :value="forAgent" is-long />
      <p class="hint">{{ t('forAgentHint') }}</p>
      <p>{{ t('tokenOnce') }}</p>
    </div>
    <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
    <form class="adding" @submit.prevent="issue">
      <label>{{ t('tokenFor') }}<input v-model="title" maxlength="120" required></label>
      <label>{{ t('tokenWorks') }}<select v-model="days">
        <option :value="null">{{ t('untilRevoked') }}</option>
        <option v-for="n in [7, 30, 90, 365]" :key="n" :value="n">{{ t('forDays', { n: String(n) }) }}</option>
      </select></label>
      <div class="buttons"><button class="main">{{ t('issueToken') }}</button><button type="button" class="quiet" @click="dialog?.close()">{{ t('close') }}</button></div>
    </form>
    <p v-if="version" class="hint">Vatra {{ version }}</p>
  </dialog>
</template>
