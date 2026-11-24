<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Character\Service\Sheet\StateFieldModifiers;
use Mifrial\Roleplay\Character\Service\Sheet\StateWorkingCopy;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Рабочая копия: операции видны следующему тику, план модификаторов зафиксирован.
 */
final class StateWorkingCopyTest extends TestCase
{
    /**
     * После patchState значение пересчитывается, а формула per_unit — нет.
     *
     * @return void
     */
    public function testReapplyKeepsFixedModifierAmount(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->state('target', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('source', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'effects' => [[
                    'type' => 'state_modify',
                    'target_state_code' => 'target',
                    'target' => 'value',
                    'operation' => 'add',
                    'value' => ['type' => 'fixed', 'value' => 2],
                    'per_unit' => true,
                ]],
            ]),
        ], []);
        $working = new StateWorkingCopy(
            $slice,
            ['states' => [
                ['stateRuleCode' => 'target', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'source', 'value' => 2, 'id' => 2],
            ]],
            new FormulaContext(),
            [],
            new StateEffectiveFields(new FormulaEvaluations(), new StateFieldModifiers()),
        );

        self::assertSame(5, $working->fields()['target']['total']);

        $working->append([['kind' => 'patchState', 'id' => 2, 'value' => 5]]);

        self::assertSame(5, $working->fields()['target']['total']);
        self::assertSame(5, $working->fields()['source']['total']);
    }

    /**
     * Новая stored-строка сразу видна в проекции.
     *
     * @return void
     */
    public function testAppendIsVisibleToNextOperation(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->state('blood', ['value_type' => 'number', 'aggregation' => 'sum']),
        ], []);
        $working = new StateWorkingCopy(
            $slice,
            ['states' => []],
            new FormulaContext(),
            [],
            new StateEffectiveFields(new FormulaEvaluations(), new StateFieldModifiers()),
        );

        $working->append([['kind' => 'putState', 'stateRuleCode' => 'blood', 'value' => 3]]);

        self::assertSame(3, $working->fields()['blood']['total']);
        self::assertSame(3, $working->sheet()['states'][0]['value']);
    }

    /**
     * Состояние.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Поля spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function state(string $code, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'state', $code, '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
