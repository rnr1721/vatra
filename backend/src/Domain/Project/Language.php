<?php

declare(strict_types=1);

namespace App\Domain\Project;

/**
 * In which language a new project gets its statuses, fields and roles.
 * After that they belong to the project and may be renamed. Keys of fields and classes of statuses are the same everywhere.
 */
enum Language: string
{
    case English = 'en';
    case Ukrainian = 'uk';
    case Russian = 'ru';

    private const array WORDS = [
        'To do' => ['Зробити', 'Сделать'],
        'In progress' => ['У роботі', 'В работе'],
        'Done' => ['Готово', 'Готово'],
        'Type' => ['Тип', 'Тип'],
        'Task' => ['Завдання', 'Задача'],
        'Bug' => ['Помилка', 'Ошибка'],
        'Feature' => ['Нове', 'Новое'],
        'Priority' => ['Пріоритет', 'Приоритет'],
        'Low' => ['Низький', 'Низкий'],
        'Normal' => ['Звичайний', 'Обычный'],
        'High' => ['Високий', 'Высокий'],
        'Urgent' => ['Терміново', 'Срочно'],
        'Estimate' => ['Оцінка', 'Оценка'],
        'In hours.' => ['У годинах.', 'В часах.'],
        'Due date' => ['Термін', 'Срок'],
        'Tags' => ['Мітки', 'Метки'],
        'Owner' => ['Власник', 'Владелец'],
        'Contributor' => ['Учасник', 'Участник'],
    ];

    public function say(string $word): string
    {
        return match ($this) {
            self::English => $word,
            self::Ukrainian => self::WORDS[$word][0],
            self::Russian => self::WORDS[$word][1],
        };
    }
}
