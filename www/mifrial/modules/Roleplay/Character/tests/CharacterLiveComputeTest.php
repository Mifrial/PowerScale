<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterActualMutations;
use Mifrial\Roleplay\Character\Service\Runtime\Character;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterEquippedLive;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDamageScopes;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use PHPUnit\Framework\TestCase;

/**
 * Полный пересчёт листа: innate, экипировка, требования.
 */
final class CharacterLiveComputeTest extends TestCase
{
    /**
     * Авто-ресурс с characteristic_size без закупок получает размер automatic.
     *
     * @return void
     */
    public function testInnateSizeRaisesAutoResourceLimit(): void
    {
        $slice = $this->slice([
            $this->characteristic('dexterity', ['base' => 3, 'size' => 1]),
            $this->resource(),
        ]);
        $character = Character::fromDocument($slice, ['money' => 0], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], $this->sheets());

        $row = $character->getSheet()['resources'][0];
        self::assertSame('action-points', $row['ruleCode']);
        self::assertSame(5, $row['base']);
        self::assertSame([['sourceRuleCode' => 'innate', 'delta' => 1]], $row['bonuses']);
        self::assertSame(2, $row['current']);

        $patched = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 0], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], [['kind' => 'setResourceCurrent', 'resourceCode' => 'action-points', 'current' => 99]]);
        self::assertSame(6, $patched['sheet']['resources'][0]['current']);
        self::assertSame(5, $patched['sheet']['resources'][0]['base']);
        self::assertSame([['sourceRuleCode' => 'innate', 'delta' => 1]], $patched['sheet']['resources'][0]['bonuses']);

        $npc = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 0], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], [['kind' => 'setMoney', 'amount' => 0]]);
        self::assertSame(5, $npc['sheet']['resources'][0]['base']);
        self::assertSame([['sourceRuleCode' => 'innate', 'delta' => 1]], $npc['sheet']['resources'][0]['bonuses']);
        self::assertSame(2, $npc['sheet']['resources'][0]['current']);
    }

    /**
     * База тела по умолчанию — гуманоидный круг; рост остаётся отдельно.
     *
     * @return void
     */
    public function testBodyBaseDefaultsToHumanoidCircle(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [],
            ]),
        ]);

        $sheet = Character::fromDocument($slice, ['raceCode' => 'human'], [], $this->sheets())->getSheet();

        self::assertSame('ellipse', $sheet['body']['base']['shape']);
        self::assertSame(['base' => 1, 'size' => 0], $sheet['body']['base']['width']);
        self::assertSame(['base' => 1, 'size' => 0], $sheet['body']['base']['depth']);
        self::assertNull($sheet['body']['base']['length']);
        self::assertSame('fixed', $sheet['body']['base']['orientation']);
        self::assertSame(0, $sheet['body']['base']['angle']);
        self::assertArrayNotHasKey('height', $sheet['body']);
        self::assertArrayHasKey('height', $sheet);
    }

    /**
     * `small-base` меняет базу только у automatic и купленной черты.
     *
     * @return void
     */
    public function testSmallBaseAppliesOnlyToAutomaticOrPurchasedTrait(): void
    {
        $slice = $this->slice([
            $this->ability('small-base', ['type' => 'trait', 'base_size_delta' => -1]),
            $this->rule('yappi', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [['ability_code' => 'small-base', 'automatic' => true]],
            ]),
            $this->rule('shvach', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [['ability_code' => 'small-base', 'automatic' => false]],
            ]),
        ]);

        $yappi = Character::fromDocument($slice, ['raceCode' => 'yappi'], [], $this->sheets())->getSheet();
        self::assertSame(['base' => 1, 'size' => -1], $yappi['body']['base']['width']);
        self::assertSame(['base' => 1, 'size' => -1], $yappi['body']['base']['depth']);

        $offered = Character::fromDocument($slice, ['raceCode' => 'shvach'], [], $this->sheets())->getSheet();
        self::assertSame(['base' => 1, 'size' => 0], $offered['body']['base']['width']);

        $bought = Character::fromDocument($slice, [
            'raceCode' => 'shvach',
            'abilities' => [['ruleCode' => 'small-base', 'level' => 1]],
        ], [], $this->sheets())->getSheet();
        self::assertSame(['base' => 1, 'size' => -1], $bought['body']['base']['width']);
    }

    /**
     * Грант надетого предмета меняет характеристику; рюкзак — нет.
     *
     * @return void
     */
    public function testEquippedItemGrantAppliesOnlyWhenEquipped(): void
    {
        $item = $this->item('mail', [
            'grants' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'source_code' => 'mail',
                'check_codes' => [],
                'amount' => -2,
                'permanent' => true,
            ]],
        ]);
        $slice = $this->slice([$this->characteristic('strength', ['base' => 4, 'size' => 0]), $item]);
        $worn = Character::fromDocument($slice, [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'quantity' => 1, 'equipped' => true, 'custom' => false]],
        ], [], $this->sheets());
        $packed = Character::fromDocument($slice, [
            'inventory' => [['id' => 1, 'ruleCode' => 'mail', 'quantity' => 1, 'equipped' => false, 'custom' => false]],
        ], [], $this->sheets());

        self::assertSame(-2, $this->deltaOf($worn->getSheet(), 'strength'));
        self::assertSame(0, $this->deltaOf($packed->getSheet(), 'strength'));
        $spec = $slice->findLive('mail')?->getSpec();
        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertInstanceOf(CharacteristicModifyGrant::class, $spec->getGrants()[0]);
    }

    /**
     * Scoped-грант не входит в плоскую характеристику и даёт Стойкость по группе урона.
     *
     * @return void
     */
    public function testDamageScopedGrantStaysOutOfFlatCharacteristic(): void
    {
        $slice = $this->slice([
            $this->characteristic('endurance', ['base' => 4, 'size' => 0]),
            $this->damageType('poison-1', ['poison']),
            $this->damageType('fire'),
            $this->ability('poison-resistance', [
                'type' => 'trait',
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'scalar',
                    'resolution' => 'purchase',
                    'default' => 0,
                    'min' => 0,
                    'max' => 10,
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'endurance',
                        'source_code' => 'innate',
                        'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                        'permanent' => true,
                        'damage_type_groups' => ['poison'],
                    ]],
                ]],
            ]),
            $this->rule('human', 'race', [
                'cost_os' => 0,
                'characteristics' => [[
                    'characteristic_code' => 'endurance',
                    'mode' => 'purchased',
                    'base' => ['base' => 4, 'size' => 0],
                    'purchase' => [],
                ]],
                'abilities' => [[
                    'ability_code' => 'poison-resistance',
                    'automatic' => true,
                    'parameters' => ['x' => ['base' => 2, 'size' => 0]],
                ]],
            ]),
        ]);
        $character = Character::fromDocument($slice, ['raceCode' => 'human'], [], $this->sheets());
        $sheet = $character->getSheet();

        self::assertSame(0, $this->deltaOf($sheet, 'endurance'));
        self::assertSame(2, CharacterDamageScopes::delta($slice, $sheet, 'endurance', 'poison-1'));
        self::assertSame(0, CharacterDamageScopes::delta($slice, $sheet, 'endurance', 'fire'));

        $scoped = [];
        foreach ($sheet['characteristics'] as $row) {
            if (($row['characteristicCode'] ?? null) !== 'endurance') {
                continue;
            }

            foreach ($row['modifiers'] as $modifier) {
                if (($modifier['scope'] ?? null) !== null) {
                    $scoped[] = $modifier;
                }
            }
        }

        self::assertSame([[
            'sourceRuleCode' => 'innate',
            'delta' => 2,
            'scope' => 'против отравления',
        ]], $scoped);
    }

    /**
     * Неавтоматическая расовая способность не даёт грантов, пока её не купили.
     *
     * @return void
     */
    public function testNonAutomaticRacialAbilityDoesNotGrantUntilBought(): void
    {
        $slice = $this->slice([
            $this->characteristic('endurance', ['base' => 4, 'size' => 0]),
            $this->ability('woody-flesh', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [2]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'endurance',
                        'source_code' => 'perfection',
                        'amount' => ['type' => 'fixed', 'value' => 1],
                        'permanent' => true,
                    ]],
                ]],
            ]),
            $this->rule('feador', 'race', [
                'cost_os' => 0,
                'characteristics' => [[
                    'characteristic_code' => 'endurance',
                    'mode' => 'purchased',
                    'base' => ['base' => 4, 'size' => 0],
                    'purchase' => [],
                ]],
                'abilities' => [['ability_code' => 'woody-flesh', 'automatic' => false]],
            ]),
        ]);

        $notBought = Character::fromDocument($slice, ['raceCode' => 'feador'], [], $this->sheets())->getSheet();
        self::assertSame(0, $this->deltaOf($notBought, 'endurance'));

        $bought = Character::fromDocument($slice, [
            'raceCode' => 'feador',
            'abilities' => [['ruleCode' => 'woody-flesh', 'level' => 1]],
        ], [], $this->sheets())->getSheet();
        self::assertSame(1, $this->deltaOf($bought, 'endurance'));
    }

    /**
     * `magic-power` берётся из owned-ядра; лучшее ядро побеждает.
     *
     * @return void
     */
    public function testMagicPowerComesFromOwnedCore(): void
    {
        $core = $this->item('magic-core', [
            'innate' => true,
            'grants' => [[
                'type' => 'characteristic_parameter',
                'characteristic_code' => 'magic-power',
                'parameter_code' => 'power',
                'per_unit' => 1,
                'permanent' => true,
            ]],
        ]);
        $slice = $this->slice([
            $this->rule('magic-power', 'characteristic', ['group' => 'magic']),
            $core,
        ]);

        $one = Character::fromDocument($slice, [
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'quantity' => 1,
                'equipped' => false,
                'parameters' => ['power' => ['base' => 4, 'size' => 0]],
                'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
            ]],
        ], [], $this->sheets());
        self::assertSame(4, $this->valueBase($one->getSheet(), 'magic-power'));

        $two = Character::fromDocument($slice, [
            'inventory' => [
                [
                    'id' => 1,
                    'ruleCode' => 'magic-core',
                    'quantity' => 1,
                    'equipped' => false,
                    'parameters' => ['power' => ['base' => 4, 'size' => 0]],
                ],
                [
                    'id' => 2,
                    'ruleCode' => 'magic-core',
                    'quantity' => 1,
                    'equipped' => false,
                    'parameters' => ['power' => ['base' => 5, 'size' => -1]],
                ],
            ],
        ], [], $this->sheets());
        self::assertSame(4, $this->valueBase($two->getSheet(), 'magic-power'));
    }

    /**
     * «Оптимизация потоков» поднимает эффективную мощь ядра в листе.
     *
     * @return void
     */
    public function testSpellSourcePowerRaisesMagicPowerInSheet(): void
    {
        $core = $this->item('magic-core', [
            'innate' => true,
            'grants' => [[
                'type' => 'characteristic_parameter',
                'characteristic_code' => 'magic-power',
                'parameter_code' => 'power',
                'per_unit' => 1,
                'permanent' => true,
            ]],
        ]);
        $flow = $this->ability('core-flow-optimization', [
            'type' => 'skill',
            'zones' => [],
            'requirements' => [],
            'grants' => [],
            'spell_source_power' => [
                'scope' => ['kind' => 'item', 'item_code' => 'magic-core'],
                'path_scoped' => true,
                'amount' => ['type' => 'ability_level', 'ability_code' => 'core-flow-optimization', 'multiplier' => 1],
            ],
            'parent_ability_code' => null,
        ]);
        $slice = $this->slice([
            $this->rule('magic-power', 'characteristic', ['group' => 'magic']),
            $core,
            $flow,
        ]);

        $character = Character::fromDocument($slice, [
            'abilities' => [['ruleCode' => 'core-flow-optimization', 'level' => 1]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'quantity' => 1,
                'equipped' => true,
                'parameters' => ['power' => ['base' => 4, 'size' => 0]],
            ]],
        ], [], $this->sheets());
        $sheet = $character->getSheet();
        self::assertSame(5, $this->valueBase($sheet, 'magic-power'));
        self::assertSame(1, $this->deltaOf($sheet, 'magic-power'));
        self::assertSame(5, $sheet['sourcePowers'][0]['value']['base']);
        self::assertSame(1, $sheet['sourcePowers'][0]['bonus']);
    }

    /**
     * Состояние characteristic_modify гасит способность по characteristic_value.
     *
     * @return void
     */
    public function testStateModifyDropsAbilityGrantsWhenRequirementFails(): void
    {
        $slice = $this->slice([
            $this->characteristic('might', ['base' => 3, 'size' => 0]),
            $this->ability('boost', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [[
                        'type' => 'characteristic_value',
                        'characteristic_code' => 'might',
                        'min' => ['base' => 3, 'size' => 0],
                    ]],
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'might',
                        'source_code' => 'boost',
                        'check_codes' => [],
                        'amount' => 4,
                        'permanent' => true,
                    ]],
                ]],
            ]),
            $this->rule('burden', 'state', [
                'value_type' => 'flag',
                'aggregation' => 'independent',
                'effects' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'might',
                    'amount' => -10,
                    'per_unit' => false,
                ]],
            ]),
        ]);
        $choices = ['abilities' => [['ruleCode' => 'boost', 'level' => 1]]];
        $clear = Character::fromDocument($slice, $choices, [], $this->sheets());
        $burdened = Character::fromDocument($slice, $choices, [
            'states' => [['id' => 1, 'stateRuleCode' => 'burden']],
        ], $this->sheets());

        self::assertSame(4, $this->deltaOf($clear->getSheet(), 'might'));
        self::assertSame(1, $clear->getSheet()['abilityLevels']['boost']);
        self::assertSame(0, $burdened->getSheet()['abilityLevels']['boost']);
        self::assertSame(-10, $this->deltaOf($burdened->getSheet(), 'might'));
    }

    /**
     * Мод characteristic_modify меняет грант; strength_penalty лист не двигает.
     *
     * @return void
     */
    public function testEquippedModifierOpsChangeGrantAndIgnoreLegacyPenalty(): void
    {
        $item = $this->item('mail', [
            'grants' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'source_code' => 'mail',
                'check_codes' => [],
                'amount' => -1,
                'permanent' => true,
            ]],
            'armor' => [
                'characteristic_limits' => [[
                    'characteristic_code' => 'agility',
                    'limit' => ['type' => 'dimensional', 'base' => 4, 'size' => 0],
                ]],
            ],
        ]);
        $mass = $this->rule('mass', 'item_modifier', [
            'type_code' => 'item-weight',
            'operations' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'add' => -2,
                'source_code' => 'mass',
            ], [
                'type' => 'characteristic_limit',
                'characteristic_code' => 'agility',
                'delta' => -1,
                'source_code' => 'mass',
            ]],
        ]);
        $legacy = $this->rule('legacy-mass', 'item_modifier', [
            'type_code' => 'item-weight',
            'operations' => [[
                'type' => 'strength_penalty',
                'add' => -4,
                'source_code' => 'mass',
            ]],
        ]);
        $agility = $this->characteristic('agility', ['base' => 8, 'size' => 0]);
        $strength = $this->characteristic('strength', ['base' => 4, 'size' => 0]);
        $inventory = [
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'mail',
                'quantity' => 1,
                'equipped' => true,
                'custom' => false,
                'modifiers' => ['mass'],
            ]],
        ];
        $live = Character::fromDocument(
            $this->slice([$strength, $agility, $item, $mass]),
            $inventory,
            [],
            $this->sheets(),
        );
        $stale = Character::fromDocument(
            $this->slice([$strength, $agility, $item, $legacy]),
            [
                'inventory' => [[
                    'id' => 1,
                    'ruleCode' => 'mail',
                    'quantity' => 1,
                    'equipped' => true,
                    'custom' => false,
                    'modifiers' => ['legacy-mass'],
                ]],
            ],
            [],
            $this->sheets(),
        );

        self::assertSame(-3, $this->deltaOf($live->getSheet(), 'strength'));
        self::assertSame(3, $this->valueBase($live->getSheet(), 'agility'));
        self::assertSame(-1, $this->deltaOf($stale->getSheet(), 'strength'));
    }

    /**
     * Параметр врождённой черты на расе даёт размер ловкости и лимит ОД.
     *
     * @return void
     */
    public function testRacialInnateParameterRaisesDexteritySizeAndActionPoints(): void
    {
        $slice = $this->slice([
            $this->characteristic('dexterity', ['base' => 3, 'size' => 0]),
            $this->resource(),
            $this->ability('innate-dexterity', [
                'type' => 'trait',
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'scalar',
                    'resolution' => 'purchase',
                    'default' => 0,
                    'min' => -3,
                    'max' => 3,
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'dexterity',
                        'source_code' => 'innate',
                        'check_codes' => [],
                        'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                        'permanent' => true,
                    ]],
                ]],
            ]),
            $this->rule('human', 'race', [
                'cost_os' => 0,
                'characteristics' => [[
                    'characteristic_code' => 'dexterity',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [],
                ]],
                'abilities' => [[
                    'ability_code' => 'innate-dexterity',
                    'automatic' => true,
                    'parameters' => ['x' => ['base' => 3, 'size' => 0]],
                ]],
            ]),
        ]);
        $character = Character::fromDocument($slice, ['raceCode' => 'human'], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 6]],
        ], $this->sheets());

        self::assertSame(3, $this->valueBase($character->getSheet(), 'dexterity'));
        self::assertSame(1, $this->valueSize($character->getSheet(), 'dexterity'));
        self::assertSame(3, $this->deltaOf($character->getSheet(), 'dexterity'));
        self::assertSame(5, $character->getSheet()['resources'][0]['base']);
        self::assertSame(
            [['sourceRuleCode' => 'innate', 'delta' => 1]],
            $character->getSheet()['resources'][0]['bonuses'],
        );
        self::assertSame(6, $character->getSheet()['resources'][0]['current']);
    }

    /**
     * Грант characteristic_parameter ставит базу из выбранного X.
     *
     * @return void
     */
    public function testCharacteristicParameterGrantUsesChosenValue(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', ['cost_os' => 0, 'characteristics' => [], 'abilities' => []]),
            $this->characteristic('magic-power', ['base' => 3, 'size' => 0]),
            $this->ability('magic-core-capacity', [
                'type' => 'trait',
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'scalar',
                    'resolution' => 'purchase',
                    'default' => 0,
                    'min' => 0,
                    'max' => 10,
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'characteristic_parameter',
                        'characteristic_code' => 'magic-power',
                        'parameter_code' => 'x',
                        'per_unit' => 1,
                    ]],
                ]],
            ]),
        ]);
        $character = Character::fromDocument($slice, [
            'raceCode' => 'human',
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => 4],
            ]],
        ], [], $this->sheets());

        self::assertSame(4, $this->valueBase($character->getSheet(), 'magic-power'));
    }

    /**
     * Строгие признаки и владение режут уровень; скорость и магия — нет.
     *
     * @return void
     */
    public function testRequirementFactsCutLevelsOnlyForModelledTraits(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'race', [
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [],
            ], ['human']),
            $this->item('dagger', [
                'category' => 'weapon',
                'proficiency_family_code' => 'dagger',
                'weapon' => ['weapon_profiles' => [[
                    'type' => 'strike',
                    'distance' => [
                        'min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                        'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                    ],
                    'accuracy' => ['base' => 3, 'size' => 0],
                ]]],
            ], ['blade']),
            $this->ability('axe', ['type' => 'trait'], ['combat']),
            $this->ability('mastery', ['type' => 'trait', 'domain_ref' => 'weapon-family']),
            $this->ability('human-only', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_keyword', 'keyword_code' => 'human']],
                ]],
            ], ['combat']),
            $this->ability('combat-only', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [[
                        'type' => 'has_ability_keyword',
                        'keyword_code' => 'combat',
                        'min_count' => 1,
                        'exclude_keyword_codes' => [],
                    ]],
                ]],
            ]),
            $this->ability('ranged-only', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [[
                        'type' => 'has_ability_keyword',
                        'keyword_code' => 'ranged',
                        'min_count' => 1,
                        'exclude_keyword_codes' => [],
                    ]],
                ]],
            ]),
            $this->ability('blade-master', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'min_weapon_mastery', 'keyword_code' => 'blade', 'min_level' => 2]],
                ]],
            ]),
            $this->ability('blade-master-3', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'min_weapon_mastery', 'keyword_code' => 'blade', 'min_level' => 3]],
                ]],
            ]),
            $this->ability('fast', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [[
                        'type' => 'current_speed',
                        'axis' => 'horizontal',
                        'direction' => 'front',
                        'min_steps_per_action_point' => 2,
                    ]],
                ]],
            ]),
            $this->ability('mage', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_magic_path', 'path_code' => 'psionic']],
                ]],
            ]),
        ]);
        $character = Character::fromDocument($slice, [
            'raceCode' => 'human',
            'abilities' => [
                ['ruleCode' => 'axe', 'level' => 1],
                ['ruleCode' => 'mastery', 'level' => 2, 'domainCode' => 'dagger'],
                ['ruleCode' => 'human-only', 'level' => 1],
                ['ruleCode' => 'combat-only', 'level' => 1],
                ['ruleCode' => 'ranged-only', 'level' => 1],
                ['ruleCode' => 'blade-master', 'level' => 1],
                ['ruleCode' => 'blade-master-3', 'level' => 1],
                ['ruleCode' => 'fast', 'level' => 1],
                ['ruleCode' => 'mage', 'level' => 1],
            ],
        ], [], $this->sheets());
        $levels = $character->getSheet()['abilityLevels'];

        self::assertSame(1, $levels['human-only']);
        self::assertSame(1, $levels['combat-only']);
        self::assertSame(0, $levels['ranged-only']);
        self::assertSame(1, $levels['blade-master']);
        self::assertSame(0, $levels['blade-master-3']);
        self::assertSame(1, $levels['fast']);
        // current_speed не смоделирован и уровень не режет; has_magic_path теперь
        // считается по активным грантам magic_path, а их в срезе нет.
        self::assertSame(0, $levels['mage']);
    }

    /**
     * Производный уровень удовлетворяет требование другой карточки.
     *
     * @return void
     */
    public function testDerivedLevelSatisfiesRequirementOfOtherCard(): void
    {
        $slice = $this->slice([
            $this->ability('blade', [
                'type' => 'trait',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
            ], ['section-melee']),
            $this->ability('derived-blade', [
                'type' => 'trait',
                'derived_level' => ['source_keyword' => 'section-melee', 'thresholds' => [2]],
            ]),
            $this->ability('power-strike', [
                'type' => 'trait',
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_ability', 'ability_code' => 'derived-blade', 'min_level' => 1]],
                ]],
            ]),
        ]);
        $character = Character::fromDocument($slice, [
            'abilities' => [
                ['ruleCode' => 'blade', 'level' => 1],
                ['ruleCode' => 'power-strike', 'level' => 1],
            ],
        ], [], $this->sheets());
        $levels = $character->getSheet()['abilityLevels'];

        self::assertSame(1, $levels['blade']);
        self::assertSame(1, $levels['derived-blade']);
        self::assertSame(1, $levels['power-strike']);
    }

    /**
     * Агрегат «Развитие X» берёт уровень по числу методов нужной ступени.
     *
     * @return void
     */
    public function testAggregateLevelCountsMethodCostTiers(): void
    {
        $slice = $this->slice([
            $this->ability('method-a', [
                'type' => 'skill',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
            ], ['method-intellect']),
            $this->ability('method-b', [
                'type' => 'skill',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
            ], ['method-intellect']),
            $this->ability('method-c', [
                'type' => 'skill',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
            ], ['method-intellect']),
            $this->ability('method-d', [
                'type' => 'skill',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [2]]],
            ], ['method-intellect']),
            $this->ability('razvitie', [
                'type' => 'skill',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [0]]],
                'aggregate' => [
                    'levels' => [2, 2],
                    'method_keyword' => 'method-intellect',
                    'characteristic_code' => 'intellect',
                ],
            ]),
        ]);

        $twoMethods = $this->levelsOf($slice, [
            ['ruleCode' => 'method-a', 'level' => 1],
            ['ruleCode' => 'method-b', 'level' => 1],
        ]);
        self::assertSame(1, $twoMethods['razvitie']);

        $fourMethods = $this->levelsOf($slice, [
            ['ruleCode' => 'method-a', 'level' => 1],
            ['ruleCode' => 'method-b', 'level' => 1],
            ['ruleCode' => 'method-c', 'level' => 1],
            ['ruleCode' => 'method-d', 'level' => 1],
        ]);
        self::assertSame(2, $fourMethods['razvitie']);
    }

    /**
     * has_ability учитывает путь экземпляра, а не только уровень по коду.
     *
     * @return void
     */
    public function testHasAbilityRequirementUsesInstanceDomain(): void
    {
        $requirement = [[
            'level' => 1,
            'requirements' => [['type' => 'has_ability', 'ability_code' => 'discharge', 'min_level' => 1]],
        ]];
        $slice = $this->slice([
            $this->rule('arcanist', 'magic_path', []),
            $this->rule('psionic', 'magic_path', []),
            $this->rule('shaman', 'magic_path', ['includes_path_codes' => ['psionic']]),
            $this->ability('discharge', ['type' => 'trait']),
            $this->ability('arcanist-bolt', ['type' => 'trait', 'requirements' => $requirement]),
            $this->ability('shaman-bolt', ['type' => 'trait', 'requirements' => $requirement]),
        ]);

        $samePath = $this->levelsOf($slice, [
            ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'arcanist'],
            ['ruleCode' => 'arcanist-bolt', 'level' => 1, 'domainCode' => 'arcanist'],
        ]);
        self::assertSame(1, $samePath['arcanist-bolt']);

        $otherPath = $this->levelsOf($slice, [
            ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'psionic'],
            ['ruleCode' => 'arcanist-bolt', 'level' => 1, 'domainCode' => 'arcanist'],
        ]);
        self::assertSame(0, $otherPath['arcanist-bolt']);

        $included = $this->levelsOf($slice, [
            ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'psionic'],
            ['ruleCode' => 'shaman-bolt', 'level' => 1, 'domainCode' => 'shaman'],
        ]);
        self::assertSame(1, $included['shaman-bolt']);

        $reverse = $this->levelsOf($slice, [
            ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'shaman'],
            ['ruleCode' => 'arcanist-bolt', 'level' => 1, 'domainCode' => 'psionic'],
        ]);
        self::assertSame(0, $reverse['arcanist-bolt']);

        $duplicate = $this->levelsOf($slice, [
            ['ruleCode' => 'discharge', 'level' => 1, 'domainCode' => 'arcanist'],
            ['ruleCode' => 'arcanist-bolt', 'level' => 1, 'domainCode' => 'arcanist'],
            ['ruleCode' => 'arcanist-bolt', 'level' => 1, 'domainCode' => 'psionic'],
        ]);
        self::assertSame(1, $duplicate['arcanist-bolt']);
    }

    /**
     * Уровни листа по списку способностей.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<int, array<string, mixed>> $abilities Способности.
     *
     * @return array<string, int> Уровни.
     */
    private function levelsOf(CharacterRuleSlice $slice, array $abilities): array
    {
        return Character::fromDocument($slice, ['abilities' => $abilities], [], $this->sheets())
            ->getSheet()['abilityLevels'];
    }

    /**
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return CharacterActualMutations Порт.
     */
    private function mutations(CharacterRuleSlice $slice): CharacterActualMutations
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($slice);

        return new CharacterActualMutations(
            $this->createMock(ICharacters::class),
            $slices,
            $this->sheets(),
            new CharacterChoiceAssembler(),
        );
    }

    /**
     * @return ICharacterSheets Мок без problems.
     */
    private function sheets(): ICharacterSheets
    {
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturnCallback(
            function ($slice, $model): CharacterValidation {
                $levels = [];
                foreach ($model->getAbilities() as $ability) {
                    $levels[$ability->getRuleCode()] = $ability->getLevel();
                }

                return new CharacterValidation([], $levels, [], 0, [], [], [], true);
            },
        );

        return $sheets;
    }

    /**
     * Проекция состояний считается в живом листе, производная строка не пишется в states.
     *
     * @return void
     */
    public function testStateFieldsAreComputedOnLiveSheet(): void
    {
        $slice = $this->slice([
            $this->rule('attractiveness', 'state', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->rule('scar', 'state', [
                'value_type' => 'flag',
                'effects' => [[
                    'type' => 'state_modify',
                    'target_state_code' => 'attractiveness',
                    'target' => 'value',
                    'operation' => 'add',
                    'value' => ['type' => 'fixed', 'value' => 2],
                ]],
            ]),
        ]);
        $sheet = Character::fromDocument($slice, ['money' => 0], [
            'states' => [['stateRuleCode' => 'scar', 'id' => 1]],
        ], $this->sheets())->getSheet();

        self::assertSame(2, $sheet['stateFields']['attractiveness']['total']);
        self::assertTrue($sheet['stateFields']['attractiveness']['rows'][0]['derived'] ?? false);
        self::assertSame([['stateRuleCode' => 'scar', 'id' => 1]], $sheet['states']);
    }

    /**
     * Мана кристалла живёт в листе и переживает пересчёт.
     *
     * @return void
     */
    public function testCrystalManaLivesInSheetAndSurvivesRecount(): void
    {
        $slice = $this->slice([
            $this->item('magic-crystal', [
                'innate' => true,
                'storage' => [
                    'power_parameter' => 'max_power',
                    'volume_parameter' => 'volume',
                    'recorded_parameter' => 'recorded_spells',
                    'volume_base' => 20,
                    'volume_increment' => 10,
                    'min_volume_power_delta' => 3,
                ],
            ]),
            $this->ability('spark', [
                'type' => 'spell',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
                'spell' => [
                    'power' => ['base' => 3, 'size' => 0],
                    'control' => ['base' => 3, 'size' => 0],
                    'targeting' => 'none',
                    'duration' => ['type' => 'instant'],
                ],
                'parameters' => [],
                'hit_resolution' => ['type' => 'none'],
                'action_components' => [],
            ]),
        ]);
        $choices = ['inventory' => [[
            'id' => 3,
            'ruleCode' => 'magic-crystal',
            'quantity' => 1,
            'equipped' => true,
            'parameters' => ['max_power' => ['base' => 3, 'size' => 0]],
            'payload' => ['volume' => 20, 'recorded_spells' => [['ruleCode' => 'spark']]],
        ]]];

        $fresh = Character::fromDocument($slice, $choices, [], $this->sheets())->getSheet();
        $row = is_array($fresh['items'] ?? null) ? ($fresh['items']['inventory:3'] ?? null) : null;
        self::assertIsArray($row);
        self::assertTrue($row['isSource']);
        self::assertSame(['base' => 3, 'size' => 0], $row['maxPower']);
        self::assertSame(20, $row['volume']);
        self::assertSame(10, $row['occupied']);
        self::assertSame(10, $row['mana']);
        self::assertSame(10, $row['manaMax']);

        $kept = Character::fromDocument($slice, $choices, ['items' => [
            'inventory:3' => ['mana' => 4],
        ]], $this->sheets())->getSheet();
        self::assertSame(4, $kept['items']['inventory:3']['mana']);

        $clamped = Character::fromDocument($slice, $choices, ['items' => [
            'inventory:3' => ['mana' => 99],
        ]], $this->sheets())->getSheet();
        self::assertSame(10, $clamped['items']['inventory:3']['mana']);
    }

    /**
     * Ёмкость маны даёт строку `sheet.items` без блока хранилища.
     *
     * @return void
     */
    public function testManaCapacityCreatesSheetRowWithoutStorage(): void
    {
        $slice = $this->slice([
            $this->item('skin', [
                'innate' => true,
                'inventory_visible' => false,
                'armor' => ['defense_slots' => [], 'resistance_slots' => [], 'characteristic_limits' => []],
            ], ['armor-item']),
            $this->ability('magic-skin', [
                'type' => 'trait',
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'skin',
                        'modifier_code' => 'magic-skin-mana',
                    ]],
                ]],
            ]),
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
            ]),
        ]);
        $choices = [
            'inventory' => [['id' => 5, 'ruleCode' => 'skin', 'quantity' => 1, 'equipped' => true]],
            'abilities' => [['ruleCode' => 'magic-skin', 'level' => 1]],
        ];

        $fresh = Character::fromDocument($slice, $choices, [], $this->sheets())->getSheet();
        $row = $fresh['items']['inventory:5'] ?? null;
        self::assertIsArray($row);
        self::assertSame('skin', $row['ruleCode']);
        self::assertSame(5, $row['inventoryId']);
        self::assertFalse($row['isSource']);
        self::assertSame(['base' => 0, 'size' => 0], $row['maxPower']);
        self::assertSame(16, $row['volume']);
        self::assertSame(0, $row['occupied']);
        self::assertSame(16, $row['mana']);
        self::assertSame(16, $row['manaMax']);

        $kept = Character::fromDocument($slice, $choices, ['items' => [
            'inventory:5' => ['mana' => 8],
        ]], $this->sheets())->getSheet();
        self::assertSame(8, $kept['items']['inventory:5']['mana']);
        self::assertSame(16, $kept['items']['inventory:5']['manaMax']);

        $clamped = Character::fromDocument($slice, $choices, ['items' => [
            'inventory:5' => ['mana' => 99],
        ]], $this->sheets())->getSheet();
        self::assertSame(16, $clamped['items']['inventory:5']['mana']);
    }

    /**
     * Волшебная кожа не работает без Одеревенелой: строка ёмкости не появляется.
     *
     * @return void
     */
    public function testMagicSkinRequiresBarkSkin(): void
    {
        $slice = $this->slice([
            $this->item('skin', [
                'innate' => true,
                'inventory_visible' => false,
                'armor' => ['defense_slots' => [], 'resistance_slots' => [], 'characteristic_limits' => []],
            ], ['armor-item']),
            $this->ability('magic-skin', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [2]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'skin',
                        'modifier_code' => 'magic-skin-mana',
                    ]],
                ]],
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_ability', 'ability_code' => 'bark-skin', 'min_level' => 1]],
                ]],
            ]),
            $this->rule('magic-skin-mana', 'item_modifier', [
                'type_code' => 'racial',
                'operations' => [['type' => 'mana_capacity', 'set' => 16]],
            ]),
        ]);
        $choices = [
            'inventory' => [['id' => 5, 'ruleCode' => 'skin', 'quantity' => 1, 'equipped' => true]],
            'abilities' => [['ruleCode' => 'magic-skin', 'level' => 1]],
        ];

        $sheet = Character::fromDocument($slice, $choices, [], $this->sheets())->getSheet();

        self::assertSame(0, $sheet['abilityLevels']['magic-skin'] ?? null);
        self::assertArrayNotHasKey('items', $sheet);
    }

    /**
     * Занятый Объём складывает заклинания и улучшения, лимит маны — остаток Объёма.
     *
     * @return void
     */
    public function testCrystalOccupiedVolumeSumsSpellsAndUpgrades(): void
    {
        $slice = $this->slice([
            $this->item('magic-crystal', [
                'innate' => true,
                'storage' => [
                    'power_parameter' => 'max_power',
                    'volume_parameter' => 'volume',
                    'recorded_parameter' => 'recorded_spells',
                    'volume_base' => 20,
                    'volume_increment' => 10,
                    'min_volume_power_delta' => 3,
                ],
            ]),
            $this->spell('spark', 1),
            $this->spell('bolt', 2),
            $this->spell('upgrade', 1, true),
        ]);
        $choices = ['inventory' => [[
            'id' => 7,
            'ruleCode' => 'magic-crystal',
            'quantity' => 1,
            'equipped' => true,
            'parameters' => ['max_power' => ['base' => 4, 'size' => 0]],
            'payload' => [
                'volume' => 80,
                'recorded_spells' => [
                    ['ruleCode' => 'spark'],
                    ['ruleCode' => 'bolt', 'upgrades' => ['upgrade']],
                ],
            ],
        ]]];

        $row = Character::fromDocument($slice, $choices, [], $this->sheets())->getSheet()['items']['inventory:7'];
        self::assertSame(80, $row['volume']);
        self::assertSame(40, $row['occupied']);
        self::assertSame(40, $row['manaMax']);
        self::assertSame(40, $row['mana']);
    }

    /**
     * Духовность — база 3↑ плюс вклады Общения/Воли/Внимательности относительно 5.
     *
     * @return void
     */
    public function testSpiritualityAggregatesThreeContributions(): void
    {
        $slice = $this->slice([
            $this->aggregateCharacteristic('spirituality'),
            $this->characteristic('communication', ['base' => 4, 'size' => 1]),
            $this->characteristic('willpower', ['base' => 4, 'size' => 1]),
            $this->characteristic('attention', ['base' => 3, 'size' => 1]),
        ]);
        $sheet = Character::fromDocument($slice, ['money' => 0], [], $this->sheets())->getSheet();

        // 8 + 8 + 6 − 3×5 = 7; 7 / 2 = 3 шага: 3↑ + 3 = 3².
        self::assertSame(['base' => 3, 'size' => 2], $this->characteristicValueOf($sheet, 'spirituality'));
    }

    /**
     * Недобор трёх характеристик опускает Духовность ниже старта.
     *
     * @return void
     */
    public function testSpiritualityFallsBelowStartOnDeficit(): void
    {
        $slice = $this->slice([
            $this->aggregateCharacteristic('spirituality'),
            $this->characteristic('communication', ['base' => 3, 'size' => 0]),
            $this->characteristic('willpower', ['base' => 3, 'size' => 0]),
            $this->characteristic('attention', ['base' => 3, 'size' => 0]),
        ]);
        $sheet = Character::fromDocument($slice, ['money' => 0], [], $this->sheets())->getSheet();

        // 3 + 3 + 3 − 3×5 = −6; −6 / 2 = −3 шага: 3↑ − 3 = 3.
        self::assertSame(['base' => 3, 'size' => 0], $this->characteristicValueOf($sheet, 'spirituality'));
    }

    /**
     * Заклинание или улучшение с ценой.
     *
     * @param string $code Код.
     * @param int $cost Стоимость.
     * @param bool $upgrade Карточка улучшения.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function spell(string $code, int $cost, bool $upgrade = false): CharacterResolvedRule
    {
        return $this->ability($code, array_merge([
                'type' => 'spell',
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [$cost]]],
                'spell' => [
                    'power' => ['base' => 3, 'size' => 0],
                    'control' => ['base' => 3, 'size' => 0],
                    'targeting' => 'none',
                    'duration' => ['type' => 'instant'],
                ],
                'parameters' => [],
                'hit_resolution' => ['type' => 'none'],
                'action_components' => [],
            ], $upgrade ? ['spell_upgrade' => []] : []));
    }

    /**
     * @param array<int, CharacterResolvedRule> $live Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $live): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $live, []);
    }

    /**
     * Врождённая кожа материализуется при чтении и не дублируется.
     *
     * @return void
     */
    public function testInnateSkinIsMaterializedOnce(): void
    {
        $slice = $this->slice([
            $this->rule('human', 'species', [
                'parent_race_code' => null,
                'abilities' => [['ability_code' => 'natural-skin', 'automatic' => true]],
            ]),
            $this->ability('natural-skin', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [['type' => 'item', 'item_code' => 'skin', 'quantity' => 1]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ]),
            $this->item('skin', [
                'innate' => true,
                'inventory_visible' => false,
                'armor' => [
                    'defense_slots' => [],
                    'resistance_slots' => [],
                    'characteristic_limits' => [],
                ],
            ]),
        ]);

        $first = Character::fromDocument($slice, ['raceCode' => 'human'], [], $this->sheets());
        $inventory = $first->getChoices()['inventory'];
        self::assertCount(1, $inventory);
        self::assertSame('skin', $inventory[0]['ruleCode']);
        self::assertSame(1, $inventory[0]['quantity']);
        self::assertSame(['ruleCode' => 'natural-skin'], $inventory[0]['grantedBy']);

        $second = Character::fromDocument($slice, $first->getChoices(), [], $this->sheets());
        self::assertCount(1, $second->getChoices()['inventory']);

        $none = Character::fromDocument($slice, [], [], $this->sheets());
        self::assertArrayNotHasKey('inventory', $none->getChoices());
    }

    /**
     * Гранты item_modification меняют кожу и доспех, слои складываются.
     *
     * @return void
     */
    public function testItemModificationsResolveOnEquippedItems(): void
    {
        $slice = $this->slice([
            $this->rule('teron', 'species', [
                'parent_race_code' => null,
                'abilities' => [
                    ['ability_code' => 'natural-skin', 'automatic' => true],
                    ['ability_code' => 'bark-skin', 'automatic' => false],
                    ['ability_code' => 'wood-armor', 'automatic' => false],
                    ['ability_code' => 'great-coverage', 'automatic' => false],
                ],
            ]),
            $this->ability('natural-skin', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [['type' => 'item', 'item_code' => 'skin', 'quantity' => 1]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ]),
            $this->ability('bark-skin', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [2]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [
                        ['type' => 'item_modification', 'item_code' => 'skin', 'modifier_code' => 'bark-skin-perfection'],
                    ],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ]),
            $this->ability('wood-armor', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [['type' => 'item', 'item_code' => 'wood-armor-item', 'quantity' => 1]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ]),
            $this->ability('great-coverage', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_modification',
                        'item_code' => 'wood-armor-item',
                        'modifier_code' => 'great-coverage-reliability',
                    ]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ]),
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
                    [
                        'type' => 'resistance',
                        'damage_type_code' => 'magic-damage',
                        'mode' => 'add',
                        'value' => 1,
                        'durability' => 10,
                        'source_code' => 'skin-source',
                    ],
                ],
            ]),
            $this->rule('great-coverage-reliability', 'item_modifier', [
                'type_code' => 'racial',
                'operations' => [
                    ['type' => 'armor_reliability', 'set' => 4],
                    ['type' => 'characteristic_limit', 'characteristic_code' => 'dexterity', 'delta' => -2],
                ],
            ]),
            $this->item('skin', [
                'innate' => true,
                'inventory_visible' => false,
                'armor' => [
                    'defense_slots' => [],
                    'resistance_slots' => [],
                    'characteristic_limits' => [],
                ],
            ], ['armor-item', 'item-section-natural']),
            $this->item('wood-armor-item', [
                'innate' => true,
                'armor' => [
                    'defense_slots' => [
                        ['defense' => ['base' => 10, 'size' => 0], 'durability' => 2, 'source_code' => 'armor'],
                    ],
                    'resistance_slots' => [
                        [
                            'damage_type_code' => 'electricity',
                            'value' => ['base' => 10, 'size' => 0],
                            'durability' => 2,
                            'source_code' => 'armor',
                        ],
                    ],
                    'characteristic_limits' => [
                        [
                            'characteristic_code' => 'dexterity',
                            'limit' => ['type' => 'characteristic', 'characteristic_code' => 'endurance', 'modifier' => 0],
                        ],
                    ],
                ],
            ], ['armor-item', 'item-section-natural']),
        ]);

        $character = Character::fromDocument($slice, [
            'raceCode' => 'teron',
            'abilities' => [
                ['ruleCode' => 'bark-skin', 'level' => 1],
                ['ruleCode' => 'wood-armor', 'level' => 1],
                ['ruleCode' => 'great-coverage', 'level' => 1],
            ],
        ], [], $this->sheets());
        $choices = $character->getChoices();
        $model = (new CharacterChoiceAssembler())->assemble(
            '',
            'teron',
            is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [],
            is_array($choices['inventory'] ?? null) ? $choices['inventory'] : [],
            [],
            [],
            null,
        );
        $rows = [];
        foreach ((new CharacterEquippedLive())->equippedOrInnate($slice, $model) as $row) {
            $rows[$row['ruleCode']] = $row['spec'];
        }

        $skin = $rows['skin']->getArmor();
        self::assertNotNull($skin);
        self::assertCount(1, $skin->getDefenseSlots());
        self::assertSame(2, $skin->getDefenseSlots()[0]->getDefense()->getBase());
        self::assertSame(10, $skin->getDefenseSlots()[0]->getDurability());
        self::assertSame('perfection', $skin->getDefenseSlots()[0]->getSourceCode());
        self::assertCount(2, $skin->getResistanceSlots());
        self::assertSame('electricity', $skin->getResistanceSlots()[0]->getDamageTypeCode());
        self::assertSame(5, $skin->getResistanceSlots()[0]->getValue()->getBase());
        self::assertSame('skin-source', $skin->getResistanceSlots()[0]->getSourceCode());
        self::assertSame('magic-damage', $skin->getResistanceSlots()[1]->getDamageTypeCode());
        self::assertSame(1, $skin->getResistanceSlots()[1]->getValue()->getBase());

        $armor = $rows['wood-armor-item']->getArmor();
        self::assertNotNull($armor);
        self::assertSame(10, $armor->getDefenseSlots()[0]->getDefense()->getBase());
        self::assertSame(4, $armor->getDefenseSlots()[0]->getDurability());
        self::assertSame(4, $armor->getResistanceSlots()[0]->getDurability());
        $limit = $armor->getCharacteristicLimits()[0]->getLimit();
        self::assertInstanceOf(\Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode::class, $limit);
        self::assertSame(-2, $limit->getModifier());
    }

    /**
     * @param string $code Код.
     * @param array{base: int, size: int} $automatic База.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function characteristic(string $code, array $automatic): CharacterResolvedRule
    {
        return $this->rule($code, 'characteristic', [
            'automatic' => ['value' => $automatic],
            'damage_endurance' => false,
            'willpower' => false,
            'concentration_threshold' => false,
            'concentration_token' => false,
            'unstable_roll' => false,
            'initiative' => false,
            'dodge_soak' => false,
        ]);
    }

    /**
     * Авто-характеристика с агрегатом вкладов.
     *
     * @param string $code Код.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function aggregateCharacteristic(string $code): CharacterResolvedRule
    {
        return $this->rule($code, 'characteristic', [
            'automatic' => ['value' => ['base' => 3, 'size' => 1]],
            'aggregate' => [
                'base' => ['base' => 3, 'size' => 1],
                'sources' => ['communication', 'willpower', 'attention'],
                'reference' => ['base' => 5, 'size' => 0],
                'points_per_step' => 2,
                'step' => 1,
            ],
        ]);
    }

    /**
     * Значение характеристики из листа.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param string $code Код.
     *
     * @return array{base: int, size: int}|null Пара.
     */
    private function characteristicValueOf(array $sheet, string $code): ?array
    {
        foreach ($sheet['characteristics'] ?? [] as $row) {
            if (is_array($row) && ($row['characteristicCode'] ?? null) === $code) {
                return $row['value'] ?? null;
            }
        }

        return null;
    }

    /**
     * @return CharacterResolvedRule Ресурс.
     */
    private function resource(): CharacterResolvedRule
    {
        return $this->rule('action-points', 'resource', [
            'is_dimensional' => false,
            'auto_add' => true,
            'check_token' => false,
            'limit' => [
                'base' => 5,
                'adjustments' => [[
                    'value' => ['type' => 'characteristic_size', 'characteristic_code' => 'dexterity'],
                    'source_code' => 'innate',
                ]],
            ],
        ]);
    }

    /**
     * Тип урона с группами.
     *
     * @param string $code Код.
     * @param array<int, string> $groups Группы.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function damageType(string $code, array $groups = []): CharacterResolvedRule
    {
        return $this->rule($code, 'damage_type', [
            'forms' => ['genitive' => 'урона', 'dative' => 'урону'],
            'groups' => $groups,
        ]);
    }

    /**
     * @param string $code Код.
     * @param array<string, mixed> $spec Spec.
     *
     * @return CharacterResolvedRule Предмет.
     */
    /**
     * @param string $code Код.
     * @param array<string, mixed> $spec Spec.
     *
     * @return CharacterResolvedRule Способность.
     */
    private function ability(string $code, array $spec, array $keywords = []): CharacterResolvedRule
    {
        return $this->rule($code, 'ability', $spec, $keywords);
    }

    /**
     * @param string $code Код.
     * @param array<string, mixed> $spec Spec.
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Предмет.
     */
    private function item(string $code, array $spec, array $keywords = []): CharacterResolvedRule
    {
        return $this->rule($code, 'item', array_merge([
            'category' => 'equipment',
            'innate' => false,
            'special_rule_codes' => [],
        ], $spec), $keywords);
    }

    /**
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Документ.
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec, array $keywords = []): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            $keywords,
        );
    }

    /**
     * @param array<string, mixed> $sheet Sheet.
     * @param string $code Код.
     *
     * @return int Сумма дельт.
     */
    private function deltaOf(array $sheet, string $code): int
    {
        foreach ($sheet['characteristics'] ?? [] as $row) {
            if (is_array($row) && ($row['characteristicCode'] ?? null) === $code) {
                return (int) ($row['delta'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $sheet Sheet.
     * @param string $code Код.
     *
     * @return int База живого значения.
     */
    private function valueBase(array $sheet, string $code): int
    {
        foreach ($sheet['characteristics'] ?? [] as $row) {
            if (is_array($row) && ($row['characteristicCode'] ?? null) === $code) {
                $value = $row['value'] ?? [];

                return is_array($value) ? (int) ($value['base'] ?? 0) : 0;
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $sheet Sheet.
     * @param string $code Код.
     *
     * @return int Размер живого значения.
     */
    private function valueSize(array $sheet, string $code): int
    {
        foreach ($sheet['characteristics'] ?? [] as $row) {
            if (is_array($row) && ($row['characteristicCode'] ?? null) === $code) {
                $value = $row['value'] ?? [];

                return is_array($value) ? (int) ($value['size'] ?? 0) : 0;
            }
        }

        return 0;
    }
}
