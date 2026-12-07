<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterCombatLayer;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Service\CharacterCombatLayers;
use Mifrial\Roleplay\Character\Service\CharacterFormulaContexts;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use PHPUnit\Framework\TestCase;

/**
 * Проекция слоёв брони, блока и грантов. Строку персонажа не открывает.
 */
final class CharacterCombatLayerTest extends TestCase
{
    /**
     * Надетая броня берётся из spec. Снятое, custom и equippedModifiers слоёв не дают.
     *
     * @return void
     */
    public function testEquippedArmorComesFromRevision(): void
    {
        $layers = $this->project($this->rules(), [
            'inventory' => [
                ['id' => 1, 'ruleCode' => 'mail', 'equipped' => true],
                ['id' => 2, 'ruleCode' => 'mail', 'equipped' => false],
                ['id' => 3, 'ruleCode' => 'blade', 'equipped' => true],
                ['equipped' => true, 'custom' => ['name' => 'rag']],
            ],
        ], null);

        self::assertCount(2, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame(2, $layers[0]->getValue()->getBase());
        self::assertSame(4, $layers[0]->getDurability());
        self::assertSame('resistance', $layers[1]->getKind());
        self::assertNull($layers[1]->getDurability());
        self::assertSame('fire', $layers[1]->getDamageTypeCode());
    }

    /**
     * Пустые модификаторы оставляют базовый spec. Неизвестный код отклоняется.
     *
     * @return void
     */
    public function testMissingModifierCodeIsRejected(): void
    {
        $base = $this->project($this->rules(), [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true, 'modifiers' => []]],
        ], null);
        self::assertSame(2, $base[0]->getValue()->getBase());

        $this->expectException(CharacterInvalidException::class);
        $this->project($this->rules(), [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true, 'modifiers' => ['missing']]],
        ], null);
    }

    /**
     * Блок берётся у строки с переданным id. Свой source сохраняется, пустой становится «От блокирования».
     *
     * @return void
     */
    public function testBlockUsesSelectedRow(): void
    {
        $kept = $this->project($this->rules(), [
            'inventory' => [
                ['id' => 7, 'ruleCode' => 'guard', 'equipped' => true],
                ['id' => 8, 'ruleCode' => 'guard', 'equipped' => true, 'modifiers' => ['heavy']],
            ],
        ], 7);
        $changed = $this->project($this->rules(), [
            'inventory' => [
                ['id' => 7, 'ruleCode' => 'guard', 'equipped' => true],
                ['id' => 8, 'ruleCode' => 'guard', 'equipped' => true, 'modifiers' => ['heavy']],
            ],
        ], 8);

        self::assertSame(3, $this->blockDefense($kept)->getValue()->getBase());
        self::assertSame('От блокирования', $this->blockDefense($kept)->getSourceCode());
        self::assertSame(5, $this->blockDefense($changed)->getValue()->getBase());
        self::assertSame('От блокирования', $changed[1]->getSourceCode());
        self::assertSame('ward', $changed[2]->getSourceCode());
    }

    /**
     * Нет профиля, повтор id и ненадетый блок отклоняются.
     *
     * @return void
     */
    public function testBadBlockIsRejected(): void
    {
        $rules = $this->rules();
        $this->expectException(CharacterInvalidException::class);
        $this->project($rules, [
            'inventory' => [
                ['id' => 1, 'ruleCode' => 'blade', 'equipped' => true],
                ['id' => 1, 'ruleCode' => 'guard', 'equipped' => true],
            ],
        ], 1);
    }

    /**
     * Временный слой защиты из поддержанного заклинания.
     *
     * @return void
     */
    public function testRuntimeDefenseAddsLayer(): void
    {
        $sheet = $this->sheet([]);
        $sheet['runtimeDefense'] = [[
            'sourceCode' => 'magic-reinforcement',
            'value' => ['base' => 4, 'size' => 0],
        ]];
        $layers = $this->layers()->project(1, 1, $sheet, ['inventory' => []]);

        self::assertCount(1, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame('magic-reinforcement', $layers[0]->getSourceCode());
        self::assertSame(4, $layers[0]->getValue()->getBase());
        self::assertSame(0, $layers[0]->getValue()->getSize());
        self::assertNull($layers[0]->getDurability());
    }

    /**
     * Прибавка с адресатом увеличивает слоты защиты предмета, сохраняя источник и надёжность.
     *
     * @return void
     */
    public function testRuntimeDefenseBoostsTargetArmorSlot(): void
    {
        $sheet = $this->sheet([]);
        $sheet['runtimeDefense'] = [[
            'sourceCode' => 'magic-reinforcement',
            'value' => ['base' => 4, 'size' => 0],
            'targetItemCode' => 'mail',
        ]];
        $layers = $this->project($this->rules(), [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true]],
        ], null, [], $sheet);

        self::assertCount(2, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame(6, $layers[0]->getValue()->getBase());
        self::assertSame(0, $layers[0]->getValue()->getSize());
        self::assertSame(4, $layers[0]->getDurability());
        self::assertSame('mail', $layers[0]->getSourceCode());
    }

    /**
     * Прибавка без адресата остаётся отдельным слоем.
     *
     * @return void
     */
    public function testRuntimeDefenseWithoutTargetStaysSeparateLayer(): void
    {
        $sheet = $this->sheet([]);
        $sheet['runtimeDefense'] = [[
            'sourceCode' => 'magic-reinforcement',
            'value' => ['base' => 4, 'size' => 0],
        ]];
        $layers = $this->project($this->rules(), [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true]],
        ], null, [], $sheet);

        self::assertCount(3, $layers);
        self::assertSame(2, $layers[0]->getValue()->getBase());
        self::assertSame('magic-reinforcement', $layers[2]->getSourceCode());
        self::assertNull($layers[2]->getDurability());
    }

    /**
     * Грант сопротивления и параметр формулы. Одинаковые документы дают один список.
     *
     * @return void
     */
    public function testGrantUsesAbilityParameter(): void
    {
        $choices = [
            'inventory' => [],
            'abilities' => [[
                'ruleCode' => 'ward',
                'level' => 1,
                'parameters' => ['x' => ['base' => 3, 'size' => 0]],
            ]],
        ];
        $sheet = $this->sheet(['ward' => 1]);
        $player = $this->layers()->project(1, 1, $sheet, $choices);
        $npc = $this->layers()->project(1, 1, $sheet, $choices);

        self::assertCount(1, $player);
        self::assertSame('body', $player[0]->getSourceCode());
        self::assertSame(6, $player[0]->getValue()->getBase());
        self::assertSame(0, $player[0]->getValue()->getSize());
        self::assertNull($player[0]->getDurability());
        self::assertEquals($player, $npc);
    }

    /**
     * Автоматическая расовая способность даёт слой и берёт параметры ссылки расы.
     *
     * @return void
     */
    public function testAutomaticRacialGrantUsesRaceParameters(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('ahtar', 'race', [
                'cost_os' => 0,
                'parent_race_code' => null,
                'abilities' => [[
                    'ability_code' => 'racial-ward',
                    'automatic' => true,
                    'parameters' => ['x' => ['base' => 2, 'size' => 0]],
                ]],
            ], []),
            $this->rule('racial-ward', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'resistance',
                        'damage_type_code' => 'magic',
                        'source_code' => 'innate',
                        'value' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                    ]],
                ]],
            ], []),
        ];
        $layers = $this->project($rules, [
            'inventory' => [],
            'abilities' => [],
            'raceCode' => 'ahtar',
        ], null);

        self::assertCount(1, $layers);
        self::assertSame('resistance', $layers[0]->getKind());
        self::assertSame('magic', $layers[0]->getDamageTypeCode());
        self::assertSame(2, $layers[0]->getValue()->getBase());
        self::assertSame('innate', $layers[0]->getSourceCode());
    }

    /**
     * Неавтоматическая расовая способность слоя не даёт.
     *
     * @return void
     */
    public function testNonAutomaticRacialGrantIsIgnored(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('ahtar', 'race', [
                'cost_os' => 0,
                'parent_race_code' => null,
                'abilities' => [[
                    'ability_code' => 'racial-ward',
                    'automatic' => false,
                    'parameters' => ['x' => ['base' => 2, 'size' => 0]],
                ]],
            ], []),
            $this->rule('racial-ward', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'resistance',
                        'damage_type_code' => 'magic',
                        'source_code' => 'innate',
                        'value' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                    ]],
                ]],
            ], []),
        ];
        $layers = $this->project($rules, [
            'inventory' => [],
            'abilities' => [],
            'raceCode' => 'ahtar',
        ], null);

        self::assertSame([], $layers);
    }

    /**
     * Нет требуемого параметра — отказ, не ноль.
     *
     * @return void
     */
    public function testMissingParameterIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);
        $this->project($this->rules(), ['inventory' => [], 'abilities' => []], null, ['ward' => 1]);
    }

    /**
     * Битая spec способности без сопротивления не блокирует проекцию.
     *
     * @return void
     */
    public function testBrokenGrantSpecIsSkipped(): void
    {
        $broken = $this->rule('broken', 'ability', [
            'type' => 'trait',
            'parameters' => [[
                'code' => 'x',
                'label' => 'X',
                'kind' => 'scalar',
                'resolution' => 'purchase',
                'default' => ['base' => 0, 'size' => 0],
            ]],
        ], []);

        $layers = $this->project([$broken], ['inventory' => []], null, ['broken' => 1]);

        self::assertSame([], $layers);
    }

    /**
     * Битая spec с грантом resistance отклоняется, а не теряет защиту.
     *
     * @return void
     */
    public function testBrokenResistanceGrantSpecIsRejected(): void
    {
        $broken = $this->rule('broken', 'ability', [
            'type' => 'trait',
            'parameters' => [[
                'code' => 'x',
                'label' => 'X',
                'kind' => 'scalar',
                'resolution' => 'purchase',
                'default' => ['base' => 0, 'size' => 0],
            ]],
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'resistance',
                    'damage_type_code' => 'fire',
                    'source_code' => 'body',
                    'value' => ['base' => 1, 'size' => 0],
                ]],
            ]],
        ], []);

        $this->expectException(CharacterInvalidException::class);
        $this->project([$broken], ['inventory' => []], null, ['broken' => 1]);
    }

    /**
     * Проекция не читает строку персонажа.
     *
     * @return void
     */
    public function testProjectionDoesNotReadCharacterRow(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::never())->method('get');
        $layers = new CharacterCombatLayers(
            $this->slicePort($this->rules()),
            new CharacterFormulaContexts($characters),
            new FormulaEvaluations(),
        );

        $layers->project(1, 1, $this->sheet([]), ['inventory' => []]);
    }

    /**
     * Флаг «держит внутренний урон» доходит до слоёв брони и гранта.
     *
     * @return void
     */
    public function testProtectsInternalFlagReachesLayers(): void
    {
        $rules = [
            $this->rule('mail', 'item', [
                'category' => 'equipment',
                'armor' => [
                    'defense_slots' => [[
                        'defense' => ['base' => 2, 'size' => 0],
                        'protects_internal' => true,
                    ]],
                    'resistance_slots' => [[
                        'damage_type_code' => 'fire',
                        'value' => ['base' => 1, 'size' => 0],
                        'protects_internal' => true,
                    ]],
                ],
            ], []),
            $this->rule('ward', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'resistance',
                        'damage_type_code' => 'magic',
                        'source_code' => 'body',
                        'value' => ['base' => 1, 'size' => 0],
                        'protects_internal' => true,
                    ]],
                ]],
            ], []),
        ];
        $layers = $this->project($rules, [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true]],
            'abilities' => [['ruleCode' => 'ward', 'level' => 1]],
        ], null, ['ward' => 1]);

        self::assertCount(3, $layers);
        self::assertTrue($layers[0]->isProtectsInternal());
        self::assertTrue($layers[1]->isProtectsInternal());
        self::assertTrue($layers[2]->isProtectsInternal());
    }

    /**
     * Защита блока.
     *
     * @param array<int, CharacterCombatLayer> $layers Слои.
     *
     * @return CharacterCombatLayer Слой.
     */
    private function blockDefense(array $layers): CharacterCombatLayer
    {
        foreach ($layers as $layer) {
            if ($layer->getKind() === 'defense' && $layer->getDurability() === null && $layer->getSourceCode() !== '') {
                return $layer;
            }
        }

        self::fail('Block defense is missing');
    }

    /**
     * item_modification кожи даёт слои защиты и сопротивления в бою.
     *
     * @return void
     */
    public function testItemModificationAddsSkinLayers(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('skin', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'armor' => ['defense_slots' => [], 'resistance_slots' => [], 'characteristic_limits' => []],
            ], ['armor-item']),
            $this->rule('bark-skin', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'skin',
                        'modifier_code' => 'bark-skin-perfection',
                    ]],
                ]],
            ], []),
            $this->rule('bark-skin-perfection', 'item_modifier', [
                'type_code' => 'racial',
                'operations' => [
                    [
                        'type' => 'defense_slot',
                        'source_code' => 'perfection',
                        'durability' => 10,
                        'value' => ['type' => 'literal', 'value' => ['base' => 2, 'size' => 0]],
                    ],
                    [
                        'type' => 'resistance',
                        'damage_type_code' => 'electricity',
                        'mode' => 'add',
                        'value' => 5,
                        'durability' => 10,
                        'source_code' => 'skin-source',
                    ],
                ],
            ], []),
        ];
        $layers = $this->project($rules, [
            'inventory' => [['id' => 1, 'ruleCode' => 'skin', 'equipped' => true]],
            'abilities' => [['ruleCode' => 'bark-skin', 'level' => 1]],
        ], null, ['bark-skin' => 1]);

        self::assertCount(2, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame(2, $layers[0]->getValue()->getBase());
        self::assertSame(10, $layers[0]->getDurability());
        self::assertSame('perfection', $layers[0]->getSourceCode());
        self::assertSame('resistance', $layers[1]->getKind());
        self::assertSame(5, $layers[1]->getValue()->getBase());
        self::assertSame('electricity', $layers[1]->getDamageTypeCode());
        self::assertSame('skin-source', $layers[1]->getSourceCode());
    }

    /**
     * defense_slot состояния добавляет слот брони предмета, не отдельный слой.
     *
     * @return void
     */
    public function testStateDefenseSlotTargetsSkin(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('skin', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'armor' => ['defense_slots' => [], 'resistance_slots' => [], 'characteristic_limits' => []],
            ], ['armor-item']),
            $this->rule('lineage', 'state', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'parameters' => [['code' => 'codes', 'type' => 'code', 'default' => []]],
                'effects_by_code' => [
                    'lineage-defense' => [[
                        'type' => 'defense_slot',
                        'target_item_code' => 'skin',
                        'source_code' => 'strengthening',
                        'durability' => 10,
                        'value' => ['base' => 4, 'size' => 0],
                    ]],
                ],
            ], []),
        ];
        $sheet = $this->sheet([]);
        $sheet['stateFields'] = ['lineage' => [
            'total' => 1,
            'rows' => [['value' => 1, 'parameters' => ['codes' => ['lineage-defense']]]],
        ]];
        $layers = $this->project($rules, [
            'inventory' => [['id' => 1, 'ruleCode' => 'skin', 'equipped' => true]],
        ], null, [], $sheet);

        self::assertCount(1, $layers);
        self::assertSame('defense', $layers[0]->getKind());
        self::assertSame(4, $layers[0]->getValue()->getBase());
        self::assertSame(10, $layers[0]->getDurability());
        self::assertSame('strengthening', $layers[0]->getSourceCode());
    }

    /**
     * Слой Волшебной кожи считается от текущей маны строки.
     *
     * @return void
     */
    public function testMagicSkinDefenseUsesItemMana(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('skin', 'item', [
                'category' => 'equipment',
                'innate' => true,
                'armor' => ['defense_slots' => [], 'resistance_slots' => [], 'characteristic_limits' => []],
            ], ['armor-item']),
            $this->rule('magic-skin', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'skin',
                        'modifier_code' => 'magic-skin-mana',
                    ]],
                ]],
            ], []),
            $this->rule('magic-skin-mana', 'item_modifier', [
                'type_code' => 'racial',
                'operations' => [
                    ['type' => 'mana_capacity', 'set' => 16],
                    [
                        'type' => 'defense_slot',
                        'source_code' => 'perfection',
                        'durability' => 10,
                        'value' => [
                            'type' => 'from_scalar',
                            'value' => [
                                'type' => 'floor_div',
                                'dividend' => ['type' => 'item_mana'],
                                'divisor' => 4,
                            ],
                        ],
                    ],
                ],
            ], []),
        ];
        $choices = [
            'inventory' => [['id' => 1, 'ruleCode' => 'skin', 'equipped' => true]],
            'abilities' => [['ruleCode' => 'magic-skin', 'level' => 1]],
        ];
        foreach ([0 => 0, 8 => 2, 12 => 3, 16 => 4] as $mana => $defense) {
            $sheet = [
                'abilityLevels' => ['magic-skin' => 1],
                'characteristicPurchases' => [],
                'equippedModifiers' => [],
                'items' => ['inventory:1' => ['inventoryId' => 1, 'mana' => $mana]],
            ];
            $layers = $this->project($rules, $choices, null, ['magic-skin' => 1], $sheet);
            self::assertCount(1, $layers);
            self::assertSame($defense, $layers[0]->getValue()->getBase());
            self::assertSame('perfection', $layers[0]->getSourceCode());
        }

        $sheet = [
            'abilityLevels' => ['magic-skin' => 0],
            'characteristicPurchases' => [],
            'equippedModifiers' => [],
            'items' => ['inventory:1' => ['inventoryId' => 1, 'mana' => 16]],
        ];
        self::assertSame([], $this->project($rules, $choices, null, ['magic-skin' => 0], $sheet));
    }

    /**
     * Слот защиты модификатора считается от характеристик листа.
     *
     * @return void
     */
    public function testDefenseSlotUsesSheetCharacteristics(): void
    {
        $rules = [
            ...$this->rules(),
            $this->rule('focus', 'item_modifier', [
                'type_code' => 'magic',
                'operations' => [[
                    'type' => 'defense_slot',
                    'source_code' => 'focus',
                    'durability' => 10,
                    'value' => [
                        'type' => 'max',
                        'items' => [
                            ['type' => 'characteristic', 'characteristic_code' => 'magic', 'modifier' => 0],
                            ['type' => 'characteristic', 'characteristic_code' => 'endurance', 'modifier' => 0],
                        ],
                    ],
                ]],
            ], []),
        ];
        $sheet = $this->sheet([]);
        $sheet['characteristics'] = [
            ['characteristicCode' => 'magic', 'value' => ['base' => 3, 'size' => 0]],
            ['characteristicCode' => 'endurance', 'value' => ['base' => 5, 'size' => 0]],
        ];
        $layers = $this->project($rules, [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'equipped' => true, 'modifiers' => ['focus']]],
        ], null, [], $sheet);

        self::assertCount(3, $layers);
        self::assertSame(2, $layers[0]->getValue()->getBase());
        self::assertSame('defense', $layers[1]->getKind());
        self::assertSame(5, $layers[1]->getValue()->getBase());
        self::assertSame(10, $layers[1]->getDurability());
        self::assertSame('focus', $layers[1]->getSourceCode());
    }

    /**
     * Проекция на срезе.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     * @param array<string, mixed> $choices Выборы.
     * @param int|null $blockId Блок.
     * @param array<string, int> $levels Уровни.
     * @param array<string, mixed>|null $sheet Лист.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     */
    private function project(
        array $rules,
        array $choices,
        ?int $blockId,
        array $levels = [],
        ?array $sheet = null,
    ): array {
        return $this->layers($rules)->project(1, 1, $sheet ?? $this->sheet($levels), $choices, $blockId);
    }

    /**
     * Порт на правилах.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     *
     * @return CharacterCombatLayers Порт.
     */
    private function layers(array $rules = []): CharacterCombatLayers
    {
        return new CharacterCombatLayers(
            $this->slicePort($rules === [] ? $this->rules() : $rules),
            new CharacterFormulaContexts($this->createMock(ICharacters::class)),
            new FormulaEvaluations(),
        );
    }

    /**
     * Срез отдаёт переданные правила.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     *
     * @return ICharacterRuleSlices Порт.
     */
    private function slicePort(array $rules): ICharacterRuleSlices
    {
        return new class ($rules) implements ICharacterRuleSlices {
            /**
             * @param array<int, CharacterResolvedRule> $rules Правила.
             */
            public function __construct(private readonly array $rules)
            {
            }

            /**
             * @param int $spaceId Мир.
             * @param int $revision Ревизия.
             *
             * @return CharacterRuleSlice Срез.
             */
            public function get(int $spaceId, int $revision): CharacterRuleSlice
            {
                return new CharacterRuleSlice($spaceId, $revision, 'world', $this->rules, []);
            }
        };
    }

    /**
     * Предметы, модификатор и способность.
     *
     * @return array<int, CharacterResolvedRule> Правила.
     */
    private function rules(): array
    {
        return [
            $this->rule('mail', 'item', [
                'category' => 'equipment',
                'armor' => [
                    'defense_slots' => [['defense' => ['base' => 2, 'size' => 0], 'durability' => 4, 'source_code' => 'mail']],
                    'resistance_slots' => [['damage_type_code' => 'fire', 'value' => ['base' => 1, 'size' => 0]]],
                ],
            ], ['armor-item']),
            $this->rule('blade', 'item', ['category' => 'equipment'], []),
            $this->rule('guard', 'item', [
                'category' => 'equipment',
                'block_profile' => [
                    'efficiency' => ['base' => 1, 'size' => 0],
                    'defense' => ['base' => 3, 'size' => 0],
                    'resistances' => [[
                        'damage_type_code' => 'cut',
                        'value' => ['base' => 1, 'size' => 0],
                        'source_code' => '',
                    ], [
                        'damage_type_code' => 'fire',
                        'value' => ['base' => 1, 'size' => 0],
                        'source_code' => 'ward',
                    ]],
                ],
            ], ['shield-item']),
            $this->rule('heavy', 'item_modifier', [
                'type_code' => 'heavy',
                'operations' => [[
                    'type' => 'block',
                    'add' => 2,
                    'when' => ['keyword_any' => ['shield-item']],
                ]],
            ], []),
            $this->rule('ward', 'ability', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'resistance',
                        'damage_type_code' => 'magic',
                        'source_code' => 'body',
                        'value' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 2],
                    ]],
                ]],
            ], []),
        ];
    }

    /**
     * Правило среза.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Документ.
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec, array $keywords): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            $keywords,
        );
    }

    /**
     * Лист с уровнями.
     *
     * @param array<string, int> $levels Уровни.
     *
     * @return array<string, mixed> Документ.
     */
    private function sheet(array $levels): array
    {
        return [
            'abilityLevels' => $levels,
            'characteristicPurchases' => [],
            'equippedModifiers' => [['itemCode' => 'mail']],
        ];
    }
}
