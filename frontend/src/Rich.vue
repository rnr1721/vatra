<script setup lang="ts">
import { computed } from 'vue'
import { type Page, type Task, get } from './api'
import { complain, openTask, state } from './store'

/** A text where addresses and keys of tasks can be clicked. Built from parts, so what someone has written never becomes a page. */
const props = defineProps<{ text: string }>()
type Part = { kind: 'text' | 'link' | 'task'; text: string }

const parts = computed<Part[]>(() => {
  const found: Part[] = []
  let at = 0
  for (const match of props.text.matchAll(/https?:\/\/[^\s<>"«»]+|(?<![\p{L}\d_-])[A-Z][A-Z0-9]{1,9}-[1-9]\d*(?![\p{L}\d_-])/gu)) {
    const isLink = match[0].startsWith('http')
    // A full stop after an address belongs to the sentence.
    const text = isLink ? match[0].replace(/[.,;:!?)\]]+$/, '') : match[0]
    if (!isLink && !state.projects.some((p) => p.key === text.split('-')[0])) continue
    found.push({ kind: 'text', text: props.text.slice(at, match.index) }, { kind: isLink ? 'link' : 'task', text })
    at = match.index + text.length
  }
  return [...found, { kind: 'text', text: props.text.slice(at) }]
})

async function open(key: string): Promise<void> {
  const [name, number] = key.split('-')
  // The same key may exist in another workspace, the open project is nearer.
  const project = (state.project?.key === name ? state.project : null) ?? state.projects.find((p) => p.key === name)
  if (!project) return
  try {
    const task = (await get<Page<Task>>(`/projects/${project.id}/tasks?number=${number}`)).items[0]
    if (task) openTask(task.id, project.id)
  } catch (error) {
    complain(error)
  }
}
</script>

<template>
  <template v-for="(part, i) in parts" :key="i"><a v-if="part.kind === 'link'" :href="part.text" target="_blank" rel="noopener noreferrer">{{ part.text }}</a><button v-else-if="part.kind === 'task'" type="button" class="ref" @click="open(part.text)">{{ part.text }}</button><template v-else>{{ part.text }}</template></template>
</template>
