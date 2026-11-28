<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterMaimThresholds;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use PHPUnit\Framework\TestCase;

/**
 * Пороги увечья: база карточки maim и сдвиги активных способностей.
 */
final class CharacterMaimThresholdsTest extends TestCase
{
    /**
     * Без способностей остаются базовые пороги.
     *
     * @return void
     */
    public function testWithoutAbilitiesKeepsBase(): void
    {
        $thresholds = (new CharacterMaimThresholds())->resolve(
            $this->slice([$this->recovery()]),
            ['abilityLevels' => []],
            MaimThresholds::defaults(),
        );

        self::assertSame(1, $thresholds->getPermanentFives());
    }

    /**
     * «Восстанавливаемость» уровня 1 требует ещё одну пятёрку.
     *
     * @return void
     */
    public function testRecoveryRaisesPermanentFives(): void
    {
        $thresholds = (new CharacterMaimThresholds())->resolve(
            $this->slice([$this->recovery()]),
            ['abilityLevels' => ['recovery' => 1]],
            MaimThresholds::defaults(),
        );

        self::assertSame(2, $thresholds->getPermanentFives());
        self::assertSame(2, $thresholds->getPermanentSixes());
    }

    /**
     * Карточка без покупки не участвует: уровня нет в листе.
     *
     * @return void
     */
    public function testUnpurchasedCardDoesNotApply(): void
    {
        $thresholds = (new CharacterMaimThresholds())->resolve(
            $this->slice([$this->recovery()]),
            ['abilityLevels' => ['turn' => 1]],
            MaimThresholds::defaults(),
        );

        self::assertSame(1, $thresholds->getPermanentFives());
    }

    /**
     * Грант нижнего уровня без permanent не действует на верхнем.
     *
     * @return void
     */
    public function testNonPermanentLowerBlockDoesNotApply(): void
    {
        $thresholds = (new CharacterMaimThresholds())->resolve(
            $this->slice([$this->recovery([1 => false])]),
            ['abilityLevels' => ['recovery' => 2]],
            MaimThresholds::defaults(),
        );

        self::assertSame(1, $thresholds->getPermanentFives());
    }

    /**
     * Два гранта одного порога складываются.
     *
     * @return void
     */
    public function testGrantsStack(): void
    {
        $thresholds = (new CharacterMaimThresholds())->resolve(
            $this->slice([$this->recovery(), $this->recovery([1 => true], 'recovery-2')]),
            ['abilityLevels' => ['recovery' => 1, 'recovery-2' => 1]],
            MaimThresholds::defaults(),
        );

        self::assertSame(3, $thresholds->getPermanentFives());
    }

    /**
     * Способность со сдвигом порога.
     *
     * @param array<int, bool> $blocks Постоянство блоков по уровню.
     * @param string $code Код способности.
     *
     * @return RuleVersionRecord Карточка.
     */
    private function recovery(array $blocks = [1 => true], string $code = 'recovery'): RuleVersionRecord
    {
        $grants = [];
        foreach ($blocks as $level => $permanent) {
            $grants[] = [
                'level' => $level,
                'grants' => [[
                    'type' => 'injury_threshold_adjust',
                    'threshold' => MaimThresholds::PERMANENT_FIVES,
                    'amount' => 1,
                    'permanent' => $permanent,
                ]],
            ];
        }

        return new RuleVersionRecord(
            30,
            30,
            $code,
            true,
            'ability',
            'Восстанавливаемость',
            '',
            [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                'grants' => $grants,
                'parameters' => [],
                'requirements' => [],
                'parent_ability_code' => null,
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Срез с правилами.
     *
     * @param array<int, RuleVersionRecord> $rules Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $rules): CharacterRuleSlice
    {
        return new CharacterRuleSlice(
            1,
            1,
            'world',
            array_map(static fn (RuleVersionRecord $rule): CharacterResolvedRule => new CharacterResolvedRule(
                $rule,
                [],
            ), $rules),
            [],
        );
    }
}
