<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { ApiError, type Project, type Workspace, post } from './api'
import { language, t } from './i18n'
import { openProject, refusal, start, state } from './store'

const emit = defineEmits<{ close: [] }>()
const dialog = ref<HTMLDialogElement>()
const workspace = ref(state.managed[0]?.id ?? '')
/** Someone who may create a workspace but has none yet gets it together with the first project. */
const newWorkspace = ref('Main')
const name = ref('')
const key = ref('')
const isKeyOwn = ref(false)
const problem = ref('')

onMounted(() => dialog.value?.showModal())
// Suggests a key from Latin letters of the name until someone writes their own.
watch(name, (value) => { if (!isKeyOwn.value) key.value = value.toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/^\d+/, '').slice(0, 4) })

async function create(): Promise<void> {
  problem.value = ''
  try {
    // Remembered at once: if the project is refused, the next attempt must not make one more workspace.
    if (workspace.value === '') workspace.value = (await post<Workspace>('/workspaces', { name: newWorkspace.value })).id
    const project = await post<Project>(`/workspaces/${workspace.value}/projects`, { key: key.value, name: name.value, language: language.value })
    openProject(project.id)
    await start()
    emit('close')
  } catch (error) {
    problem.value = error instanceof ApiError && error.code !== 'offline' ? refusal(error) : t('offline')
  }
}
</script>

<template>
  <dialog ref="dialog" @close="emit('close')">
    <form @submit.prevent="create">
      <h2>{{ t('newProject') }}</h2>
      <label v-if="state.managed.length > 1"><select v-model="workspace"><option v-for="w in state.managed" :key="w.id" :value="w.id">{{ w.name }}</option></select></label>
      <label v-if="workspace === ''">{{ t('workspaceName') }}<input v-model="newWorkspace" maxlength="120" required></label>
      <label>{{ t('projectName') }}<input v-model="name" maxlength="120" required></label>
      <label>{{ t('projectKey') }}<input v-model="key" maxlength="10" pattern="[A-Z][A-Z0-9]{1,9}" required @input="isKeyOwn = true; key = key.toUpperCase()"></label>
      <p class="hint">{{ t('projectKeyHint') }}</p>
      <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
      <div class="buttons"><button class="main">{{ t('createProject') }}</button><button type="button" class="quiet" @click="dialog?.close()">{{ t('cancel') }}</button></div>
    </form>
  </dialog>
</template>
