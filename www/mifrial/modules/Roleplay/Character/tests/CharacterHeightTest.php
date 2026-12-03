<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterHeight;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Рост: диапазон по цепочке вид → раса и выбранное значение.
 */
final class CharacterHeightTest extends TestCase
{
    /**
     * Раса наследует диапазон вида.
     *
     * @return void
     */
    public function testRaceInheritsSpeciesHeight(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('human', 'species', ['height' => $this->height(7, 9, 11)]),
            $this->rule('alierets', 'race', ['parent_race_code' => 'human']),
        ], []);

        $range = (new CharacterHeight())->range($slice, 'alierets');

        self::assertSame(7, $range->getMin()->getBase());
        self::assertSame(9, $range->getAverage()->getBase());
        self::assertSame(11, $range->getMax()->getBase());
    }

    /**
     * Ближайшая раса переопределяет вид.
     *
     * @return void
     */
    public function testRaceOverridesSpeciesHeight(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('human', 'species', ['height' => $this->height(7, 9, 11)]),
            $this->rule('kogir', 'race', [
                'parent_race_code' => 'human',
                'height' => $this->height(8, 10, 12),
            ]),
        ], []);

        $range = (new CharacterHeight())->range($slice, 'kogir');

        self::assertSame(8, $range->getMin()->getBase());
        self::assertSame(10, $range->getAverage()->getBase());
    }

    /**
     * Без выбора берётся среднее; выбор вне диапазона прижимается.
     *
     * @return void
     */
    public function testResolveUsesAverageAndClamps(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('dwarves', 'species', ['height' => $this->height(6, 7, 8)]),
            $this->rule('turim', 'race', ['parent_race_code' => 'dwarves']),
        ], []);
        $height = new CharacterHeight();

        $average = $height->resolve($slice, 'turim', null);
        $low = $height->resolve($slice, 'turim', ['base' => 4, 'size' => -3]);
        $high = $height->resolve($slice, 'turim', ['base' => 10, 'size' => -3]);

        self::assertSame(7, $average->getBase());
        self::assertSame(6, $low->getBase());
        self::assertSame(8, $high->getBase());
    }

    /**
     * Без диапазона действует человеческое среднее.
     *
     * @return void
     */
    public function testFallbackIsHumanAverage(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('old-race', 'race', []),
        ], []);

        $range = (new CharacterHeight())->range($slice, 'old-race');

        self::assertSame(CharacterHeight::DEFAULT_BASE, $range->getAverage()->getBase());
        self::assertSame(CharacterHeight::DEFAULT_SIZE, $range->getAverage()->getSize());
    }

    /**
     * Диапазон роста в формате правила.
     *
     * @param int $min Нижняя граница базы.
     * @param int $avg Среднее базы.
     * @param int $max Верхняя граница базы.
     *
     * @return array<string, array{base: int, size: int}> Документ.
     */
    private function height(int $min, int $avg, int $max): array
    {
        return [
            'min' => ['base' => $min, 'size' => -3],
            'avg' => ['base' => $avg, 'size' => -3],
            'max' => ['base' => $max, 'size' => -3],
        ];
    }

    /**
     * Живое правило среза.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Спека.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(10, 1, $code, true, $type, $code, '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
