<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterCombatLayers;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Game\Service\GameActiveEffectStates;
use Mifrial\Roleplay\Game\Service\GameCheckRoll;
use Mifrial\Roleplay\Game\Service\GameStrikeAmounts;
use Mifrial\Roleplay\Game\Service\GameStrikeLayers;
use Mifrial\Roleplay\Game\Service\GameStrikeParticipants;
use Mifrial\Roleplay\Game\Service\GameStrikeRules;
use Mifrial\Roleplay\Game\Service\GameStrikeSlices;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanicEngine;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanicRolls;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Помеха широкого удара берётся из спека карточки, а не из константы.
 */
final class GameStrikeRulesTest extends TestCase
{
    /**
     * Дельта карточки умножается на число целей сверх первой.
     *
     * @return void
     */
    public function testWidePenaltyScalesFromCard(): void
    {
        $rules = $this->rules(-1);

        $three = $rules->cards->wideTargetCheckAdvantage(1, 1, 'wide-card', 3);
        self::assertNotNull($three);
        self::assertSame('circumstances', $three->getSourceCode());
        self::assertSame(-2, $three->getDelta());
        self::assertSame(-1, $rules->cards->wideTargetCheckAdvantage(1, 1, 'wide-card', 2)?->getDelta());
        self::assertNull($rules->cards->wideTargetCheckAdvantage(1, 1, 'wide-card', 1));
    }

    /**
     * Карточка с дельтой −2 даёт вдвое большую помеху.
     *
     * @return void
     */
    public function testWidePenaltyUsesCardDelta(): void
    {
        self::assertSame(-4, $this->rules(-2)->cards->wideTargetCheckAdvantage(1, 1, 'wide-card', 3)?->getDelta());
    }

    /**
     * Без поля в карточке помехи нет.
     *
     * @return void
     */
    public function testWidePenaltyIsAbsentWithoutCardField(): void
    {
        self::assertNull($this->rules(null)->cards->wideTargetCheckAdvantage(1, 1, 'wide-card', 3));
    }

    /**
     * Пассивная помеха когтей отсекается по занятым рукам, а вторая черта её снимает.
     *
     * @return void
     */
    public function testPassiveClawsPenaltyFiltersByHands(): void
    {
        $slice = $this->clawsSlice();
        $rules = $this->rulesFor($slice);

        self::assertSame([], $rules->modifiers->passiveCheckAdvantages(
            $slice,
            ['natural-claws' => 1],
            'check-hit',
            ['occupyHands' => 0],
        ));
        $penalty = $rules->modifiers->passiveCheckAdvantages(
            $slice,
            ['natural-claws' => 1],
            'check-hit',
            ['occupyHands' => 1],
        );
        self::assertCount(1, $penalty);
        self::assertSame('claws', $penalty[0]->getSourceCode());
        self::assertSame('Когти', $penalty[0]->getSourceLabel());
        self::assertSame(-1, $penalty[0]->getDelta());

        $both = $rules->modifiers->passiveCheckAdvantages(
            $slice,
            ['natural-claws' => 1, 'hidden-claws' => 1],
            'check-hit',
            ['occupyHands' => 1],
        );
        self::assertCount(2, $both);
        self::assertSame(0, $both[0]->getDelta() + $both[1]->getDelta());
    }

    /**
     * Модификатор отсекается по типу урона и занятым рукам.
     *
     * @return void
     */
    public function testCharacteristicModifierFiltersByHandsAndDamageType(): void
    {
        $slice = $this->filterSlice();
        $rules = $this->rulesFor($slice);

        self::assertSame(
            9,
            $rules->modifiers->actionCharacteristicModifier(
                $slice,
                'strike-card',
                'strike',
                1,
                ['damageTypeCode' => 'slashing', 'occupyHands' => 2],
            ),
        );
        self::assertSame(
            6,
            $rules->modifiers->actionCharacteristicModifier(
                $slice,
                'strike-card',
                'strike',
                1,
                ['damageTypeCode' => 'slashing', 'occupyHands' => 1],
            ),
        );
        self::assertSame(
            5,
            $rules->modifiers->actionCharacteristicModifier(
                $slice,
                'strike-card',
                'strike',
                1,
                ['damageTypeCode' => 'blunt', 'occupyHands' => 2],
            ),
        );
        self::assertSame(
            2,
            $rules->modifiers->actionCharacteristicModifier($slice, 'strike-card', 'strike', 1),
        );
        self::assertSame(
            0,
            $rules->modifiers->actionCharacteristicModifier($slice, 'strike-card', 'throw', 1),
        );
    }

    /**
     * Контекст берёт тип урона профиля и руки выбранной строки инвентаря.
     *
     * @return void
     */
    public function testAttackFilterContextReadsProfileAndInventoryHands(): void
    {
        $slice = $this->filterSlice();
        $rules = $this->rulesFor($slice);
        $choices = ['inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => true, 'occupyHands' => 2]]];

        $context = $rules->outcome->attackFilterContext(1, 1, 'sword', 'strike', 0, $choices, 7);
        self::assertSame('slashing', $context['damageTypeCode']);
        self::assertSame(2, $context['occupyHands']);

        $default = $rules->outcome->attackFilterContext(
            1,
            1,
            'sword',
            'strike',
            0,
            ['inventory' => [['id' => 7, 'ruleCode' => 'sword', 'equipped' => true]]],
            7,
        );
        self::assertSame(1, $default['occupyHands']);
    }

    /**
     * Дополнительные руки профиля прибавляются к удержанию.
     *
     * @return void
     */
    public function testAttackFilterContextAddsProfileExtraHands(): void
    {
        $slice = $this->filterSlice();
        $rules = $this->rulesFor($slice);
        $choices = ['inventory' => [['id' => 9, 'ruleCode' => 'bow', 'equipped' => true]]];

        $context = $rules->outcome->attackFilterContext(1, 1, 'bow', 'shoot', 1, $choices, 9);
        self::assertSame(2, $context['occupyHands']);
        self::assertSame(
            2,
            $rules->equipment->occupyHands(1, 1, $choices, 9, 'bow', 'shoot', 1),
        );
        self::assertSame(
            1,
            $rules->equipment->occupyHands(1, 1, $choices, 9, 'bow', 'strike', 0),
        );
    }

    /**
     * Бонус удержания: 2–3 руки +2, 4+ +3, иначе ноль.
     *
     * @return void
     */
    public function testGripBonusFollowsHands(): void
    {
        $rules = $this->rulesFor($this->filterSlice());

        self::assertSame(0, $rules->equipment->gripBonus(0));
        self::assertSame(0, $rules->equipment->gripBonus(1));
        self::assertSame(2, $rules->equipment->gripBonus(2));
        self::assertSame(2, $rules->equipment->gripBonus(3));
        self::assertSame(3, $rules->equipment->gripBonus(4));
        self::assertSame(3, $rules->equipment->gripBonus(6));
    }

    /**
     * Один источник оставляет сильнейший плюс; разные источники суммируются.
     *
     * @return void
     */
    public function testCharacteristicModifierCollapsesSameSource(): void
    {
        $slice = $this->sourceSlice();
        $rules = $this->rulesFor($slice);
        $context = ['damageTypeCode' => 'slashing', 'occupyHands' => 2];

        self::assertSame(
            3,
            $rules->modifiers->actionCharacteristicModifier($slice, 'source-card', 'strike', 1, $context),
        );
        self::assertSame(
            4,
            $rules->modifiers->actionCharacteristicModifier($slice, 'source-card', 'strike', 1, $context, ['double-power' => 1]),
        );
        self::assertSame(
            4,
            $rules->modifiers->attackCharacteristicModifier(
                $slice,
                'source-card',
                'strike',
                1,
                $context,
                ['double-power' => 1],
                8,
            ),
        );
    }

    /**
     * Эффект купленного дочернего навыка подмешивается и проходит фильтр.
     *
     * @return void
     */
    public function testCharacteristicModifierAppliesOwnedChildAbility(): void
    {
        $slice = $this->filterSlice();
        $rules = $this->rulesFor($slice);
        $context = ['damageTypeCode' => 'slashing', 'occupyHands' => 2];

        self::assertSame(
            9,
            $rules->modifiers->actionCharacteristicModifier($slice, 'strike-card', 'strike', 1, $context),
        );
        self::assertSame(
            10,
            $rules->modifiers->actionCharacteristicModifier($slice, 'strike-card', 'strike', 1, $context, ['double-power' => 1]),
        );
        self::assertSame(
            9,
            $rules->modifiers->actionCharacteristicModifier($slice, 'strike-card', 'strike', 1, $context, ['double-power' => 0]),
        );
        self::assertSame(
            5,
            $rules->modifiers->actionCharacteristicModifier(
                $slice,
                'strike-card',
                'strike',
                1,
                ['damageTypeCode' => 'piercing', 'occupyHands' => 2],
                ['double-power' => 1],
            ),
        );
        self::assertSame(
            6,
            $rules->modifiers->actionCharacteristicModifier(
                $slice,
                'strike-card',
                'strike',
                1,
                ['damageTypeCode' => 'slashing', 'occupyHands' => 1],
                ['double-power' => 1],
            ),
        );
    }

    /**
     * Потолок РУ берётся из спека типа урона.
     *
     * @return void
     */
    public function testSuccessRatingCapComesFromDamageType(): void
    {
        $rules = $this->rulesFor($this->capSlice(3));

        self::assertSame(3, $rules->outcome->successRatingCap(1, 1, 'electricity'));
        self::assertNull($rules->outcome->successRatingCap(1, 1, 'cut'));
        self::assertNull($rules->outcome->successRatingCap(1, 1, null));
    }

    /**
     * Чужой тип урона не пропускается молча.
     *
     * @return void
     */
    public function testSuccessRatingCapRejectsUnknownDamageType(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->rulesFor($this->capSlice(3))->outcome->successRatingCap(1, 1, 'missing');
    }

    /**
     * Срез с типами урона: с потолком и без.
     *
     * @param int $cap Потолок электричества.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function capSlice(int $cap): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(new RuleVersionRecord(
                1,
                1,
                'electricity',
                true,
                'damage_type',
                'Электричество',
                '',
                [
                    'forms' => ['genitive' => 'электрического урона', 'dative' => 'электрическому урону'],
                    'defense_ignored' => false,
                    'modifies_spell_difficulty' => false,
                    'max_success_rating' => $cap,
                ],
                [],
                [],
                'needs_work',
                '',
                DateTime::now(),
            ), []),
            new CharacterResolvedRule(new RuleVersionRecord(
                2,
                2,
                'cut',
                true,
                'damage_type',
                'Режущий',
                '',
                [
                    'forms' => ['genitive' => 'режущего урона', 'dative' => 'режущему урону'],
                    'defense_ignored' => false,
                    'modifies_spell_difficulty' => false,
                ],
                [],
                [],
                'needs_work',
                '',
                DateTime::now(),
            ), []),
        ], []);
    }

    /**
     * Срез с двумя чертами когтей.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function clawsSlice(): CharacterRuleSlice
    {
        $claws = $this->clawRule(1, 'natural-claws', 'Когти', -1);
        $hidden = $this->clawRule(2, 'hidden-claws', 'Скрывающиеся когти', 1);

        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule($claws, []),
            new CharacterResolvedRule($hidden, []),
        ], []);
    }

    /**
     * Черта с проверочным модификатором когтей.
     *
     * @param int $id Идентификатор.
     * @param string $code Код.
     * @param string $name Имя.
     * @param int $delta Сдвиг.
     *
     * @return RuleVersionRecord Правило.
     */
    private function clawRule(int $id, string $code, string $name, int $delta): RuleVersionRecord
    {
        return new RuleVersionRecord(
            $id,
            $id,
            $code,
            true,
            'ability',
            $name,
            '',
            [
                'type' => 'trait',
                'action_effects' => [[
                    'type' => 'current_action_check_modifier',
                    'check_codes' => ['check-hit'],
                    'delta' => $delta,
                    'source_code' => 'claws',
                    'min_occupy_hands' => 1,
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
     * Собирает правила с одной карточкой действия.
     *
     * @param int|null $wideAdvantage Дельта помехи.
     *
     * @return GameStrikeRules Правила.
     */
    private function rules(?int $wideAdvantage): GameStrikeRules
    {
        return $this->rulesFor(new CharacterRuleSlice(1, 1, 'world', [$this->card($wideAdvantage)], []));
    }

    /**
     * Собирает правила поверх готового среза.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return GameStrikeRules Правила.
     */
    private function rulesFor(CharacterRuleSlice $slice): GameStrikeRules
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($slice);
        $characters = $this->createMock(ICharacters::class);
        $mechanics = $this->createMock(IMechanics::class);
        $sheets = $this->createMock(ICharacterSheets::class);
        $formulaContexts = $this->createMock(ICharacterFormulaContexts::class);
        $checkRoll = new GameCheckRoll(
            $slices,
            $characters,
            $mechanics,
            $this->createMock(IMechanicRolls::class),
            $formulaContexts,
            $sheets,
        );
        $layers = new GameStrikeLayers(
            $this->createMock(ICharacterCombatLayers::class),
            $this->createMock(IMechanicEngine::class),
            $mechanics,
            new GameStrikeAmounts(),
        );
        $strikeSlices = new GameStrikeSlices($slices);
        $participants = new GameStrikeParticipants($characters, $formulaContexts, $sheets, $strikeSlices);
        $opened = $this->createMock(IOpenedTable::class);
        $opened->method('records')->willReturn($this->createMock(IOpenedRecords::class));
        $gateway = $this->createMock(ISmartTableGateway::class);
        $gateway->method('open')->willReturn($opened);
        $states = new GameActiveEffectStates(
            new GameSessionRepository($gateway),
            new GameActiveEffectRepository($gateway),
            $strikeSlices,
            $sheets,
        );

        return new GameStrikeRules(
            $this->createMock(IFormulaEvaluations::class),
            $checkRoll,
            $layers,
            $strikeSlices,
            $characters,
            $participants,
            $states,
        );
    }

    /**
     * Карточка широкого удара.
     *
     * @param int|null $wideAdvantage Дельта помехи.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function card(?int $wideAdvantage): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                'wide-card',
                true,
                'ability',
                'Широкий удар',
                '',
                [
                    'type' => 'action',
                    'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
                    'requirements' => [],
                    'grants' => [],
                    'attack_mode' => 'wide',
                    'max_targets' => 3,
                    'wide_target_check_advantage' => $wideAdvantage,
                ],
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
     * Срез с источниками у модификаторов характеристики удара.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function sourceSlice(): CharacterRuleSlice
    {
        $card = new RuleVersionRecord(
            11,
            11,
            'source-card',
            true,
            'ability',
            'Удар с источниками',
            '',
            [
                'type' => 'action',
                'action_effects' => [
                    [
                        'type' => 'current_action_attack_characteristic_modifier',
                        'delta' => 2,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                        'source_code' => 'action',
                    ],
                    [
                        'type' => 'current_action_attack_characteristic_modifier',
                        'delta' => 1,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                        'source_code' => 'other',
                    ],
                    [
                        'type' => 'current_action_attack_characteristic_from_success_rating',
                        'floor_div' => 2,
                        'cap' => 3,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                        'source_code' => 'action',
                    ],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
        $item = new RuleVersionRecord(
            12,
            12,
            'sword',
            true,
            'item',
            'Sword',
            '',
            [
                'category' => 'weapon',
                'occupy_hands' => ['min' => 1, 'max' => 2],
                'weapon' => [
                    'weapon_profiles' => [[
                        'type' => 'strike',
                        'distance' => [
                            'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                            'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 1]],
                        ],
                        'damage' => ['damage_type_code' => 'slashing'],
                    ]],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
        $child = new RuleVersionRecord(
            13,
            13,
            'double-power',
            true,
            'ability',
            'Double power',
            '',
            [
                'type' => 'skill',
                'parent_ability_code' => 'source-card',
                'action_effects' => [[
                    'type' => 'current_action_attack_characteristic_modifier',
                    'delta' => 3,
                    'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                    'min_occupy_hands' => 2,
                    'damage_type_codes' => ['slashing'],
                    'source_code' => 'action',
                ]],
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
            [
                new CharacterResolvedRule($card, []),
                new CharacterResolvedRule($item, []),
                new CharacterResolvedRule($child, []),
            ],
            [],
        );
    }

    /**
     * Срез с карточкой-фильтром, предметом и профилем урона.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function filterSlice(): CharacterRuleSlice
    {
        $card = new RuleVersionRecord(
            1,
            1,
            'strike-card',
            true,
            'ability',
            'Удар',
            '',
            [
                'type' => 'action',
                'action_effects' => [
                    [
                        'type' => 'current_action_attack_characteristic_modifier',
                        'delta' => 2,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                    ],
                    [
                        'type' => 'current_action_attack_characteristic_modifier',
                        'delta' => 3,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                        'min_occupy_hands' => 2,
                    ],
                    [
                        'type' => 'current_action_attack_characteristic_modifier',
                        'delta' => 4,
                        'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                        'damage_type_codes' => ['slashing'],
                    ],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
        $item = new RuleVersionRecord(
            2,
            2,
            'sword',
            true,
            'item',
            'Sword',
            '',
            [
                'category' => 'weapon',
                'occupy_hands' => ['min' => 1, 'max' => 2],
                'weapon' => [
                    'weapon_profiles' => [[
                        'type' => 'strike',
                        'distance' => [
                            'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                            'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 1]],
                        ],
                        'damage' => ['damage_type_code' => 'slashing'],
                    ]],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );
        $bow = new RuleVersionRecord(
            3,
            3,
            'bow',
            true,
            'item',
            'Bow',
            '',
            [
                'category' => 'weapon',
                'occupy_hands' => ['min' => 1, 'max' => 1],
                'weapon' => [
                    'weapon_profiles' => [
                        [
                            'type' => 'strike',
                            'distance' => [
                                'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                                'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 1]],
                            ],
                            'damage' => ['damage_type_code' => 'blunt'],
                        ],
                        [
                            'type' => 'shoot',
                            'extra_hands' => 1,
                            'distance' => [
                                'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 1]],
                                'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 10]],
                            ],
                            'falloff' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 3]],
                            'ammunition' => ['mode' => 'item', 'keyword_codes' => ['arrow']],
                            'damage' => ['damage_type_code' => 'piercing'],
                        ],
                    ],
                ],
            ],
            [],
            [],
            'needs_work',
            '',
            DateTime::now(),
        );

        $child = new RuleVersionRecord(
            4,
            4,
            'double-power',
            true,
            'ability',
            'Double power',
            '',
            [
                'type' => 'skill',
                'parent_ability_code' => 'strike-card',
                'action_effects' => [[
                    'type' => 'current_action_attack_characteristic_modifier',
                    'delta' => 1,
                    'scope' => ['components' => ['strike'], 'hit_count' => 'all'],
                    'min_occupy_hands' => 2,
                    'damage_type_codes' => ['slashing'],
                ]],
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
            [
                new CharacterResolvedRule($card, []),
                new CharacterResolvedRule($item, []),
                new CharacterResolvedRule($bow, []),
                new CharacterResolvedRule($child, []),
            ],
            [],
        );
    }
}
