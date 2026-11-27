<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Game\Service\GameItemManaRefill;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Пополнение маны строк `sheet.items` по врождённости предмета.
 */
final class GameItemManaRefillTest extends TestCase
{
    /**
     * Строка ёмкости врождённого предмета пополняется, чужая — нет.
     *
     * @return void
     */
    public function testRefillsInnateCapacityRow(): void
    {
        $slice = $this->slice([
            $this->item('skin', true, 16),
            $this->item('ring', false, 4),
        ]);
        $spec = $this->refillAction();
        $sheet = [
            'characteristics' => [[
                'characteristicCode' => 'magic-power',
                'value' => ['base' => 3, 'size' => 0],
            ]],
            'items' => [
                'inventory:1' => ['inventoryId' => 1, 'ruleCode' => 'skin', 'mana' => 0, 'manaMax' => 16],
                'inventory:2' => ['inventoryId' => 2, 'ruleCode' => 'ring', 'mana' => 0, 'manaMax' => 4],
            ],
        ];

        $operations = (new GameItemManaRefill())->operations($slice, $sheet, $spec);

        self::assertSame([[
            'kind' => 'refillItemMana',
            'sourceKey' => 'inventory:1',
            'amount' => 3,
        ]], $operations);
    }

    /**
     * Спека действия с эффектом пополнения.
     *
     * @return AbilityActionSpec Спека.
     */
    private function refillAction(): AbilityActionSpec
    {
        $read = RuleSpecs::read('ability', [
            'type' => 'action',
            'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
            'requirements' => [],
            'grants' => [],
            'parent_ability_code' => null,
            'action_components' => [[
                'type' => 'resource',
                'resource_code' => 'action-points',
                'amount' => ['type' => 'turn', 'count' => 1],
            ]],
            'action_effects' => [['type' => 'item_mana_refill', 'characteristic_code' => 'magic-power']],
        ]);
        $spec = $read->getSpec();
        self::assertInstanceOf(AbilityActionSpec::class, $spec);

        return $spec;
    }

    /**
     * Предмет с ёмкостью маны.
     *
     * @param string $code Код.
     * @param bool $innate Врождённость.
     * @param int $capacity Ёмкость.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function item(string $code, bool $innate, int $capacity): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                $code,
                true,
                'item',
                'Name',
                '',
                ['category' => 'equipment', 'innate' => $innate, 'mana_capacity' => $capacity],
                [],
                [],
                'needs_work',
                '',
                DateTime::now(),
            ),
            [],
        );
    }

    /**
     * Срез отдаёт переданные правила.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $rules): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $rules, []);
    }
}
