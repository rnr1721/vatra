<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** Turns the Atlassian Document Format into Markdown. What it does not know keeps at least its words. */
final class Adf
{
    private const array KNOWN_CONTAINERS = ['doc', 'layoutSection', 'layoutColumn', 'mediaSingle', 'mediaGroup', 'caption', 'bodiedExtension', 'extensionFrame', 'multiBodiedExtension'];

    /** @var array<string, true> kinds of nodes that were not understood */
    private array $unknown = [];

    /** @param array<string, string> $files name of a file => its address */
    public function __construct(private readonly array $files = [])
    {
    }

    /** @param array<string, mixed>|string|null $document */
    public function markdown(array|string|null $document): string
    {
        return match (true) {
            null === $document => '',
            \is_string($document) => self::escape($document),
            default => trim($this->blocks($document['content'] ?? [])),
        };
    }

    /** @return list<string> */
    public function unknown(): array
    {
        return array_keys($this->unknown);
    }

    /** What people wrote as a plain text must look the same in Markdown, addresses included. */
    public static function escape(string $text): string
    {
        $parts = preg_split('#(https?://\S+)#u', $text, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($parts as $i => $part) {
            if (0 === $i % 2) {
                $parts[$i] = (string) preg_replace(['/[\\\\`*]/', '/~~/', '/(?<![\p{L}\d])_|_(?![\p{L}\d])/u', '/\](?=\()/'], ['\\\\$0', '\\~\\~', '\\_', '\\]'], $part);
            }
        }

        return implode('', $parts);
    }

    /** @param list<array<string, mixed>> $nodes */
    private function blocks(array $nodes): string
    {
        $blocks = [];
        $line = [];
        foreach ($nodes as $node) {
            // Words may stand among blocks without a paragraph of their own.
            if ($this->isInline($node)) {
                $line[] = $node;
                continue;
            }
            if ([] !== $line) {
                $blocks[] = $this->paragraph($line);
                $line = [];
            }
            $blocks[] = $this->block($node);
        }
        if ([] !== $line) {
            $blocks[] = $this->paragraph($line);
        }

        return implode("\n\n", array_filter($blocks, static fn (string $b): bool => '' !== trim($b)));
    }

    /** @param array<string, mixed> $node */
    private function isInline(array $node): bool
    {
        return \in_array($node['type'] ?? '', ['text', 'hardBreak', 'mention', 'emoji', 'inlineCard', 'date', 'status', 'mediaInline', 'inlineExtension', 'placeholder'], true);
    }

    /** @param array<string, mixed> $node */
    private function block(array $node): string
    {
        $content = $node['content'] ?? [];
        $attributes = $node['attrs'] ?? [];

        return match ($node['type'] ?? '') {
            'paragraph' => $this->paragraph($content),
            'heading' => str_repeat('#', max(1, min(6, (int) ($attributes['level'] ?? 1)))).' '.$this->oneLine($content),
            'bulletList' => $this->items($content, static fn (): string => '- '),
            'orderedList' => $this->items($content, static fn (int $i): string => ((int) ($attributes['order'] ?? 1) + $i).'. '),
            'taskList', 'decisionList' => $this->tasks($node),
            'codeBlock' => $this->code($content, (string) ($attributes['language'] ?? '')),
            'blockquote', 'panel' => $this->quote($this->blocks($content)),
            'expand', 'nestedExpand' => ('' === trim($attributes['title'] ?? '') ? '' : '**'.self::escape(trim($attributes['title']))."**\n\n").$this->blocks($content),
            'rule' => '---',
            'table' => $this->table($content),
            'media' => $this->file($attributes),
            'blockCard', 'embedCard' => (string) ($attributes['url'] ?? ''),
            default => $this->other($node),
        };
    }

    /** @param array<string, mixed> $node */
    private function other(array $node): string
    {
        if (!\in_array($node['type'] ?? '', self::KNOWN_CONTAINERS, true)) {
            $this->unknown[$node['type'] ?? '?'] = true;
        }

        return $this->blocks($node['content'] ?? []);
    }

    /** @param list<array<string, mixed>> $nodes */
    private function paragraph(array $nodes): string
    {
        // A line that looks like a list or a heading by chance must stay a line.
        return (string) preg_replace('/^(\s*)(#{1,6}\s|>|[-*]\s)/m', '$1\\\\$2', $this->inline($nodes));
    }

    /** @param list<array<string, mixed>> $nodes */
    private function oneLine(array $nodes): string
    {
        return trim((string) preg_replace('/\s*\n\s*/', ' ', $this->inline($nodes)));
    }

    /** @param list<array<string, mixed>> $nodes */
    private function inline(array $nodes): string
    {
        $text = '';
        foreach ($nodes as $node) {
            $attributes = $node['attrs'] ?? [];
            $text .= match ($node['type'] ?? '') {
                'text' => $this->marked((string) ($node['text'] ?? ''), $node['marks'] ?? []),
                'hardBreak' => "\n",
                'mention' => self::escape('@'.ltrim((string) ($attributes['text'] ?? '?'), '@')),
                'emoji' => (string) ($attributes['text'] ?? $attributes['shortName'] ?? ''),
                'inlineCard' => (string) ($attributes['url'] ?? ''),
                'date' => is_numeric($attributes['timestamp'] ?? null) ? gmdate('Y-m-d', intdiv((int) $attributes['timestamp'], 1000)) : '',
                'status', 'placeholder' => self::escape((string) ($attributes['text'] ?? '')),
                'mediaInline' => $this->file($attributes),
                default => trim($this->other($node)),
            };
        }

        // Two bold pieces side by side are one bold piece.
        return str_contains($text, '`') ? $text : str_replace('****', '', $text);
    }

    /** @param list<array<string, mixed>> $marks */
    private function marked(string $text, array $marks): string
    {
        if ('' === trim($text)) {
            return $text;
        }
        // Spaces at the edges stay outside, otherwise the marks do not work.
        preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m);
        [, $before, $text, $after] = $m;
        $kinds = array_column($marks, null, 'type');
        if (isset($kinds['code'])) {
            $text = str_contains($text, '`') ? "`` $text ``" : "`$text`";
        } else {
            $text = self::escape($text);
            foreach (['strike' => '~~', 'em' => '*', 'strong' => '**'] as $mark => $sign) {
                $text = isset($kinds[$mark]) ? $sign.$text.$sign : $text;
            }
        }
        $address = (string) ($kinds['link']['attrs']['href'] ?? '');
        if (1 === preg_match('#^(https?|mailto):#i', $address) && $address !== stripslashes($text)) {
            $text = \sprintf('[%s](%s)', str_replace("\n", ' ', $text), strtr($address, [' ' => '%20', '(' => '%28', ')' => '%29']));
        }

        return $before.$text.$after;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param callable(int): string      $sign
     */
    private function items(array $items, callable $sign): string
    {
        $lines = [];
        foreach ($items as $i => $item) {
            $mark = $sign($i);
            $text = str_replace("\n\n", "\n", $this->blocks($item['content'] ?? []));
            $lines[] = $mark.str_replace("\n", "\n".str_repeat(' ', \strlen($mark)), $text);
        }

        return implode("\n", $lines);
    }

    /** @param array<string, mixed> $list */
    private function tasks(array $list): string
    {
        $lines = [];
        foreach ($list['content'] ?? [] as $item) {
            if (\in_array($item['type'] ?? '', ['taskList', 'decisionList'], true)) {
                $lines[] = '  '.str_replace("\n", "\n  ", $this->tasks($item));
                continue;
            }
            $isTask = 'decisionItem' !== ($item['type'] ?? '');
            $lines[] = '- '.($isTask ? ('DONE' === ($item['attrs']['state'] ?? '') ? '[x] ' : '[ ] ') : '').$this->oneLine($item['content'] ?? []);
        }

        return implode("\n", $lines);
    }

    /** @param list<array<string, mixed>> $content */
    private function code(array $content, string $language): string
    {
        $text = implode('', array_column($content, 'text'));
        $fence = str_contains($text, '```') ? '````' : '```';

        return $fence.preg_replace('/[^\w+#.-]/', '', $language)."\n".$text."\n".$fence;
    }

    private function quote(string $text): string
    {
        return '> '.str_replace("\n", "\n> ", $text);
    }

    /** @param list<array<string, mixed>> $rows */
    private function table(array $rows): string
    {
        $lines = [];
        $width = 0;
        foreach ($rows as $row) {
            $cells = array_map(fn (array $cell): string => str_replace('|', '\\|', trim((string) preg_replace('/\s*\n\s*/', ' ', $this->blocks($cell['content'] ?? [])))), $row['content'] ?? []);
            $width = max($width, \count($cells));
            $lines[] = $cells;
        }
        if ([] === $lines) {
            return '';
        }
        $write = static fn (array $cells): string => '| '.implode(' | ', array_pad($cells, $width, '')).' |';
        $first = array_shift($lines);

        return implode("\n", [$write($first), '|'.str_repeat(' --- |', $width), ...array_map($write, $lines)]);
    }

    /** @param array<string, mixed> $attributes */
    private function file(array $attributes): string
    {
        $name = trim((string) ($attributes['alt'] ?? ''));
        $address = $attributes['url'] ?? $this->files[$name] ?? null;
        $shown = '' === $name ? 'file' : self::escape($name);

        return null === $address ? "($shown)" : "[$shown]($address)";
    }
}
