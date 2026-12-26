// The parser alone, without a browser: node tests/markdown.mjs (Node 22.18+ reads TypeScript itself)
import assert from 'node:assert/strict'
import { blocks, inline } from '../src/markdown.ts'

const known = (key) => key === 'WEB'
/** A short note of the tree, so that expectations can be read. */
const i = (parts) => parts.map((p) => (p.kind === 'text' ? p.text : p.kind === 'link' ? `<${p.href}|${i(p.inside)}>` : 'text' in p ? `<${p.kind}:${p.text}>` : `<${p.kind}:${i(p.inside)}>`)).join('')
const b = (list) => list.map((x) => ({
  paragraph: () => `P(${i(x.inside)})`, heading: () => `H${x.level}(${i(x.inside)})`, code: () => `CODE(${x.text})`, quote: () => `Q[${b(x.blocks)}]`, line: () => 'LINE',
  list: () => `${x.start ?? '*'}[${x.items.map((n) => ({ true: '[x]', false: '[ ]', null: '' })[n.checked] + b(n.blocks)).join(';')}]`,
  table: () => `T[${x.head.map(i).join('|')}][${x.rows.map((r) => r.map(i).join('|')).join('/')}]`,
})[x.kind]()).join('')
const line = (text, expected) => assert.equal(i(inline(text, known)), expected, text)
const page = (text, expected) => assert.equal(b(blocks(text, known)), expected, text)

line('**bold** and *it* and ~~no~~ and _i_', '<strong:bold> and <em:it> and <del:no> and <em:i>')
line('**Готово, когда:** *оплата* прошла', '<strong:Готово, когда:> <em:оплата> прошла')
line('**a *b* `c**` d**', '<strong:a <em:b> `c>` d**')
line('`a_b_c` ``x`y`` ` spaced `', '<code:a_b_c> <code:x`y> <code:spaced>')
// What is not Markdown must stay as it was
for (const plain of ['snake_case_name and __init__.py', '2*3*4 = 24', '5 * 3 * 2', 'a ** b', '**', '***', '* ', 'file_name.txt', '[x] y', '[text](javascript:alert(1))', '[a](/b)', '<b>hi</b> &amp;', 'C:\\dir', '100% _', 'NOPE-1', 'xWEB-1', 'WEB-0', 'WEB-12a']) line(plain, plain)
line('See https://a.b/c?d=1, (https://e.f/g) and https://h.i/(j).', 'See <https://a.b/c?d=1|https://a.b/c?d=1>, (<https://e.f/g|https://e.f/g>) and <https://h.i/(j)|https://h.i/(j)>.')
line('[Docs **now**](https://a.b/c_(d)) ![pic](https://a.b/p.png)', '<https://a.b/c_(d)|Docs <strong:now>> <https://a.b/p.png|pic>')
line('[https://good.com](https://bad.com)', '<https://bad.com|https://good.com>')
line('WEB-12 and **WEB-3**, but `WEB-4`', '<task:WEB-12> and <strong:<task:WEB-3>>, but <code:WEB-4>')
line('\\*not\\* \\`it\\`', '*not* `it`')

page('one\ntwo\n\nthree', 'P(one\ntwo)P(three)')
page('# A\n## B ##\n#5 no\n#no', 'H1(A)H2(B)P(#5 no\n#no)')
page('Done when:\n1. a\n2. b\n\nend', 'P(Done when:)1[P(a);P(b)]P(end)')
page('3) x\n4) y', '3[P(x);P(y)]')
page('- a\n  - b\n    - c\n- d\n\n- e', '*[P(a)*[P(b)*[P(c)]];P(d);P(e)]')
page('- [ ] no\n- [x] yes\n- [y] text', '*[[ ]P(no);[x]P(yes);P([y] text)]')
page('1. one\n\n   more\n\n   ```\n   - code\n   ```\n2. two', '1[P(one)P(more)CODE(- code);P(two)]')
page('- a\n1. b', '*[P(a)]1[P(b)]')
page('```php\n$a = **1**;\n\n# no\n```\nafter', 'CODE($a = **1**;\n\n# no)P(after)')
page('```\nnever closed\n- x', 'CODE(never closed\n- x)')
page('> a\n> - b\nc', 'Q[P(a)*[P(b)]]P(c)')
page('a\n---\nb', 'P(a)LINEP(b)')
page('| A | B |\n|---|:-:|\n| 1 | **2** | 3 |\n| x \\| y |\nend', 'T[A|B][1|<strong:2>/x | y]P(end)')
page('a | b\nnot a table', 'P(a | b\nnot a table)')
page('', '')
page('  \n\t\n', '')
page('-', 'P(-)')
page('- ', 'P(-)')
page('a\r\nb', 'P(a\nb)')

// Texts that were made to hang a page
for (const bad of ['*', '**', '**a', '_a ', '`', '`a', '[', '[a](', '~~', '> ', '- ', '  ', '|', '|-', 'https://a(', '\\', 'A1-', '#', '1. ', '***a']) {
  for (const text of [bad.repeat(100000 / bad.length), (bad + '\n').repeat(100000 / (bad.length + 1)), Array.from({ length: 440 }, (_, n) => ' '.repeat(n) + bad).join('\n')]) {
    const from = performance.now()
    blocks(text, known)
    const took = performance.now() - from
    assert.ok(took < 1500, `${JSON.stringify(text.slice(0, 20))} took ${Math.round(took)} ms`)
  }
}
console.log('Markdown is understood.')
