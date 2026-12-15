<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Dto\ResourceSpend;
use Mifrial\Roleplay\Character\Dto\ScalarResourceValue;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterActualMutations;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * putState на документе: карточка среза и список sheet.states.
 */
final class CharacterActualStateTest extends TestCase
{
    /**
     * Flag, number и dimensional дописываются. Choices не меняются.
     *
     * @return void
     */
    public function testPutStateAppendsRowsByValueType(): void
    {
        $choices = ['money' => 4];
        $patched = $this->mutations($this->slice([
            $this->state('flagged', 'flag'),
            $this->state('counted', 'number'),
            $this->state('sized', 'dimensional'),
        ]))->applyToDocument(1, 1, $choices, ['marker' => 'stay'], [
            ['kind' => 'putState', 'stateRuleCode' => 'flagged'],
            ['kind' => 'putState', 'stateRuleCode' => 'counted', 'value' => 3],
            ['kind' => 'putState', 'stateRuleCode' => 'sized', 'value' => ['base' => 1, 'size' => 2]],
            ['kind' => 'putState', 'stateRuleCode' => 'counted', 'value' => 5],
            ['kind' => 'setMoney', 'amount' => 8],
        ]);

        self::assertSame($choices, ['money' => 4]);
        self::assertSame(8, $patched['choices']['money']);
        self::assertSame('stay', $patched['sheet']['marker']);
        self::assertSame(8, $patched['sheet']['money']);
        self::assertSame([
            ['stateRuleCode' => 'flagged', 'id' => 1],
            ['stateRuleCode' => 'counted', 'value' => 3, 'id' => 2],
            ['stateRuleCode' => 'sized', 'value' => ['base' => 1, 'size' => 2], 'id' => 3],
            ['stateRuleCode' => 'counted', 'value' => 5, 'id' => 4],
        ], $patched['sheet']['states']);
    }

    /**
     * set заменяет значение в единственной строке, id сохраняется.
     *
     * @return void
     */
    public function testPutSetReplacesValueInOneRow(): void
    {
        $mutations = $this->mutations($this->slice([
            $this->state('trance', 'number', ['aggregation' => 'set', 'value_min' => 0, 'value_max' => 3]),
        ]));
        $first = $mutations->applyToDocument(1, 1, [], [], [
            ['kind' => 'putState', 'stateRuleCode' => 'trance', 'value' => 1],
        ]);
        $second = $mutations->applyToDocument(1, 1, [], $first['sheet'], [
            ['kind' => 'putState', 'stateRuleCode' => 'trance', 'value' => 3],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'trance', 'value' => 3, 'id' => 1],
        ], $second['sheet']['states']);
    }

    /**
     * sum с value_max упирается в потолок при прибавлении.
     *
     * @return void
     */
    public function testPutSumClampsToValueMax(): void
    {
        $mutations = $this->mutations($this->slice([
            $this->state('blood', 'number', ['aggregation' => 'sum', 'value_max' => 100]),
        ]));
        $first = $mutations->applyToDocument(1, 1, [], [], [
            ['kind' => 'putState', 'stateRuleCode' => 'blood', 'value' => 40],
        ]);
        $clamped = $mutations->applyToDocument(1, 1, [], $first['sheet'], [
            ['kind' => 'putState', 'stateRuleCode' => 'blood', 'value' => 79],
        ]);

        self::assertSame(100, $clamped['sheet']['states'][0]['value']);
    }

    /**
     * Ноль для set снимает состояние, соседние строки остаются.
     *
     * @return void
     */
    public function testPutSetZeroRemovesState(): void
    {
        $mutations = $this->mutations($this->slice([
            $this->state('trance', 'number', ['aggregation' => 'set', 'value_min' => 0, 'value_max' => 3]),
            $this->state('tired', 'flag'),
        ]));
        $created = $mutations->applyToDocument(1, 1, [], [], [
            ['kind' => 'putState', 'stateRuleCode' => 'trance', 'value' => 2],
            ['kind' => 'putState', 'stateRuleCode' => 'tired'],
        ]);
        $removed = $mutations->applyToDocument(1, 1, [], $created['sheet'], [
            ['kind' => 'putState', 'stateRuleCode' => 'trance', 'value' => 0],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'tired', 'id' => 2],
        ], $removed['sheet']['states']);
    }

    /**
     * set схлопывает старые дубли строк в одну.
     *
     * @return void
     */
    public function testPutSetCollapsesDuplicateRows(): void
    {
        $mutations = $this->mutations($this->slice([
            $this->state('trance', 'number', ['aggregation' => 'set', 'value_max' => 3]),
        ]));
        $patched = $mutations->applyToDocument(1, 1, [], [
            'states' => [
                ['stateRuleCode' => 'trance', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'trance', 'value' => 2, 'id' => 2],
            ],
        ], [
            ['kind' => 'putState', 'stateRuleCode' => 'trance', 'value' => 3],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'trance', 'value' => 3, 'id' => 1],
        ], $patched['sheet']['states']);
    }

    /**
     * patchState нулём снимает set-строку, ненулевой схлопывает дубли.
     *
     * @return void
     */
    public function testPatchSetZeroRemovesAndValueCollapses(): void
    {
        $slice = $this->slice([
            $this->state('trance', 'number', ['aggregation' => 'set', 'value_max' => 3]),
        ]);
        $mutations = $this->mutations($slice);
        $sheet = [
            'states' => [
                ['stateRuleCode' => 'trance', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'trance', 'value' => 2, 'id' => 2],
            ],
        ];
        $collapsed = $mutations->applyToDocument(1, 1, [], $sheet, [
            ['kind' => 'patchState', 'id' => 2, 'value' => 3],
        ]);
        $removed = $mutations->applyToDocument(1, 1, [], $collapsed['sheet'], [
            ['kind' => 'patchState', 'id' => 2, 'value' => 0],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'trance', 'value' => 3, 'id' => 2],
        ], $collapsed['sheet']['states']);
        self::assertSame([], $removed['sheet']['states']);
    }

    /**
     * Привязка к источнику сохраняется в строке состояния.
     *
     * @return void
     */
    public function testPutStateKeepsBoundSourceKey(): void
    {
        $patched = $this->mutations($this->slice([
            $this->state('core-magic-deviation', 'number'),
        ]))->applyToDocument(1, 1, ['money' => 1], [], [
            [
                'kind' => 'putState',
                'stateRuleCode' => 'core-magic-deviation',
                'value' => 2,
                'boundSourceKey' => 'item:5',
            ],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'core-magic-deviation', 'value' => 2, 'boundSourceKey' => 'item:5', 'id' => 1],
        ], $patched['sheet']['states']);
    }

    /**
     * Подавитель не удаляет соседнюю строку: подавление — проекция.
     *
     * @return void
     */    public function testSuppressorKeepsSuppressedRow(): void
    {
        $patched = $this->mutations($this->slice([
            $this->state('lying', 'flag', ['suppressed_state_codes' => ['unstable']]),
            $this->state('unstable', 'number'),
            $this->state('other', 'flag'),
        ]))->applyToDocument(1, 1, ['money' => 1], [
            'states' => [
                ['stateRuleCode' => 'unstable', 'value' => 2, 'id' => 1],
                ['stateRuleCode' => 'other', 'id' => 2],
            ],
        ], [['kind' => 'putState', 'stateRuleCode' => 'lying']]);

        self::assertSame([
            ['stateRuleCode' => 'unstable', 'value' => 2, 'id' => 1],
            ['stateRuleCode' => 'other', 'id' => 2],
            ['stateRuleCode' => 'lying', 'id' => 3],
        ], $patched['sheet']['states']);
    }

    /**
     * Пока подавитель активен, подавляемое состояние не пишется.
     *
     * @return void
     */
    public function testSuppressedStateIsNotWritten(): void
    {
        $sheet = [
            'states' => [
                ['stateRuleCode' => 'lying', 'id' => 1],
            ],
        ];
        $patched = $this->mutations($this->slice([
            $this->state('lying', 'flag', ['suppressed_state_codes' => ['unstable']]),
            $this->state('unstable', 'number'),
        ]))->applyToDocument(1, 1, ['money' => 1], $sheet, [
            ['kind' => 'putState', 'stateRuleCode' => 'unstable', 'value' => 3],
        ]);

        self::assertSame($sheet['states'], $patched['sheet']['states']);
    }

    /**
     * После снятия подавителя состояние снова пишется.
     *
     * @return void
     */
    public function testRemovedSuppressorAllowsStateAgain(): void
    {
        $patched = $this->mutations($this->slice([
            $this->state('lying', 'flag', ['suppressed_state_codes' => ['unstable']]),
            $this->state('unstable', 'number'),
        ]))->applyToDocument(1, 1, ['money' => 1], [
            'states' => [['stateRuleCode' => 'lying', 'id' => 1]],
        ], [
            ['kind' => 'removeState', 'id' => 1],
            ['kind' => 'putState', 'stateRuleCode' => 'unstable', 'value' => 2],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'unstable', 'value' => 2, 'id' => 1],
        ], $patched['sheet']['states']);
    }

    /**
     * Предпросмотр отдаёт прирост состояния и ссылку на проверку.
     *
     * @return void
     */
    public function testPreviewReportsStateIncrease(): void
    {
        $preview = $this->mutations($this->slice([
            $this->state('unstable', 'number', ['increase_check_code' => 'check-unstable']),
        ]))->previewDocument(1, 1, ['money' => 1], [
            'states' => [['stateRuleCode' => 'unstable', 'value' => 1, 'id' => 1]],
        ], [
            ['kind' => 'putState', 'stateRuleCode' => 'unstable', 'value' => 2],
        ]);

        self::assertSame(1, $preview['states']['unstable']['before']);
        self::assertSame(3, $preview['states']['unstable']['after']);
        self::assertSame('check-unstable', $preview['states']['unstable']['check_code']);
        self::assertSame(1, $preview['rulesRevision']);
    }

    /**
     * Подавленный прирост виден как отсутствие прироста.
     *
     * @return void
     */
    public function testPreviewKeepsSuppressedStateUnchanged(): void
    {
        $preview = $this->mutations($this->slice([
            $this->state('unstable', 'number'),
            $this->state('lying', 'flag', ['suppressed_state_codes' => ['unstable']]),
        ]))->previewDocument(1, 1, ['money' => 1], [
            'states' => [
                ['stateRuleCode' => 'unstable', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'lying', 'id' => 2],
            ],
        ], [
            ['kind' => 'putState', 'stateRuleCode' => 'unstable', 'value' => 2],
        ]);

        self::assertSame(1, $preview['states']['unstable']['before']);
        self::assertSame(1, $preview['states']['unstable']['after']);
    }

    /**
     * Resource spend is applied in the same prepared document mutation.
     *
     * @return void
     */
    public function testSpendResourceChangesOnlyNativeCurrent(): void
    {
        $patched = $this->mutations($this->slice([
            $this->rule('action-points', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'limit' => ['base' => 5, 'adjustments' => []],
            ]),
        ]))->applyToDocument(1, 1, ['money' => 4], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 5]],
        ], [[
            'kind' => 'spendResources',
            'spends' => [new ResourceSpend('action-points', new ScalarResourceValue(2))],
        ]]);

        self::assertSame([
            ['ruleCode' => 'action-points', 'current' => 3, 'base' => 5],
        ], $patched['sheet']['resources']);
    }

    /**
     * setResourceCurrent клампит 0..limit.
     *
     * @return void
     */
    public function testSetResourceCurrentClamps(): void
    {
        $slice = $this->slice([
            $this->rule('action-points', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'limit' => ['base' => 5, 'adjustments' => []],
            ]),
        ]);
        $high = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], [['kind' => 'setResourceCurrent', 'resourceCode' => 'action-points', 'current' => 99]]);
        $low = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], [['kind' => 'setResourceCurrent', 'resourceCode' => 'action-points', 'current' => -4]]);

        self::assertSame(5, $high['sheet']['resources'][0]['current']);
        self::assertSame(5, $high['sheet']['resources'][0]['base']);
        self::assertSame(0, $low['sheet']['resources'][0]['current']);
    }

    /**
     * setResourceCurrent считает потолок по закупкам листа, не по base спеки.
     *
     * @return void
     */
    public function testSetResourceCurrentUsesSheetCharacteristicSizes(): void
    {
        $slice = $this->slice([
            $this->rule('action-points', 'resource', [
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
            ]),
        ]);
        $patched = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], [
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
            'abilityLevels' => [],
            'characteristicPurchases' => [[
                'characteristicCode' => 'dexterity',
                'cost' => 3,
                'value' => ['base' => 3, 'size' => 1],
            ]],
        ], [['kind' => 'setResourceCurrent', 'resourceCode' => 'action-points', 'current' => 99]]);

        self::assertSame(5, $patched['sheet']['resources'][0]['current']);
    }

    /**
     * Sidecar maim только на spec.maim; без sidecar ударный put валиден.
     *
     * @return void
     */
    public function testMaimSidecarIsOptionalOnMaimSpec(): void
    {
        $slice = $this->slice([$this->rule('scar', 'state', ['value_type' => 'number', 'maim' => true])]);
        $plain = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], [], [[
            'kind' => 'putState',
            'stateRuleCode' => 'scar',
            'value' => 2,
        ]]);
        $with = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], [], [[
            'kind' => 'putState',
            'stateRuleCode' => 'scar',
            'value' => 2,
            'maim' => ['permanent' => false, 'healTotal' => 1, 'healUnit' => 'months'],
        ]]);

        self::assertSame(1, $plain['sheet']['states'][0]['id']);
        self::assertArrayNotHasKey('maim', $plain['sheet']['states'][0]);
        self::assertSame('months', $with['sheet']['states'][0]['maim']['healUnit']);
    }

    /**
     * maim на не-увечье отвергается.
     *
     * @return void
     */
    public function testMaimSidecarRejectedOnOtherState(): void
    {
        $this->expectException(CharacterInvalidException::class);
        $this->mutations($this->slice([$this->state('flagged', 'flag')]))->applyToDocument(1, 1, ['money' => 1], [], [[
            'kind' => 'putState',
            'stateRuleCode' => 'flagged',
            'maim' => ['permanent' => true],
        ]]);
    }

    /**
     * refillTurnResource поднимает current карточки turn_refill до базы лимита.
     *
     * @return void
     */
    public function testRefillTurnResourceRestoresLimit(): void
    {
        $patched = $this->mutations($this->slice([
            $this->rule('action-points', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 5, 'adjustments' => []],
            ]),
            $this->rule('spirit', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'limit' => ['base' => 8, 'adjustments' => []],
            ]),
        ]))->applyToDocument(1, 1, ['money' => 1], [
            'resources' => [
                ['ruleCode' => 'action-points', 'current' => 1],
                ['ruleCode' => 'spirit', 'current' => 2],
            ],
        ], [['kind' => 'refillTurnResource']]);

        self::assertSame([
            ['ruleCode' => 'action-points', 'current' => 5, 'base' => 5],
            ['ruleCode' => 'spirit', 'current' => 2, 'base' => 8],
        ], $patched['sheet']['resources']);
    }

    /**
     * refillCheckTokenResources поднимает current до базы с бонусами гранта.
     *
     * @return void
     */
    public function testRefillCheckTokenRestoresLimitWithGrantBonuses(): void
    {
        $slice = $this->slice([
            $this->rule('concentration', 'resource', [
                'is_dimensional' => false,
                'auto_add' => false,
                'check_token' => true,
                'limit' => ['base' => 0, 'adjustments' => []],
            ]),
            $this->rule('kontsentratsiya', 'ability', [
                'type' => 'trait',
                'grants' => [
                    [
                        'level' => 1,
                        'grants' => [
                            [
                                'type' => 'resource',
                                'resource_code' => 'concentration',
                                'limit' => 1,
                                'permanent' => true,
                            ],
                            [
                                'type' => 'resource_limit_change',
                                'resource_code' => 'concentration',
                                'source_code' => 'intellect_source',
                                'amount' => 2,
                                'permanent' => true,
                            ],
                        ],
                    ],
                ],
            ]),
        ]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($slice);
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturn(
            new CharacterValidation([], ['kontsentratsiya' => 1], [], 0, [], [], [], true),
        );
        $mutations = new CharacterActualMutations(
            $this->createMock(ICharacters::class),
            $slices,
            $sheets,
            new CharacterChoiceAssembler(),
        );

        $patched = $mutations->applyToDocument(
            1,
            1,
            [
                'name' => '',
                'raceCode' => '',
                'abilities' => [['ruleCode' => 'kontsentratsiya', 'level' => 1]],
                'inventory' => [],
                'characteristicPurchases' => [],
                'customRules' => [],
                'money' => 1,
            ],
            [
                'resources' => [
                    [
                        'ruleCode' => 'concentration',
                        'current' => 0,
                        'base' => 1,
                        'bonuses' => [['sourceRuleCode' => 'intellect_source', 'delta' => 2]],
                    ],
                ],
            ],
            [['kind' => 'refillCheckTokenResources']],
        );

        self::assertSame(3, $patched['sheet']['resources'][0]['current']);
    }

    /**
     * refillTurnResource не поднимает current выше лимита состояния.
     *
     * @return void
     */
    public function testRefillTurnResourceRespectsStateLimit(): void
    {
        $patched = $this->mutations($this->slice([
            $this->rule('action-points', 'resource', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 6, 'adjustments' => []],
            ]),
            $this->rule('tired', 'state', [
                'value_type' => 'flag',
                'aggregation' => 'independent',
                'effects' => [[
                    'type' => 'resource_limit_modify',
                    'resource_code' => 'action-points',
                    'amount' => -1,
                    'per_unit' => false,
                ]],
            ]),
        ]))->applyToDocument(1, 1, [], [
            'states' => [['stateRuleCode' => 'tired', 'id' => 1]],
            'resources' => [['ruleCode' => 'action-points', 'current' => 2]],
        ], [['kind' => 'refillTurnResource']]);

        self::assertSame([
            ['ruleCode' => 'action-points', 'current' => 5, 'base' => 6],
        ], array_map(
            fn (array $row): array => [
                'ruleCode' => $row['ruleCode'],
                'current' => $row['current'],
                'base' => $row['base'],
            ],
            $patched['sheet']['resources'],
        ));
    }

    /**
     * patchState меняет sidecar, removeState снимает строку по id.
     *
     * @return void
     */
    public function testPatchAndRemoveStateById(): void
    {
        $slice = $this->slice([$this->state('gash', 'number', ['parameters' => [
            ['code' => 'bandage', 'type' => 'int', 'default' => 0, 'min' => 0],
            ['code' => 'clotting', 'type' => 'int', 'default' => 0, 'min' => 0],
            ['code' => 'internal', 'type' => 'bool', 'default' => false],
            ['code' => 'aided', 'type' => 'bool', 'default' => false],
            ['code' => 'heldBy', 'type' => 'holder', 'default' => null],
        ]])]);
        $mutations = $this->mutations($slice);
        $created = $mutations->applyToDocument(1, 1, ['money' => 1], [], [[
            'kind' => 'putState',
            'stateRuleCode' => 'gash',
            'value' => 4,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $id = $created['sheet']['states'][0]['id'];
        self::assertSame(1, $id);
        $patched = $mutations->applyToDocument(1, 1, ['money' => 1], $created['sheet'], [[
            'kind' => 'patchState',
            'id' => $id,
            'parameters' => ['clotting' => 2],
        ]]);
        self::assertSame(2, $patched['sheet']['states'][0]['parameters']['clotting']);
        $removed = $mutations->applyToDocument(1, 1, ['money' => 1], $patched['sheet'], [[
            'kind' => 'removeState',
            'id' => $id,
        ]]);
        self::assertSame([], $removed['sheet']['states']);
    }

    /**
     * Без putState ключ не появляется и лежащий список с id остаётся.
     *
     * @return void
     */
    public function testMoneyDoesNotCreateOrClearStates(): void
    {
        $kept = [['id' => 1, 'stateRuleCode' => 'flagged']];
        $mutations = $this->mutations($this->slice([$this->state('flagged', 'flag')]));
        $created = $mutations->applyToDocument(1, 1, ['money' => 1], ['marker' => 'stay'], [
            ['kind' => 'setMoney', 'amount' => 2],
        ]);
        $keptSheet = $mutations->applyToDocument(1, 1, ['money' => 1], ['states' => $kept], [
            ['kind' => 'setMoney', 'amount' => 2],
        ]);

        self::assertArrayNotHasKey('states', $created['sheet']);
        self::assertSame($kept, $keptSheet['sheet']['states']);
    }

    /**
     * Остаток заменяет строку, частное прибавляется. Ноль истощение не трогает.
     *
     * @return void
     */
    public function testDamageSplitReplacesRemainderAndAddsExhaustion(): void
    {
        $slice = $this->slice([
            $this->state('other', 'flag'),
            $this->marked('hurt', 'dimensional', 'damage_remainder'),
            $this->marked('tired', 'number', 'damage_exhaustion'),
        ]);
        $sheet = ['states' => [
            ['id' => 1, 'stateRuleCode' => 'other'],
            ['id' => 2, 'stateRuleCode' => 'hurt', 'value' => ['base' => 9, 'size' => 9], 'wound' => 1],
            ['id' => 3, 'stateRuleCode' => 'tired', 'value' => 4],
        ]];
        $patched = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], $sheet, [
            $this->split(['base' => 0, 'size' => 0], 3),
        ]);
        $kept = $this->mutations($slice)->applyToDocument(1, 1, ['money' => 1], $sheet, [
            $this->split(['base' => -1, 'size' => 2], 0),
        ]);

        self::assertSame(['money' => 1], $patched['choices']);
        self::assertSame([
            ['id' => 1, 'stateRuleCode' => 'other'],
            ['stateRuleCode' => 'hurt', 'value' => ['base' => 0, 'size' => 0], 'id' => 2],
            ['stateRuleCode' => 'tired', 'value' => 7, 'id' => 3],
        ], $patched['sheet']['states']);
        self::assertSame([
            ['id' => 1, 'stateRuleCode' => 'other'],
            ['stateRuleCode' => 'hurt', 'value' => ['base' => -1, 'size' => 2], 'id' => 2],
            ['id' => 3, 'stateRuleCode' => 'tired', 'value' => 4],
        ], $kept['sheet']['states']);
    }

    /**
     * Обеих строк не было: сначала остаток, затем частное.
     *
     * @return void
     */
    public function testDamageSplitCreatesRemainderBeforeExhaustion(): void
    {
        $slice = $this->slice([
            $this->marked('hurt', 'dimensional', 'damage_remainder'),
            $this->marked('tired', 'number', 'damage_exhaustion'),
        ]);
        $patched = $this->mutations($slice)->applyToDocument(1, 1, [], ['states' => [
            ['id' => 4, 'stateRuleCode' => 'other'],
        ]], [
            $this->split(['base' => 1, 'size' => 2], 5),
        ]);

        self::assertSame([
            ['id' => 4, 'stateRuleCode' => 'other'],
            ['stateRuleCode' => 'hurt', 'value' => ['base' => 1, 'size' => 2], 'id' => 5],
            ['stateRuleCode' => 'tired', 'value' => 5, 'id' => 6],
        ], $patched['sheet']['states']);
    }

    /**
     * putState того же кода до замены даёт две строки. После — дописывает ещё одну.
     *
     * @return void
     */
    public function testDamageSplitOrdersWithPutState(): void
    {
        $slice = $this->slice([
            $this->marked('hurt', 'dimensional', 'damage_remainder'),
            $this->marked('tired', 'number', 'damage_exhaustion'),
        ]);
        $mutations = $this->mutations($slice);
        $after = $mutations->applyToDocument(1, 1, [], [], [
            $this->split(['base' => 1, 'size' => 0], 0),
            ['kind' => 'putState', 'stateRuleCode' => 'hurt', 'value' => ['base' => 3, 'size' => 0]],
        ]);

        self::assertSame([
            ['stateRuleCode' => 'hurt', 'value' => ['base' => 1, 'size' => 0], 'id' => 1],
            ['stateRuleCode' => 'hurt', 'value' => ['base' => 3, 'size' => 0], 'id' => 2],
        ], $after['sheet']['states']);

        try {
            $mutations->applyToDocument(1, 1, [], ['states' => [
                ['id' => 1, 'stateRuleCode' => 'hurt', 'value' => ['base' => 1, 'size' => 0]],
            ]], [
                ['kind' => 'putState', 'stateRuleCode' => 'hurt', 'value' => ['base' => 2, 'size' => 0]],
                $this->split(['base' => 4, 'size' => 0], 0),
            ]);
            self::fail('second row must reject');
        } catch (CharacterInvalidException $exception) {
            self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Нет карточки, две карточки, оба флага, чужой тип значения, две строки, битая форма.
     *
     * @return void
     */
    public function testDamageSplitRejects(): void
    {
        $hurt = $this->marked('hurt', 'dimensional', 'damage_remainder');
        $tired = $this->marked('tired', 'number', 'damage_exhaustion');
        $both = $this->rule('both', 'state', [
            'value_type' => 'dimensional',
            'damage_remainder' => true,
            'damage_exhaustion' => true,
        ]);
        $cases = [
            [$this->slice([$tired]), $this->split(['base' => 1, 'size' => 0], 1), []],
            [$this->slice([
                $hurt,
                $this->marked('hurt-b', 'dimensional', 'damage_remainder'),
                $tired,
            ]), $this->split(['base' => 1, 'size' => 0], 1), []],
            [$this->slice([
                $hurt,
                $tired,
                $this->marked('tired-b', 'number', 'damage_exhaustion'),
            ]), $this->split(['base' => 1, 'size' => 0], 1), []],
            [$this->slice([$both]), $this->split(['base' => 1, 'size' => 0], 0), []],
            [$this->slice([
                $this->marked('hurt', 'number', 'damage_remainder'),
                $tired,
            ]), $this->split(['base' => 1, 'size' => 0], 0), []],
            [$this->slice([
                $hurt,
                $this->marked('tired', 'flag', 'damage_exhaustion'),
            ]), $this->split(['base' => 1, 'size' => 0], 0), []],
            [$this->slice([$hurt, $tired]), ['kind' => 'putDamageSplit', 'remainder' => ['base' => 1], 'quotient' => 1], []],
            [$this->slice([$hurt, $tired]), ['kind' => 'putDamageSplit', 'quotient' => 1], []],
        ];
        foreach ($cases as [$slice, $operation]) {
            try {
                $this->mutations($slice)->applyToDocument(1, 1, [], ['marker' => 'stay'], [$operation]);
                self::fail('invalid damage split must reject');
            } catch (CharacterInvalidException $exception) {
                self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
            }
        }

        try {
            $this->mutations($this->slice([$hurt, $tired]))->applyToDocument(1, 1, [], ['states' => [
                ['id' => 1, 'stateRuleCode' => 'hurt', 'value' => ['base' => 1, 'size' => 0]],
                ['id' => 2, 'stateRuleCode' => 'hurt', 'value' => ['base' => 2, 'size' => 0]],
            ]], [$this->split(['base' => 3, 'size' => 0], 0)]);
            self::fail('duplicate row must reject');
        } catch (CharacterInvalidException $exception) {
            self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
        }

        try {
            $this->mutations($this->slice([$hurt, $tired]))->applyToDocument(1, 1, [], ['states' => [
                ['id' => 1, 'stateRuleCode' => 'tired', 'value' => 'x'],
            ]], [$this->split(['base' => 1, 'size' => 0], 0)]);
            self::fail('exhaustion value must be int');
        } catch (CharacterInvalidException $exception) {
            self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
        }

        try {
            $this->mutations($this->slice([$hurt, $tired]))->applyToDocument(1, 1, [], ['states' => [
                ['id' => 1, 'stateRuleCode' => 'tired', 'value' => 'x'],
            ]], [$this->split(['base' => 1, 'size' => 0], 2)]);
            self::fail('exhaustion value must be int');
        } catch (CharacterInvalidException $exception) {
            self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Нет карточки, tombstone, чужой тип, битый spec, чужой value_type, битое значение, лишний ключ и не-список.
     *
     * @return void
     */
    public function testSliceAndShapeReject(): void
    {
        $flag = $this->state('flagged', 'flag');
        $cases = [
            [$this->slice([]), ['kind' => 'putState', 'stateRuleCode' => 'flagged'], []],
            [$this->slice([]), ['kind' => 'putState', 'stateRuleCode' => 'gone'], ['gone' => true]],
            [$this->slice([$this->rule('poisoned', 'poison', [])]), ['kind' => 'putState', 'stateRuleCode' => 'poisoned'], []],
            [$this->slice([$this->rule('broken', 'state', ['damage_remainder' => 'no'])]), ['kind' => 'putState', 'stateRuleCode' => 'broken'], []],
            [$this->slice([$this->state('other', 'text')]), ['kind' => 'putState', 'stateRuleCode' => 'other'], []],
            [$this->slice([$flag]), ['kind' => 'putState', 'stateRuleCode' => 'flagged', 'value' => 1], []],
            [$this->slice([$this->state('counted', 'number')]), ['kind' => 'putState', 'stateRuleCode' => 'counted', 'value' => 'x'], []],
            [$this->slice([$flag]), ['kind' => 'putState', 'stateRuleCode' => 'flagged', 'wound' => 1], []],
            [$this->slice([$flag]), ['kind' => 'putState', 'stateRuleCode' => ''], []],
            [$this->slice([$flag]), ['kind' => 'replaceSection', 'section' => 'states', 'value' => []], []],
        ];
        foreach ($cases as [$slice, $operation, $tombstones]) {
            if ($tombstones !== []) {
                $slice = new CharacterRuleSlice(1, 1, 'world', [], $tombstones);
            }

            try {
                $this->mutations($slice)->applyToDocument(1, 1, [], ['marker' => 'stay'], [$operation]);
                self::fail('invalid state must reject');
            } catch (CharacterInvalidException $exception) {
                self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
            }
        }

        try {
            $this->mutations($this->slice([$flag]))->applyToDocument(1, 1, [], ['states' => ['stateRuleCode' => 'flagged']], [
                ['kind' => 'putState', 'stateRuleCode' => 'flagged'],
            ]);
            self::fail('states must be a list');
        } catch (CharacterInvalidException $exception) {
            self::assertSame('CHARACTER_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Нет ревизии — отказ среза, документ не нужен.
     *
     * @return void
     */
    public function testMissingRevisionIsNotFound(): void
    {
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willThrowException(new CharacterNotFoundException());
        $mutations = new CharacterActualMutations(
            $this->createMock(ICharacters::class),
            $slices,
            $this->sheets(),
            new CharacterChoiceAssembler(),
        );

        $this->expectException(CharacterNotFoundException::class);
        $mutations->applyToDocument(1, 1, [], [], [
            ['kind' => 'putState', 'stateRuleCode' => 'flagged'],
        ]);
    }

    /**
     * Порт с заданным срезом.
     *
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
        $sheets->method('validate')->willReturn(new CharacterValidation([], [], [], 0, [], [], [], true));

        return $sheets;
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
     * @param array{base: int, size: int} $remainder Остаток.
     * @param int $quotient Частное.
     *
     * @return array{kind: string, remainder: array{base: int, size: int}, quotient: int} Операция.
     */
    private function split(array $remainder, int $quotient): array
    {
        return ['kind' => 'putDamageSplit', 'remainder' => $remainder, 'quotient' => $quotient];
    }

    /**
     * @param string $code Код фикстуры.
     * @param string $valueType value_type.
     * @param string $flag damage_remainder или damage_exhaustion.
     *
     * @return CharacterResolvedRule Карточка state.
     */
    private function marked(string $code, string $valueType, string $flag): CharacterResolvedRule
    {
        return $this->rule($code, 'state', ['value_type' => $valueType, $flag => true]);
    }

    /**
     * @param string $code Код фикстуры.
     * @param string $valueType value_type.
     * @param array<string, mixed> $extra Дополнительные поля спеки.
     *
     * @return CharacterResolvedRule Карточка state.
     */
    private function state(string $code, string $valueType, array $extra = []): CharacterResolvedRule
    {
        return $this->rule($code, 'state', ['value_type' => $valueType, ...$extra]);
    }

    /**
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Документ spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
