<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ActionCharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\FixedNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ArmorBlock;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ActionCharacteristicBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\BlockProfile;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\CharacteristicLimit;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\DefenseSlot;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\DistanceRange;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\DistanceValue;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ResistanceSlot;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ShieldBlock;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\WeaponBlock;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\WeaponDamage;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\WeaponProfile;
use Mifrial\Roleplay\Rule\Spec\ItemModifierOperations;
use Mifrial\Roleplay\Rule\Spec\ItemModifiers;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Срез 1: operations меняют spec, абзацы effects — нет.
 */
final class ItemModifierOperationTest extends TestCase
{
    /**
     * Один множитель веса применяется один раз при обоих признаках.
     *
     * @return void
     */
    public function testWeightFactorAppliesOnce(): void
    {
        $item = $this->item(true, true, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'weight', 'factor' => 1.25, 'source_code' => 'mass'],
        ])], ['weapon', 'shield-item']);

        self::assertSame(10, $changed->getWeight()->getBase());
        self::assertSame(8, $item->getWeight()->getBase());
    }

    /**
     * Две прибавки одной силы с одним источником оставляют сильнейшую.
     *
     * @return void
     */
    public function testSameSourceKeepsStrongerDelta(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'min_strength', 'delta' => 2, 'when' => ['keyword_all' => ['weapon']], 'source_code' => 'mass'],
            ['type' => 'min_strength', 'delta' => 1, 'when' => ['keyword_all' => ['weapon']], 'source_code' => 'mass'],
        ])], ['weapon']);

        self::assertSame(5, $changed->getWeapon()->getMinStrength()->getBase());
    }

    /**
     * Множители одного источника: сильнейший бонус и сильнейший штраф.
     *
     * @return void
     */
    public function testSameSourceMultipliesStrongestFactorPair(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'weight', 'factor' => 0.2, 'source_code' => 'mass'],
            ['type' => 'weight', 'factor' => 0.5, 'source_code' => 'mass'],
            ['type' => 'weight', 'factor' => 2, 'source_code' => 'mass'],
        ])], ['weapon']);

        self::assertSame(3, $changed->getWeight()->getBase());
    }

    /**
     * Пустые источники не схлопываются.
     *
     * @return void
     */
    public function testMissingSourceStaysUnique(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'min_strength', 'delta' => 2, 'when' => ['keyword_all' => ['weapon']]],
            ['type' => 'min_strength', 'delta' => 1, 'when' => ['keyword_all' => ['weapon']]],
        ])], ['weapon']);

        self::assertSame(1, $changed->getWeapon()->getMinStrength()->getSize());
        self::assertSame(3, $changed->getWeapon()->getMinStrength()->getBase());
    }

    /**
     * Minimum resource operation stays outside item numeric collapse.
     *
     * @return void
     */
    public function testMinResourceCostDoesNotChangeItemSpec(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'min_resource_cost',
                'resource_code' => 'action-points',
                'minimum' => 2,
            ],
        ])], ['weapon']);

        self::assertSame($item, $changed);
    }

    /**
     * Блок оружия не меняется без признака weapon.
     *
     * @return void
     */
    public function testWeaponBlockRequiresKeyword(): void
    {
        $item = $this->item(true, true, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'block', 'factor' => 2, 'when' => ['keyword_all' => ['weapon']], 'source_code' => 'mass'],
        ])], ['shield-item']);

        self::assertSame(4, $changed->getBlockProfile()->getDefense()->getBase());
    }

    /**
     * Признак щита меняет профиль блока предмета.
     *
     * @return void
     */
    public function testShieldKeywordChangesShieldBlock(): void
    {
        $item = $this->item(true, true, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'block', 'factor' => 2, 'when' => ['keyword_all' => ['shield-item']], 'source_code' => 'mass'],
        ])], ['shield-item']);

        self::assertSame(8, $changed->getBlockProfile()->getDefense()->getBase());
    }

    /**
     * Нет профиля блока — операция его не создаёт.
     *
     * @return void
     */
    public function testMissingBlockProfileIsNotCreated(): void
    {
        $item = $this->item(false, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'block', 'factor' => 2, 'when' => ['keyword_all' => ['weapon']], 'source_code' => 'mass'],
        ])], ['weapon']);

        self::assertNull($changed->getBlockProfile());
    }

    /**
     * Нет блока доспеха — слот защиты не создаётся.
     *
     * @return void
     */
    public function testMissingArmorIsNotCreated(): void
    {
        $item = $this->item(false, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'defense', 'factor' => 2, 'when' => ['keyword_all' => ['armor-item']], 'source_code' => 'mass'],
        ])], ['armor-item']);

        self::assertNull($changed->getArmor());
    }

    /**
     * Абзац effects без operations числа не применяет.
     *
     * @return void
     */
    public function testEffectLabelDoesNotChangeNumbers(): void
    {
        $item = $this->item(true, false, false);
        $modifier = ItemModifiers::read([
            'type_code' => 'item-weight',
            'effects' => [[
                'label' => 'Оружие',
                'text' => 'Вес увеличен.',
                'ops' => [['type' => 'weight', 'factor' => 2]],
            ]],
        ]);
        $changed = ItemModifierOperations::apply($item, [$modifier], ['weapon']);

        self::assertSame($item, $changed);
        self::assertSame([], $modifier->getOperations());
    }

    /**
     * Прибавка урона несёт source операции и не трогает чужой профиль.
     *
     * @return void
     */
    public function testActionStrengthKeepsOperationSource(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'action_strength',
                'field' => 'damage',
                'delta' => 1,
                'profiles' => ['strike'],
                'when' => ['keyword_all' => ['weapon']],
                'source_code' => 'mass',
            ],
        ])], ['weapon']);
        $strike = $changed->getWeapon()->getWeaponProfiles()[0]->getDamage()->getFormula();
        $shoot = $changed->getWeapon()->getWeaponProfiles()[1]->getDamage()->getFormula();

        self::assertInstanceOf(ActionCharacteristicNode::class, $strike);
        self::assertSame('mass', $strike->getModifiers()[0]->getSourceCode());
        self::assertSame(1, $strike->getModifiers()[0]->getDelta());
        self::assertInstanceOf(FixedNode::class, $shoot);
    }

    /**
     * Поле penetration пишет пробитие и не пишет урон.
     *
     * @return void
     */
    public function testActionStrengthPenetrationDoesNotChangeDamage(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'action_strength',
                'field' => 'penetration',
                'delta' => 2,
                'profiles' => ['strike'],
                'when' => ['keyword_all' => ['weapon']],
                'source_code' => 'mass',
            ],
        ])], ['weapon']);
        $profile = $changed->getWeapon()->getWeaponProfiles()[0];
        $damage = $profile->getDamage()->getFormula();
        $penetration = $profile->getPenetration();

        self::assertInstanceOf(ActionCharacteristicNode::class, $damage);
        self::assertSame([], $damage->getModifiers());
        self::assertInstanceOf(ActionCharacteristicNode::class, $penetration);
        self::assertSame('mass', $penetration->getModifiers()[0]->getSourceCode());
        self::assertSame(2, $penetration->getModifiers()[0]->getDelta());
    }

    /**
     * Поле strength сдвигает базу Силы удара по шкале характеристик.
     *
     * @return void
     */
    public function testActionStrengthFieldStrengthShiftsActionCharacteristic(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'action_strength',
                'field' => 'strength',
                'characteristic_code' => 'strength',
                'delta' => 2,
                'profiles' => ['strike'],
            ],
        ])], ['weapon']);
        $bases = $changed->getWeapon()->getWeaponProfiles()[0]->getActionCharacteristics();

        self::assertCount(1, $bases);
        self::assertSame('strength', $bases[0]->getCharacteristic());
        $value = $bases[0]->getValue();
        self::assertInstanceOf(DimensionalNode::class, $value);
        self::assertSame(5, $value->getNumber()->getBase());
        self::assertSame(1, $value->getNumber()->getSize());
    }

    /**
     * characteristic_modify пишет грант; strength_penalty грант не трогает.
     *
     * @return void
     */
    public function testCharacteristicModifyWritesGrantAndLegacyPenaltyDoesNot(): void
    {
        $item = $this->item(false, false, true);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([[
            'type' => 'characteristic_modify',
            'characteristic_code' => 'strength',
            'add' => -2,
            'source_code' => 'mass',
        ]])], ['armor-item']);
        $stale = ItemModifierOperations::apply($item, [$this->modifier([[
            'type' => 'strength_penalty',
            'add' => -4,
            'source_code' => 'mass',
        ]])], ['armor-item']);

        self::assertInstanceOf(CharacteristicModifyGrant::class, $changed->getGrants()[0]);
        self::assertSame('strength', $changed->getGrants()[0]->getCharacteristicCode());
        self::assertSame([], $stale->getGrants());
        self::assertSame(-4, $stale->getArmor()?->getStrengthPenalty());
    }

    /**
     * characteristic_limit сдвигает существующую строку с кодом.
     *
     * @return void
     */
    public function testCharacteristicLimitShiftsMatchingRow(): void
    {
        $item = new ItemSpec(
            'equipment',
            null,
            false,
            new DimensionalNumber(8, 0),
            [],
            null,
            null,
            null,
            [],
            [],
            null,
            null,
            new ArmorBlock(null, null, [
                new CharacteristicLimit('agility', new DimensionalNode(new DimensionalNumber(4, 0))),
            ], [new DefenseSlot(new DimensionalNumber(4, 0), 1, null)], []),
            null,
            null,
        );
        $changed = ItemModifierOperations::apply($item, [$this->modifier([[
            'type' => 'characteristic_limit',
            'characteristic_code' => 'agility',
            'delta' => -1,
            'source_code' => 'mass',
        ]])], ['armor-item']);
        $limit = $changed->getArmor()?->getCharacteristicLimits()[0]->getLimit();

        self::assertInstanceOf(DimensionalNode::class, $limit);
        self::assertSame(3, $limit->getNumber()->getBase());
    }

    /**
     * defense_slot добавляет слой с источником и надёжностью.
     *
     * @return void
     */
    public function testDefenseSlotAddsLayer(): void
    {
        $item = $this->item(false, false, true);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'defense_slot',
                'source_code' => 'perfection',
                'durability' => 10,
                'when' => ['keyword_all' => ['armor-item']],
                'value' => ['type' => 'literal', 'value' => ['base' => 2, 'size' => 0]],
            ],
        ])], ['armor-item']);

        $slots = $changed->getArmor()->getDefenseSlots();
        self::assertCount(2, $slots);
        self::assertSame(2, $slots[1]->getDefense()->getBase());
        self::assertSame(0, $slots[1]->getDefense()->getSize());
        self::assertSame(10, $slots[1]->getDurability());
        self::assertSame('perfection', $slots[1]->getSourceCode());
    }

    /**
     * resistance создаёт слот с источником и надёжностью.
     *
     * @return void
     */
    public function testResistanceCreatesSourcedSlot(): void
    {
        $item = $this->item(false, false, true);
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'resistance',
                'damage_type_code' => 'electricity',
                'mode' => 'add',
                'value' => 5,
                'durability' => 10,
                'source_code' => 'skin-source',
                'when' => ['keyword_all' => ['armor-item']],
            ],
        ])], ['armor-item']);

        $slots = $changed->getArmor()->getResistanceSlots();
        self::assertCount(1, $slots);
        self::assertSame('electricity', $slots[0]->getDamageTypeCode());
        self::assertSame(5, $slots[0]->getValue()->getBase());
        self::assertSame(10, $slots[0]->getDurability());
        self::assertSame('skin-source', $slots[0]->getSourceCode());
    }

    /**
     * remove снимает только слой своего источника.
     *
     * @return void
     */
    public function testResistanceRemoveMatchesSource(): void
    {
        $item = $this->armored(
            [],
            [
                new ResistanceSlot('magic-damage', new DimensionalNumber(1, 0), null, 'skin-source'),
                new ResistanceSlot('magic-damage', new DimensionalNumber(1, 0), null, 'innate'),
            ],
        );
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'resistance',
                'damage_type_code' => 'magic-damage',
                'mode' => 'remove',
                'value' => 0,
                'source_code' => 'skin-source',
                'when' => ['keyword_all' => ['armor-item']],
            ],
        ])], ['armor-item']);

        $slots = $changed->getArmor()->getResistanceSlots();
        self::assertCount(1, $slots);
        self::assertSame('innate', $slots[0]->getSourceCode());
    }

    /**
     * armor_reliability меняет defense- и resistance-слоты.
     *
     * @return void
     */
    public function testArmorReliabilityChangesBothSlotKinds(): void
    {
        $item = $this->armored(
            [new DefenseSlot(new DimensionalNumber(4, 0), 2, 'armor')],
            [new ResistanceSlot('electricity', new DimensionalNumber(10, 0), 2, 'armor')],
        );
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'armor_reliability',
                'set' => 4,
                'when' => ['keyword_all' => ['armor-item']],
            ],
        ])], ['armor-item']);

        self::assertSame(4, $changed->getArmor()->getDefenseSlots()[0]->getDurability());
        self::assertSame(4, $changed->getArmor()->getResistanceSlots()[0]->getDurability());
    }

    /**
     * characteristic_limit меняет смещение лимита-характеристики.
     *
     * @return void
     */
    public function testCharacteristicLimitChangesCharacteristicModifier(): void
    {
        $item = $this->armored(
            [],
            [],
            [new CharacteristicLimit('dexterity', new CharacteristicNode('endurance', 0))],
        );
        $changed = ItemModifierOperations::apply($item, [$this->modifier([
            [
                'type' => 'characteristic_limit',
                'characteristic_code' => 'dexterity',
                'delta' => -2,
                'when' => ['keyword_all' => ['armor-item']],
            ],
        ])], ['armor-item']);

        $limit = $changed->getArmor()->getCharacteristicLimits()[0]->getLimit();
        self::assertInstanceOf(CharacteristicNode::class, $limit);
        self::assertSame('endurance', $limit->getCharacteristicCode());
        self::assertSame(-2, $limit->getModifier());
    }

    /**
     * defense_slot считает значение от текущей маны предмета.
     *
     * @return void
     */
    public function testDefenseSlotReadsItemMana(): void
    {
        $item = $this->item(false, false, true);
        $changed = ItemModifierOperations::apply(
            $item,
            [$this->modifier([
                [
                    'type' => 'defense_slot',
                    'source_code' => 'perfection',
                    'durability' => 10,
                    'when' => ['keyword_all' => ['armor-item']],
                    'value' => [
                        'type' => 'from_scalar',
                        'value' => [
                            'type' => 'floor_div',
                            'dividend' => ['type' => 'item_mana'],
                            'divisor' => 4,
                        ],
                    ],
                ],
            ])],
            ['armor-item'],
            (new \Mifrial\Roleplay\Rule\Dto\FormulaContext())->withItemMana(12),
        );

        $slot = $changed->getArmor()->getDefenseSlots()[1];
        self::assertSame(3, $slot->getDefense()->getBase());
        self::assertSame(0, $slot->getDefense()->getSize());
    }

    /**
     * mana_capacity задаёт ёмкость без блока хранилища.
     *
     * @return void
     */
    public function testManaCapacitySetAndAdd(): void
    {
        $item = $this->item(false, false, true);
        $set = ItemModifierOperations::apply($item, [$this->modifier([
            ['type' => 'mana_capacity', 'set' => 16],
        ])], ['armor-item']);
        self::assertSame(16, $set->getManaCapacity());

        $added = ItemModifierOperations::apply($set, [$this->modifier([
            ['type' => 'mana_capacity', 'add' => 4],
        ])], ['armor-item']);
        self::assertSame(20, $added->getManaCapacity());
    }

    /**
     * delta_formula action_strength складывается со статической дельтой.
     *
     * @return void
     */
    public function testActionStrengthDeltaFormulaAddsToDelta(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply(
            $item,
            [$this->modifier([[
                'type' => 'action_strength',
                'field' => 'strength',
                'delta' => 1,
                'delta_formula' => [
                    'type' => 'characteristic_size',
                    'characteristic_code' => 'magic-power',
                ],
                'when' => ['keyword_all' => ['weapon']],
            ]])],
            ['weapon'],
            new FormulaContext(['magic-power' => new CharacteristicNumber(3, 1)]),
        );

        $weapon = $changed->getWeapon();
        self::assertNotNull($weapon);
        $base = $weapon->getWeaponProfiles()[0]->getActionCharacteristics()[0]->getValue();
        self::assertInstanceOf(DimensionalNode::class, $base);
        self::assertSame(5, $base->getNumber()->getBase());
        self::assertSame(1, $base->getNumber()->getSize());
    }

    /**
     * delta_formula durability работает без статической дельты.
     *
     * @return void
     */
    public function testDurabilityDeltaFormulaWorksAlone(): void
    {
        $item = $this->item(true, false, false, new DimensionalNumber(4, 0));
        $changed = ItemModifierOperations::apply(
            $item,
            [$this->modifier([[
                'type' => 'durability',
                'delta_formula' => [
                    'type' => 'characteristic_size',
                    'characteristic_code' => 'magic-power',
                ],
                'when' => ['keyword_all' => ['weapon']],
            ]])],
            ['weapon'],
            new FormulaContext(['magic-power' => new CharacteristicNumber(3, 1)]),
        );

        $durability = $changed->getWeapon()?->getDurability();
        self::assertNotNull($durability);
        self::assertSame(5, $durability->getBase());
        self::assertSame(0, $durability->getSize());
    }

    /**
     * Нет характеристики в контексте — формула даёт ноль, дельта статическая.
     *
     * @return void
     */
    public function testDeltaFormulaWithoutCharacteristicKeepsStaticDelta(): void
    {
        $item = $this->item(true, false, false);
        $changed = ItemModifierOperations::apply(
            $item,
            [$this->modifier([[
                'type' => 'action_strength',
                'field' => 'strength',
                'delta' => 1,
                'delta_formula' => [
                    'type' => 'characteristic_size',
                    'characteristic_code' => 'magic-power',
                ],
                'when' => ['keyword_all' => ['weapon']],
            ]])],
            ['weapon'],
        );

        $weapon = $changed->getWeapon();
        self::assertNotNull($weapon);
        $base = $weapon->getWeaponProfiles()[0]->getActionCharacteristics()[0]->getValue();
        self::assertInstanceOf(DimensionalNode::class, $base);
        self::assertSame(4, $base->getNumber()->getBase());
        self::assertSame(1, $base->getNumber()->getSize());
    }

    /**
     * spell_effect добавляет эффект инструмента и не теряется без числовых вкладов.
     *
     * @return void
     */
    public function testSpellEffectIsApplied(): void
    {
        $modifier = ItemModifiers::read([
            'type_code' => 'racial',
            'applies' => ['keyword_all' => ['horns'], 'keyword_any' => [], 'keyword_none' => []],
            'price' => [],
            'effects' => [],
            'operations' => [
                [
                    'type' => 'spell_effect',
                    'effect' => ['type' => 'resistance_penetration', 'value' => 4],
                ],
            ],
        ]);

        $changed = ItemModifierOperations::apply($this->item(false, false, false), [$modifier], ['horns']);
        $effects = $changed->getSpellEffects();
        self::assertCount(1, $effects);
        self::assertSame('resistance_penetration', $effects[0]->getType());
        self::assertSame(4, $effects[0]->getValue());
    }

    /**
     * Предмет с бронёй и слотами.
     *
     * @param array<int, DefenseSlot> $defense Слоты защиты.
     * @param array<int, ResistanceSlot> $resistance Слоты сопротивления.
     * @param array<int, CharacteristicLimit> $limits Лимиты.
     *
     * @return ItemSpec Предмет.
     */
    private function armored(array $defense = [], array $resistance = [], array $limits = []): ItemSpec
    {
        return new ItemSpec(
            'equipment',
            null,
            false,
            null,
            [],
            null,
            null,
            null,
            [],
            [],
            null,
            null,
            new ArmorBlock(null, null, $limits, $defense, $resistance),
            null,
            null,
        );
    }

    /**
     * Предмет с оружием, щитом и доспехом.
     *
     * @param bool $weapon Блок оружия.
     * @param bool $shield Блок щита.
     * @param bool $armor Блок доспеха.
     * @param DimensionalNumber|null $durability Прочность оружия.
     *
     * @return ItemSpec Предмет.
     */
    private function item(
        bool $weapon,
        bool $shield,
        bool $armor,
        ?DimensionalNumber $durability = null,
    ): ItemSpec {
        return new ItemSpec(
            'equipment',
            null,
            false,
            new DimensionalNumber(8, 0),
            [],
            null,
            null,
            null,
            [],
            [],
            null,
            $weapon ? $this->weapon($durability) : null,
            $armor ? new ArmorBlock(null, null, [], [new DefenseSlot(new DimensionalNumber(4, 0), 1, null)], []) : null,
            $shield ? new ShieldBlock(new CharacteristicNumber(3, 0), null, [], []) : null,
            $weapon || $shield ? $this->block() : null,
        );
    }

    /**
     * Оружие с силой, блоком и двумя профилями.
     *
     * @param DimensionalNumber|null $durability Прочность.
     *
     * @return WeaponBlock Блок.
     */
    private function weapon(?DimensionalNumber $durability = null): WeaponBlock
    {
        $distance = new DistanceRange(
            new DistanceValue(DistanceValue::TYPE_IPARI, new FixedNode(0)),
            new DistanceValue(DistanceValue::TYPE_IPARI, new FixedNode(0)),
        );

        return new WeaponBlock(
            new CharacteristicNumber(3, 0),
            [
                new WeaponProfile(
                    'strike',
                    $distance,
                    new WeaponDamage(new ActionCharacteristicNode('strike', 'strength', null, []), null),
                    new ActionCharacteristicNode('strike', 'strength', null, []),
                    new DimensionalNumber(3, 0),
                    [new ActionCharacteristicBase('strength', new DimensionalNode(new CharacteristicNumber(3, 1)))],
                    null,
                    null,
                ),
                new WeaponProfile(
                    'shoot',
                    $distance,
                    new WeaponDamage(new FixedNode(1), null),
                    new FixedNode(0),
                    new DimensionalNumber(3, 0),
                    [],
                    null,
                    null,
                ),
            ],
            $durability,
            null,
        );
    }

    /**
     * Профиль блока с защитой 4.
     *
     * @return BlockProfile Профиль.
     */
    private function block(): BlockProfile
    {
        return new BlockProfile(new DimensionalNumber(3, 0), new DimensionalNumber(4, 0), []);
    }

    /**
     * Модификатор из списка operations.
     *
     * @param array<int, array<string, mixed>> $operations Операции.
     *
     * @return \Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec Spec.
     */
    private function modifier(array $operations): \Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec
    {
        return ItemModifiers::read([
            'type_code' => 'item-weight',
            'operations' => $operations,
        ]);
    }
}
