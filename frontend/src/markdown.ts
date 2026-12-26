/**
 * The part of Markdown that people and models really write in a tracker. The result is a tree and never HTML,
 * so whatever someone has written stays a text. Whatever is not understood is shown as it was written.
 *
 * Texts are up to 100,000 characters and come from anyone, so every step looks only a limited way ahead.
 */
export type Inline =
  | { kind: 'text' | 'code' | 'task'; text: string }
  | { kind: 'link'; href: string; inside: Inline[] }
  | { kind: 'strong' | 'em' | 'del'; inside: Inline[] }
export type Block =
  | { kind: 'paragraph'; inside: Inline[] }
  | { kind: 'heading'; level: number; inside: Inline[] }
  | { kind: 'code'; text: string }
  | { kind: 'quote'; blocks: Block[] }
  | { kind: 'list'; start: number | null; items: { checked: boolean | null; blocks: Block[] }[] }
  | { kind: 'table'; head: Inline[][]; rows: Inline[][][] }
  | { kind: 'line' }

const DEEPEST = 6
const NOT_A_WORD_BEFORE = '(?<![\\p{L}\\d_*])'
const NOT_A_WORD_AFTER = '(?![\\p{L}\\d_*])'
// Two underscores are not bold here: __init__ is written more often in a tracker of developers.
const INLINE = new RegExp([
  /\\(?<escaped>[\\`*_~[\]#|>-])/,
  /(?<ticks>`{1,3})(?<code>[^\n]{1,1000}?)(?<!`)\k<ticks>(?!`)/,
  /!?\[(?<title>[^[\]\n]{1,500})\]\((?<href>https?:\/\/[^\s()<>]{1,2000}(?:\([^\s()<>]{0,200}\)[^\s()<>]{0,2000})?)\)/,
  /(?<url>https?:\/\/[^\s<>"«»`]{1,2000})/,
  /\*\*(?=\S)(?<strong>[^\n]{1,1000}?)(?<=\S)\*\*(?!\*)/,
  /~~(?=\S)(?<del>[^\n]{1,1000}?)(?<=\S)~~/,
  new RegExp(`${NOT_A_WORD_BEFORE}\\*(?=[^\\s*])(?<em>[^*\\n]{1,1000}?)(?<=\\S)\\*${NOT_A_WORD_AFTER}`),
  new RegExp(`${NOT_A_WORD_BEFORE}_(?=[^\\s_])(?<em2>[^_\\n]{1,1000}?)(?<=\\S)_${NOT_A_WORD_AFTER}`),
  /(?<![\p{L}\d_-])(?<key>[A-Z][A-Z0-9]{1,9}-[1-9]\d{0,8})(?![\p{L}\d_-])/u,
].map((part) => part.source).join('|'), 'gu')

/** @param isProject whether a word before the number, like WEB in WEB-12, is a project the reader knows */
export function inline(text: string, isProject: (key: string) => boolean, depth = 0): Inline[] {
  const found: Inline[] = []
  const add = (piece: string): void => {
    const last = found.at(-1)
    if (piece === '') return
    if (last?.kind === 'text') last.text += piece
    else found.push({ kind: 'text', text: piece })
  }
  if (depth > DEEPEST) return [{ kind: 'text', text }]
  let at = 0
  for (const match of text.matchAll(INLINE)) {
    const g = match.groups!
    let end = match.index + match[0].length
    add(text.slice(at, match.index))
    if (g.escaped) add(g.escaped)
    else if (g.code) found.push({ kind: 'code', text: g.code.length > 2 ? g.code.replace(/^ (.*) $/, '$1') : g.code })
    else if (g.href) found.push({ kind: 'link', href: g.href, inside: inline(g.title!, () => false, depth + 1).map((p) => (p.kind === 'link' ? { kind: 'text', text: p.href } : p)) })
    else if (g.url) {
      // A full stop after an address belongs to the sentence, and so does a bracket that was opened before it.
      let href = g.url.replace(/[.,;:!?*_~\]]+$/, '')
      if (href.endsWith(')') && !href.includes('(')) href = href.replace(/[).,;:!?]+$/, '')
      found.push({ kind: 'link', href, inside: [{ kind: 'text', text: href }] })
      add(g.url.slice(href.length))
    } else if (g.key) {
      if (isProject(g.key.split('-')[0]!)) found.push({ kind: 'task', text: g.key })
      else add(g.key)
    } else {
      const inside = g.strong ?? g.del ?? g.em ?? g.em2 ?? ''
      found.push({ kind: g.del ? 'del' : g.em ?? g.em2 ? 'em' : 'strong', inside: inline(inside, isProject, depth + 1) })
    }
    at = end
  }
  add(text.slice(at))
  return found
}

const FENCE = /^ {0,3}(`{3,}|~{3,})[^`]*$/
const HEADING = /^ {0,3}(#{1,6})\s+(.*?)\s*#*$/
const LINE = /^ {0,3}(?:-{3,}|\*{3,}|_{3,})\s*$/
const QUOTE = /^ {0,3}> ?/
const ITEM = /^( *)([-*+•]|\d{1,9}[.)])( +)(?=\S)/
const RULER = /^ *\|? *:?-+:? *(?:\| *:?-+:? *)*\|? *$/
const indentOf = (line: string): number => /^ */.exec(line)![0].length

export function blocks(text: string, isProject: (key: string) => boolean, depth = 0): Block[] {
  const lines = text.replace(/\r\n?/g, '\n').replace(/\t/g, '    ').split('\n')
  const words = (line: string): Inline[] => inline(line, isProject)
  if (depth > DEEPEST) return [{ kind: 'paragraph', inside: words(text) }]
  const found: Block[] = []
  let i = 0
  const isTable = (n: number): boolean => lines[n]!.includes('|') && n + 1 < lines.length && lines[n + 1]!.includes('|') && lines[n + 1]!.length < 1000 && RULER.test(lines[n + 1]!)
  const starts = (n: number): boolean => [FENCE, HEADING, LINE, QUOTE, ITEM].some((r) => r.test(lines[n]!)) || isTable(n)

  while (i < lines.length) {
    const line = lines[i]!
    if (line.trim() === '') {
      i++
    } else if (FENCE.test(line)) {
      const fence = FENCE.exec(line)![1]!
      const inside: string[] = []
      for (i++; i < lines.length && !(lines[i]!.trim().startsWith(fence) && FENCE.test(lines[i]!)); i++) inside.push(lines[i]!)
      i++
      found.push({ kind: 'code', text: inside.join('\n') })
    } else if (HEADING.test(line)) {
      const [, marks, title] = HEADING.exec(line)!
      found.push({ kind: 'heading', level: marks!.length, inside: words(title!) })
      i++
    } else if (LINE.test(line)) {
      found.push({ kind: 'line' })
      i++
    } else if (QUOTE.test(line)) {
      const inside: string[] = []
      for (; i < lines.length && QUOTE.test(lines[i]!); i++) inside.push(lines[i]!.replace(QUOTE, ''))
      found.push({ kind: 'quote', blocks: blocks(inside.join('\n'), isProject, depth + 1) })
    } else if (ITEM.test(line)) {
      const [, , mark] = ITEM.exec(line)!
      const own = indentOf(line)
      const isOrdered = /\d/.test(mark!)
      const list: Extract<Block, { kind: 'list' }> = { kind: 'list', start: isOrdered ? parseInt(mark!) : null, items: [] }
      while (i < lines.length) {
        const item = ITEM.exec(lines[i]!)
        if (!item || item[1]!.length > own + 1 || item[1]!.length < own || /\d/.test(item[2]!) !== isOrdered) break
        let first = lines[i]!.slice(item[0].length)
        const box = /^\[([ xX])\]\s+/.exec(first)
        if (box) first = first.slice(box[0].length)
        const inside = [first]
        // What is written further to the right belongs to this item, blank lines between too.
        for (i++; i < lines.length; i++) {
          if (lines[i]!.trim() !== '') {
            if (indentOf(lines[i]!) <= own + 1) break
            inside.push(lines[i]!.slice(Math.min(indentOf(lines[i]!), own + item[2]!.length + 1)))
          } else if (i + 1 < lines.length && lines[i + 1]!.trim() !== '' && indentOf(lines[i + 1]!) > own + 1) {
            inside.push('')
          } else {
            break
          }
        }
        list.items.push({ checked: box ? box[1] !== ' ' : null, blocks: blocks(inside.join('\n'), isProject, depth + 1) })
        if (lines[i]?.trim() === '' && ITEM.test(lines[i + 1] ?? '')) i++
      }
      found.push(list)
    } else if (isTable(i)) {
      const cells = (row: string): Inline[][] => row.trim().replace(/^\||(?<!\\)\|$/g, '').split(/(?<!\\)\|/).map((cell) => words(cell.trim()))
      const head = cells(line)
      const rows: Inline[][][] = []
      for (i += 2; i < lines.length && lines[i]!.includes('|'); i++) rows.push(cells(lines[i]!).slice(0, head.length))
      found.push({ kind: 'table', head, rows })
    } else {
      const inside = [line]
      for (i++; i < lines.length && lines[i]!.trim() !== '' && !starts(i); i++) inside.push(lines[i]!)
      found.push({ kind: 'paragraph', inside: words(inside.join('\n').trim()) })
    }
  }
  return found
}
