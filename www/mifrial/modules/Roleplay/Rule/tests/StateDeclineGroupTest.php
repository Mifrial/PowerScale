<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\CheckDifficulty;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckOutcome;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Service\StateDeclineGroup;
use PHPUnit\Framework\TestCase;

/**
 * Ранги упадка из ролей исходов, а не из позиции.
 */
final class StateDeclineGroupTest extends TestCase
{
    /**
     * Роль задаёт ранг; обычные исходы в группу не входят.
     *
     * @return void
     */
    public function testRolesSetRank(): void
    {
        $group = StateDeclineGroup::index([
            $this->check([
                new CheckOutcome(1, null, 'weak', 'weakness'),
                new CheckOutcome(2, null, 'disabled', 'disabled'),
                new CheckOutcome(3, null, 'unconscious', 'unconscious'),
                new CheckOutcome(4, null, 'other'),
            ]),
        ]);

        self::assertSame(1, $group->rankOfState('weak'));
        self::assertSame(2, $group->rankOfState('disabled'));
        self::assertSame(3, $group->rankOfState('unconscious'));
        self::assertNull($group->rankOfState('other'));
        self::assertSame(3, $group->topRank());
        self::assertSame(['weak', 'disabled', 'unconscious'], $group->codes());
    }

    /**
     * Один код с двумя ролями — отказ.
     *
     * @return void
     */
    public function testConflictingRolesAreRejected(): void
    {
        $this->expectException(RuleInvalidException::class);

        StateDeclineGroup::index([
            $this->check([new CheckOutcome(1, null, 'weak', 'weakness')]),
            $this->check([new CheckOutcome(2, null, 'weak', 'disabled')]),
        ]);
    }

    /**
     * Исход с ролью без кода — отказ.
     *
     * @return void
     */
    public function testRoleWithoutCodeIsRejected(): void
    {
        $this->expectException(RuleInvalidException::class);

        StateDeclineGroup::index([$this->check([new CheckOutcome(1, null, null, 'weakness')])]);
    }

    /**
     * Проверка с исходами.
     *
     * @param array<int, CheckOutcome> $outcomes Исходы.
     *
     * @return CheckSpec Проверка.
     */
    private function check(array $outcomes): CheckSpec
    {
        return new CheckSpec(
            null,
            'will',
            false,
            null,
            new CheckDifficulty('none', ''),
            '',
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            null,
            null,
            $outcomes,
        );
    }
}
