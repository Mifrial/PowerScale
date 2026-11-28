<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterEffectiveItems;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ActionCharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Spec\ItemModifierOperations;
use PHPUnit\Framework\TestCase;

/**
 * Эффективный предмет: модификаторы способностей, включая Наросты Терона.
 */
final class CharacterEffectiveItemsTest extends TestCase
{
    /**
     * Наросты усиливают руку: минимальная сила 5, блок 6, урон +1.
     *
     * @return void
     */
    public function testNodulesBoostHand(): void
    {
        $spec = $this->effective('ruka');

        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertSame(5, $spec->getWeapon()?->getMinStrength()->getBase());
        self::assertSame(6, $spec->getBlockProfile()?->getDefense()->getBase());

        $formula = $spec->getWeapon()?->getWeaponProfiles()[0]->getDamage()->getFormula();
        self::assertInstanceOf(ActionCharacteristicNode::class, $formula);
        $deltas = array_map(
            static fn (object $modifier): int => $modifier->getDelta(),
            $formula->getModifiers(),
        );
        self::assertContains(1, $deltas);
    }

    /**
     * Без карточки рука остаётся базовой.
     *
     * @return void
     */
    public function testHandWithoutNodulesIsBase(): void
    {
        $spec = (new CharacterEffectiveItems())->forItem($this->slice(), 'teron', [], 'ruka', []);

        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertSame(3, $spec->getWeapon()?->getMinStrength()->getBase());
        self::assertSame(1, $spec->getBlockProfile()?->getDefense()->getBase());
    }

    /**
     * Ноги и предметы без признака руки модификатор не трогает.
     *
     * @return void
     */
    public function testNodulesDoNotTouchLegs(): void
    {
        $spec = $this->effective('noga');

        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertSame(4, $spec->getWeapon()?->getMinStrength()->getBase());
        self::assertSame(2, $spec->getBlockProfile()?->getDefense()->getBase());
    }

    /**
     * Один источник не складывает прибавки: повтор модификатора даёт те же числа.
     *
     * @return void
     */
    public function testNodulesCollapseBySource(): void
    {
        $item = $this->itemSpec($this->hand());
        $modifier = $this->modifier();
        $twice = ItemModifierOperations::apply($item, [$modifier, $modifier], ['weapon', 'hand-unarmed']);

        self::assertSame(5, $twice->getWeapon()?->getMinStrength()->getBase());
        self::assertSame(6, $twice->getBlockProfile()?->getDefense()->getBase());
    }

    /**
     * Эффективный предмет с выбранной способностью.
     *
     * @param string $itemCode Код предмета.
     *
     * @return ItemSpec|null Spec.
     */
    private function effective(string $itemCode): ?ItemSpec
    {
        return (new CharacterEffectiveItems())->forItem(
            $this->slice(),
            'teron',
            [['ruleCode' => 'body-nodules', 'level' => 1]],
            $itemCode,
            [],
        );
    }

    /**
     * Срез с карточками Наростов и руками.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(1, 1, 'teron', true, 'race', 'Терон', '', [
                    'parent_race_code' => null,
                    'cost_os' => 2,
                    'characteristics' => [],
                    'abilities' => [['ability_code' => 'body-nodules', 'automatic' => false]],
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(2, 1, 'body-nodules', true, 'ability', 'Наросты', '', [
                    'type' => 'trait',
                    'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                    'grants' => [[
                        'level' => 1,
                        'grants' => [[
                            'type' => 'item_modification',
                            'item_code' => 'ruka',
                            'modifier_code' => 'body-nodules-hands',
                            'permanent' => true,
                        ]],
                    ]],
                    'parameters' => [],
                    'requirements' => [],
                    'parent_ability_code' => 'wood-armor',
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(3, 1, 'body-nodules-hands', true, 'item_modifier', 'Наросты на руках', '', [
                    'price' => ['add_gm' => null, 'factor' => null, 'by_keyword' => null, 'min_final_gm' => null, 'add_gm_per_100g' => null],
                    'applies' => ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []],
                    'effects' => [['text' => 'Наросты.']],
                    'type_code' => 'racial',
                    'operations' => [
                        [
                            'type' => 'min_strength',
                            'when' => ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []],
                            'delta' => 2,
                            'source_code' => 'perfection',
                        ],
                        [
                            'type' => 'action_strength',
                            'when' => ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []],
                            'field' => 'damage',
                            'delta' => 1,
                            'profiles' => ['strike'],
                            'damage_type_codes' => [],
                            'source_code' => 'perfection',
                        ],
                        [
                            'type' => 'block',
                            'when' => ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []],
                            'add' => 5,
                            'source_code' => 'perfection',
                        ],
                    ],
                ], ['racial', 'trait'], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(4, 1, 'ruka', true, 'item', 'Рука', '', $this->hand(), [], [], 'needs_work', '', DateTime::now()),
                ['weapon', 'hand-unarmed', 'one-handed'],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(5, 1, 'noga', true, 'item', 'Нога', '', $this->foot(), [], [], 'needs_work', '', DateTime::now()),
                ['weapon', 'foot-unarmed', 'one-handed'],
            ),
        ], []);
    }

    /**
     * Модификатор Наростов.
     *
     * @return ItemModifierSpec Spec.
     */
    private function modifier(): ItemModifierSpec
    {
        $slice = $this->slice();
        $rule = $slice->findLive('body-nodules-hands');
        $spec = $rule?->getSpec();
        self::assertInstanceOf(ItemModifierSpec::class, $spec);

        return $spec;
    }

    /**
     * Spec руки.
     *
     * @param array<string, mixed> $document Документ.
     *
     * @return ItemSpec Spec.
     */
    private function itemSpec(array $document): ItemSpec
    {
        return \Mifrial\Roleplay\Rule\Spec\ItemSpecs::read($document);
    }

    /**
     * Рука как природное оружие.
     *
     * @return array<string, mixed> Документ.
     */
    private function hand(): array
    {
        return [
            'category' => 'equipment',
            'innate' => true,
            'special_rule_codes' => [],
            'proficiency_family_code' => 'fam-kogti-ruki',
            'weapon' => [
                'durability' => ['base' => 5, 'size' => 2],
                'min_strength' => ['base' => 3, 'size' => 0],
                'weapon_profiles' => [[
                    'type' => 'strike',
                    'damage' => [
                        'formula' => [
                            'type' => 'actionCharacteristic',
                            'action' => 'strike',
                            'modifier' => [['delta' => -2, 'source_code' => null, 'source_label' => null]],
                            'characteristic' => 'strength',
                        ],
                        'damage_type_code' => 'blunt',
                    ],
                    'accuracy' => ['base' => 5, 'size' => 0],
                    'distance' => [
                        'max' => ['type' => 'ipari', 'value' => ['base' => 0, 'size' => 0, 'type' => 'dimensional']],
                        'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                    ],
                    'penetration' => ['type' => 'fixed', 'value' => 0],
                    'dodge_benefit' => -3,
                ]],
            ],
            'block_profile' => [
                'defense' => ['base' => 1, 'size' => 0],
                'efficiency' => ['base' => 5, 'size' => 0],
                'resistances' => [],
            ],
        ];
    }

    /**
     * Нога как природное оружие.
     *
     * @return array<string, mixed> Документ.
     */
    private function foot(): array
    {
        return [
            'category' => 'equipment',
            'innate' => true,
            'special_rule_codes' => [],
            'proficiency_family_code' => 'fam-noga',
            'weapon' => [
                'durability' => ['base' => 5, 'size' => 2],
                'min_strength' => ['base' => 4, 'size' => 0],
                'weapon_profiles' => [[
                    'type' => 'strike',
                    'damage' => [
                        'formula' => [
                            'type' => 'actionCharacteristic',
                            'action' => 'strike',
                            'modifier' => [['delta' => -1, 'source_code' => null, 'source_label' => null]],
                            'characteristic' => 'strength',
                        ],
                        'damage_type_code' => 'blunt',
                    ],
                    'accuracy' => ['base' => 3, 'size' => 0],
                    'distance' => [
                        'max' => ['type' => 'ipari', 'value' => ['base' => 0, 'size' => 0, 'type' => 'dimensional']],
                        'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                    ],
                    'penetration' => ['type' => 'fixed', 'value' => 0],
                    'dodge_benefit' => -1,
                ]],
            ],
            'block_profile' => [
                'defense' => ['base' => 2, 'size' => 0],
                'efficiency' => ['base' => 2, 'size' => 0],
                'resistances' => [],
            ],
        ];
    }
}
