<script setup lang="ts">
import { nextTick, ref } from 'vue'
import type { Status, Task } from './api'
import Rich from './Rich.vue'
import { day, t } from './i18n'
import { can, changeTask, closeTask, complain, createTask, loadMoreDone, openTask, route, state, tasksOf } from './store'

const title = ref('')
const addingTo = ref<string | null>(null)
const field = ref<HTMLInputElement[]>()
const dragged = ref<Task | null>(null)
const over = ref<string | null>(null)

const today = new Date().toLocaleDateString('sv') // 2026-12-31 in local time
const due = (task: Task): string | null => (typeof task.fields.due_date === 'string' ? task.fields.due_date : null)
const isLate = (task: Task): boolean => task.status.class !== 'done' && due(task) !== null && due(task)! < today
/** Words that help to choose at a glance. The rest is in the task itself. */
const marks = (task: Task): string[] => state.fields
  .filter((f) => f.type === 'choice' || f.type === 'tags')
  .flatMap((f) => task.fields[f.key] ?? []).map(String)
const isWaiting = (task: Task): boolean => state.pending.some((a) => a.task.id === task.id)
const isWaitingForMe = (task: Task): boolean => state.approvals.some((a) => a.task.id === task.id)

async function startAdding(status: Status): Promise<void> {
  addingTo.value = status.id
  await nextTick()
  field.value?.[0]?.focus()
}
async function add(status: Status): Promise<void> {
  const wanted = title.value.trim()
  if (wanted === '') return
  if (await createTask({ title: wanted, status_id: status.id })) title.value = ''
}
/** A click beside the tasks closes the open one. */
function leave(event: MouseEvent): void {
  if (route.value.task && !(event.target as HTMLElement).closest('a, button, input, form')) closeTask()
}
async function drop(status: Status): Promise<void> {
  const task = dragged.value
  dragged.value = over.value = null
  if (task && task.status.id !== status.id) await changeTask(task.id, { status_id: status.id })
}
</script>

<template>
  <main class="board" @click="leave">
    <header>
      <h1>{{ state.project!.name }}</h1>
      <p v-if="state.project!.description" class="about"><Rich :text="state.project!.description" /></p>
    </header>
    <section v-if="state.tasks.size === 0 && can('tasks.create')" class="first">
      <h2>{{ t('firstTask') }}</h2>
      <form class="inline" @submit.prevent="add(state.statuses[0]!)"><input v-model="title" :placeholder="t('taskTitle')" :aria-label="t('taskTitle')" maxlength="255"><button class="main" :disabled="title.trim() === ''">{{ t('add') }}</button></form>
      <p class="hint">{{ t('firstTaskNext') }} <a :href="`#/${state.project!.id}/settings/people`">{{ t('firstTaskInvite') }}</a></p>
    </section>
    <div class="columns">
      <section
        v-for="status in state.statuses" :key="status.id" :class="{ over: over === status.id && dragged?.status.id !== status.id }"
        @dragover.prevent="over = status.id" @dragleave.self="over = null" @drop.prevent="drop(status)"
      >
        <h2><svg class="stage" viewBox="0 0 16 16" :data-class="status.class" aria-hidden="true"><circle cx="8" cy="8" r="6" /><path d="M8 2a6 6 0 0 1 0 12z" /></svg>{{ status.name }}<span class="count">{{ tasksOf(status).length }}{{ status.class === 'done' && state.moreDone ? '+' : '' }}</span></h2>
        <form v-if="addingTo === status.id" class="adding" @submit.prevent="add(status)">
          <label><span class="hidden">{{ t('taskTitle') }}</span><input ref="field" v-model="title" :placeholder="t('taskTitle')" maxlength="255" @keydown.esc="addingTo = null"></label>
          <div class="buttons"><button class="main" :disabled="title.trim() === ''">{{ t('add') }}</button><button type="button" class="quiet" @click="addingTo = null">{{ t('cancel') }}</button></div>
        </form>
        <button v-else-if="status.class !== 'done' && can('tasks.create')" class="quiet wide new" @click="startAdding(status)">{{ t('newTask') }}</button>
        <ul>
          <li v-for="task in tasksOf(status)" :key="task.id">
            <a
              :href="`#/${state.project!.id}/${task.id}`" class="task" :class="{ open: route.task === task.id }"
              :draggable="can('tasks.change')" @dragstart="dragged = task" @dragend="dragged = over = null" @click.prevent="openTask(task.id)"
            >
              <span class="title">{{ task.title }}</span>
              <span class="facts">
                <span class="key">{{ task.key }}</span>
                <span v-if="task.assignee" class="who">{{ task.assignee.name }}</span>
                <span v-if="due(task)" :class="{ late: isLate(task) }">{{ t(isLate(task) ? 'overdue' : 'dueOn', { date: day(due(task)!) }) }}</span>
                <span v-for="mark in marks(task)" :key="mark">{{ mark }}</span>
              </span>
              <span v-if="isWaiting(task)" class="asking" :class="{ lit: isWaitingForMe(task) }">{{ t('waitsApproval') }}</span>
            </a>
          </li>
        </ul>
        <p v-if="tasksOf(status).length === 0 && state.tasks.size > 0" class="hint">{{ t('emptyColumn') }}</p>
        <button v-if="status.class === 'done' && state.moreDone" class="quiet wide" @click="loadMoreDone().catch(complain)">{{ t('showMore') }}</button>
      </section>
    </div>
  </main>
</template>
