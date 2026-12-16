<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

/**
 * Тестовая фикстура второй TCG-подобной системы правил skirmish.
 */
final class SkirmishManifest
{
    /**
     * Возвращает сырой манифест skirmish.
     *
     * @return array<string, mixed> Манифест skirmish.
     */
    public static function data(): array
    {
        return [
            'code' => 'skirmish',
            'title' => 'Сшибка (TCG-подобная)',
            'modes' => [
                [
                    'code' => 'campaign',
                    'title' => 'Поход',
                    'zones' => [
                        self::zone('squad', 'Рука', 'seat', 'hand', 'private', true, [
                            'source' => 'drawFromDeck',
                            'count' => 2,
                        ]),
                        self::zone('deck', 'Колода', 'seat', 'deck', 'private', true, [
                            'source' => 'seatDeck',
                            'shuffle' => true,
                        ]),
                        self::zone('discard', 'Сброс', 'seat', 'graveyard', 'public', true, [
                            'source' => 'none',
                        ]),
                        self::zone('banished', 'Изгнание', 'seat', 'exile', 'public', true, [
                            'source' => 'none',
                        ]),
                        self::zone('champion', 'Чемпион', 'seat', 'storage', 'public', true, [
                            'source' => 'manual',
                            'min' => 0,
                            'max' => 1,
                        ]),
                        self::zone('staging', 'Выдвижение', 'seat', 'battlefield', 'public', true, [
                            'source' => 'manual',
                            'min' => 0,
                            'max' => 2,
                        ]),
                        self::zone('shared_deck', 'Общая колода', 'table', 'deck', 'public', false, [
                            'source' => 'manual',
                            'min' => 0,
                            'max' => 2,
                        ]),
                        self::zone('field', 'Поле', 'table', 'battlefield', 'public', false, [
                            'source' => 'none',
                        ]),
                        self::zone('common_grave', 'Общий сброс', 'table', 'graveyard', 'public', false, [
                            'source' => 'none',
                        ]),
                        self::zone('common_exile', 'Общее изгнание', 'table', 'exile', 'public', false, [
                            'source' => 'none',
                        ]),
                        self::zone('reserve', 'Резерв', 'table', 'storage', 'public', false, [
                            'source' => 'manual',
                            'min' => 0,
                            'max' => 2,
                        ]),
                        self::zone('stack', 'Стек', 'table', 'stack', 'public', false, [
                            'source' => 'none',
                        ]),
                    ],
                ],
                [
                    'code' => 'raid',
                    'title' => 'Налёт',
                    'zones' => [
                        self::zone('pool', 'Пул', 'table', 'storage', 'public', false, [
                            'source' => 'manual',
                            'min' => 0,
                            'max' => 4,
                        ]),
                        self::zone('line', 'Линия', 'table', 'battlefield', 'public', false, [
                            'source' => 'none',
                        ]),
                    ],
                ],
            ],
            'types' => [
                [
                    'code' => 'vanguard',
                    'title' => 'Передовой',
                    'fields' => [
                        ['code' => 'power', 'title' => 'Сила', 'type' => 'number', 'required' => true],
                        ['code' => 'motto', 'title' => 'Девиз', 'type' => 'text'],
                        ['code' => 'traits', 'title' => 'Признаки', 'type' => 'tags'],
                        ['code' => 'veteran', 'title' => 'Ветеран', 'type' => 'bool'],
                        ['code' => 'emblem', 'title' => 'Эмблема', 'type' => 'image'],
                        ['code' => 'lore', 'title' => 'Текст', 'type' => 'html', 'required' => true],
                    ],
                    'layout' => [
                        ['slot' => 'headerRight', 'fields' => ['motto']],
                        ['slot' => 'art', 'fields' => ['emblem']],
                        ['slot' => 'typeLine', 'fields' => ['traits', 'veteran']],
                        ['slot' => 'body', 'fields' => ['lore']],
                        ['slot' => 'corner', 'fields' => ['power']],
                    ],
                ],
                [
                    'code' => 'engineer',
                    'title' => 'Инженер',
                    'fields' => [
                        ['code' => 'wit', 'title' => 'Смекалка', 'type' => 'number', 'required' => true],
                        ['code' => 'device', 'title' => 'Устройство', 'type' => 'text'],
                        ['code' => 'traits', 'title' => 'Признаки', 'type' => 'tags'],
                        ['code' => 'lore', 'title' => 'Текст', 'type' => 'html', 'required' => true],
                    ],
                    'layout' => [
                        ['slot' => 'headerRight', 'fields' => []],
                        ['slot' => 'art', 'fields' => []],
                        ['slot' => 'typeLine', 'fields' => ['traits']],
                        ['slot' => 'body', 'fields' => ['lore']],
                        ['slot' => 'corner', 'fields' => ['wit']],
                        ['slot' => 'footer', 'fields' => ['device']],
                    ],
                ],
            ],
            'tokenTypes' => [
                ['code' => '+1/+1', 'title' => 'Жетон +1/+1'],
                ['code' => 'life', 'title' => 'Жизни'],
                ['code' => 'charge', 'title' => 'Заряд'],
                ['code' => 'mark', 'title' => 'Метка'],
            ],
        ];
    }

    /**
     * Собирает объявление зоны.
     *
     * @param string $code Код зоны.
     * @param string $title Подпись.
     * @param string $scope Область.
     * @param string $kind Вид.
     * @param string $visibility Видимость.
     * @param bool $ownerOnly Только владелец.
     * @param array<string, mixed> $starting Старт.
     *
     * @return array<string, mixed> Зона.
     */
    private static function zone(
        string $code,
        string $title,
        string $scope,
        string $kind,
        string $visibility,
        bool $ownerOnly,
        array $starting,
    ): array {
        return [
            'code' => $code,
            'title' => $title,
            'scope' => $scope,
            'kind' => $kind,
            'visibility' => $visibility,
            'ownerOnly' => $ownerOnly,
            'starting' => $starting,
        ];
    }

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
