<script setup lang="ts">
import { onMounted, onUnmounted, ref, shallowReactive, watch } from 'vue'
import { type Attachment, get, getFile, post, request } from './api'
import { language, moment, t } from './i18n'
import Sure from './settings/Sure.vue'
import { can, complain, say, state } from './store'

const props = defineProps<{ task: string; files: Attachment[] }>()
const emit = defineEmits<{ change: [] }>()
const chooser = ref<HTMLInputElement>()
const isOver = ref(false)
/** Names of files that are on their way. */
const going = ref<string[]>([])
/** Only kinds that a browser draws and never runs. Whatever a file says about itself, it can only become a picture here. */
const DRAWN = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif']
const DRAWN_AT_MOST = 8 * 1024 * 1024
const pictures = shallowReactive(new Map<string, string>())
let isGone = false

const isPicture = (file: Attachment): boolean => DRAWN.includes(file.media_type) && file.size <= DRAWN_AT_MOST
const mayRemove = (file: Attachment): boolean => can('project.manage') || (file.added_by.id === state.me!.id && can('tasks.comment'))

async function draw(): Promise<void> {
  for (const file of props.files.filter((f) => isPicture(f) && !pictures.has(f.id))) {
    pictures.set(file.id, '')
    try {
      const blob = await getFile(file.id)
      if (isGone) return
      pictures.set(file.id, URL.createObjectURL(new Blob([blob], { type: file.media_type })))
    } catch {
      // The name is still there, and an attempt to save it will say what is wrong.
    }
  }
}
watch(() => props.files.map((f) => f.id).join(), draw)

let most: number | null = null
async function attach(files: Iterable<File>): Promise<void> {
  for (const file of files) {
    going.value.push(file.name)
    try {
      most ??= (await get<{ limits: { file_bytes: number } }>('')).limits.file_bytes
      if (file.size > most) say(t('fileTooLarge', { name: file.name, size: size(most) }), true)
      else await post(`/tasks/${props.task}/attachments?name=${encodeURIComponent(file.name)}`, file)
    } catch (error) {
      complain(error)
    } finally {
      going.value.splice(going.value.indexOf(file.name), 1)
    }
  }
  emit('change')
}
function choose(event: Event): void {
  const input = event.target as HTMLInputElement
  void attach([...input.files ?? []])
  input.value = ''
}
function drop(event: DragEvent): void {
  isOver.value = false
  if (can('tasks.comment')) void attach([...event.dataTransfer?.files ?? []])
}
/** A picture of the screen comes from the clipboard as "image.png", every time the same. */
function paste(event: ClipboardEvent): void {
  const files = [...event.clipboardData?.files ?? []]
  // Cells of a table come as a text and as a picture of it, and then the text is meant.
  if (files.length === 0 || event.clipboardData?.getData('text/plain') || !can('tasks.comment')) return
  event.preventDefault()
  const now = new Date().toLocaleString('sv').replaceAll(':', '-')
  void attach(files.map((f) => (f.name === 'image.png' ? new File([f], `${now}.png`, { type: f.type }) : f)))
}
async function save(file: Attachment): Promise<void> {
  try {
    const url = URL.createObjectURL(new Blob([await getFile(file.id)], { type: 'application/octet-stream' }))
    Object.assign(document.createElement('a'), { href: url, download: file.name }).click()
    setTimeout(() => URL.revokeObjectURL(url), 60000)
  } catch (error) {
    complain(error)
  }
}
async function remove(file: Attachment): Promise<void> {
  try {
    await request('DELETE', '/attachments/' + file.id)
  } catch (error) {
    complain(error)
  }
  emit('change')
}
function size(bytes: number): string {
  const [value, unit] = bytes < 1024 * 1024 ? [Math.max(1, Math.round(bytes / 1024)), t('kilobytes')] : [Math.round(bytes / 1024 / 102.4) / 10, t('megabytes')]
  return value.toLocaleString(language.value) + ' ' + unit
}
onMounted(() => {
  document.addEventListener('paste', paste)
  void draw()
})
onUnmounted(() => {
  isGone = true
  document.removeEventListener('paste', paste)
  pictures.forEach((url) => URL.revokeObjectURL(url))
})
</script>

<template>
  <section v-if="files.length > 0 || can('tasks.comment')" class="files" :class="{ over: isOver }" @dragover.prevent="isOver = can('tasks.comment')" @dragleave.self="isOver = false" @drop.prevent="drop">
    <h2>{{ t('files') }}</h2>
    <ul>
      <li v-for="file in files" :key="file.id">
        <button v-if="pictures.get(file.id)" class="picture" :aria-label="t('saveFile', { name: file.name })" @click="save(file)"><img :src="pictures.get(file.id)" :alt="file.name"></button>
        <p><button class="link" :title="t('saveFile', { name: file.name })" @click="save(file)">{{ file.name }}</button> <span class="hint">{{ size(file.size) }}, {{ file.added_by.name }}, {{ moment(file.created_at) }}</span></p>
        <Sure v-if="mayRemove(file)" :label="t('remove')" :about="t('removeFile', { name: file.name })" :question="t('removeFileSure', { name: file.name })" @yes="remove(file)" />
      </li>
      <li v-for="name in going" :key="name" class="hint">{{ t('fileGoes', { name }) }}</li>
    </ul>
    <template v-if="can('tasks.comment')">
      <input ref="chooser" type="file" multiple hidden @change="choose">
      <button class="quiet" @click="chooser?.click()">{{ t('attach') }}</button> <span class="hint wide-only">{{ t('attachHint') }}</span>
    </template>
  </section>
</template>
