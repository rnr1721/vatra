<?php

declare(strict_types=1);

namespace Vatra\Repositories;

final class Words
{
    private const array ALL = [
        'en' => [
            'draft' => '{who} works on this in the draft {link}: {title}',
            'open' => '{who} opened the pull request {link}: {title}',
            'ready' => 'The pull request {link} is ready for review: {title}',
            'again' => 'The pull request {link} is open again: {title}',
            'merged' => 'The pull request {link} is merged: {title}',
            'closed' => 'The pull request {link} was closed without merging: {title}',
            'others' => 'The status stays as it is: other pull requests for this task are still open, {count}.',
            'refused' => 'I could not move this task to "{status}". {why}',
            'note' => 'Pull request {name}',
        ],
        'uk' => [
            'draft' => '{who} працює над цим у чернетці {link}: {title}',
            'open' => '{who} відкриває пул-реквест {link}: {title}',
            'ready' => 'Пул-реквест {link} готовий до перевірки: {title}',
            'again' => 'Пул-реквест {link} знову відкрито: {title}',
            'merged' => 'Пул-реквест {link} влито: {title}',
            'closed' => 'Пул-реквест {link} закрито без злиття: {title}',
            'others' => 'Статус поки той самий: для цієї задачі ще відкриті інші пул-реквести, {count}.',
            'refused' => 'Не вдалося перевести задачу в «{status}». {why}',
            'note' => 'Пул-реквест {name}',
        ],
        'ru' => [
            'draft' => '{who} работает над этим в черновике {link}: {title}',
            'open' => '{who} открывает пул-реквест {link}: {title}',
            'ready' => 'Пул-реквест {link} готов к проверке: {title}',
            'again' => 'Пул-реквест {link} снова открыт: {title}',
            'merged' => 'Пул-реквест {link} влит: {title}',
            'closed' => 'Пул-реквест {link} закрыт без слияния: {title}',
            'others' => 'Статус пока прежний: по этой задаче ещё открыты другие пул-реквесты, {count}.',
            'refused' => 'Не получилось перевести задачу в «{status}». {why}',
            'note' => 'Пул-реквест {name}',
        ],
    ];

    public function __construct(private readonly string $language)
    {
        if (!isset(self::ALL[$language])) {
            throw new \InvalidArgumentException('"language" must be one of: '.implode(', ', array_keys(self::ALL)).'.');
        }
    }

    /** @param array<string, string> $values */
    public function say(string $what, array $values): string
    {
        return strtr(self::ALL[$this->language][$what], array_combine(array_map(static fn (string $k): string => '{'.$k.'}', array_keys($values)), $values));
    }

    /** What others have written must stay a text in Markdown and on one line. */
    public static function plain(string $text): string
    {
        return addcslashes(trim((string) preg_replace('/\s+/u', ' ', $text)), '\\`*_~[]');
    }
}
