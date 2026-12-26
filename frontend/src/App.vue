<script setup lang="ts">
import { computed, onMounted, ref, watch, watchEffect } from 'vue'
import Board from './Board.vue'
import Join from './Join.vue'
import MyAccess from './MyAccess.vue'
import NewProject from './NewProject.vue'
import Settings from './settings/Settings.vue'
import SignIn from './SignIn.vue'
import TaskPanel from './TaskPanel.vue'
import YourWord from './YourWord.vue'
import { type Language, language, languages, setLanguage, t } from './i18n'
import { complain, openProject, route, signOut, start, state, toast, waiting } from './store'

const isCreating = ref(false)
/** Projects are created by managers of a workspace, and by those who may make a workspace of their own. Nobody else should be offered it. */
const mayCreate = computed(() => state.managed.length > 0 || state.me?.can_create_workspaces === true)
/** On a narrow screen only one of the two fits. */
const side = ref<'word' | 'board'>('board')
watch(() => route.value.settings, () => (side.value = 'board'))
/** Among twenty tabs a task is found by its name, and a number says that someone waits. */
watchEffect(() => {
  const task = route.value.task ? state.tasks.get(route.value.task) : undefined
  const what = task ? `${task.key} ${task.title}` : route.value.settings ? `${t('settings')}, ${state.project?.name ?? ''}` : state.project?.name
  document.title = (waiting.value > 0 ? `(${waiting.value}) ` : '') + (what ? `${what} | Vatra` : 'Vatra')
})

async function enter(): Promise<void> {
  try {
    await start()
  } catch (error) {
    complain(error)
  }
}
onMounted(() => { if (state.isSignedIn) void enter() })
</script>

<template>
  <SignIn v-if="!state.isSignedIn" @done="enter" />
  <div v-else-if="state.me" class="app" :data-side="side">
    <header class="top">
      <a class="home" :href="'#/' + (state.project?.id ?? '')" :title="t('backToBoard')" :aria-label="t('backToBoard')" @click="side = 'board'"><svg class="mark" viewBox="0 0 24 26" aria-hidden="true"><path class="flame" d="M12 1c1 5 7 7 7 14a7 7 0 0 1-14 0c0-3 2-5 3-7 1 2 2 3 3 3 1-3 0-6 1-10z" /><path class="log" d="M3 24.5h18" /></svg></a>
      <label v-if="state.project" class="project">
        <span class="hidden">{{ t('project') }}</span>
        <select :value="state.project.id" @change="openProject(($event.target as HTMLSelectElement).value)">
          <option v-for="project in state.projects" :key="project.id" :value="project.id">{{ project.name }}</option>
        </select>
      </label>
      <button v-if="state.project && mayCreate" class="quiet" @click="isCreating = true">{{ t('newProject') }}</button>
      <a v-if="state.project" class="quiet" :href="`#/${state.project.id}/settings/people`">{{ t('settings') }}</a>
      <span class="gap" />
      <label v-if="state.project && !route.settings" class="check"><input v-model="state.onlyMine" type="checkbox"> {{ t('onlyMine') }}</label>
      <label class="language">
        <span class="hidden">{{ t('language') }}</span>
        <select :value="language" @change="setLanguage(($event.target as HTMLSelectElement).value as Language)">
          <option v-for="(name, code) in languages" :key="code" :value="code">{{ name }}</option>
        </select>
      </label>
      <button class="me" :title="t('myAccess')" @click="state.isAccessOpen = true">{{ state.me.name }}</button>
      <button class="quiet" @click="signOut">{{ t('signOut') }}</button>
    </header>

    <nav class="sides">
      <button :aria-pressed="side === 'word'" :class="{ lit: waiting > 0 }" @click="side = 'word'">{{ t('yourWord') }}<b v-if="waiting > 0">{{ waiting }}</b></button>
      <button :aria-pressed="side === 'board'" @click="side = 'board'">{{ state.project?.name ?? t('project') }}</button>
    </nav>

    <YourWord class="left" />
    <Settings v-if="state.project && route.settings" class="right" />
    <Board v-else-if="state.project" class="right" />
    <main v-else-if="!state.isLoading" class="right alone">
      <h1>{{ t('noProjects') }}</h1>
      <p>{{ t(mayCreate ? 'noProjectsHint' : 'noProjectsWait') }}</p>
      <button v-if="mayCreate" class="main" @click="isCreating = true">{{ t('createProject') }}</button>
    </main>

    <TaskPanel v-if="route.task && state.project" :id="route.task" :key="route.task" />
    <Join v-if="route.invitation" />
    <MyAccess v-if="state.isAccessOpen" />
    <NewProject v-if="isCreating" @close="isCreating = false" />
  </div>
  <div class="toasts" role="status">
    <p v-if="state.isOffline && state.isSignedIn" class="toast bad">{{ t('offline') }}</p>
    <p v-if="toast" class="toast" :class="{ bad: toast.isBad }">{{ toast.text }}</p>
  </div>
</template>
