<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameConcomitant;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use PHPUnit\Framework\TestCase;

/**
 * Арифметика сопутствующих действий: цель, кредит, завершение и очистка.
 */
final class GameConcomitantTest extends TestCase
{
    /**
     * Целое в компоненте ОД — цель в очках.
     *
     * @return void
     */
    public function testPointsTargetFromIntegerComponent(): void
    {
        $target = (new GameConcomitant())->targetOf($this->spec([
            'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
        ]));

        self::assertSame(
            ['kind' => 'points', 'amount' => 2, 'resource_code' => 'action-points'],
            $target,
        );
    }

    /**
     * Ход — цель в целых лимитах.
     *
     * @return void
     */
    public function testTurnTargetFromTurnAmount(): void
    {
        $target = (new GameConcomitant())->targetOf($this->spec([
            'action_components' => [[
                'type' => 'resource',
                'resource_code' => 'action-points',
                'amount' => ['type' => 'turn', 'count' => 2],
            ]],
        ]));

        self::assertSame(
            ['kind' => 'turn', 'amount' => 2, 'resource_code' => 'action-points'],
            $target,
        );
    }

    /**
     * Размерная сумма, смешение видов и чужие ресурсы — отказ.
     *
     * @return void
     */
    public function testInvalidTargetsAreRejected(): void
    {
        $rules = new GameConcomitant();
        foreach ([
            [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => ['base' => 2, 'size' => 0]]],
            [[
                'type' => 'resource',
                'resource_code' => 'action-points',
                'amount' => ['type' => 'turn', 'count' => 1],
            ], ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
            [
                ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2],
                ['type' => 'resource', 'resource_code' => 'mana', 'amount' => 2],
            ],
        ] as $components) {
            try {
                $rules->targetOf($this->spec(['action_components' => $components]));
                self::fail('Game concomitant target must be rejected');
            } catch (GameInvalidException) {
                self::assertTrue(true);
            }
        }
    }

    /**
     * Кредит прибавляется всем попутчикам, режет по цели и снимает завершённых.
     *
     * @return void
     */
    public function testCreditReachesAllRidersAndCompletes(): void
    {
        $rules = new GameConcomitant();
        $rider = [
            'action_code' => 'dragon-blood',
            'target' => ['kind' => 'points', 'amount' => 2, 'resource_code' => 'action-points'],
            'progress' => 0,
            'parameters' => ['x' => 1],
            'state_parameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ];
        $progress = $rules->declare([], 'character:1', $rider);
        $progress = $rules->declare($progress, 'character:1', ['action_code' => 'other'] + $rider);

        $credited = $rules->credit($progress, 'character:1', 1);
        self::assertSame(1, $credited['character:1']['riders']['dragon-blood']['progress']);
        self::assertSame([], $rules->completed($rules->riders($credited, 'character:1'), 0));

        $credited = $rules->credit($credited, 'character:1', 1);
        self::assertSame(['dragon-blood', 'other'], $rules->completed($rules->riders($credited, 'character:1'), 0));

        $cleared = $rules->remove($credited, 'character:1', ['dragon-blood', 'other']);
        self::assertSame([], $cleared);
    }

    /**
     * Цель «ход» пересчитывается по живому лимиту.
     *
     * @return void
     */
    public function testTurnTargetUsesLiveLimit(): void
    {
        $rules = new GameConcomitant();
        $rider = [
            'action_code' => 'dragon-blood',
            'target' => ['kind' => 'turn', 'amount' => 1, 'resource_code' => 'action-points'],
            'progress' => 5,
        ];

        self::assertSame(6, $rules->requiredOf($rider, 6));
        self::assertFalse($rules->reached($rider, 6));
        self::assertTrue($rules->reached($rider, 5));
    }

    /**
     * Сводка несёт цель, прогресс и выбранные коды.
     *
     * @return void
     */
    public function testSummaryCarriesRequiredAndCodes(): void
    {
        $summary = (new GameConcomitant())->summary([
            'action_code' => 'dragon-blood',
            'target' => ['kind' => 'points', 'amount' => 2, 'resource_code' => 'action-points'],
            'progress' => 1,
            'state_parameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ], 0);

        self::assertSame(
            ['actionCode' => 'dragon-blood', 'progress' => 1, 'required' => 2, 'kind' => 'points', 'codes' => ['lineage-strength']],
            $summary,
        );
    }

    /**
     * Спека действия.
     *
     * @param array<string, mixed> $fields Поля.
     *
     * @return AbilityActionSpec Спека.
     */
    private function spec(array $fields): AbilityActionSpec
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    1,
                    1,
                    'card',
                    true,
                    'ability',
                    'Card',
                    '',
                    ['type' => 'action', ...$fields],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
        ], []);
        $spec = $slice->findLive('card')?->getSpec();
        self::assertInstanceOf(AbilityActionSpec::class, $spec);

        return $spec;
    }
}
