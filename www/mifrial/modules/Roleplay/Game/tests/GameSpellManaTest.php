<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Dto\GameSpellCastAppliedUpgrade;
use Mifrial\Roleplay\Game\Dto\GameSpellCastUpgradeResolution;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameSpellMana;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeResourceSpend;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет цену заёма маны предмета.
 */
final class GameSpellManaTest extends TestCase
{
    /**
     * Заём стоит мощь × x × ходы.
     *
     * @return void
     */
    public function testBorrowCostUsesPowerStepsAndTurns(): void
    {
        $plans = (new GameSpellMana())->borrowPlans(
            $this->sheet(26),
            $this->slice(),
            $this->upgrades(2),
            new CharacteristicNumber(5, 0),
            2,
            'action-points',
        );

        self::assertCount(1, $plans);
        self::assertSame('inventory:5', $plans[0]['sourceKey']);
        self::assertSame(20, $plans[0]['cost']);
        self::assertSame(26, $plans[0]['before']);
        self::assertSame(6, $plans[0]['after']);
        self::assertSame(2, $plans[0]['steps']);
    }

    /**
     * Нехватка маны в источнике заёма отклоняется.
     *
     * @return void
     */
    public function testBorrowRejectsNotEnoughMana(): void
    {
        $this->expectException(GameInvalidException::class);
        (new GameSpellMana())->borrowPlans(
            $this->sheet(9),
            $this->slice(),
            $this->upgrades(2),
            new CharacteristicNumber(5, 0),
            2,
            'action-points',
        );
    }

    /**
     * Нулевой запас ОД не даёт занять ману.
     *
     * @return void
     */
    public function testBorrowRejectsWithoutActionCost(): void
    {
        $this->expectException(GameInvalidException::class);
        (new GameSpellMana())->borrowPlans(
            $this->sheet(16),
            $this->slice(),
            $this->upgrades(1),
            new CharacteristicNumber(5, 0),
            0,
            'action-points',
        );
    }

    /**
     * Срез с лимитом хода.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('action-points', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'limit' => ['base' => 1, 'adjustments' => []],
            ]),
        ], []);
    }

    /**
     * Лист с источником маны и ресурсом хода.
     *
     * @param int $mana Мана кожи.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(int $mana): array
    {
        return [
            'resources' => [['ruleCode' => 'action-points', 'current' => 1, 'base' => 1]],
            'items' => [
                'inventory:5' => [
                    'ruleCode' => 'skin',
                    'inventoryId' => 5,
                    'mana' => $mana,
                    'manaMax' => 16,
                ],
            ],
        ];
    }

    /**
     * Разрешение с заёмом.
     *
     * @param int $steps Шаги.
     *
     * @return GameSpellCastUpgradeResolution Разрешение.
     */
    private function upgrades(int $steps): GameSpellCastUpgradeResolution
    {
        return new GameSpellCastUpgradeResolution([
            new GameSpellCastAppliedUpgrade(
                'magic-skin',
                'Волшебная кожа',
                $steps,
                0,
                0,
                0,
                0,
                null,
                0,
                false,
                false,
                new SpellUpgradeResourceSpend('item_mana', 2, -1),
                'inventory:5',
            ),
        ], []);
    }

    /**
     * Карточка правила.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Спека.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
