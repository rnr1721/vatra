import type { Rule } from '../api'
import { day, t } from '../i18n'
import { state } from '../store'

export const subjects = ['*', 'title', 'description', 'status', 'assignee_id', 'parent_id'] as const

export function subjectName(subject: string): string {
  if (subject.startsWith('fields.')) return state.fields.find((f) => f.key === subject.slice(7))?.name ?? subject.slice(7)
  const names: Record<string, string> = { '*': t('anything'), title: t('title'), description: t('description'), status: t('status'), assignee_id: t('assignee'), parent_id: t('parent') }
  return names[subject] ?? subject
}

/** What makes a rule work, in words. All of it must hold together. */
export function conditions(rule: Pick<Rule, 'becomes' | 'changed'>): string {
  const { status_id, status_class, fields } = rule.becomes
  return [
    ...(status_id ? [t('statusBecomes', { value: state.statuses.find((s) => s.id === status_id)?.name.replace(/.+/, '"$&"') ?? '…' })] : []),
    ...(status_class ? [t('statusBecomes', { value: t('anyStatusOf', { class: t(`class.${status_class}`) }) })] : []),
    ...Object.entries(fields ?? {}).map(([key, value]) => t('fieldBecomes', { field: subjectName('fields.' + key), value: /^\d{4}-\d\d-\d\d$/.test(String(value)) ? day(String(value)) : String(value) })),
    ...(rule.changed.length > 0 ? [t('changes', { what: rule.changed.map(subjectName).join(', ') })] : []),
  ].join(' + ')
}
