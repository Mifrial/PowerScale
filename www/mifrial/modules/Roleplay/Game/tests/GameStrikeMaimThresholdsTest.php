<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameStrikeConsequenceRules;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Пороги увечья: флаги по граням и sidecar срока.
 */
final class GameStrikeMaimThresholdsTest extends TestCase
{
    /**
     * Две шестёрки и пятёрка — постоянное увечье по базовым порогам.
     *
     * @return void
     */
    public function testBasePermanentThreshold(): void
    {
        $flags = $this->rules()->maimFlags(['adjustedRolls' => [6, 6, 5, 3]], MaimThresholds::defaults());

        self::assertTrue($flags['permanent']);
        self::assertFalse($flags['lethal']);
        self::assertFalse($flags['disfiguring']);
    }

    /**
     * «Восстанавливаемость» требует ещё одну пятёрку.
     *
     * @return void
     */
    public function testRaisedPermanentFives(): void
    {
        $thresholds = MaimThresholds::defaults()->with([MaimThresholds::PERMANENT_FIVES => 1]);
        $flags = $this->rules()->maimFlags(['adjustedRolls' => [6, 6, 5, 3]], $thresholds);

        self::assertFalse($flags['permanent']);

        $flags = $this->rules()->maimFlags(['adjustedRolls' => [6, 6, 5, 5]], $thresholds);
        self::assertTrue($flags['permanent']);
    }

    /**
     * Три шестёрки — смертельное, две шестёрки и четвёрка — обезображивающее.
     *
     * @return void
     */
    public function testLethalAndDisfiguring(): void
    {
        $rules = $this->rules();

        $lethal = $rules->maimFlags(['adjustedRolls' => [6, 6, 6, 1]], MaimThresholds::defaults());
        self::assertTrue($lethal['lethal']);

        $disfiguring = $rules->maimFlags(['adjustedRolls' => [6, 6, 4, 2]], MaimThresholds::defaults());
        self::assertTrue($disfiguring['disfiguring']);
        self::assertFalse($disfiguring['permanent']);
    }

    /**
     * Грани после сброса важнее сырых.
     *
     * @return void
     */
    public function testAdjustedRollsWin(): void
    {
        $flags = $this->rules()->maimFlags(
            ['faces' => [6, 6, 5], 'adjustedRolls' => [1, 2, 3, 4]],
            MaimThresholds::defaults(),
        );

        self::assertFalse($flags['permanent']);
        self::assertFalse($flags['lethal']);
    }

    /**
     * Постоянное увечье не бросает срок, временное — бросает.
     *
     * @return void
     */
    public function testPermanentSidecarHasNoHeal(): void
    {
        $rules = $this->rules();

        $permanent = $rules->maimSidecar(2, ['permanent' => true, 'lethal' => false, 'disfiguring' => false]);
        self::assertTrue($permanent['permanent']);
        self::assertArrayNotHasKey('healTotal', $permanent);
        self::assertArrayNotHasKey('healUnit', $permanent);

        $temporary = $rules->maimSidecar(2);
        self::assertFalse($temporary['permanent']);
        self::assertIsInt($temporary['healTotal']);
        self::assertSame('days', $temporary['healUnit']);
    }

    /**
     * Сила увечья — минимум провала и сложности.
     *
     * @return void
     */
    public function testMaimStrengthIsCappedByDifficulty(): void
    {
        $rules = $this->rules();

        self::assertSame(8, $rules->maimStrength(12, 8));
        self::assertSame(3, $rules->maimStrength(3, 8));
        self::assertSame(0, $rules->maimStrength(0, 8));
        self::assertSame(0, $rules->maimStrength(-2, 8));
        self::assertSame(0, $rules->maimStrength(5, 0));
    }

    /**
     * Порог `lethal_failure` считает смертельность по провалу, а не по шестёркам.
     *
     * @return void
     */
    public function testLethalFailureOverridesSixes(): void
    {
        $thresholds = new MaimThresholds(3, 2, 1, 2, 1, 8);

        $flags = $this->rules()->maimFlags(['adjustedRolls' => [1, 2, 3, 4]], $thresholds, 8);
        self::assertTrue($flags['lethal']);

        $flags = $this->rules()->maimFlags(['adjustedRolls' => [6, 6, 6, 6]], $thresholds, 7);
        self::assertFalse($flags['lethal']);
    }

    /**
     * Считает без конструктора: методы не читают зависимости.
     *
     * @return GameStrikeConsequenceRules Расчёты.
     */
    private function rules(): GameStrikeConsequenceRules
    {
        return (new ReflectionClass(GameStrikeConsequenceRules::class))->newInstanceWithoutConstructor();
    }
}
