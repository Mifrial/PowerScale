<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterStateDeltas;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Плоские дельты характеристик: scoped-эффекты в лист не попадают.
 */
final class CharacterStateDeltasTest extends TestCase
{
    /**
     * Эффект с check_keywords не идёт в плоскую дельту.
     *
     * @return void
     */
    public function testKeywordScopedEffectIsNotFlat(): void
    {
        $deltas = (new CharacterStateDeltas())->compute(
            $this->slice([$this->state('will', ['check_keywords' => ['pain', 'emotion']])]),
            $this->sheet(['trance' => 2]),
        );

        self::assertSame([], $deltas);
    }

    /**
     * Эффект с check_codes тоже не идёт в плоскую дельту.
     *
     * @return void
     */
    public function testCodeScopedEffectIsNotFlat(): void
    {
        $deltas = (new CharacterStateDeltas())->compute(
            $this->slice([$this->state('will', ['check_codes' => ['check-fear']])]),
            $this->sheet(['trance' => 2]),
        );

        self::assertSame([], $deltas);
    }

    /**
     * Плоский эффект без scope применяется с per_unit.
     *
     * @return void
     */
    public function testFlatEffectApplies(): void
    {
        $deltas = (new CharacterStateDeltas())->compute(
            $this->slice([$this->state('will', [])]),
            $this->sheet(['trance' => 2]),
        );

        self::assertSame(['will' => [['source' => 'trance', 'delta' => 6]]], $deltas);
    }

    /**
     * Проекция с одной строкой на состояние.
     *
     * @param array<string, int> $magnitudes Величины по коду.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(array $magnitudes): array
    {
        $fields = [];
        foreach ($magnitudes as $code => $value) {
            $fields[$code] = ['total' => $value, 'rows' => [['value' => $value]]];
        }

        return ['stateFields' => $fields];
    }

    /**
     * Срез с одним состоянием.
     *
     * @param array<int, CharacterResolvedRule> $states Состояния.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $states): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $states, []);
    }

    /**
     * Состояние с characteristic_modify.
     *
     * @param string $characteristic Характеристика.
     * @param array<string, mixed> $scope Scope эффекта.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function state(string $characteristic, array $scope): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, 'trance', true, 'state', 'Trance', '', [
                'value_type' => 'number',
                'aggregation' => 'set',
                'effects' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => $characteristic,
                    'amount' => 3,
                    'per_unit' => true,
                    ...$scope,
                ]],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
