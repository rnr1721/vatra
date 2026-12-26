<script setup lang="ts">
import { ref } from 'vue'
import type { Role } from '../api'
import { isKnown, t } from '../i18n'
import LiveInput from './LiveInput.vue'
import Sure from './Sure.vue'
import { applyHere, settings, settle } from './store'

defineProps<{ may: boolean }>()
const name = ref('')
const now = (id: string): string[] => settings.roles.find((r) => r.id === id)?.permissions ?? []
const words = (permission: { name: string; description: string }): string => (isKnown('can.' + permission.name) ? t(('can.' + permission.name) as 'can.*') : permission.description)

function toggle(event: Event, role: Role, permission: string): void {
  const isWished = (event.target as HTMLInputElement).checked
  const wanted = (): string[] => {
    // "Everything" stands alone. Without it the role keeps all that can be named today.
    if (permission === '*') return isWished ? ['*'] : settings.permissions.map((p) => p.name).filter((p) => p !== '*')
    return [...now(role.id).filter((p) => p !== permission), ...(isWished ? [permission] : [])]
  }
  void settle(event, applyHere('PATCH', '/roles/' + role.id, () => ({ permissions: wanted() })), () => now(role.id).includes(permission))
}
async function add(): Promise<void> {
  if (await applyHere('POST', '/roles', () => ({ name: name.value, permissions: [] }))) name.value = ''
}
</script>

<template>
  <p class="hint lead">{{ t('rolesHint') }}</p>
  <ul class="rows">
    <li v-for="role in settings.roles" :key="role.id" :data-name="role.name">
      <LiveInput :value="role.name" :label="t('roleName')" is-bare is-required :disabled="!may" @change="(name) => applyHere('PATCH', '/roles/' + role.id, () => ({ name }))" />
      <fieldset class="checks tall" :disabled="!may" :aria-label="role.name">
        <template v-for="permission in settings.permissions" :key="permission.name">
          <label v-if="permission.name === '*' || !role.permissions.includes('*')" class="check"><input type="checkbox" :checked="role.permissions.includes(permission.name)" @change="toggle($event, role, permission.name)"> {{ words(permission) }}</label>
        </template>
      </fieldset>
      <Sure v-if="may" :label="t('deleteRole')" :question="t('deleteRoleSure', { name: role.name })" @yes="applyHere('DELETE', '/roles/' + role.id)" />
    </li>
  </ul>
  <form v-if="may" class="adding" @submit.prevent="add">
    <h2>{{ t('newRole') }}</h2>
    <label>{{ t('roleName') }}<input v-model="name" maxlength="120" required></label>
    <button class="main">{{ t('add') }}</button>
  </form>
</template>
