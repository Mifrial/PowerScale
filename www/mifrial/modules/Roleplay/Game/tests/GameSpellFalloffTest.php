<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameSpellFalloff;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamage;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет снижение урона заклинания по точной дистанции.
 */
final class GameSpellFalloffTest extends TestCase
{
    /**
     * Порог считается по дробной дистанции, а не по её целой части.
     *
     * @param DimensionalNumber $distance Дистанция.
     * @param int|null $base Ожидаемая база; null — урон ниже минимума.
     * @param int|null $size Ожидаемый размер.
     *
     * @return void
     */
    #[DataProvider('distanceProvider')]
    public function testAppliesThresholds(DimensionalNumber $distance, ?int $base, ?int $size): void
    {
        $amount = (new GameSpellFalloff())->apply(
            new CharacteristicNumber(4, 0),
            $this->damage(),
            $distance,
        );

        if ($base === null || $size === null) {
            self::assertNull($amount);

            return;
        }

        self::assertInstanceOf(CharacteristicNumber::class, $amount);
        self::assertSame($base, $amount->getBase());
        self::assertSame($size, $amount->getSize());
    }

    /**
     * Дистанции и ожидаемый урон.
     *
     * @return iterable<string, array{DimensionalNumber, int|null, int|null}> Наборы.
     */
    public static function distanceProvider(): iterable
    {
        yield 'free 2.0' => [new DimensionalNumber(2, 0), 4, 0];
        yield 'over 2.01' => [new DimensionalNumber(129, -6), 4, -1];
        yield 'exactly 3.0' => [new DimensionalNumber(3, 0), 4, -1];
        yield 'over 3.01' => [(new DimensionalNumber(3, 0))->add(new DimensionalNumber(1, -6)), null, null];
        yield 'null below min' => [new DimensionalNumber(4, 0), null, null];
    }

    /**
     * Урон с falloff: два бесплатных ипари, размер за каждый лишний.
     *
     * @return SpellDamage Урон.
     */
    private function damage(): SpellDamage
    {
        return new SpellDamage(
            'electricity',
            'electromancy',
            [],
            2,
            1,
            new DimensionalNumber(3, -1),
        );
    }
}
