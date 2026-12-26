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
const made = ref('')
const problem = ref('')
/** The usual message at the bottom would be behind this window. */
function explain(error: unknown): void {
  if (error instanceof ApiError && error.status !== 401 && error.code !== 'offline') problem.value = refusal(error)
  else complain(error)
}
const forAgent = computed(() => JSON.stringify({ mcpServers: { vatra: { type: 'http', url: location.origin + '/mcp', headers: { Authorization: 'Bearer ' + made.value } } } }, null, 2))

const read = async (): Promise<void> => { tokens.value = (await get<Page<Token>>('/me/tokens')).items }
onMounted(() => {
  dialog.value?.showModal()
  read().catch(complain)
})
async function issue(): Promise<void> {
  problem.value = ''
  try {
    made.value = (await post<{ token: string }>('/me/tokens', { title: title.value })).token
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
        <p class="name">{{ token.title }} <span class="hint">{{ t('tokenSince', { date: day(new Date(token.created_at).toLocaleDateString('sv')) }) }}<template v-if="token.current">, {{ t('thisToken') }}</template></span></p>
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
      <div class="buttons"><button class="main">{{ t('issueToken') }}</button><button type="button" class="quiet" @click="dialog?.close()">{{ t('close') }}</button></div>
    </form>
  </dialog>
</template>
