<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Roleplay\Character\Dto\CharacterAppearance;
use PHPUnit\Framework\TestCase;

/**
 * Внешность листа: разбор выбора, запасной цвет и документ для choices.
 */
final class CharacterAppearanceTest extends TestCase
{
    /**
     * Манекен с цветом разбирается как есть.
     *
     * @return void
     */
    public function testParsesMannequinColor(): void
    {
        $appearance = CharacterAppearance::fromInput(['variant' => 'mannequin', 'color' => 0x1A2B3C]);

        self::assertNotNull($appearance);
        self::assertSame('mannequin', $appearance->getVariant());
        self::assertSame(0x1A2B3C, $appearance->getColor());
        self::assertNull($appearance->getPackCode());
    }

    /**
     * Набор хранит код и не хранит цвет.
     *
     * @return void
     */
    public function testParsesPackWithoutColor(): void
    {
        $appearance = CharacterAppearance::fromInput([
            'variant' => 'pack',
            'color' => 0xFFFFFF,
            'packCode' => 'dragonborn',
        ]);

        self::assertNotNull($appearance);
        self::assertSame('pack', $appearance->getVariant());
        self::assertNull($appearance->getColor());
        self::assertSame('dragonborn', $appearance->getPackCode());
    }

    /**
     * Мусор не становится выбором.
     *
     * @return void
     */
    public function testRejectsInvalidInput(): void
    {
        self::assertNull(CharacterAppearance::fromInput(null));
        self::assertNull(CharacterAppearance::fromInput('mannequin'));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'dragon']));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'mannequin', 'color' => -1]));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'mannequin', 'color' => 0x1000000]));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'mannequin', 'color' => 'red']));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'pack', 'packCode' => '']));
        self::assertNull(CharacterAppearance::fromInput(['variant' => 'pack', 'packCode' => str_repeat('x', 65)]));
    }

    /**
     * Запасной цвет стабилен по seed и различается у соседних листов.
     *
     * @return void
     */
    public function testFallbackIsStablePerSeed(): void
    {
        $first = CharacterAppearance::resolve(null, 7);
        $again = CharacterAppearance::resolve(null, 7);
        $other = CharacterAppearance::resolve(null, 8);

        self::assertSame($first->toArray(), $again->toArray());
        self::assertNotSame($first->getColor(), $other->getColor());
        self::assertSame('mannequin', $first->getVariant());
    }

    /**
     * Сохранённый выбор важнее запасного.
     *
     * @return void
     */
    public function testResolvePrefersStoredValue(): void
    {
        $appearance = CharacterAppearance::resolve(
            ['variant' => 'mannequin', 'color' => 0x010203],
            99,
        );

        self::assertSame(0x010203, $appearance->getColor());
    }

    /**
     * Документ содержит все три ключа: клиенту не нужно угадывать поля.
     *
     * @return void
     */
    public function testDocumentKeepsAllKeys(): void
    {
        self::assertSame(
            ['variant' => 'pack', 'color' => null, 'packCode' => 'dragonborn'],
            (CharacterAppearance::fromInput(['variant' => 'pack', 'packCode' => 'dragonborn']))?->toArray(),
        );
    }
}
