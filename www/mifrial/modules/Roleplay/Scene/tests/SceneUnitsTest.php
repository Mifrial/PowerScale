<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Tests;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;
use PHPUnit\Framework\TestCase;

/**
 * Перевод единиц сцены совпадает с Vue-`SceneUnits`.
 */
final class SceneUnitsTest extends TestCase
{
    private SceneUnits $units;

    /**
     * Переводчик.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->units = new SceneUnits();
    }

    /**
     * Целые ипари при разрешении 64.
     *
     * @return void
     */
    public function testConvertsWholeIpariAt64(): void
    {
        $value = $this->units->toIpari(2560, 64);

        self::assertSame(40, $value->getBase());
        self::assertSame(0, $value->getSize());
        self::assertSame('40', $this->units->formatUnits(2560, 64));
    }

    /**
     * Дробные ипари точны для степеней двойки при разрешении 64.
     *
     * @return void
     */
    public function testKeepsFractionsExactAt64(): void
    {
        $this->assertPair([1, -1], $this->units->toIpari(32, 64));
        $this->assertPair([1, -2], $this->units->toIpari(16, 64));
        $this->assertPair([3, -3], $this->units->toIpari(24, 64));
        $this->assertPair([25, -4], $this->units->toIpari(100, 64));
    }

    /**
     * Обратный перевод при разрешении 64.
     *
     * @return void
     */
    public function testRoundTripsAt64(): void
    {
        foreach ([0, 1, 16, 24, 32, 100, 2560] as $units) {
            self::assertSame($units, $this->units->fromIpari($this->units->toIpari($units, 64), 64));
        }
    }

    /**
     * Разрешение 16: целые и дробные значения.
     *
     * @return void
     */
    public function testConvertsAt16(): void
    {
        $this->assertPair([10, 0], $this->units->toIpari(160, 16));
        $this->assertPair([1, -1], $this->units->toIpari(8, 16));
        $this->assertPair([1, -2], $this->units->toIpari(4, 16));
        $this->assertPair([3, -2], $this->units->toIpari(12, 16));
        $this->assertPair([25, -2], $this->units->toIpari(100, 16));
        self::assertSame('10', $this->units->formatUnits(160, 16));
    }

    /**
     * Обратный перевод при разрешении 16.
     *
     * @return void
     */
    public function testRoundTripsAt16(): void
    {
        foreach ([0, 1, 4, 8, 12, 100, 1600] as $units) {
            self::assertSame($units, $this->units->fromIpari($this->units->toIpari($units, 16), 16));
        }
    }

    /**
     * Разрешение 100 не степень двойки, но перевод повторяет фронт.
     *
     * @return void
     */
    public function testConvertsAt100(): void
    {
        self::assertFalse($this->units->isPowerOfTwo(100));
        $this->assertPair([25, -5], $this->units->toIpari(100, 100));
        $this->assertPair([25, -6], $this->units->toIpari(50, 100));
        $this->assertPair([25, -1], $this->units->toIpari(1600, 100));
        self::assertSame('{25|-5}', $this->units->formatUnits(100, 100));
    }

    /**
     * Обратный перевод при разрешении 100.
     *
     * @return void
     */
    public function testRoundTripsAt100(): void
    {
        foreach ([0, 1, 3, 5, 10, 25, 50, 100, 1600] as $units) {
            self::assertSame($units, $this->units->fromIpari($this->units->toIpari($units, 100), 100));
        }
    }

    /**
     * Округление дробных единиц как Math.round на фронте.
     *
     * @return void
     */
    public function testRoundsLikeFrontend(): void
    {
        self::assertSame(1, $this->units->fromIpari(new DimensionalNumber(1, -7), 64));
        self::assertSame(0, $this->units->fromIpari(new DimensionalNumber(1, -8), 64));
        self::assertSame(1, $this->units->fromIpari(new DimensionalNumber(3, -8), 64));
        self::assertSame(1, $this->units->fromIpari(new DimensionalNumber(1, -8), 100));
        self::assertSame(0, $this->units->fromIpari(new DimensionalNumber(1, -9), 100));
    }

    /**
     * Формат и разбор размерных значений.
     *
     * @return void
     */
    public function testFormatsAndParses(): void
    {
        self::assertSame('{1|-1}', $this->units->format(new DimensionalNumber(1, -1)));
        $this->assertPair([3, -3], $this->units->parse('{3|-3}'));
        $this->assertPair([40, 0], $this->units->parse(' 40 '));
        $this->assertPair([2, 1], $this->units->parse('{ 2 | 1 }'));
        self::assertNull($this->units->parse('0.5'));
        self::assertNull($this->units->parse('{-1|0}'));
        self::assertSame(8, $this->units->unitsFromText('{1|-1}', 16));
        self::assertNull($this->units->unitsFromText('abc', 16));
    }

    /**
     * Только положительные степени двойки.
     *
     * @return void
     */
    public function testAcceptsOnlyPowersOfTwo(): void
    {
        self::assertTrue($this->units->isPowerOfTwo(64));
        self::assertTrue($this->units->isPowerOfTwo(16));
        self::assertTrue($this->units->isPowerOfTwo(1));
        self::assertFalse($this->units->isPowerOfTwo(100));
        self::assertFalse($this->units->isPowerOfTwo(0));
        self::assertFalse($this->units->isPowerOfTwo(-4));
    }

    /**
     * Проверяет пару base/size.
     *
     * @param array{0: int, 1: int} $expected Ожидаемая пара.
     * @param DimensionalNumber|null $value Значение.
     *
     * @return void
     */
    private function assertPair(array $expected, ?DimensionalNumber $value): void
    {
        self::assertNotNull($value);
        self::assertSame($expected[0], $value->getBase());
        self::assertSame($expected[1], $value->getSize());
    }
}
