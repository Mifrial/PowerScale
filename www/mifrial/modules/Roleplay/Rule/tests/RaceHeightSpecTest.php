<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceHeight;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\SpeciesSpec;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Диапазон роста в спеке расы и вида.
 */
final class RaceHeightSpecTest extends TestCase
{
    /**
     * Раса читает границы и среднее.
     *
     * @return void
     */
    public function testRaceHeightIsParsed(): void
    {
        $spec = RuleSpecs::read('race', [
            'height' => [
                'min' => ['base' => 7, 'size' => -3],
                'avg' => ['base' => 9, 'size' => -3],
                'max' => ['base' => 11, 'size' => -3],
            ],
        ])->getSpec();

        self::assertInstanceOf(RaceSpec::class, $spec);
        $height = $spec->getHeight();
        self::assertInstanceOf(RaceHeight::class, $height);
        self::assertSame(7, $height->getMin()->getBase());
        self::assertSame(9, $height->getAverage()->getBase());
        self::assertSame(11, $height->getMax()->getBase());
    }

    /**
     * Вид читает диапазон так же, как раса.
     *
     * @return void
     */
    public function testSpeciesHeightIsParsed(): void
    {
        $spec = RuleSpecs::read('species', [
            'height' => [
                'min' => ['base' => 4, 'size' => -3],
                'avg' => ['base' => 5, 'size' => -3],
                'max' => ['base' => 6, 'size' => -3],
            ],
        ])->getSpec();

        self::assertInstanceOf(SpeciesSpec::class, $spec);
        self::assertSame(5, $spec->getHeight()?->getAverage()->getBase());
    }

    /**
     * Без ключа диапазона нет.
     *
     * @return void
     */
    public function testHeightIsOptional(): void
    {
        $spec = RuleSpecs::read('race', [])->getSpec();

        self::assertInstanceOf(RaceSpec::class, $spec);
        self::assertNull($spec->getHeight());
    }

    /**
     * Границы не по порядку — битая форма.
     *
     * @return void
     */
    public function testOutOfOrderRangeIsRejected(): void
    {
        $read = RuleSpecs::read('race', [
            'height' => [
                'min' => ['base' => 9, 'size' => -3],
                'avg' => ['base' => 7, 'size' => -3],
                'max' => ['base' => 11, 'size' => -3],
            ],
        ]);

        self::assertTrue($read->isBroken());
    }
}
