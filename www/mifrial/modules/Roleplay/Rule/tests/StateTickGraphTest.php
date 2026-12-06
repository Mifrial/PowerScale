<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Service\StateTickGraph;
use Mifrial\Roleplay\Rule\Spec\RootSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Топологический порядок тиков состояний.
 */
final class StateTickGraphTest extends TestCase
{
    /**
     * Цели тиков задают порядок, независимые — по коду.
     *
     * @return void
     */
    public function testOrderFollowsTickTargets(): void
    {
        $specs = [
            'maim' => $this->state([]),
            'exhaustion' => $this->state([]),
            'blood-loss' => $this->state([
                ['type' => 'state_raise', 'target_state_code' => 'exhaustion', 'every' => 10],
                ['type' => 'state_check', 'check_code' => 'check-injury',
                    'target_state_code' => 'maim', 'at_least' => 40, 'step' => 10,
                    'difficulty' => ['kind' => 'exponential', 'base' => 2],
                    'write' => 'failure'],
            ]),
            'wound' => $this->state([
                ['type' => 'state_add', 'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 1]],
            ]),
            'burning' => $this->state([
                ['type' => 'damage_over_time', 'damage' => ['kind' => 'value']],
            ]),
        ];

        $order = (new StateTickGraph())->order($specs);

        self::assertSame(
            ['burning', 'wound', 'blood-loss', 'exhaustion', 'maim'],
            $order,
        );
    }

    /**
     * Ссылка на код без спек входит в порядок как узел.
     *
     * @return void
     */
    public function testReferencedCodeWithoutSpecIsIncluded(): void
    {
        $specs = [
            'wound' => $this->state([
                ['type' => 'state_add', 'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 1]],
            ]),
        ];

        $order = (new StateTickGraph())->order($specs);

        self::assertSame(['wound', 'blood-loss'], $order);
    }

    /**
     * Цикл — ошибка публикации.
     *
     * @return void
     */
    public function testCycleIsRejected(): void
    {
        $specs = [
            'a' => $this->state([
                ['type' => 'state_add', 'target_state_code' => 'b', 'amount' => 1],
            ]),
            'b' => $this->state([
                ['type' => 'state_add', 'target_state_code' => 'a', 'amount' => 1],
            ]),
        ];

        $this->expectException(RuleInvalidException::class);

        (new StateTickGraph())->order($specs);
    }

    /**
     * Формула тика читает чужой код — он выполняется раньше.
     *
     * @return void
     */
    public function testFormulaReferenceIsEdge(): void
    {
        $specs = [
            'poisoning' => $this->state([
                ['type' => 'state_value_step', 'field' => 'duration',
                    'amount' => ['type' => 'state_total', 'state_code' => 'wound']],
            ]),
            'wound' => $this->state([
                ['type' => 'state_value_step', 'field' => 'value',
                    'amount' => ['type' => 'fixed', 'value' => -1]],
            ]),
        ];

        $order = (new StateTickGraph())->order($specs);

        self::assertSame(['wound', 'poisoning'], $order);
    }

    /**
     * Свой код в формуле ребра не даёт.
     *
     * @return void
     */
    public function testOwnFormulaReferenceIsNotEdge(): void
    {
        $specs = [
            'burning' => $this->state([
                ['type' => 'state_value_step', 'field' => 'value',
                    'amount' => ['type' => 'state_total', 'state_code' => 'burning']],
            ]),
        ];

        self::assertSame(['burning'], (new StateTickGraph())->order($specs));
    }

    /**
     * Тик по коду даёт ребро к цели снятия.
     *
     * @return void
     */
    public function testTicksByCodeTargetIsEdge(): void
    {
        $specs = [
            'exhaustion' => $this->state([]),
            'lineage' => RootSpecs::state([
                'value_type' => 'flag',
                'aggregation' => 'max',
                'ticks_by_code' => ['lineage-energy' => [[
                    'type' => 'state_remove',
                    'target_state_code' => 'exhaustion',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                ]]],
            ]),
        ];

        self::assertSame(['lineage', 'exhaustion'], (new StateTickGraph())->order($specs));
    }

    /**
     * Состояние с тиками.
     *
     * @param array<int, array<string, mixed>> $ticks Тики.
     *
     * @return StateSpec Спека.
     */
    private function state(array $ticks): StateSpec
    {
        return RootSpecs::state([
            'value_type' => 'number',
            'aggregation' => 'sum',
            'ticks' => $ticks,
        ]);
    }
}
