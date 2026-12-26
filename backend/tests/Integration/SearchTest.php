<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class SearchTest extends ProjectApiTestCase
{
    public function testWordsAreFoundWhereverPeopleHaveWrittenThem(): void
    {
        $card = $this->task('Оплата КАРТОЙ', ['description' => "Ещё не проверено:\n100% возврат_денег"]);
        $slow = $this->task('Slow page', ['description' => 'On a phone']);
        $this->call(201, 'POST', '/tasks/'.$slow['id'].'/comments', $this->bob, ['body' => 'Same with the Карта of the shop!']);

        foreach ([
            'оплата' => ['WEB-1'], 'карт' => ['WEB-1', 'WEB-2'], 'картой ОПЛАТА' => ['WEB-1'], 'карта phone' => ['WEB-2'],
            'еще' => ['WEB-1'], '100%' => ['WEB-1'], '%' => ['WEB-1'], '_' => ['WEB-1'], '!' => ['WEB-2'], "'" => [],
            'web-2' => ['WEB-2'], 'WEB-2 slow' => ['WEB-2'], 'оплата slow' => [], 'nothing' => [],
        ] as $search => $keys) {
            self::assertSame($keys, $this->search((string) $search), (string) $search);
        }
        self::assertSame([], $this->search('карт', $this->join('Eve', null)[0]), 'Nobody finds what they may not see.');
        self::assertSame(['WEB-2'], array_column($this->call(200, 'GET', '/tasks?order=newest&limit=1&search=%D0%BA%D0%B0%D1%80%D1%82', $this->bob)['items'], 'key'));

        $this->changeTask($card, ['title' => 'Refund', 'description' => null]);
        self::assertSame(['WEB-2'], $this->search('карт'), 'What was rewritten is not found any more.');
        self::assertSame(['WEB-1'], $this->search('refund'));

        foreach (['', '%20', str_repeat('a', 201), implode('+', range(1, 11))] as $bad) {
            self::assertSame('invalid_parameter', $this->call(422, 'GET', '/tasks?search='.$bad, $this->bob)['code'], $bad);
        }
    }

    public function testNewProjectSpeaksTheLanguageOfWhoeverMakesIt(): void
    {
        $id = $this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'RU', 'name' => 'Магазин', 'language' => 'ru'])['id'];
        $names = fn (string $what): array => array_column($this->call(200, 'GET', "/projects/$id/$what", $this->owner)['items'], 'name');
        self::assertSame(['Сделать', 'В работе', 'Готово'], $names('statuses'));
        self::assertSame(['Тип', 'Приоритет', 'Оценка', 'Срок', 'Метки'], $names('fields'));
        self::assertEqualsCanonicalizing(['Владелец', 'Участник'], $names('roles'));
        $fields = array_column($this->call(200, 'GET', "/projects/$id/fields", $this->owner)['items'], null, 'key');
        self::assertSame(['Низкий', 'Обычный', 'Высокий', 'Срочно'], $fields['priority']['options'], 'The key stays, so programs need not care.');
        self::assertSame(['*'], $this->call(200, 'GET', "/projects/$id", $this->owner)['my_permissions']);
        $this->call(422, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'XX', 'name' => 'X', 'language' => 'xx']);
        self::assertSame('Зробити', $this->call(200, 'GET', '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'UA', 'name' => 'Крамниця', 'language' => 'uk'])['id'].'/statuses', $this->owner)['items'][0]['name']);
    }

    /** @return list<string> */
    private function search(string $words, ?string $token = null): array
    {
        return array_column($this->call(200, 'GET', '/tasks?search='.rawurlencode($words), $token ?? $this->bob)['items'], 'key');
    }
}
