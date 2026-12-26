<script setup lang="ts">
import { ref } from 'vue'
import type { Rule } from '../api'
import { t } from '../i18n'
import { state } from '../store'
import RuleForm from './RuleForm.vue'
import Sure from './Sure.vue'
import { conditions } from './describe'
import { applyHere, roleName, settings } from './store'

defineProps<{ may: boolean }>()
const editing = ref<string | null>(null)
const NEW = 'new'
const isStuck = (rule: Rule): boolean => rule.approver_role_id !== null && !state.members.some((m) => m.role_ids.includes(rule.approver_role_id!))
</script>

<template>
  <p class="hint lead">{{ t('rulesHint') }}</p>
  <p v-if="settings.rules.length === 0">{{ t('noRules') }}</p>
  <ul class="rows">
    <li v-for="rule in settings.rules" :key="rule.id" :data-name="rule.name">
      <RuleForm v-if="editing === rule.id" :rule="rule" @close="editing = null" />
      <template v-else>
        <p class="name">{{ rule.name }}</p>
        <dl class="facts-list">
          <dt>{{ t('ruleWhen') }}</dt><dd>{{ conditions(rule) }}</dd>
          <dt>{{ t('ruleWho') }}</dt><dd>{{ rule.by_role_ids.map(roleName).join(', ') || t('everyone') }}</dd>
          <dt>{{ t('ruleThen') }}</dt><dd>{{ rule.effect === 'deny' ? t('notAllowed') : t('approvalOf', { role: roleName(rule.approver_role_id!) }) }}<template v-if="rule.own_approval">. {{ t('ownApproval') }}</template></dd>
        </dl>
        <p v-if="isStuck(rule)" class="problem">{{ t('nobodyHasRole', { role: roleName(rule.approver_role_id!) }) }}</p>
        <div v-if="may" class="acts">
          <button class="quiet" @click="editing = rule.id">{{ t('edit') }}</button>
          <Sure :label="t('delete')" :question="t('deleteRuleSure')" @yes="applyHere('DELETE', '/rules/' + rule.id)" />
        </div>
      </template>
    </li>
  </ul>
  <RuleForm v-if="editing === NEW" @close="editing = null" />
  <button v-else-if="may" class="main" @click="editing = NEW">{{ t('newRule') }}</button>
</template>
