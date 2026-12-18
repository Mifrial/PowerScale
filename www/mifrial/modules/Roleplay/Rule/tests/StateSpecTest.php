<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ApplyStateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\InjuryThresholdAdjustGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StateModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckOutcome;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ParameterCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRemoveTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Spec\AbilityGrants;
use Mifrial\Roleplay\Rule\Spec\ActionEffects;
use Mifrial\Roleplay\Rule\Spec\CheckSpecs;
use Mifrial\Roleplay\Rule\Spec\RootSpecs;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use PHPUnit\Framework\TestCase;

/**
 * Контракт универсальных состояний: параметры, тики, state_modify, пул и роли.
 */
final class StateSpecTest extends TestCase
{
    /**
     * Каталог тиков по кодам разбирается; прочие типы в нём запрещены.
     *
     * @return void
     */
    public function testTicksByCodeAreParsed(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'ticks_by_code' => [
                'lineage-energy' => [[
                    'type' => 'state_remove',
                    'target_state_code' => 'exhaustion',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                    'per_unit' => false,
                ]],
            ],
        ]);

        self::assertArrayHasKey('lineage-energy', $spec->getTicksByCode());
        $tick = $spec->getTicksByCode()['lineage-energy'][0];
        self::assertInstanceOf(StateRemoveTick::class, $tick);
        self::assertSame('exhaustion', $tick->getTargetStateCode());
        self::assertSame(1, $tick->getAmount()->getValue());

        $this->expectException(RuleSpecShapeException::class);
        RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'ticks_by_code' => [
                'lineage-energy' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'exhaustion',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                ]],
            ],
        ]);
    }

    /**
     * Параметры, границы и тики читаются из карточки состояния.
     *
     * @return void
     */
    public function testStateContractIsParsed(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
            'value_min' => 0,
            'value_max' => 12,
            'check_code' => 'check-injury',
            'check_difficulty_size' => -1,
            'parameters' => [
                ['code' => 'bandage', 'type' => 'int', 'default' => 0, 'min' => 0],
                ['code' => 'duration', 'type' => 'duration', 'default' => null],
            ],
            'ticks' => [
                ['type' => 'state_add', 'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 1]],
                ['type' => 'state_raise', 'target_state_code' => 'exhaustion', 'every' => 10],
                ['type' => 'state_value_step', 'field' => 'value',
                    'amount' => ['type' => 'fixed', 'value' => -1], 'remove_at_zero' => true],
                ['type' => 'parameter_check', 'check_code' => 'check-blood-clotting',
                    'parameter' => 'clotting', 'on_success' => 'add_rating', 'clamp_max' => 'value'],
                ['type' => 'state_check', 'check_code' => 'check-injury',
                    'target_state_code' => 'maim', 'at_least' => 40, 'step' => 10,
                    'difficulty' => ['kind' => 'exponential', 'base' => 2],
                    'write' => 'failure', 'when' => 'increased'],
                ['type' => 'damage_over_time',
                    'damage' => ['kind' => 'parameter', 'parameter' => 'strength'],
                    'damage_type_code' => 'poison-1'],
            ],
        ]);

        self::assertSame(0, $spec->getValueMin());
        self::assertSame(12, $spec->getValueMax());
        self::assertSame('check-injury', $spec->getCheckCode());
        self::assertSame(-1, $spec->getCheckDifficultySize());
        self::assertCount(2, $spec->getParameters());
        self::assertSame('bandage', $spec->getParameters()[0]->getCode());
        self::assertSame('duration', $spec->getParameters()[1]->getCode());
        self::assertNull($spec->getParameters()[1]->getDefault());

        self::assertInstanceOf(StateAddTick::class, $spec->getTicks()[0]);
        self::assertInstanceOf(StateRaiseTick::class, $spec->getTicks()[1]);
        self::assertInstanceOf(StateValueStepTick::class, $spec->getTicks()[2]);
        self::assertInstanceOf(ParameterCheckTick::class, $spec->getTicks()[3]);
        self::assertInstanceOf(StateCheckTick::class, $spec->getTicks()[4]);
        self::assertInstanceOf(DamageOverTimeTick::class, $spec->getTicks()[5]);
        self::assertSame('parameter', $spec->getTicks()[5]->getDamageKind());
        self::assertSame('strength', $spec->getTicks()[5]->getParameter());
        self::assertSame('failure', $spec->getTicks()[4]->getWrite());
    }

    /**
     * Старые флаги продолжают читаться на шаге контракта.
     *
     * @return void
     */
    public function testOldFlagsStillRead(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
            'blood_loss' => true,
            'decline_weakness' => true,
        ]);

        self::assertTrue($spec->isBloodLoss());
        self::assertTrue($spec->isDeclineWeakness());
        self::assertSame([], $spec->getParameters());
        self::assertSame([], $spec->getTicks());
    }

    /**
     * Неизвестный тип параметра — отказ.
     *
     * @return void
     */
    public function testUnknownParameterTypeIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
            'parameters' => [['code' => 'strength', 'type' => 'float']],
        ]);
    }

    /**
     * Дефолт не того типа — отказ.
     *
     * @return void
     */
    public function testWrongDefaultTypeIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
            'parameters' => [['code' => 'bandage', 'type' => 'int', 'default' => '0']],
        ]);
    }

    /**
     * state_modify — общая форма эффекта состояния.
     *
     * @return void
     */
    public function testStateModifyEffectIsParsed(): void
    {
        $effects = StateEffects::list([
            'effects' => [[
                'type' => 'state_modify',
                'target_state_code' => 'poisoning',
                'target' => 'period',
                'operation' => 'multiply',
                'value' => ['type' => 'fixed', 'value' => 2],
            ]],
        ]);

        self::assertInstanceOf(StateModifyEffect::class, $effects[0]);
        self::assertSame('period', $effects[0]->getModify()->getTarget());
        self::assertSame('multiply', $effects[0]->getModify()->getOperation());
    }

    /**
     * Цель или операция вне закрытого списка — отказ.
     *
     * @return void
     */
    public function testUnknownStateModifyTargetIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        StateEffects::list([
            'effects' => [[
                'type' => 'state_modify',
                'target_state_code' => 'poisoning',
                'target' => 'duration',
                'operation' => 'add',
                'value' => ['type' => 'fixed', 'value' => 1],
            ]],
        ]);
    }

    /**
     * Старый грант state_code/amount читается как value/add.
     *
     * @return void
     */
    public function testLegacyStateGrantReadsAsValueAdd(): void
    {
        $grants = AbilityGrants::flat([
            'grants' => [[
                'type' => 'state_modify',
                'state_code' => 'attractiveness',
                'source_code' => 'from-appearance',
                'amount' => ['type' => 'fixed', 'value' => 2],
            ]],
        ]);

        self::assertInstanceOf(StateModifyGrant::class, $grants[0]);
        self::assertSame('attractiveness', $grants[0]->getModify()->getTargetStateCode());
        self::assertSame('value', $grants[0]->getModify()->getTarget());
        self::assertSame('add', $grants[0]->getModify()->getOperation());
        self::assertTrue($grants[0]->isPermanent());
    }

    /**
     * Новый грант: permanent по умолчанию true, false только явно.
     *
     * @return void
     */
    public function testNewStateGrantPermanentDefaultsTrue(): void
    {
        $base = [
            'type' => 'state_modify',
            'target_state_code' => 'wound',
            'target' => 'damage',
            'operation' => 'divide',
            'value' => ['type' => 'fixed', 'value' => 3],
            'source_code' => 'from-wooden-flesh',
        ];

        $grants = AbilityGrants::flat(['grants' => [$base]]);
        self::assertTrue($grants[0]->isPermanent());

        $grants = AbilityGrants::flat(['grants' => [$base + ['permanent' => false]]]);
        self::assertFalse($grants[0]->isPermanent());
    }

    /**
     * Старая и новая форма в одном гранте — отказ.
     *
     * @return void
     */
    public function testMixedStateGrantFormIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat([
            'grants' => [[
                'type' => 'state_modify',
                'state_code' => 'attractiveness',
                'amount' => 1,
                'target' => 'value',
            ]],
        ]);
    }

    /**
     * roll_pool читается и проверяет границы.
     *
     * @return void
     */
    public function testRollPoolIsParsed(): void
    {
        $check = CheckSpecs::check([
            'allowed_modes' => 'dialog',
            'roll_pool' => ['dice_count' => 4, 'die_faces' => 6],
        ]);

        self::assertNotNull($check->getRollPool());
        self::assertSame(4, $check->getRollPool()->getDiceCount());
        self::assertSame(6, $check->getRollPool()->getDieFaces());

        $this->expectException(RuleSpecShapeException::class);
        CheckSpecs::check([
            'allowed_modes' => 'dialog',
            'roll_pool' => ['dice_count' => 0],
        ]);
    }

    /**
     * Роль исхода упадка читается из карточки проверки.
     *
     * @return void
     */
    public function testOutcomeRoleIsParsed(): void
    {
        $check = CheckSpecs::check([
            'allowed_modes' => 'dialog',
            'outcomes' => [
                ['rating' => -1, 'state_rule_code' => 'weakness', 'role' => 'weakness'],
                ['max_rating' => -3, 'state_rule_code' => 'unconscious', 'role' => 'unconscious'],
            ],
        ]);

        self::assertCount(2, $check->getOutcomes());
        self::assertInstanceOf(CheckOutcome::class, $check->getOutcomes()[0]);
        self::assertSame('weakness', $check->getOutcomes()[0]->getRole());
        self::assertSame('unconscious', $check->getOutcomes()[1]->getRole());
    }

    /**
     * apply_state несёт параметры экземпляра и код источника яда.
     *
     * @return void
     */
    public function testApplyStateCarriesParametersAndSource(): void
    {
        $effects = ActionEffects::list([
            'action_effects' => [[
                'type' => 'apply_state',
                'state_code' => 'poisoning',
                'amount' => 3,
                'parameters' => ['strength' => ['base' => 2, 'size' => 0]],
                'source_rule_code' => 'poison-scorpion',
            ]],
        ]);

        self::assertInstanceOf(ApplyStateEffect::class, $effects[0]);
        self::assertSame(['strength' => ['base' => 2, 'size' => 0]], $effects[0]->getParameters());
        self::assertSame('poison-scorpion', $effects[0]->getSourceRuleCode());
    }

    /**
     * Дефолты PoisonSpec: периодичность и затухание.
     *
     * @return void
     */
    public function testPoisonDefaultsAreParsed(): void
    {
        $spec = RootSpecs::poison([
            'damage_type_code' => 'poison-1',
            'target_state_code' => 'poisoning',
            'default_strength' => ['base' => 2, 'size' => 0],
            'default_periodicity' => ['kind' => 'literal', 'value' => 2, 'step' => 'turn'],
            'default_decay' => ['kind' => 'fixed', 'value' => 1],
            'default_delay' => 600,
        ]);

        self::assertSame('poisoning', $spec->getTargetStateCode());
        self::assertNotNull($spec->getDefaultPeriodicity());
        self::assertSame(2, $spec->getDefaultPeriodicity()->getValue());
        self::assertNotNull($spec->getDefaultDecay());
        self::assertSame('fixed', $spec->getDefaultDecay()->getKind());
        self::assertSame(600, $spec->getDefaultDelay());
    }

    /**
     * Пороги увечья: нет поля — умолчания, явные числа читаются.
     *
     * @return void
     */
    public function testMaimThresholdsAreParsed(): void
    {
        $base = RootSpecs::state(['value_type' => 'number', 'aggregation' => 'independent', 'maim' => true]);
        self::assertSame(MaimThresholds::defaults()->toArray(), $base->getMaimThresholds()->toArray());

        $explicit = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'independent',
            'maim' => true,
            'maim_thresholds' => [
                'permanent_fives' => 2,
                'lethal_sixes' => 4,
            ],
        ]);

        self::assertSame(2, $explicit->getMaimThresholds()->getPermanentFives());
        self::assertSame(4, $explicit->getMaimThresholds()->getLethalSixes());
        self::assertSame(2, $explicit->getMaimThresholds()->getPermanentSixes());
    }

    /**
     * Грант сдвига порога: имя порога проверяется.
     *
     * @return void
     */
    public function testInjuryThresholdGrantIsParsed(): void
    {
        $grants = AbilityGrants::flat([
            'grants' => [[
                'type' => 'injury_threshold_adjust',
                'threshold' => 'permanent_fives',
                'amount' => 1,
            ]],
        ]);

        self::assertInstanceOf(InjuryThresholdAdjustGrant::class, $grants[0]);
        self::assertSame('permanent_fives', $grants[0]->getThreshold());
        self::assertSame(1, $grants[0]->getAmount());
        self::assertTrue($grants[0]->isPermanent());
    }

    /**
     * Неизвестный порог — отказ.
     *
     * @return void
     */
    public function testUnknownInjuryThresholdIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        AbilityGrants::flat([
            'grants' => [[
                'type' => 'injury_threshold_adjust',
                'threshold' => 'permanent_sevens',
                'amount' => 1,
            ]],
        ]);
    }

    /**
     * Смерть и проверка смерти читаются из карточки состояния.
     *
     * @return void
     */
    public function testDeathFieldsAreParsed(): void
    {
        $dead = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'death' => true,
        ]);

        self::assertTrue($dead->isDeath());
        self::assertNull($dead->getDeathCheckCode());

        $maim = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
            'death_check_code' => 'check-death',
        ]);

        self::assertFalse($maim->isDeath());
        self::assertSame('check-death', $maim->getDeathCheckCode());

        $plain = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
        ]);

        self::assertFalse($plain->isDeath());
        self::assertNull($plain->getDeathCheckCode());
        self::assertFalse($plain->isSensesDisabled());
    }

    /**
     * Флаг «выключает все чувства» читается из карточки состояния.
     *
     * @return void
     */
    public function testSensesDisabledIsParsed(): void
    {
        $dead = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
            'death' => true,
            'senses_disabled' => true,
        ]);

        self::assertTrue($dead->isSensesDisabled());

        $plain = RootSpecs::state([
            'value_type' => 'flag',
            'aggregation' => 'max',
        ]);

        self::assertFalse($plain->isSensesDisabled());
    }

    /**
     * Порог смертельного провала читается из `maim_thresholds`.
     *
     * @return void
     */
    public function testLethalFailureIsParsed(): void
    {
        $spec = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
            'maim_thresholds' => ['lethal_failure' => 8],
        ]);

        self::assertSame(8, $spec->getMaimThresholds()->getLethalFailure());

        $without = RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
            'maim_thresholds' => ['permanent_sixes' => 3],
        ]);

        self::assertNull($without->getMaimThresholds()->getLethalFailure());
    }
}
