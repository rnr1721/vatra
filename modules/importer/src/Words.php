<?php

declare(strict_types=1);

namespace Vatra\Importer;

/** What the module writes into tasks. Its reports for whoever runs it are in English, like those of all programs here. */
final class Words
{
    private const array ALL = [
        'en' => [
            'from' => 'Moved from {link}', 'reporter' => 'Reported by', 'assignee' => 'Assignee', 'components' => 'Components', 'versions' => 'Versions', 'resolution' => 'Resolution',
            'environment' => 'Environment', 'links' => 'Linked', 'files' => 'Files', 'sprint' => 'Sprint', 'parent' => 'Part of', 'cut' => 'The text was too long, the rest is there: {link}',
        ],
        'uk' => [
            'from' => 'Перенесено з {link}', 'reporter' => 'Автор', 'assignee' => 'Виконавець', 'components' => 'Компоненти', 'versions' => 'Версії', 'resolution' => 'Результат',
            'environment' => 'Середовище', 'links' => 'Пов’язано', 'files' => 'Файли', 'sprint' => 'Спринт', 'parent' => 'Частина', 'cut' => 'Текст був задовгий, решта там: {link}',
        ],
        'ru' => [
            'from' => 'Перенесено из {link}', 'reporter' => 'Автор', 'assignee' => 'Исполнитель', 'components' => 'Компоненты', 'versions' => 'Версии', 'resolution' => 'Результат',
            'environment' => 'Окружение', 'links' => 'Связано', 'files' => 'Файлы', 'sprint' => 'Спринт', 'parent' => 'Часть', 'cut' => 'Текст был слишком длинный, остальное там: {link}',
        ],
    ];

    public function __construct(private readonly string $language)
    {
        if (!isset(self::ALL[$language])) {
            throw new \InvalidArgumentException('"language" must be one of: '.implode(', ', array_keys(self::ALL)).'.');
        }
    }

    public function say(string $what, string $link = ''): string
    {
        return str_replace('{link}', $link, self::ALL[$this->language][$what]);
    }
}
