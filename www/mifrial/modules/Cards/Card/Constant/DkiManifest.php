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
            self::zone('graveyard', 'Кладбище', 'seat', 'graveyard', 'public', true, ['source' => 'none']),
            self::zone('exile', 'Изгнание', 'seat', 'exile', 'public', true, ['source' => 'none']),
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
            'fields' => [
                ['code' => 'hp', 'title' => 'Здоровье', 'type' => 'number', 'required' => true],
                ['code' => 'attack_base', 'title' => 'Атака', 'type' => 'number', 'required' => true],
                ['code' => 'mana_max', 'title' => 'Мана', 'type' => 'number', 'required' => true],
                ['code' => 'leadership_max', 'title' => 'Лидерство', 'type' => 'number', 'required' => true],
                ['code' => 'abilities', 'title' => 'Умения', 'type' => 'html', 'required' => true],
                ['code' => 'xp', 'title' => 'Опыт', 'type' => 'html', 'required' => true],
            ],
            'layout' => [
                ['block' => 'header', 'fields' => []],
                ['block' => 'art', 'fields' => []],
                ['block' => 'stats', 'fields' => ['hp', 'attack_base', 'mana_max', 'leadership_max']],
                ['block' => 'body', 'fields' => ['abilities', 'xp']],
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
            'fields' => [
                ['code' => 'mana_cost', 'title' => 'Мана', 'type' => 'text'],
                ['code' => 'leadership_cost', 'title' => 'Лидерство', 'type' => 'text'],
                ['code' => 'attack', 'title' => 'Атака', 'type' => 'text', 'required' => true],
                ['code' => 'health', 'title' => 'Здоровье', 'type' => 'text', 'required' => true],
                ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags'],
                ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool'],
                ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true],
            ],
            'layout' => [
                ['block' => 'header', 'fields' => []],
                ['block' => 'art', 'fields' => []],
                ['block' => 'stats', 'fields' => ['mana_cost', 'leadership_cost', 'attack', 'health']],
                ['block' => 'tags', 'fields' => ['tags', 'unique']],
                ['block' => 'body', 'fields' => ['description']],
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
            'fields' => [
                ['code' => 'mana_cost', 'title' => 'Мана', 'type' => 'text'],
                ['code' => 'wall', 'title' => 'Стена X', 'type' => 'number', 'required' => true],
                ['code' => 'attack', 'title' => 'Атака', 'type' => 'text'],
                ['code' => 'health', 'title' => 'Здоровье', 'type' => 'text'],
                ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags'],
                ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool'],
                ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true],
            ],
            'layout' => [
                ['block' => 'header', 'fields' => []],
                ['block' => 'art', 'fields' => []],
                ['block' => 'stats', 'fields' => ['mana_cost', 'wall', 'attack', 'health']],
                ['block' => 'tags', 'fields' => ['tags', 'unique']],
                ['block' => 'body', 'fields' => ['description']],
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
            'fields' => [
                ['code' => 'tier', 'title' => 'Тир', 'type' => 'number', 'required' => true],
                ['code' => 'bonus', 'title' => 'Бонус', 'type' => 'text', 'required' => true],
                ['code' => 'effect', 'title' => 'Эффект', 'type' => 'html', 'required' => true],
                ['code' => 'xp', 'title' => 'Опыт', 'type' => 'html', 'required' => true],
            ],
            'layout' => [
                ['block' => 'header', 'fields' => []],
                ['block' => 'art', 'fields' => []],
                ['block' => 'stats', 'fields' => ['tier']],
                ['block' => 'body', 'fields' => ['bonus', 'effect', 'xp']],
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
            ['code' => 'mana_cost', 'title' => 'Мана', 'type' => 'text'],
            ['code' => 'tags', 'title' => 'Признаки', 'type' => 'tags'],
            ['code' => 'unique', 'title' => 'Уникальное', 'type' => 'bool'],
            ['code' => 'description', 'title' => 'Текст', 'type' => 'html', 'required' => true],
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
            ['block' => 'header', 'fields' => []],
            ['block' => 'art', 'fields' => []],
            ['block' => 'stats', 'fields' => ['mana_cost']],
            ['block' => 'tags', 'fields' => ['tags', 'unique']],
            ['block' => 'body', 'fields' => ['description']],
        ];
    }

    /**
     * Двенадцать типов жетонов/счётчиков DKI.
     *
     * @return array<int, array<string, string>> Типы жетонов.
     */
    private static function tokenTypes(): array
    {
        return [
            ['code' => 'hp', 'title' => 'Здоровье'],
            ['code' => 'mana', 'title' => 'Мана'],
            ['code' => 'leadership', 'title' => 'Лидерство'],
            ['code' => 'attack', 'title' => 'Атака'],
            ['code' => 'xp', 'title' => 'Опыт'],
            ['code' => 'level', 'title' => 'Уровень'],
            ['code' => 'reaction', 'title' => 'Жетон реакции'],
            ['code' => 'bond', 'title' => 'Жетон Уз'],
            ['code' => 'flesh', 'title' => 'Плоть'],
            ['code' => 'bone', 'title' => 'Кость'],
            ['code' => '+1/+1', 'title' => 'Жетон +1/+1'],
            ['code' => 'shield', 'title' => 'Щит'],
        ];
    }
}
