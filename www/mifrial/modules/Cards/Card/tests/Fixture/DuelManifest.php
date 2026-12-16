<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests\Fixture;

/**
 * Вторая минимальная система правил для фикстур и тестов универсальности.
 */
final class DuelManifest
{
    /**
     * Возвращает сырой манифест duel.
     *
     * @return array<string, mixed> Манифест duel.
     */
    public static function data(): array
    {
        return [
            'code' => 'duel',
            'title' => 'Дуэль (фикстура)',
            'modes' => [[
                'code' => 'arena',
                'title' => 'Арена',
                'zones' => [
                    [
                        'code' => 'hand',
                        'title' => 'Рука',
                        'scope' => 'seat',
                        'kind' => 'hand',
                        'visibility' => 'private',
                        'ownerOnly' => true,
                        'starting' => ['source' => 'drawFromDeck', 'count' => 3],
                    ],
                    [
                        'code' => 'deck',
                        'title' => 'Колода',
                        'scope' => 'seat',
                        'kind' => 'deck',
                        'visibility' => 'private',
                        'ownerOnly' => true,
                        'starting' => ['source' => 'seatDeck', 'shuffle' => true],
                    ],
                    [
                        'code' => 'discard',
                        'title' => 'Сброс',
                        'scope' => 'seat',
                        'kind' => 'graveyard',
                        'visibility' => 'public',
                        'ownerOnly' => true,
                        'starting' => ['source' => 'none'],
                    ],
                    [
                        'code' => 'board',
                        'title' => 'Поле',
                        'scope' => 'table',
                        'kind' => 'battlefield',
                        'visibility' => 'public',
                        'ownerOnly' => false,
                        'starting' => ['source' => 'none'],
                    ],
                    [
                        'code' => 'reserve',
                        'title' => 'Резерв',
                        'scope' => 'table',
                        'kind' => 'storage',
                        'visibility' => 'public',
                        'ownerOnly' => false,
                        'starting' => ['source' => 'none'],
                    ],
                ],
            ]],
            'types' => [
                [
                    'code' => 'fighter',
                    'title' => 'Боец',
                    'fields' => [
                        ['code' => 'might', 'title' => 'Сила', 'type' => 'number', 'required' => true],
                        ['code' => 'stance', 'title' => 'Стойка', 'type' => 'text'],
                        ['code' => 'keywords', 'title' => 'Признаки', 'type' => 'tags'],
                        ['code' => 'elite', 'title' => 'Элита', 'type' => 'bool'],
                        ['code' => 'portrait', 'title' => 'Портрет', 'type' => 'image'],
                        ['code' => 'rules', 'title' => 'Текст', 'type' => 'html', 'required' => true],
                    ],
                    'layout' => [
                        ['slot' => 'headerRight', 'fields' => ['stance']],
                        ['slot' => 'art', 'fields' => ['portrait']],
                        ['slot' => 'typeLine', 'fields' => ['keywords']],
                        ['slot' => 'body', 'fields' => ['rules']],
                        ['slot' => 'corner', 'fields' => ['might', 'elite']],
                    ],
                ],
                [
                    'code' => 'scout',
                    'title' => 'Разведчик',
                    'fields' => [
                        ['code' => 'agility', 'title' => 'Ловкость', 'type' => 'number', 'required' => true],
                        ['code' => 'trait', 'title' => 'Черта', 'type' => 'text'],
                        ['code' => 'keywords', 'title' => 'Признаки', 'type' => 'tags'],
                        ['code' => 'rules', 'title' => 'Текст', 'type' => 'html', 'required' => true],
                    ],
                    'layout' => [
                        ['slot' => 'headerRight', 'fields' => ['trait']],
                        ['slot' => 'art', 'fields' => []],
                        ['slot' => 'typeLine', 'fields' => ['keywords']],
                        ['slot' => 'body', 'fields' => ['rules']],
                        ['slot' => 'corner', 'fields' => ['agility']],
                    ],
                ],
            ],
            'tokenTypes' => [
                ['code' => 'shield', 'title' => 'Щит'],
                ['code' => 'poison', 'title' => 'Яд'],
            ],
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
