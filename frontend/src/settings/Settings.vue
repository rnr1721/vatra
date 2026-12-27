<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { t } from '../i18n'
import { can, complain, route, state } from '../store'
import Fields from './Fields.vue'
import History from './History.vue'
import People from './People.vue'
import ProjectInfo from './ProjectInfo.vue'
import Roles from './Roles.vue'
import Rules from './Rules.vue'
import Statuses from './Statuses.vue'
import { readSettings, settings } from './store'

const pages = {
  people: { view: People, needs: 'members.manage', name: 'people' },
  roles: { view: Roles, needs: 'roles.manage', name: 'roles' },
  rules: { view: Rules, needs: 'rules.manage', name: 'rules' },
  statuses: { view: Statuses, needs: 'workflow.manage', name: 'statuses' },
  fields: { view: Fields, needs: 'workflow.manage', name: 'fields' },
  project: { view: ProjectInfo, needs: 'project.manage', name: 'project' },
  history: { view: History, needs: null, name: 'history' },
} as const
const page = computed(() => pages[route.value.settings as keyof typeof pages] ?? pages.people)
const read = (): void => { readSettings().catch(complain) }
onMounted(read)
// Two sources, not one list of both: a new list is always different, and reading would never stop.
watch([() => state.project?.id, () => state.project?.last_event], read)
</script>

<template>
  <main class="settings">
    <div class="narrow">
      <a class="back" :href="'#/' + state.project!.id">{{ t('backToBoard') }}</a>
      <h1>{{ state.project!.name }}</h1>
      <nav class="views" :aria-label="t('settings')">
        <a v-for="(item, key) in pages" :key="key" :href="`#/${state.project!.id}/settings/${key}`" :aria-current="item === page ? 'page' : undefined">{{ t(item.name) }}</a>
      </nav>
      <template v-if="settings.of === state.project!.id">
        <p v-if="page.needs && !can(page.needs)" class="hint">{{ t('onlyLook', { what: t(`can.${page.needs}`) }) }}</p>
        <component :is="page.view" :key="page.name" :may="page.needs === null || can(page.needs)" />
      </template>
    </div>
  </main>
</template>
