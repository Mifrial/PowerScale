<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameStrikeEquipment;
use Mifrial\Roleplay\Game\Service\GameStrikeSlices;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use PHPUnit\Framework\TestCase;

/**
 * Снаряжение удара: руки, хват, выбранная строка и её предмет.
 */
final class GameStrikeEquipmentTest extends TestCase
{
    /**
     * Бонус удержания: 2–3 руки +2, 4+ +3, иначе ноль.
     *
     * @return void
     */
    public function testGripBonusFollowsHands(): void
    {
        $equipment = $this->equipment();

        self::assertSame(0, $equipment->gripBonus(0));
        self::assertSame(0, $equipment->gripBonus(1));
        self::assertSame(2, $equipment->gripBonus(2));
        self::assertSame(2, $equipment->gripBonus(3));
        self::assertSame(3, $equipment->gripBonus(4));
        self::assertSame(3, $equipment->gripBonus(6));
    }

    /**
     * Руки действия — удержание строки, зажатое границами, плюс extra_hands.
     *
     * @return void
     */
    public function testOccupyHandsAddsProfileExtraHands(): void
    {
        $equipment = $this->equipment();
        $choices = ['inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => true]]];

        self::assertSame(2, $equipment->occupyHands(1, 1, $choices, 7, 'sword', 'strike', 0));

        $clamped = ['inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => true, 'occupyHands' => 9]]];
        self::assertSame(3, $equipment->occupyHands(1, 1, $clamped, 7, 'sword', 'strike', 0));
    }

    /**
     * Врождённое оружие доступно в бою без equipped.
     *
     * @return void
     */
    public function testIsCarriedAcceptsInnateItem(): void
    {
        $equipment = $this->equipment();
        $item = $this->slices()->item(1, 1, 'claws');

        self::assertTrue($equipment->isCarried(['equipped' => false], $item));
        self::assertFalse($equipment->isCarried(['equipped' => false], $this->slices()->item(1, 1, 'sword')));
    }

    /**
     * Строка без equipped не становится выбранным предметом.
     *
     * @return void
     */
    public function testSelectedItemRejectsUnequippedRow(): void
    {
        $equipment = $this->equipment();
        $choices = ['inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => false]]];

        $this->expectException(GameInvalidException::class);
        $equipment->selectedItem(1, 1, $choices, 7, 'sword');
    }

    /**
     * Дубли строк с одним id неоднозначны.
     *
     * @return void
     */
    public function testSelectedItemRejectsAmbiguousRows(): void
    {
        $equipment = $this->equipment();
        $choices = ['inventory' => [
            ['id' => 7, 'ruleCode' => 'sword', 'equipped' => true],
            ['id' => 7, 'ruleCode' => 'sword', 'equipped' => true],
        ]];

        $this->expectException(GameInvalidException::class);
        $equipment->selectedItem(1, 1, $choices, 7, 'sword');
    }

    /**
     * Грант способности (item_modification) применяется к выбранному предмету.
     *
     * @return void
     */
    public function testSelectedItemAppliesAbilityModification(): void
    {
        $equipment = $this->equipment();
        $choices = [
            'raceCode' => 'teron',
            'abilities' => [['ruleCode' => 'body-nodules', 'level' => 1]],
            'inventory' => [['id' => 8, 'ruleCode' => 'claws', 'equipped' => true]],
        ];

        $item = $equipment->selectedItem(1, 1, $choices, 8, 'claws');

        self::assertSame(5, $item->getWeapon()?->getMinStrength()->getBase());
        self::assertSame(6, $item->getBlockProfile()?->getDefense()->getBase());
    }

    /**
     * Модификатор с delta_formula получает характеристики из контекста.
     *
     * @return void
     */
    public function testSelectedItemUsesFormulaContextForModifierDelta(): void
    {
        $equipment = $this->equipment();
        $choices = [
            'inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => true, 'modifiers' => ['magic-edge']]],
        ];

        $plain = $equipment->selectedItem(1, 1, $choices, 7, 'sword');
        $boosted = $equipment->selectedItem(
            1,
            1,
            $choices,
            7,
            'sword',
            new FormulaContext(['magic-power' => new CharacteristicNumber(3, 1)]),
        );

        self::assertSame(4, $plain->getWeapon()?->getDurability()?->getBase());
        self::assertSame(0, $plain->getWeapon()?->getDurability()?->getSize());
        self::assertSame(5, $boosted->getWeapon()?->getDurability()?->getBase());
        self::assertSame(0, $boosted->getWeapon()?->getDurability()?->getSize());
    }

    /**
     * Собирает снаряжение поверх одного среза.
     *
     * @return GameStrikeEquipment Снаряжение.
     */
    private function equipment(): GameStrikeEquipment
    {
        return new GameStrikeEquipment($this->slices());
    }

    /**
     * Срезы поверх среза с предметами.
     *
     * @return GameStrikeSlices Срезы.
     */
    private function slices(): GameStrikeSlices
    {
        $source = $this->createMock(ICharacterRuleSlices::class);
        $source->method('get')->willReturn($this->slice());

        return new GameStrikeSlices($source);
    }

    /**
     * Срез с мечом и врождёнными когтями.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(
            1,
            1,
            'world',
            [
                $this->resolved($this->item(7, 'sword', ['min' => 1, 'max' => 2], false), ['weapon']),
                $this->resolved($this->item(8, 'claws', ['min' => 0, 'max' => 0], true), ['weapon', 'hand-unarmed']),
                $this->resolved($this->nodulesAbility()),
                $this->resolved($this->nodulesModifier()),
                $this->resolved($this->magicEdgeModifier()),
            ],
            [],
        );
    }

    /**
     * Карточка предмета.
     *
     * @param int $id Id.
     * @param string $code Код.
     * @param array{min: int, max: int} $hands Удержание.
     * @param bool $innate Врождённость.
     *
     * @return RuleVersionRecord Карточка.
     */
    private function item(int $id, string $code, array $hands, bool $innate): RuleVersionRecord
    {
        return new RuleVersionRecord(
            $id,
            $id,
            $code,
            true,
            'item',
            $code,
            '',
            [
                'category' => 'weapon',
                'innate' => $innate,
                'occupy_hands' => $hands,
                'weapon' => [
                    'min_strength' => ['base' => 3, 'size' => 0],
                    'durability' => ['base' => 4, 'size' => 0],
                    'weapon_profiles' => [[
                        'type' => 'strike',
                        'extra_hands' => 1,
                        'distance' => [
                            'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                            'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 1]],
                        ],
                        'damage' => ['damage_type_code' => 'slashing'],
                    ]],
                ],
                'block_profile' => [
                    'defense' => ['base' => 1, 'size' => 0],
                    'efficiency' => ['base' => 2, 'size' => 0],
                    'resistances' => [],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Способность Наростов: грант модификатора на когти.
     *
     * @return RuleVersionRecord Карточка.
     */
    private function nodulesAbility(): RuleVersionRecord
    {
        return new RuleVersionRecord(
            20,
            20,
            'body-nodules',
            true,
            'ability',
            'Наросты',
            '',
            [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'claws',
                        'modifier_code' => 'body-nodules-hands',
                        'permanent' => true,
                    ]],
                ]],
                'parameters' => [],
                'requirements' => [],
                'parent_ability_code' => null,
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Модификатор Наростов: минимальная сила +2 и блок +5.
     *
     * @return RuleVersionRecord Карточка.
     */
    private function nodulesModifier(): RuleVersionRecord
    {
        $when = ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []];

        return new RuleVersionRecord(
            21,
            21,
            'body-nodules-hands',
            true,
            'item_modifier',
            'Наросты на руках',
            '',
            [
                'price' => [
                    'add_gm' => null,
                    'factor' => null,
                    'by_keyword' => null,
                    'min_final_gm' => null,
                    'add_gm_per_100g' => null,
                ],
                'applies' => $when,
                'effects' => [['text' => 'Наросты.']],
                'type_code' => 'racial',
                'operations' => [
                    ['type' => 'min_strength', 'when' => $when, 'delta' => 2, 'source_code' => 'perfection'],
                    ['type' => 'block', 'when' => $when, 'add' => 5, 'source_code' => 'perfection'],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Модификатор Магической кромки: прочность от размера характеристики.
     *
     * @return RuleVersionRecord Карточка.
     */
    private function magicEdgeModifier(): RuleVersionRecord
    {
        return new RuleVersionRecord(
            22,
            22,
            'magic-edge',
            true,
            'item_modifier',
            'Магическая кромка',
            '',
            [
                'price' => [
                    'add_gm' => null,
                    'factor' => null,
                    'by_keyword' => null,
                    'min_final_gm' => null,
                    'add_gm_per_100g' => null,
                ],
                'applies' => [],
                'effects' => [['text' => 'Магическая кромка.']],
                'type_code' => 'magic',
                'operations' => [[
                    'type' => 'durability',
                    'delta_formula' => [
                        'type' => 'characteristic_size',
                        'characteristic_code' => 'magic-power',
                    ],
                ]],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
    }

    /**
     * Оборачивает карточку в resolved rule.
     *
     * @param RuleVersionRecord $record Карточка.
     * @param array<int, string> $keywordCodes Признаки.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function resolved(RuleVersionRecord $record, array $keywordCodes = []): CharacterResolvedRule
    {
        return new CharacterResolvedRule($record, $keywordCodes);
    }
}
