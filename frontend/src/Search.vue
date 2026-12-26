<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { type Page, type Task, get } from './api'
import { t } from './i18n'
import { complain, openTask } from './store'

const words = ref('')
const found = ref<Task[] | null>(null)
const hasMore = ref(false)
const chosen = ref(0)
const box = ref<HTMLElement>()
const input = ref<HTMLInputElement>()
const LIMIT = 12

let timer = 0
let turn = 0
watch(words, (value) => {
  clearTimeout(timer)
  const mine = ++turn // An answer to the words before last must not cover the newest one.
  if (value.trim() === '') {
    found.value = null
    return
  }
  timer = window.setTimeout(async () => {
    try {
      const page = await get<Page<Task>>(`/tasks?order=newest&limit=${LIMIT}&search=${encodeURIComponent(value.trim())}`)
      if (mine !== turn) return
      found.value = page.items
      hasMore.value = page.next !== null
      chosen.value = 0
    } catch (error) {
      if (mine === turn) complain(error)
    }
  }, 200)
})

function open(task: Task | undefined): void {
  if (!task) return
  openTask(task.id, task.project_id)
  close()
}
function close(): void {
  words.value = ''
  input.value?.blur()
}
function move(by: number): void {
  const count = found.value?.length ?? 0
  if (count > 0) chosen.value = (chosen.value + by + count) % count
}
/** "/" is where hands look for a search, unless they are typing something else. */
function hotkey(event: KeyboardEvent): void {
  if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || (event.target as HTMLElement).closest('input, textarea, select, dialog')) return
  event.preventDefault()
  input.value?.focus()
}
const outside = (event: MouseEvent): void => { if (found.value && !box.value?.contains(event.target as Node)) close() }
onMounted(() => { document.addEventListener('keydown', hotkey); document.addEventListener('mousedown', outside) })
onUnmounted(() => { document.removeEventListener('keydown', hotkey); document.removeEventListener('mousedown', outside) })
</script>

<template>
  <div ref="box" class="search" role="search">
    <input
      ref="input" v-model="words" type="search" maxlength="200" :placeholder="t('search')" :aria-label="t('search')" role="combobox" aria-controls="found" :aria-expanded="found !== null"
      :aria-activedescendant="found?.length ? 'found-' + chosen : undefined" autocomplete="off"
      @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="open(found?.[chosen])" @keydown.esc.stop="close"
    >
    <div v-if="found" class="found">
      <ul id="found" role="listbox" :aria-label="t('search')">
        <li v-for="(task, i) in found" :id="'found-' + i" :key="task.id" role="option" :aria-selected="i === chosen" @mousemove="chosen = i" @click="open(task)">
          <span class="key">{{ task.key }}</span> <span class="title">{{ task.title }}</span> <span class="hint">{{ task.status.name }}</span>
        </li>
      </ul>
      <p v-if="found.length === 0" class="hint">{{ t('nothingFound') }}</p>
      <p v-else-if="hasMore" class="hint">{{ t('foundMore') }}</p>
    </div>
  </div>
</template>
