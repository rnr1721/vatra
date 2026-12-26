import { type FunctionalComponent, type VNode, type VNodeChild, h } from 'vue'
import { type Page, type Task, get } from './api'
import { type Block, type Inline, blocks, inline } from './markdown'
import { complain, openTask, state } from './store'

/**
 * A text of a participant: with Markdown, and with keys of tasks that can be clicked.
 * It is built from nodes and never from HTML, so what someone has written cannot become a page.
 */
export const Rich: FunctionalComponent<{ text: string }> = ({ text }) => words(inline(text, isProject))

/** The same for long texts, with paragraphs, lists, code and tables. */
export const RichPage: FunctionalComponent<{ text: string }> = ({ text }) => h('div', { class: 'rich' }, page(blocks(text, isProject)))
Rich.props = RichPage.props = ['text']

const isProject = (key: string): boolean => state.projects.some((p) => p.key === key)

function words(parts: Inline[]): VNodeChild[] {
  return parts.map((part) => {
    switch (part.kind) {
      case 'text': return part.text
      case 'code': return h('code', part.text)
      case 'task': return h('button', { type: 'button', class: 'ref', onClick: () => open(part.text) }, part.text)
      case 'link': return h('a', { href: part.href, title: part.href, target: '_blank', rel: 'noopener noreferrer' }, words(part.inside))
      default: return h(part.kind, words(part.inside))
    }
  })
}

function page(list: Block[]): VNode[] {
  return list.map((block) => {
    switch (block.kind) {
      case 'paragraph': return h('p', words(block.inside))
      // The page around has its own title and sections, so headings of a text begin below them.
      case 'heading': return h('h' + Math.min(6, block.level + 2), words(block.inside))
      case 'code': return h('pre', { tabindex: 0 }, h('code', block.text))
      case 'quote': return h('blockquote', page(block.blocks))
      case 'line': return h('hr')
      case 'table': return h('div', { class: 'scroll', tabindex: 0 }, h('table', [
        h('thead', h('tr', block.head.map((cell) => h('th', words(cell))))),
        h('tbody', block.rows.map((row) => h('tr', row.map((cell) => h('td', words(cell)))))),
      ]))
      case 'list': return h(block.start === null ? 'ul' : 'ol', { start: block.start ?? undefined }, block.items.map((item) => h('li', { class: item.checked === null ? undefined : 'box' }, [
        item.checked === null ? null : h('input', { type: 'checkbox', checked: item.checked, disabled: true }),
        h('div', page(item.blocks)),
      ])))
    }
  })
}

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
