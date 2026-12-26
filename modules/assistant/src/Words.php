<?php

declare(strict_types=1);

namespace Vatra\Assistant;

/** What the assistant says by itself, without a model, in the language of whoever asks. */
final readonly class Words
{
    private const array ALL = [
        'plan' => ['I will do this after your "yes":', 'Зроблю це після твого «так»:', 'Сделаю это после твоего «да»:'],
        'how' => ['Answer "yes" or "no" here. Only your answer counts.', 'Відповідай тут «так» або «ні». Рахується лише твоя відповідь.', 'Ответь здесь «да» или «нет». Считается только твой ответ.'],
        'done' => ['Done.', 'Готово.', 'Готово.'],
        'cancelled' => ['All right, nothing has changed.', 'Гаразд, нічого не змінено.', 'Хорошо, ничего не изменено.'],
        'expired' => ['Too much time has passed, so I have not done this. Ask again.', 'Минуло забагато часу, тому я цього не роблю. Попроси ще раз.', 'Прошло слишком много времени, поэтому я этого не делаю. Попроси ещё раз.'],
        'stopped' => ['Step %s did not work: %s Steps before it are done, those after it are not.', 'Крок %s не вдався: %s Кроки до нього зроблено, після нього ні.', 'Шаг %s не получился: %s Шаги до него сделаны, после него нет.'],
        'refused' => ['I cannot do this any more: %s', 'Я вже не можу цього зробити: %s', 'Я уже не могу этого сделать: %s'],
        'broken' => ['I cannot think right now. Whoever runs me will find the reason in my log.', 'Зараз я не можу думати. Хто мене запустив, знайде причину в моєму журналі.', 'Сейчас я не могу думать. Кто меня запустил, найдёт причину в моём журнале.'],
        'lost' => ['I could not finish this. Try to ask for less at once.', 'Мені не вдалося це закінчити. Спробуй попросити менше за раз.', 'Мне не удалось это закончить. Попробуй попросить меньше за раз.'],
        'enough' => ['I have answered here a lot in the last hour, so I will be silent for a while.', 'За останню годину я багато тут відповідав, тому трохи помовчу.', 'За последний час я много здесь отвечал, поэтому немного помолчу.'],
        'from step' => ['(from step %s)', '(із кроку %s)', '(из шага %s)'],
        'PATCH ' => ['Change the project', 'Змінити проєкт', 'Изменить проект'],
        'POST /statuses' => ['Add a status', 'Додати статус', 'Добавить статус'],
        'PATCH /statuses/{}' => ['Change the status', 'Змінити статус', 'Изменить статус'],
        'DELETE /statuses/{}' => ['Delete the status', 'Видалити статус', 'Удалить статус'],
        'POST /fields' => ['Add a field', 'Додати поле', 'Добавить поле'],
        'PATCH /fields/{}' => ['Change the field', 'Змінити поле', 'Изменить поле'],
        'DELETE /fields/{}' => ['Delete the field', 'Видалити поле', 'Удалить поле'],
        'POST /rules' => ['Add a rule', 'Додати правило', 'Добавить правило'],
        'PATCH /rules/{}' => ['Change the rule', 'Змінити правило', 'Изменить правило'],
        'DELETE /rules/{}' => ['Delete the rule', 'Видалити правило', 'Удалить правило'],
        'POST /roles' => ['Add a role', 'Додати роль', 'Добавить роль'],
        'PATCH /roles/{}' => ['Change the role', 'Змінити роль', 'Изменить роль'],
        'DELETE /roles/{}' => ['Delete the role', 'Видалити роль', 'Удалить роль'],
        'PUT /members/{}' => ['Give roles to', 'Дати ролі', 'Дать роли'],
        'DELETE /members/{}' => ['Remove from the project', 'Прибрати з проєкту', 'Убрать из проекта'],
        'POST /tasks' => ['Create a task', 'Створити задачу', 'Создать задачу'],
        'POST /decisions' => ['Propose a decision', 'Запропонувати рішення', 'Предложить решение'],
    ];
    private const array YES = ['yes', 'ok', 'okay', 'go', 'do it', 'так', 'гаразд', 'добре', 'роби', 'зроби', 'да', 'ок', 'окей', 'давай', 'делай', 'сделай', 'хорошо', '+'];
    private const array NO = ['no', 'cancel', 'stop', 'ні', 'скасуй', 'не треба', 'нет', 'отмена', 'отмени', 'не надо', 'стоп', '-'];

    private int $language;

    public function __construct(string $asked)
    {
        $this->language = match (1) {
            preg_match('/[іїєґ]/ui', $asked) => 1,
            preg_match('/\p{Cyrillic}/u', $asked) => 2,
            default => 0,
        };
    }

    public function say(string $what, string ...$values): string
    {
        return vsprintf(self::ALL[$what][$this->language], $values);
    }

    /** A yes is a yes only when there is nothing else in it. "Yes, but…" is a new wish. */
    public static function answer(string $text): ?bool
    {
        $text = trim(mb_strtolower($text), " \n\r\t.!,\"'«»)");

        return match (true) {
            \in_array($text, self::YES, true) => true,
            \in_array($text, self::NO, true) => false,
            default => null,
        };
    }
}
