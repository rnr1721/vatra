<script setup lang="ts">
import { ref, watch } from 'vue'
import { type Invited, post } from './api'
import { t } from './i18n'

/** Who calls and where, before anything is accepted. An invitation that no longer works says so when it is used. */
const props = defineProps<{ code: string }>()
const found = ref<Invited | null>(null)
watch(() => props.code, async (code) => {
  found.value = null
  if (!code.trim().startsWith('vatra_invite_')) return
  try {
    const answer = await post<Invited>('/invitations/look', { code: code.trim() })
    if (props.code === code) found.value = answer
  } catch { /* The button below will explain. */ }
}, { immediate: true })
</script>

<template>
  <div v-if="found" class="invited">
    <p class="name">{{ t('invitesYou', { who: found.invited_by.name, where: found.project?.name ?? found.workspace.name }) }}</p>
    <p v-if="found.project?.description" class="why">{{ found.project.description }}</p>
    <p v-if="found.roles.length > 0" class="hint">{{ t('withRole', { role: found.roles.join(', ') }) }}</p>
  </div>
</template>
