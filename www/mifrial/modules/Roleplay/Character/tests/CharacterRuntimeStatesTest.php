<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterRuntimeStates;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Character\Service\Sheet\StateFieldModifiers;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Временные состояния цели: отдельные строки, без переписывания документа.
 */
final class CharacterRuntimeStatesTest extends TestCase
{
    /**
     * Временная строка добавляется следом, хранимая не меняется.
     *
     * @return void
     */
    public function testAppendsRuntimeRowAfterStored(): void
    {
        $sheet = ['states' => [['stateRuleCode' => 'weak', 'id' => 3]]];

        $merged = $this->append($sheet, [$this->runtime('weak')]);

        self::assertCount(2, $merged['states']);
        self::assertSame(['stateRuleCode' => 'weak', 'id' => 3], $merged['states'][0]);
        self::assertTrue($merged['states'][1]['runtime']);
        self::assertArrayNotHasKey('id', $merged['states'][1]);
    }

    /**
     * Пустой набор эффектов не трогает лист.
     *
     * @return void
     */
    public function testSheetWithoutRuntimeRowsIsUntouched(): void
    {
        $sheet = ['states' => [['stateRuleCode' => 'weak', 'id' => 3]]];

        self::assertSame($sheet, $this->append($sheet, []));
    }

    /**
     * Повторный пересчёт не дублирует строку с тем же `runtimeId`.
     *
     * @return void
     */
    public function testKnownRuntimeIdIsNotAddedTwice(): void
    {
        $row = $this->runtime('weak');
        $sheet = ['states' => [$row]];

        self::assertSame($sheet, $this->append($sheet, [$row]));
    }

    /**
     * Агрегацию делает проекция, а не документ листа.
     *
     * @return void
     */
    public function testProjectionAggregatesAppendedRows(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
        ], []);
        $sheet = $this->append(
            ['states' => [['stateRuleCode' => 'exhaustion', 'value' => 2, 'id' => 1]]],
            [$this->runtime('exhaustion', 3)],
        );
        $fields = (new StateEffectiveFields(new FormulaEvaluations(), new StateFieldModifiers()))
            ->build($slice, $sheet, new FormulaContext());

        self::assertCount(2, $sheet['states']);
        self::assertSame(5, $fields['exhaustion']['total']);
    }

    /**
     * Лист с временными состояниями.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, array<string, mixed>> $runtime Временные строки.
     *
     * @return array<string, mixed> Лист.
     */
    private function append(array $sheet, array $runtime): array
    {
        return (new CharacterRuntimeStates())->append($sheet, $runtime);
    }

    /**
     * Срез состояний.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('weak', ['value_type' => 'flag', 'aggregation' => 'independent']),
            $this->rule('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
        ], []);
    }

    /**
     * Временная строка состояния.
     *
     * @param string $code Код.
     * @param int|null $value Значение.
     * @param string $effectKey Ключ эффекта.
     *
     * @return array<string, mixed> Строка.
     */
    private function runtime(string $code, ?int $value = null, string $effectKey = 'effect:1:'): array
    {
        $row = [
            'stateRuleCode' => $code,
            'value' => $value ?? 1,
            'runtimeId' => $effectKey . $code,
            'runtime' => true,
        ];

        return $row;
    }

    /**
     * Карточка state.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Документ spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'state', 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
