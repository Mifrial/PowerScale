<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterLiveSenses;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterAbilityGrantReader;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterGrantParameters;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Временные чувства из игры в живом листе.
 */
final class CharacterLiveSensesRuntimeTest extends TestCase
{
    /**
     * Временное чувство появляется, складывается и участвует в лучшем бонусе.
     *
     * @return void
     */
    public function testRuntimeSenseIsMerged(): void
    {
        $senses = $this->senses();

        $rows = $senses->rows($this->slice(), $this->choices(), [], [], [
            [
                'ruleCode' => 'magic-sensation',
                'value' => -3,
                'status' => 'imprecise',
                'radius' => ['base' => 4, 'size' => -1],
                'sourceRuleCode' => 'magic-perception',
            ],
        ]);

        self::assertCount(1, $rows);
        self::assertSame('magic-sensation', $rows[0]['ruleCode']);
        self::assertSame(-3, $rows[0]['value']);
        self::assertSame('imprecise', $rows[0]['status']);
        self::assertSame(['base' => 4, 'size' => -1], $rows[0]['radius']);
        self::assertSame(
            [['sourceRuleCode' => 'magic-perception', 'delta' => -3]],
            $rows[0]['modifiers'],
        );
        self::assertSame(['source' => 'magic-sensation', 'delta' => -3], $senses->bestDelta($rows));
    }

    /**
     * Два источника одного чувства складываются.
     *
     * @return void
     */
    public function testRuntimeSensesOfOneCodeAreSummed(): void
    {
        $rows = $this->senses()->rows($this->slice(), $this->choices(), [], [], [
            ['ruleCode' => 'magic-sensation', 'value' => -3],
            ['ruleCode' => 'magic-sensation', 'value' => 1],
        ]);

        self::assertCount(1, $rows);
        self::assertSame(-2, $rows[0]['value']);
    }

    /**
     * Без временных строк чувства нет: правило не auto_add и грантов нет.
     *
     * @return void
     */
    public function testNoRuntimeSenseLeavesSenseAbsent(): void
    {
        self::assertSame([], $this->senses()->rows($this->slice(), $this->choices(), [], []));
    }

    /**
     * Неизвестный код чувства — отказ, а не молчаливый пропуск.
     *
     * @return void
     */
    public function testUnknownRuntimeSenseIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->senses()->rows($this->slice(), $this->choices(), [], [], [
            ['ruleCode' => 'unknown-sense', 'value' => 1],
        ]);
    }

    /**
     * Битая строка радиуса — отказ.
     *
     * @return void
     */
    public function testBrokenRuntimeRadiusIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->senses()->rows($this->slice(), $this->choices(), [], [], [
            ['ruleCode' => 'magic-sensation', 'value' => 1, 'radius' => ['base' => 1]],
        ]);
    }

    /**
     * Состояние со sense_status лишает чувства.
     *
     * @return void
     */
    public function testStateRemovesSense(): void
    {
        $slice = $this->stateSlice();
        $states = [['stateRuleCode' => 'blindness', 'value' => 1]];
        $rows = $this->senses()->rows($slice, $this->choices(), [], [], [], $states);
        $vision = null;
        foreach ($rows as $row) {
            if ($row['ruleCode'] === 'sense-vision') {
                $vision = $row;
            }
        }

        self::assertIsArray($vision);
        self::assertSame('absent', $vision['status']);
        self::assertSame([], $this->senses()->active($slice, $this->choices(), [], [], [], $states));
        self::assertNull($this->senses()->bestDelta($rows));
    }

    /**
     * Состояние с `senses_disabled` выключает все чувства, включая временные.
     *
     * @return void
     */
    public function testStateDisablesAllSenses(): void
    {
        $slice = $this->allSensesSlice();
        $states = [['stateRuleCode' => 'dead', 'value' => 1]];
        $rows = $this->senses()->rows($slice, $this->choices(), [], [], [
            ['ruleCode' => 'magic-sensation', 'value' => 2],
        ], $states);

        self::assertNotEmpty($rows);
        foreach ($rows as $row) {
            self::assertSame('absent', $row['status'], (string) ($row['ruleCode'] ?? ''));
        }

        self::assertSame([], $this->senses()->active($slice, $this->choices(), [], [], [], $states));
        self::assertNull($this->senses()->bestDelta($rows));
    }

    /**
     * Сервис чувств на пустых формулах.
     *
     * @return CharacterLiveSenses Сервис.
     */
    private function senses(): CharacterLiveSenses
    {
        return new CharacterLiveSenses(
            $this->createMock(IFormulaEvaluations::class),
            new CharacterAbilityGrantReader(new CharacterDonorGrants(), new CharacterRaceAbilityCodes()),
            new CharacterGrantParameters(new CharacterRaceAbilityCodes()),
        );
    }

    /**
     * Срез с одним чувством.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    10,
                    1,
                    'magic-sensation',
                    true,
                    'sense',
                    'Ощущение магии',
                    '',
                    ['type' => 'sense', 'status' => 'imprecise', 'radius' => ['base' => 0, 'size' => 0]],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
        ], []);
    }

    /**
     * Срез со зрением и состоянием слепоты.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function stateSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    11,
                    2,
                    'sense-vision',
                    true,
                    'sense',
                    'Зрение',
                    '',
                    ['type' => 'sense', 'status' => 'precise', 'radius' => ['base' => 30, 'size' => 0], 'auto_add' => true],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    12,
                    3,
                    'blindness',
                    true,
                    'state',
                    'Слепота',
                    '',
                    [
                        'value_type' => 'flag',
                        'aggregation' => 'independent',
                        'effects' => [[
                            'type' => 'sense_status',
                            'sense_code' => 'sense-vision',
                            'status' => 'absent',
                        ]],
                    ],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
        ], []);
    }

    /**
     * Срез из двух auto_add чувств и состояния смерти, выключающего чувства.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function allSensesSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    11,
                    2,
                    'sense-vision',
                    true,
                    'sense',
                    'Зрение',
                    '',
                    ['type' => 'sense', 'status' => 'precise', 'radius' => ['base' => 30, 'size' => 0], 'auto_add' => true],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    13,
                    4,
                    'sense-hearing',
                    true,
                    'sense',
                    'Слух',
                    '',
                    ['type' => 'sense', 'status' => 'precise', 'radius' => ['base' => 10, 'size' => 0], 'auto_add' => true],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    14,
                    5,
                    'magic-sensation',
                    true,
                    'sense',
                    'Ощущение магии',
                    '',
                    ['type' => 'sense', 'status' => 'imprecise', 'radius' => ['base' => 0, 'size' => 0]],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    15,
                    6,
                    'dead',
                    true,
                    'state',
                    'Мёртв',
                    '',
                    [
                        'value_type' => 'flag',
                        'aggregation' => 'max',
                        'death' => true,
                        'senses_disabled' => true,
                    ],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
        ], []);
    }

    /**
     * Выборы без способностей.
     *
     * @return CharacterChoices Выборы.
     */
    private function choices(): CharacterChoices
    {
        return new CharacterChoices('Имя', 'human', [], [], [], [], true);
    }
}
