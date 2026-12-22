<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Constant;

/**
 * Seed-данные манифеста системы DKI 1.5 (только содержание, не контракт кода).
 */
final class DkiManifest
{
    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }

    /**
     * Возвращает сырой манифест DKI для валидации и установки.
     *
     * @return array<string, mixed> Манифест DKI.
     */
    public static function data(): array
    {
        return [
            'code' => 'dki',
            'title' => 'DKI 1.5',
            'modes' => self::modes(),
            'types' => self::types(),
            'tokenTypes' => self::tokenTypes(),
        ];
    }

    /**
     * Режим commander и его зоны.
     *
     * @return array<int, array<string, mixed>> Режимы.
     */
    private static function modes(): array
    {
        return [
            [
                'code' => 'commander',
                'title' => 'Командир',
                'zones' => array_merge(self::seatZones(), [
                    self::zone('stack', 'Стек', 'table', 'stack', 'public', false, ['source' => 'none']),
                ]),
            ],
            self::instantMode(),
        ];
    }

    /**
     * Режим Instant: герой и комплект на поляне, таланты тремя стопками, библиотека 30 карт.
     *
     * @return array<string, mixed> Режим.
     */
    private static function instantMode(): array
    {
        return [
            'code' => 'instant',
            'title' => 'Instant',
            'zones' => [
                self::zone('hand', 'Рука', 'seat', 'hand', 'private', true, [
                    'source' => 'drawFromDeck',
                    'count' => 4,
                ]),
                self::zone('deck', 'Колода', 'seat', 'deck', 'private', true, [
                    'source' => 'seatDeck',
                    'shuffle' => true,
                ]),
                self::zone('graveyard', 'Кладбище', 'seat', 'graveyard', 'public', true, ['source' => 'none'], true),
                self::zone('exile', 'Изгнание', 'seat', 'exile', 'public', true, ['source' => 'none'], true),
                self::zone('battlefield', 'Поляна', 'seat', 'battlefield', 'public', true, ['source' => 'none']),
                self::zone('talents1', 'Таланты I тира', 'seat', 'storage', 'private', true, ['source' => 'none']),
                self::zone('talents2', 'Таланты II тира', 'seat', 'storage', 'private', true, ['source' => 'none']),
                self::zone('talents3', 'Таланты III тира', 'seat', 'storage', 'private', true, ['source' => 'none']),
                self::zone('stack', 'Стек', 'table', 'stack', 'public', false, ['source' => 'none']),
            ],
            'deck' => [
                'uniqueField' => 'unique',
                'sections' => [
                    [
                        'code' => 'hero',
                        'title' => 'Герой',
                        'min' => 1,
                        'max' => 1,
                        'cardTypes' => ['hero'],
                        'excludeCardTypes' => [],
                        'fieldFilters' => [],
                        'maxCopies' => 1,
                        'targetZone' => 'battlefield',
                        'shuffle' => false,
                        'faceUp' => null,
                    ],
                    [
                        'code' => 'talents1',
                        'title' => 'Таланты I тира',
                        'min' => 4,
                        'max' => 4,
                        'cardTypes' => ['talent'],
                        'excludeCardTypes' => [],
                        'fieldFilters' => [['field' => 'tier', 'value' => 1]],
                        'maxCopies' => 1,
                        'targetZone' => 'talents1',
                        'shuffle' => true,
                        'faceUp' => false,
                    ],
                    [
                        'code' => 'talents2',
                        'title' => 'Таланты II тира',
                        'min' => 4,
                        'max' => 4,
                        'cardTypes' => ['talent'],
                        'excludeCardTypes' => [],
                        'fieldFilters' => [['field' => 'tier', 'value' => 2]],
                        'maxCopies' => 1,
                        'targetZone' => 'talents2',
                        'shuffle' => true,
                        'faceUp' => false,
                    ],
                    [
                        'code' => 'talents3',
                        'title' => 'Таланты III тира',
                        'min' => 4,
                        'max' => 4,
                        'cardTypes' => ['talent'],
                        'excludeCardTypes' => [],
                        'fieldFilters' => [['field' => 'tier', 'value' => 3]],
                        'maxCopies' => 1,
                        'targetZone' => 'talents3',
                        'shuffle' => true,
                        'faceUp' => false,
                    ],
                    [
                        'code' => 'library',
                        'title' => 'Колода',
                        'min' => 30,
                        'max' => 30,
                        'cardTypes' => [],
                        'excludeCardTypes' => ['hero', 'talent'],
                        'fieldFilters' => [],
                        'maxCopies' => 2,
                        'targetZone' => 'deck',
                        'shuffle' => false,
                        'faceUp' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * Личные зоны стула commander.
     *
     * @return array<int, array<string, mixed>> Зоны.
     */
    private static function seatZones(): array
    {
        return array_merge(self::drawZones(), self::publicSeatZones());
    }

    /**
     * Рука и колода с добором и перемешиванием.
     *
     * @return array<int, array<string, mixed>> Зоны.
     */
    private static function drawZones(): array
    {
        return [
            self::zone('hand', 'Рука', 'seat', 'hand', 'private', true, [
                'source' => 'drawFromDeck',
                'count' => 4,
            ]),
            self::zone('deck', 'Колода', 'seat', 'deck', 'private', true, [
                'source' => 'seatDeck',
                'shuffle' => true,
            ]),
        ];
    }

    /**
     * Публичные личные зоны стула.
     *
     * @return array<int, array<string, mixed>> Зоны.
     */
    private static function publicSeatZones(): array
    {
        return [
            self::zone('graveyard', 'Кладбище', 'seat', 'graveyard', 'public', true, ['source' => 'none'], true),
            self::zone('exile', 'Изгнание', 'seat', 'exile', 'public', true, ['source' => 'none'], true),
            self::zone('hero', 'Герой', 'seat', 'storage', 'public', true, [
                'source' => 'manual',
                'min' => 1,
                'max' => 1,
            ]),
            self::zone('talents', 'Таланты', 'seat', 'storage', 'public', true, ['source' => 'none']),
            self::zone('battlefield', 'Поле боя (стол игрока)', 'seat', 'battlefield', 'public', true, [
                'source' => 'manual',
                'min' => 0,
                'max' => 6,
            ]),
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
     * @param bool $publicFace Карты видны всем.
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
        bool $publicFace = false,
    ): array {
        return [
            'code' => $code,
            'title' => $title,
            'scope' => $scope,
            'kind' => $kind,
            'visibility' => $visibility,
            'ownerOnly' => $ownerOnly,
            'publicFace' => $publicFace,
            'starting' => $starting,
        ];
    }

    /**
     * Семь типов карт DKI.
     *
     * @return array<int, array<string, mixed>> Типы.
     */
    private static function types(): array
    {
        return [
            self::heroType(),
            self::creatureType(),
            self::wallType(),
            self::enchantmentType(),
            self::spellType(),
            self::talentType(),
            self::artifactType(),
        ];
    }

    /**
     * Тип hero.
     *
     * @return array<string, mixed> Тип.
     */
    private static function heroType(): array
    {
        return [
            'code' => 'hero',
            'title' => 'Герой',
            'icon' => 'mdi-shield-crown-outline',
            'fields' => [
                [
                    'code' => 'hp',
                    'title' => 'HP',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-heart-outline',
                    'color' => '#4c8a58',
                ],
                [
                    'code' => 'attack_base',
                    'title' => 'Атака',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-sword',
                    'color' => '#b5483b',
                ],
                [
                    'code' => 'mana_max',
                    'title' => 'Мана',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-star-four-points',
                    'color' => '#3b8ec2',
                ],
                [
                    'code' => 'leadership_max',
                    'title' => 'Лидерство',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-crown-outline',
                    'color' => '#c99a16',
                ],
                ['code' => 'abilities', 'title' => 'Умения', 'type' => 'html', 'required' => true,],
                ['code' => 'xp', 'title' => 'Опыт', 'type' => 'html', 'required' => true,],
                self::tokensField(),
            ],
            'layout' => [
                ['slot' => 'headerRight', 'fields' => []],
                ['slot' => 'art', 'fields' => []],
                ['slot' => 'typeLine', 'fields' => []],
                ['slot' => 'body', 'fields' => ['abilities', 'xp', 'tokens']],
                ['slot' => 'corner', 'fields' => ['hp', 'attack_base', 'mana_max', 'leadership_max']],
            ],
        ];
    }

    /**
     * Тип creature.
     *
     * @return array<string, mixed> Тип.
     */
    private static function creatureType(): array
    {
        return [
            'code' => 'creature',
            'title' => 'Существо',
            'icon' => 'mdi-skull-outline',
            'fields' => [
                [
                    'code' => 'mana_cost',
                    'title' => 'Мана',
                    'type' => 'text',
                    'icon' => 'mdi-star-four-points',
                    'color' => '#3b8ec2',
                ],
                [
                    'code' => 'leadership_cost',
                    'title' => 'Лидерство',
                    'type' => 'text',
                    'icon' => 'mdi-crown-outline',
                    'color' => '#c99a16',
                ],
                [
                    'code' => 'attack',
                    'title' => 'Атака',
                    'type' => 'text',
                    'required' => true,
                    'icon' => 'mdi-sword',
                    'color' => '#b5483b',
                ],
                [
                    'code' => 'health',
                    'title' => 'Здоровье',
                    'type' => 'text',
                    'required' => true,
                    'icon' => 'mdi-heart-outline',
                    'color' => '#4c8a58',
                ],
                ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags',],
                ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool',],
                ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true,],
                self::tokensField(),
            ],
            'layout' => [
                ['slot' => 'headerRight', 'fields' => ['mana_cost', 'leadership_cost']],
                ['slot' => 'art', 'fields' => []],
                ['slot' => 'typeLine', 'fields' => ['tags', 'unique']],
                ['slot' => 'body', 'fields' => ['description', 'tokens']],
                ['slot' => 'corner', 'fields' => ['attack', 'health']],
            ],
        ];
    }

    /**
     * Тип wall.
     *
     * @return array<string, mixed> Тип.
     */
    private static function wallType(): array
    {
        return [
            'code' => 'wall',
            'title' => 'Стена',
            'icon' => 'mdi-wall',
            'groupExpanded' => true,
            'fields' => [
                [
                    'code' => 'mana_cost',
                    'title' => 'Мана',
                    'type' => 'text',
                    'icon' => 'mdi-star-four-points',
                    'color' => '#3b8ec2',
                ],
                [
                    'code' => 'wall',
                    'title' => 'Стена X',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-shield-outline',
                    'color' => '#6b7c93',
                ],
                [
                    'code' => 'attack',
                    'title' => 'Атака',
                    'type' => 'text',
                    'icon' => 'mdi-sword',
                    'color' => '#b5483b',
                ],
                [
                    'code' => 'health',
                    'title' => 'Здоровье',
                    'type' => 'text',
                    'icon' => 'mdi-heart-outline',
                    'color' => '#4c8a58',
                ],
                ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags',],
                ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool',],
                ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true,],
                self::tokensField(),
            ],
            'layout' => [
                ['slot' => 'headerRight', 'fields' => ['mana_cost']],
                ['slot' => 'art', 'fields' => []],
                ['slot' => 'typeLine', 'fields' => ['tags', 'unique']],
                ['slot' => 'body', 'fields' => ['description', 'tokens']],
                ['slot' => 'corner', 'fields' => ['wall', 'attack', 'health']],
            ],
        ];
    }

    /**
     * Тип enchantment.
     *
     * @return array<string, mixed> Тип.
     */
    private static function enchantmentType(): array
    {
        return [
            'code' => 'enchantment',
            'title' => 'Чары',
            'icon' => 'mdi-magic-staff',
            'fields' => self::simpleTypeFields(),
            'layout' => self::simpleTypeLayout(),
        ];
    }

    /**
     * Тип spell.
     *
     * @return array<string, mixed> Тип.
     */
    private static function spellType(): array
    {
        return [
            'code' => 'spell',
            'title' => 'Волшебство',
            'icon' => 'mdi-auto-fix',
            'fields' => self::simpleTypeFields(),
            'layout' => self::simpleTypeLayout(),
        ];
    }

    /**
     * Тип talent.
     *
     * @return array<string, mixed> Тип.
     */
    private static function talentType(): array
    {
        return [
            'code' => 'talent',
            'title' => 'Талант',
            'icon' => 'mdi-star-circle-outline',
            'fields' => [
                [
                    'code' => 'tier',
                    'title' => 'Тир',
                    'type' => 'number',
                    'required' => true,
                    'icon' => 'mdi-layers-outline',
                    'color' => '#7c5cb0',
                ],
                ['code' => 'bonus', 'title' => 'Бонус', 'type' => 'text', 'required' => true,],
                ['code' => 'effect', 'title' => 'Эффект', 'type' => 'html', 'required' => true,],
                ['code' => 'xp', 'title' => 'Опыт', 'type' => 'html', 'required' => true,],
                self::tokensField(),
            ],
            'layout' => [
                ['slot' => 'headerRight', 'fields' => []],
                ['slot' => 'art', 'fields' => []],
                ['slot' => 'typeLine', 'fields' => []],
                ['slot' => 'body', 'fields' => ['bonus', 'effect', 'xp', 'tokens']],
                ['slot' => 'corner', 'fields' => ['tier']],
            ],
        ];
    }

    /**
     * Тип artifact.
     *
     * @return array<string, mixed> Тип.
     */
    private static function artifactType(): array
    {
        return [
            'code' => 'artifact',
            'title' => 'Артефакт',
            'icon' => 'mdi-diamond-stone',
            'fields' => self::simpleTypeFields(),
            'layout' => self::simpleTypeLayout(),
        ];
    }

    /**
     * Общие поля enchantment/spell/artifact.
     *
     * @return array<int, array<string, string|bool>> Поля.
     */
    private static function simpleTypeFields(): array
    {
        return [
            [
                'code' => 'mana_cost',
                'title' => 'Мана',
                'type' => 'text',
                'icon' => 'mdi-star-four-points',
                'color' => '#3b8ec2',
            ],
            ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags',],
            ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool',],
            ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true,],
            self::tokensField(),
        ];
    }

    /**
     * Поле фишек, которые карта может создать: общее для всех типов.
     *
     * @return array<string, mixed> Поле.
     */
    private static function tokensField(): array
    {
        return [
            'code' => 'tokens',
            'title' => 'Фишки',
            'type' => 'tokens',
            'required' => false,
            'icon' => 'mdi-skull-outline',
        ];
    }

    /**
     * Общая раскладка enchantment/spell/artifact.
     *
     * @return array<int, array<string, mixed>> Раскладка.
     */
    private static function simpleTypeLayout(): array
    {
        return [
            ['slot' => 'headerRight', 'fields' => ['mana_cost']],
            ['slot' => 'art', 'fields' => []],
            ['slot' => 'typeLine', 'fields' => ['tags', 'unique']],
            ['slot' => 'body', 'fields' => ['description', 'tokens']],
        ];
    }

    /**
     * Типы жетонов/счётчиков DKI.
     *
     * @return array<int, array<string, string>> Типы жетонов.
     */
    private static function tokenTypes(): array
    {
        return [
            ['code' => 'hp', 'title' => 'HP',],
            ['code' => 'mana', 'title' => 'Мана',],
            ['code' => 'leadership', 'title' => 'Лидерство',],
            ['code' => 'attack', 'title' => 'Атака',],
            ['code' => 'xp', 'title' => 'Опыт',],
            ['code' => 'level', 'title' => 'Уровень',],
            ['code' => 'reaction', 'title' => 'Жетон реакции',],
            ['code' => 'bond', 'title' => 'Жетон Уз',],
            ['code' => 'flesh', 'title' => 'Плоть',],
            ['code' => 'bone', 'title' => 'Кость',],
            ['code' => '+0/+1', 'title' => 'Жетон +0/+1',],
            ['code' => '+1/+1', 'title' => 'Жетон +1/+1',],
            ['code' => 'shield', 'title' => 'Щит',],
        ];
    }
}
