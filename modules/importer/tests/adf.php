<?php

declare(strict_types=1);

// Texts of Jira in Markdown: php modules/importer/tests/adf.php

namespace Vatra\Importer;

require dirname(__DIR__).'/src/Adf.php';

$t = static fn (string $text, array ...$marks): array => ['type' => 'text', 'text' => $text] + ([] === $marks ? [] : ['marks' => $marks]);
$n = static fn (string $type, array $content = [], array $attrs = []): array => ['type' => $type, 'content' => $content] + ([] === $attrs ? [] : ['attrs' => $attrs]);
$p = static fn (array ...$inline): array => $n('paragraph', $inline);
$strong = ['type' => 'strong'];
$em = ['type' => 'em'];
$link = static fn (string $to): array => ['type' => 'link', 'attrs' => ['href' => $to]];

$cases = [
    'marks, and spaces that stick to them' => [[$p($t('Pay '), $t('now ', $strong), $t('or '), $t('later', $strong, $em), $t(', '), $t('never', ['type' => 'strike']), $t(' `x`'))], 'Pay **now** or ***later***, ~~never~~ \\`x\\`'],
    'bold pieces side by side' => [[$p($t('one', $strong), $t('two', $strong))], '**onetwo**'],
    'code keeps every sign' => [[$p($t('a_*b*', ['type' => 'code']), $t(' and '), $t('`', ['type' => 'code']))], '`a_*b*` and `` ` ``'],
    'links' => [[$p($t('docs', $link('https://e.com/a (b)')), $t(' '), $t('https://e.com/x', $link('https://e.com/x')), $t(' '), $t('bad', $link('javascript:alert(1)')), $t(' '), ['type' => 'inlineCard', 'attrs' => ['url' => 'https://e.com/card']])], '[docs](https://e.com/a%20%28b%29) https://e.com/x bad https://e.com/card'],
    'a link that is only written' => [[$p($t('[click](https://evil.example)'))], '[click\\](https://evil.example)'],
    'lines that only look like something' => [[$p($t('- minus'), ['type' => 'hardBreak'], $t('# number')), $p($t('> more'))], "\\- minus\n\\# number\n\n\\> more"],
    'lists in lists' => [[$n('bulletList', [$n('listItem', [$p($t('one')), $n('orderedList', [$n('listItem', [$p($t('a'))]), $n('listItem', [$p($t('b'))])], ['order' => 3])]), $n('listItem', [$p($t('two'))])])], "- one\n  3. a\n  4. b\n- two"],
    'boxes and decisions' => [[$n('taskList', [$n('taskItem', [$t('done')], ['state' => 'DONE']), $n('taskList', [$n('taskItem', [$t('inside')], ['state' => 'TODO'])])]), $n('decisionList', [$n('decisionItem', [$t('SQLite')], ['state' => 'DECIDED'])])], "- [x] done\n  - [ ] inside\n\n- SQLite"],
    'a table' => [[$n('table', [$n('tableRow', [$n('tableHeader', [$p($t('A|B'))]), $n('tableHeader', [$p($t('C'))])]), $n('tableRow', [$n('tableCell', [$p($t('1')), $p($t('2'))])])])], "| A\\|B | C |\n| --- | --- |\n| 1 2 |  |"],
    'code, quotes and panels' => [[$n('codeBlock', [$t("if (a) {\n  b();\n}")], ['language' => 'js']), $n('panel', [$p($t('Careful')), $p($t('Really'))], ['panelType' => 'warning']), $n('rule')], "```js\nif (a) {\n  b();\n}\n```\n\n> Careful\n> \n> Really\n\n---"],
    'people, dates, faces and files' => [[$p(['type' => 'mention', 'attrs' => ['text' => '@Rita']], $t(' till '), ['type' => 'date', 'attrs' => ['timestamp' => '1735689600000']], $t(' '), ['type' => 'emoji', 'attrs' => ['shortName' => ':fire:', 'text' => '🔥']], $t(' '), ['type' => 'status', 'attrs' => ['text' => 'READY']]), $n('mediaSingle', [['type' => 'media', 'attrs' => ['id' => 'x', 'type' => 'file', 'alt' => 'a.png']]]), $n('mediaGroup', [['type' => 'media', 'attrs' => ['id' => 'y']]])], "@Rita till 2025-01-01 🔥 READY\n\n[a.png](https://e.com/a.png)\n\n(file)"],
    'something new keeps its words' => [[$n('hologram', [$p($t('still here'))])], 'still here'],
];
foreach ($cases as $what => [$content, $expected]) {
    $adf = new Adf(['a.png' => 'https://e.com/a.png']);
    $actual = $adf->markdown(['type' => 'doc', 'content' => $content]);
    if ($expected !== $actual) {
        fwrite(\STDERR, "FAILED: $what\nexpected\n$expected\nactual\n$actual\n");
        exit(1);
    }
}
if (['hologram'] !== $adf->unknown()) {
    exit("FAILED: what is unknown is reported\n");
}
if (isset($argv[1])) {
    // Everything together, to be looked at.
    echo implode("\n\n", array_map(static fn (array $c): string => $c[1], $cases));
}
echo isset($argv[1]) ? '' : 'OK, '.\count($cases)." texts\n";
