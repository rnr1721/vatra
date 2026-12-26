<script setup lang="ts">
import type { InboxItem } from './api'
import Answer from './Answer.vue'
import Changes from './Changes.vue'
import { Rich } from './Rich'
import { moment, t, tOr } from './i18n'
import { markRead, news, openTask, state, waiting } from './store'

function sentence(item: InboxItem): string {
  const isNo = item.event.action.endsWith('.rejected')
  const reason = isNo ? item.reason.replace('_answered', '_rejected') : item.reason
  return tOr('reason.' + reason, 'reason.other', { who: item.event.actor.name })
}
function words(item: InboxItem): string {
  const { note, changes } = item.event
  return note ?? String(changes.body?.to ?? changes.what?.to ?? '')
}
function look(item: InboxItem): void {
  if (item.task) openTask(item.task.id, item.project.id)
}
</script>

<template>
  <aside class="word">
    <section class="fireside" :class="{ lit: waiting > 0 }">
      <h2>{{ t('yourWord') }}<b v-if="waiting > 0">{{ waiting }}</b></h2>
      <p v-if="waiting === 0" class="hint">{{ t('nothingWaits') }}</p>
      <article v-for="approval in state.approvals" :key="approval.id">
        <p>{{ t('asksToChange', { who: approval.requested_by.name }) }}</p>
        <button class="link" @click="openTask(approval.task.id, approval.project_id)"><span class="key">{{ approval.task.key }}</span> {{ approval.task.title }}</button>
        <Changes :changes="approval.changes" />
        <blockquote v-if="approval.note"><Rich :text="approval.note" /></blockquote>
        <Answer :path="'/approvals/' + approval.id" yes="approve" :who="approval.requested_by.name" />
      </article>
      <article v-for="decision in state.decisions" :key="decision.id">
        <p>{{ t('proposesDecision', { who: decision.proposed_by.name }) }}</p>
        <button v-if="decision.task" class="link" @click="openTask(decision.task.id, decision.project_id)"><span class="key">{{ decision.task.key }}</span> {{ decision.task.title }}</button>
        <p class="what">{{ decision.what }}</p>
        <p class="why"><Rich :text="t('because', { why: decision.why })" /></p>
        <Answer :path="'/decisions/' + decision.id" yes="accept" :who="decision.proposed_by.name" />
      </article>
    </section>

    <section class="news">
      <h2>{{ t('news') }}</h2>
      <p v-if="news.length === 0" class="hint">{{ t('noNews') }}</p>
      <ul>
        <li v-for="item in news" :key="item.id">
          <component :is="item.task ? 'button' : 'div'" class="item" @click="look(item)">
            <span class="said">{{ sentence(item) }}</span>
            <span v-if="item.task" class="about"><span class="key">{{ item.task.key }}</span> {{ item.task.title }}</span>
            <span v-else class="about">{{ item.project.key }}</span>
            <span v-if="words(item)" class="words">{{ words(item) }}</span>
          </component>
          <div class="after"><time :datetime="item.event.created_at">{{ moment(item.event.created_at) }}</time><button class="quiet" @click="markRead([item.id])">{{ t('markRead') }}</button></div>
        </li>
      </ul>
      <button v-if="news.length > 1" class="plain" @click="markRead(news.map((i) => i.id))">{{ t('markAllRead') }}</button>
    </section>
  </aside>
</template>
