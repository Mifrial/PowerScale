<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\ResourceSpend;
use Mifrial\Roleplay\Character\Dto\ScalarResourceValue;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameActionDebt;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Долг действия: нулевой лимит не открывает неоплачиваемый слот.
 */
final class GameActionDebtTest extends TestCase
{
    /**
     * Лимит 0 при нехватке ОД — отказ, а не вечный долг.
     *
     * @return void
     */
    public function testZeroLimitRejectsUnpayableDebt(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->expectExceptionMessage('Game action points limit is zero');

        (new GameActionDebt())->plan(
            $this->slice(),
            $this->sheet(0, 0),
            [new ResourceSpend('action-points', new ScalarResourceValue(1))],
            'action-points',
            'action',
            [],
        );
    }

    /**
     * Положительный лимит открывает обычный слот долга.
     *
     * @return void
     */
    public function testPositiveLimitOpensDebt(): void
    {
        $planned = (new GameActionDebt())->plan(
            $this->slice(),
            $this->sheet(3, 0),
            [new ResourceSpend('action-points', new ScalarResourceValue(1))],
            'action-points',
            'action',
            [],
        );

        self::assertFalse($planned['open']);
        self::assertSame(1, $planned['slot']['remaining']);
        self::assertSame(1, $planned['slot']['total']);
    }

    /**
     * Нулевая цена (Ожидание) не требует лимита и не открывает долг.
     *
     * @return void
     */
    public function testZeroCostDoesNotNeedLimit(): void
    {
        $planned = (new GameActionDebt())->plan(
            $this->slice(),
            $this->sheet(0, 0),
            [],
            'action-points',
            'action',
            [],
        );

        self::assertTrue($planned['open']);
        self::assertNull($planned['slot']);
    }

    /**
     * Срез с ходовым ресурсом.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        $resource = new RuleVersionRecord(
            1,
            1,
            'action-points',
            true,
            'resource',
            'ОД',
            '',
            [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 0, 'adjustments' => []],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );

        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [new CharacterResolvedRule($resource, [])],
            [],
        );
    }

    /**
     * Лист с одной строкой ОД.
     *
     * @param int $base Лимит.
     * @param int $current Текущий запас.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(int $base, int $current): array
    {
        return [
            'resources' => [[
                'ruleCode' => 'action-points',
                'base' => $base,
                'bonuses' => [],
                'current' => $current,
            ]],
        ];
    }
}
