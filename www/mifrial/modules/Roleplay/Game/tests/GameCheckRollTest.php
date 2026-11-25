<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Closure;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameCheckRoll;
use Mifrial\Roleplay\Mechanic\Dto\CheckRating;
use Mifrial\Roleplay\Mechanic\Dto\ResolveActiveOptions;
use Mifrial\Roleplay\Mechanic\Dto\RollAdjustment;
use Mifrial\Roleplay\Mechanic\Dto\RollAdvantage;
use Mifrial\Roleplay\Mechanic\Dto\RollMechanicPayload;
use Mifrial\Roleplay\Mechanic\Dto\RollResult;
use Mifrial\Roleplay\Mechanic\Dto\RollSpec;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanicRolls;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет pure-границу размерного auto-fail попадания.
 */
final class GameCheckRollTest extends TestCase
{
    /**
     * Размерный ноль не является auto-fail, а минимум и значения ниже него являются.
     *
     * @return void
     */
    public function testCombatAutoFailUsesDimensionalMinimum(): void
    {
        $roll = new GameCheckRoll(
            $this->createStub(ICharacterRuleSlices::class),
            $this->createStub(ICharacters::class),
            $this->createStub(IMechanics::class),
            $this->createStub(IMechanicRolls::class),
            $this->createStub(ICharacterFormulaContexts::class),
        );

        self::assertFalse($roll->isCombatAutoFail(['base' => 0, 'size' => 0]));
        self::assertFalse($roll->isCombatAutoFail(['base' => 0, 'size' => 3]));
        self::assertTrue($roll->isCombatAutoFail(['base' => 0, 'size' => -1]));
        self::assertTrue($roll->isCombatAutoFail(['base' => 0, 'size' => -3]));
        self::assertTrue($roll->isCombatAutoFail(['base' => -1, 'size' => 0]));
    }

    /**
     * Проверяет auto-fail по размерному roll внутри полного результата атакующего.
     *
     * @return void
     */
    public function testAttackerResultUsesNestedRollForAutoFail(): void
    {
        $roll = new GameCheckRoll(
            $this->createStub(ICharacterRuleSlices::class),
            $this->createStub(ICharacters::class),
            $this->createStub(IMechanics::class),
            $this->createStub(IMechanicRolls::class),
            $this->createStub(ICharacterFormulaContexts::class),
        );

        $results = [
            ['difficulty' => 2, 'roll' => ['base' => 1, 'size' => 0], 'success' => 1, 'rating' => 1],
            ['difficulty' => 2, 'roll' => ['base' => 0, 'size' => 0], 'success' => 1, 'rating' => 1],
            ['difficulty' => 2, 'roll' => ['base' => 0, 'size' => -1], 'success' => 0, 'rating' => 0],
        ];

        self::assertFalse($roll->isCombatAutoFail($results[0]['roll']));
        self::assertFalse($roll->isCombatAutoFail($results[1]['roll']));
        self::assertTrue($roll->isCombatAutoFail($results[2]['roll']));
    }

    /**
     * Настройка карточки доезжает до RollSpec.
     *
     * @return void
     */
    public function testThrowHitWithMasteryPassesRollAdjustment(): void
    {
        $captured = [];
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->hitSlice(3, 4));
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createMock(IMechanicRolls::class);
        $rolls->expects(self::once())
            ->method('roll')
            ->willReturnCallback(
                function (
                    RollSpec $spec,
                    Closure $rng,
                    array $bindings,
                    array $mechanicRecords,
                    ResolveActiveOptions $options,
                ) use (&$captured): RollResult {
                    $captured[] = $spec;

                    return new RollResult($spec, [], [], [], [], 0, null);
                },
            );
        $rolls->method('rate')->willReturn(new CheckRating(false, 0));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $this->createStub(ICharacterFormulaContexts::class),
        );
        $adjustment = new RollAdjustment([5 => 6, 2 => 1], 1, -1);

        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            null,
            ['base' => 0, 'size' => 0],
            [],
            $adjustment,
        );

        self::assertCount(1, $captured);
        self::assertSame($adjustment, $captured[0]->getAdjustment());
    }

    /**
     * Live CheckSpec, payload neutral fallback and selected profile keep precedence.
     *
     * @return void
     */
    public function testEfficiencyPrecedenceKeepsDimensionalRollSeparateFromRating(): void
    {
        $defaultEfficiency = 2;
        $captured = [];
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            function () use (&$defaultEfficiency): CharacterRuleSlice {
                return $this->hitSlice($defaultEfficiency, 4);
            },
        );
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createMock(IMechanicRolls::class);
        $rolls->expects(self::exactly(4))
            ->method('roll')
            ->willReturnCallback(
                function (
                    RollSpec $spec,
                    Closure $rng,
                    array $bindings,
                    array $mechanicRecords,
                    ResolveActiveOptions $options,
                ) use (&$captured): RollResult {
                    $captured[] = $spec;

                    return new RollResult($spec, [], [], [], [], 0, null);
                },
            );
        $rolls->method('rate')->willReturn(new CheckRating(false, 0));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $this->createStub(ICharacterFormulaContexts::class),
        );

        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            null,
            ['base' => 0, 'size' => 0],
        );
        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            new DimensionalNumber(5, 2),
            ['base' => 0, 'size' => 0],
        );

        $defaultEfficiency = null;
        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            null,
            ['base' => 0, 'size' => 0],
        );

        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            new DimensionalNumber(6, 0),
            ['base' => 0, 'size' => 0],
        );

        $resolved = (new RollSpec(2, 6, 3, 0))->withRollDefaults(
            new RollMechanicPayload(efficiency: 4, dieSize: 2),
        );

        self::assertSame(2, $captured[0]->getEfficiency());
        self::assertSame(1, $captured[0]->getDieSize());
        self::assertSame(5, $captured[1]->getEfficiency());
        self::assertSame(3, $captured[1]->getDieSize());
        self::assertSame(3, $captured[2]->getEfficiency());
        self::assertSame(1, $captured[2]->getDieSize());
        self::assertSame(6, $captured[3]->getEfficiency());
        self::assertSame(1, $captured[3]->getDieSize());
        self::assertSame(4, $resolved->getEfficiency());
        self::assertSame(2, $resolved->getDieSize());
    }

    /**
     * Явные преимущества действия попадают в бросок вместе с состоянием.
     *
     * @return void
     */
    public function testHitMergesExplicitAdvantages(): void
    {
        $captured = null;
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->hitSlice(null, 1));
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createStub(IMechanicRolls::class);
        $rolls->method('roll')->willReturnCallback(
            function (RollSpec $spec) use (&$captured): RollResult {
                $captured = $spec;

                return new RollResult($spec, [], [], [], [], 0, null);
            },
        );
        $rolls->method('rate')->willReturn(new CheckRating(false, 0));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $this->createStub(ICharacterFormulaContexts::class),
        );

        $roll->throwHitWithMastery(
            1,
            1,
            'hit',
            [],
            new DimensionalNumber(2, 1),
            null,
            ['base' => 0, 'size' => 0],
            [new RollAdvantage('circumstances', -2)],
        );

        self::assertInstanceOf(RollSpec::class, $captured);
        self::assertCount(1, $captured->getAdvantages());
        self::assertSame('circumstances', $captured->getAdvantages()[0]->getSourceCode());
        self::assertSame(-2, $captured->getAdvantages()[0]->getDelta());
    }

    /**
     * Проверка берёт характеристику из живого листа, а не из снимка закупок.
     *
     * @return void
     */
    public function testCheckUsesCharacteristicFromLiveSheet(): void
    {
        $captured = null;
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->derivedCheckSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createMock(IMechanicRolls::class);
        $rolls->method('roll')->willReturnCallback(
            function (RollSpec $spec) use (&$captured): RollResult {
                $captured = $spec;

                return new RollResult($spec, [], [], [], [], 0, null);
            },
        );
        $rolls->method('rate')->willReturn(new CheckRating(true, 1));
        $contexts = $this->createMock(ICharacterFormulaContexts::class);
        $contexts->expects(self::once())
            ->method('build')
            ->with(self::callback(
                static fn (array $sheet): bool => ($sheet['characteristics'][0]['characteristicCode'] ?? null) === 'perception',
            ))
            ->willReturn(new FormulaContext([
                'perception' => new CharacteristicNumber(2, 0),
            ]));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $contexts,
        );

        $roll->throwCheck(1, 1, 'watch', 'solo', [
            'characteristics' => [
                ['characteristicCode' => 'perception', 'value' => ['base' => 2, 'size' => 0]],
            ],
            'characteristicPurchases' => [
                ['characteristicCode' => 'perception', 'value' => ['base' => 5, 'size' => 0]],
            ],
        ], null);

        self::assertInstanceOf(RollSpec::class, $captured);
        self::assertSame(2, $captured->getDiceCount());
    }

    /**
     * Размер пула характеристики становится размером успехов броска.
     *
     * @return void
     */
    public function testCheckUsesCharacteristicSizeForSuccessSize(): void
    {
        $captured = null;
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->derivedCheckSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createMock(IMechanicRolls::class);
        $rolls->method('roll')->willReturnCallback(
            function (RollSpec $spec) use (&$captured): RollResult {
                $captured = $spec;

                return new RollResult($spec, [], [], [], [], 0, null);
            },
        );
        $rolls->method('rate')->willReturn(new CheckRating(true, 1));
        $contexts = $this->createMock(ICharacterFormulaContexts::class);
        $contexts->method('build')->willReturn(new FormulaContext([
            'perception' => new CharacteristicNumber(3, 2),
        ]));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $contexts,
        );

        $roll->throwCheck(1, 1, 'watch', 'solo', [
            'characteristics' => [
                ['characteristicCode' => 'perception', 'value' => ['base' => 3, 'size' => 2]],
            ],
        ], null);

        self::assertInstanceOf(RollSpec::class, $captured);
        self::assertSame(3, $captured->getDiceCount());
        self::assertSame(2, $captured->getDieSize());
    }

    /**
     * Нет характеристики в живом листе — проверка не бросается.
     *
     * @return void
     */
    public function testCheckRejectsMissingCharacteristic(): void
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->derivedCheckSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $contexts = $this->createStub(ICharacterFormulaContexts::class);
        $contexts->method('build')->willReturn(new FormulaContext());
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $this->createStub(IMechanicRolls::class),
            $contexts,
        );

        $this->expectException(GameInvalidException::class);

        $roll->throwCheck(1, 1, 'watch', 'solo', ['characteristics' => []], null);
    }

    /**
     * Строит live hit-check с roll payload.
     *
     * @param int|null $defaultEfficiency Efficiency CheckSpec.
     * @param int $payloadEfficiency Efficiency payload.
     *
     * @return CharacterRuleSlice Срез.
     */
    /**
     * Состояние даёт преимущество из эффективной проекции.
     *
     * @return void
     */
    public function testCheckAppliesStateAdvantageFromProjection(): void
    {
        $captured = null;
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->stateCheckSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createStub(IMechanicRolls::class);
        $rolls->method('roll')->willReturnCallback(
            function (RollSpec $spec) use (&$captured): RollResult {
                $captured = $spec;

                return new RollResult($spec, [], [], [], [], 0, null);
            },
        );
        $rolls->method('rate')->willReturn(new CheckRating(true, 1));
        $contexts = $this->createStub(ICharacterFormulaContexts::class);
        $contexts->method('build')->willReturn(new FormulaContext([
            'charisma' => new CharacteristicNumber(3, 0),
        ]));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $contexts,
        );

        $roll->throwCheck(1, 1, 'notice', 'solo', [
            'stateFields' => [
                'attractiveness' => ['total' => 1, 'rows' => [['value' => 1]]],
            ],
        ], null);

        self::assertInstanceOf(RollSpec::class, $captured);
        $advantages = $captured->getAdvantages();
        self::assertCount(1, $advantages);
        self::assertSame('attractiveness', $advantages[0]->getSourceCode());
        self::assertSame('Состояние (Attractiveness)', $advantages[0]->getSourceLabel());
        self::assertSame(1, $advantages[0]->getDelta());
    }

    /**
     * Scoped characteristic_modify состояния меняет пул только своей проверки.
     *
     * @return void
     */
    public function testCheckAppliesScopedCharacteristicModifyFromProjection(): void
    {
        $captured = [];
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->scopedCharacteristicSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $rolls = $this->createStub(IMechanicRolls::class);
        $rolls->method('roll')->willReturnCallback(
            function (RollSpec $spec) use (&$captured): RollResult {
                $captured[] = $spec;

                return new RollResult($spec, [], [], [], [], 0, null);
            },
        );
        $rolls->method('rate')->willReturn(new CheckRating(true, 1));
        $contexts = $this->createStub(ICharacterFormulaContexts::class);
        $contexts->method('build')->willReturn(new FormulaContext([
            'charisma' => new CharacteristicNumber(3, 0),
        ]));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $rolls,
            $contexts,
        );
        $sheet = [
            'stateFields' => [
                'focus' => ['total' => 1, 'rows' => [['value' => 1]]],
            ],
            'characteristics' => [
                ['characteristicCode' => 'charisma', 'value' => ['base' => 3, 'size' => 0]],
            ],
        ];

        $roll->throwCheck(1, 1, 'notice', 'solo', $sheet, null);
        $roll->throwCheck(1, 1, 'stealth', 'solo', $sheet, null);

        self::assertCount(2, $captured);
        self::assertSame(4, $captured[0]->getDiceCount());
        self::assertSame(3, $captured[1]->getDiceCount());
    }

    /**
     * Срез с scoped characteristic_modify на проверку `notice`.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function scopedCharacteristicSlice(): CharacterRuleSlice
    {
        $flags = [
            'damage_endurance' => false,
            'willpower' => false,
            'concentration_threshold' => false,
            'concentration_token' => false,
            'unstable_roll' => false,
            'initiative' => false,
            'dodge_soak' => false,
        ];
        $check = fn (string $code, string $name): CharacterResolvedRule => new CharacterResolvedRule(
            $this->ruleRecord($code, 'check', $name, [
                'allow_characteristic_override' => false,
                'characteristic_code' => 'charisma',
                'allowed_modes' => 'solo',
                'ordinary_root' => true,
                'concentration_token' => false,
                'willpower' => false,
                'unstable_check' => false,
                'hit_check' => false,
                'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
            ], [[
                'mechanic_id' => 5,
                'mechanic_payload' => [
                    'type' => 'roll',
                    'data' => ['diceCount' => 1, 'dieFaces' => 6, 'efficiency' => 3],
                ],
            ]]),
            [],
        );

        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [
                new CharacterResolvedRule(
                    $this->ruleRecord('charisma', 'characteristic', 'Charisma', [
                        ...$flags,
                        'automatic' => true,
                    ]),
                    [],
                ),
                new CharacterResolvedRule(
                    $this->ruleRecord('focus', 'state', 'Focus', [
                        'value_type' => 'number',
                        'aggregation' => 'sum',
                        'effects' => [[
                            'type' => 'characteristic_modify',
                            'amount' => 1,
                            'characteristic_code' => 'charisma',
                            'check_codes' => ['notice'],
                        ]],
                    ]),
                    [],
                ),
                $check('notice', 'Notice'),
                $check('stealth', 'Stealth'),
            ],
            [],
        );
    }

    /**
     * Сырые `states` без проекции — ошибка, а не молчаливое чтение.
     *
     * @return void
     */
    public function testCheckRejectsStatesWithoutProjection(): void
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($this->stateCheckSlice());
        $mechanics = $this->createStub(IMechanics::class);
        $mechanics->method('getList')->willReturn([]);
        $contexts = $this->createStub(ICharacterFormulaContexts::class);
        $contexts->method('build')->willReturn(new FormulaContext([
            'charisma' => new CharacteristicNumber(3, 0),
        ]));
        $roll = new GameCheckRoll(
            $slices,
            $this->createStub(ICharacters::class),
            $mechanics,
            $this->createStub(IMechanicRolls::class),
            $contexts,
        );

        $this->expectException(GameInvalidException::class);

        $roll->throwCheck(1, 1, 'notice', 'solo', [
            'states' => [['stateRuleCode' => 'attractiveness', 'value' => 1, 'id' => 1]],
        ], null);
    }

    /**
     * Проверка на производное восприятие.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function derivedCheckSlice(): CharacterRuleSlice
    {
        $flags = [
            'damage_endurance' => false,
            'willpower' => false,
            'concentration_threshold' => false,
            'concentration_token' => false,
            'unstable_roll' => false,
            'initiative' => false,
            'dodge_soak' => false,
        ];

        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [
                new CharacterResolvedRule($this->ruleRecord('attention', 'characteristic', 'Attention', [
                    ...$flags,
                    'automatic' => true,
                ]), []),
                new CharacterResolvedRule($this->ruleRecord('reaction', 'characteristic', 'Reaction', [
                    ...$flags,
                    'automatic' => true,
                ]), []),
                new CharacterResolvedRule($this->ruleRecord('perception', 'characteristic', 'Perception', [
                    ...$flags,
                    'formula' => 'min(attention, reaction)',
                ]), []),
                new CharacterResolvedRule($this->ruleRecord('watch', 'check', 'Watch', [
                    'allow_characteristic_override' => true,
                    'characteristic_code' => 'perception',
                    'allowed_modes' => 'both',
                    'ordinary_root' => true,
                    'concentration_token' => false,
                    'willpower' => false,
                    'unstable_check' => false,
                    'hit_check' => false,
                    'initiative' => true,
                    'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
                ], [[
                    'mechanic_id' => 5,
                    'mechanic_payload' => [
                        'type' => 'roll',
                        'data' => ['diceCount' => 1, 'dieFaces' => 6, 'efficiency' => 3],
                    ],
                ]]), []),
            ],
            [],
        );
    }

    /**
     * Проверка на характеристику с состоянием check_advantage.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function stateCheckSlice(): CharacterRuleSlice
    {
        $flags = [
            'damage_endurance' => false,
            'willpower' => false,
            'concentration_threshold' => false,
            'concentration_token' => false,
            'unstable_roll' => false,
            'initiative' => false,
            'dodge_soak' => false,
        ];

        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [
                new CharacterResolvedRule(
                    $this->ruleRecord('charisma', 'characteristic', 'Charisma', [
                        ...$flags,
                        'automatic' => true,
                    ]),
                    [],
                ),
                new CharacterResolvedRule(
                    $this->ruleRecord('attractiveness', 'state', 'Attractiveness', [
                        'value_type' => 'number',
                        'aggregation' => 'sum',
                        'effects' => [[
                            'type' => 'check_advantage',
                            'amount' => 1,
                            'characteristic_codes' => ['charisma'],
                        ]],
                    ]),
                    [],
                ),
                new CharacterResolvedRule(
                    $this->ruleRecord('notice', 'check', 'Notice', [
                        'allow_characteristic_override' => false,
                        'characteristic_code' => 'charisma',
                        'allowed_modes' => 'solo',
                        'ordinary_root' => true,
                        'concentration_token' => false,
                        'willpower' => false,
                        'unstable_check' => false,
                        'hit_check' => false,
                        'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
                    ], [[
                        'mechanic_id' => 5,
                        'mechanic_payload' => [
                            'type' => 'roll',
                            'data' => ['diceCount' => 1, 'dieFaces' => 6, 'efficiency' => 3],
                        ],
                    ]]),
                    [],
                ),
            ],
            [],
        );
    }

    /**
     * Живая версия правила.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param string $name Имя.
     * @param array<string, mixed> $spec Документ.
     * @param array<int, mixed> $mechanics Механики.
     *
     * @return RuleVersionRecord Версия.
     */
    private function ruleRecord(
        string $code,
        string $type,
        string $name,
        array $spec,
        array $mechanics = [],
    ): RuleVersionRecord {
        return new RuleVersionRecord(
            1,
            1,
            $code,
            true,
            $type,
            $name,
            '',
            $spec,
            [],
            $mechanics,
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Строит live hit-check с roll payload.
     *
     * @param int|null $defaultEfficiency Efficiency CheckSpec.
     * @param int $payloadEfficiency Efficiency payload.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function hitSlice(?int $defaultEfficiency, int $payloadEfficiency): CharacterRuleSlice
    {
        $rule = new RuleVersionRecord(
            1,
            1,
            'hit',
            true,
            'check',
            'Hit',
            '',
            [
                'allow_characteristic_override' => false,
                'allowed_modes' => 'both',
                'ordinary_root' => true,
                'default_efficiency' => $defaultEfficiency,
                'concentration_token' => false,
                'willpower' => false,
                'unstable_check' => false,
                'hit_check' => true,
                'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
            ],
            [],
            [[
                'mechanic_id' => 5,
                'mechanic_payload' => [
                    'type' => 'roll',
                    'data' => [
                        'dieFaces' => 6,
                        'efficiency' => $payloadEfficiency,
                    ],
                ],
            ]],
            'needs_work',
            '',
            DateTime::now(),
        );

        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [new CharacterResolvedRule($rule, [])],
            [],
        );
    }
}
