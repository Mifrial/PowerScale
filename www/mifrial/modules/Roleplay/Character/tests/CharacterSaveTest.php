<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Character\Dto\Action\CreateCharacterInput;
use Mifrial\Roleplay\Character\Dto\Action\UpdateCharacterInput;
use Mifrial\Roleplay\Character\Dto\Action\ValidateCharacterInput;
use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterRecord;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Exception\CharacterSaveRejectedException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterOsSteps;
use Mifrial\Roleplay\Character\Service\CharacterSave;
use Mifrial\Roleplay\Character\Service\CharacterSheets;
use Mifrial\Roleplay\Character\Service\Save\CharacterShopBalance;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterSpecReader;
use Mifrial\Roleplay\Mechanic\Dto\MechanicRecord;
use Mifrial\Roleplay\Mechanic\Interface\Container\IMechanicContainer;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanicEngine;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CharacterSaveTest extends TestCase
{
    /**
     * Битая ссылка, requirement, handler и budget не вызывают add.
     *
     * @return void
     */
    public function testProblemsDoNotAdd(): void
    {
        $this->assertRejectedStage($this->brokenRaceSlice(), 'reference', []);
        $this->assertRejectedStage($this->ambiguousGrantSlice(), 'requirement', [
            ['ruleCode' => 'lore', 'level' => 1],
            ['ruleCode' => 'lore-2', 'level' => 1],
        ]);
        $this->assertRejectedStage($this->badHandlerSlice(), 'mechanic', []);
        $characters = $this->charactersNeverWrites();
        $save = $this->save($characters, $this->sheetsWith($this->cleanValidation()), $this->itemSlice());
        try {
            $save->create($this->createInput(['limits' => ['money' => 1], 'inventory' => [[
                'ruleCode' => 'sword',
                'quantity' => 1,
                'equipped' => false,
            ]]]));
            self::fail('Overspend must reject');
        } catch (CharacterSaveRejectedException $exception) {
            self::assertSame('budget', $exception->getErrorDetails()['problems'][0]['stage']);
        }
    }

    /**
     * Упавший валидатор не пишет строку.
     *
     * @return void
     */
    public function testThrownSheetDoesNotAdd(): void
    {
        $characters = $this->charactersNeverWrites();
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willThrowException(new RuntimeException('handler failed'));
        $save = $this->save($characters, $sheets, new CharacterRuleSlice(1, 1, 'world', [], []));
        $this->expectException(RuntimeException::class);
        $save->create($this->createInput());
    }

    /**
     * Расхождение expectedSheet: validate 200, create без записи.
     *
     * @return void
     */
    public function testExpectedSheetMismatch(): void
    {
        $characters = $this->charactersNeverWrites();
        $save = $this->save($characters, $this->sheetsWith($this->cleanValidation()), new CharacterRuleSlice(1, 1, 'world', [], []));
        $input = $this->validateInput(['expectedSheet' => ['money' => 4]]);
        $report = $save->validate($input);
        self::assertFalse($report['valid']);
        self::assertSame('derived', $report['problems'][0]['stage']);
        $this->expectException(CharacterSaveRejectedException::class);
        $save->create($this->createInput(['expectedSheet' => ['money' => 4]]));
    }

    /**
     * Вторая способность группы selectLimit 1 отклоняется сборкой.
     *
     * @return void
     */
    public function testGroupLimitRejectsSecondMember(): void
    {
        $save = $this->save(
            $this->charactersNeverWrites(),
            $this->sheetsWith($this->cleanValidation()),
            $this->hornGroupSlice(),
        );

        try {
            $save->create($this->createInput(['abilities' => [
                ['ruleCode' => 'horn-power', 'level' => 1, 'domainCode' => 'world-a'],
                ['ruleCode' => 'horn-advantage', 'level' => 1, 'domainCode' => 'world-b'],
            ]]));
            self::fail('Group limit must reject');
        } catch (CharacterSaveRejectedException $exception) {
            $problems = $exception->getErrorDetails()['problems'];
            $group = array_values(array_filter(
                $problems,
                static fn (array $problem): bool => ($problem['code'] ?? null) === 'CHARACTER_ABILITY_GROUP',
            ));
            self::assertCount(1, $group);
            self::assertSame('abilities.1', $group[0]['path']);
        }
    }

    /**
     * Успешный create отвечает версией 1 и листом сервера.
     *
     * @return void
     */
    public function testCreateReturnsServerSheet(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::once())->method('add')->willReturn(9);
        $characters->method('get')->willReturn($this->record(9, 1, ['money' => 0]));
        $save = $this->save($characters, $this->sheetsWith($this->cleanValidation()), new CharacterRuleSlice(1, 1, 'world', [], []));
        $view = $save->create($this->createInput());
        self::assertSame(1, $view['actualVersion']);
        self::assertTrue($view['validation']['valid']);
        self::assertSame(0, $view['sheet']['money']);
    }

    /**
     * Create считает current по live-лимиту с производной характеристикой.
     *
     * `perception` не закуплена, а считается как `min(attention, reaction)`.
     * Промежуточный контекст без неё давал лимит 5 вместо 7.
     *
     * @return void
     */
    public function testCreateInitializesResourceCurrentFromDerivedCharacteristicLimit(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::once())->method('add')->with(self::callback(
            static function (NewCharacter $new): bool {
                $row = $new->getSheet()['resources'][0] ?? null;

                return is_array($row)
                    && ($row['ruleCode'] ?? null) === 'action-points'
                    && ($row['current'] ?? null) === 7
                    && ($row['base'] ?? null) === 5
                    && ($row['bonuses'] ?? null) === [['sourceRuleCode' => 'perception_source', 'delta' => 2]];
            },
        ))->willReturn(9);
        $characters->method('get')->willReturn($this->record(9, 1, ['money' => 0]));
        $save = $this->save(
            $characters,
            $this->sheetsWith($this->cleanValidation()),
            $this->derivedPerceptionSlice(2),
        );

        $view = $save->create($this->createInput());

        self::assertSame(7, $view['sheet']['resources'][0]['current']);
    }

    /**
     * Update сохраняет current выше частичного лимита.
     *
     * @return void
     */
    public function testUpdatePreservesResourceCurrentAbovePartialLimit(): void
    {
        $previous = $this->record(4, 1, [
            'money' => 0,
            'resources' => [['ruleCode' => 'action-points', 'current' => 7]],
        ]);
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($previous);
        $characters->expects(self::once())->method('replaceSaved')->with(
            4,
            'Hero',
            true,
            self::anything(),
            self::callback(
                static fn (array $sheet): bool => is_array($sheet['resources'][0] ?? null)
                    && ($sheet['resources'][0]['current'] ?? null) === 7
                    && ($sheet['resources'][0]['base'] ?? null) === 5
                    && ($sheet['resources'][0]['bonuses'] ?? null) === [
                        ['sourceRuleCode' => 'perception_source', 'delta' => 2],
                    ],
            ),
            1,
        )->willReturnCallback(
            fn (int $id, string $name, bool $active, array $choices, array $sheet, int $version): CharacterRecord => $this->record(
                $id,
                1,
                $sheet,
                $version + 1,
            ),
        );
        $save = $this->save(
            $characters,
            $this->sheetsWith($this->cleanValidation()),
            $this->derivedPerceptionSlice(2),
        );

        $view = $save->update($this->updateInput());

        self::assertSame(7, $view['sheet']['resources'][0]['current']);
    }

    /**
     * Настоящее уменьшение live-лимита по-прежнему клампит current.
     *
     * @return void
     */
    public function testUpdateClampsResourceCurrentToDerivedLimit(): void
    {
        $previous = $this->record(4, 1, [
            'money' => 0,
            'resources' => [['ruleCode' => 'action-points', 'current' => 7]],
        ]);
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($previous);
        $characters->expects(self::once())->method('replaceSaved')->with(
            4,
            'Hero',
            true,
            self::anything(),
            self::callback(
                static fn (array $sheet): bool => ($sheet['resources'][0]['current'] ?? null) === 5
                    && ($sheet['resources'][0]['base'] ?? null) === 5
                    && ($sheet['resources'][0]['bonuses'] ?? []) === [],
            ),
            1,
        )->willReturnCallback(
            fn (int $id, string $name, bool $active, array $choices, array $sheet, int $version): CharacterRecord => $this->record(
                $id,
                1,
                $sheet,
                $version + 1,
            ),
        );
        $save = $this->save(
            $characters,
            $this->sheetsWith($this->cleanValidation()),
            $this->derivedPerceptionSlice(0),
        );

        $view = $save->update($this->updateInput());

        self::assertSame(5, $view['sheet']['resources'][0]['current']);
    }

    /**
     * Create пересчитывает мощь ядра из параметра донора, а не берёт клиентскую.
     *
     * @return void
     */
    public function testCreateRewritesCorePowerFromDonor(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::once())->method('add')->with(self::callback(
            static function (NewCharacter $new): bool {
                $rows = is_array($new->getChoices()['inventory'] ?? null) ? $new->getChoices()['inventory'] : [];
                $power = $rows[0]['parameters']['power'] ?? null;

                return $power === ['base' => 4, 'size' => 0];
            },
        ))->willReturn(9);
        $characters->method('get')->willReturn($this->record(9, 1, ['money' => 0]));
        $validation = new CharacterValidation([], ['magic-core-capacity' => 1], [], 0, [], [], [], true);
        $save = $this->save($characters, $this->sheetsWith($validation), $this->coreSlice());
        $save->create($this->createInput([
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
            ]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
                'parameters' => ['power' => ['base' => 5, 'size' => 1]],
            ]],
        ]));
    }

    /**
     * Create пишет Объём кристалла из параметра донора в `payload`, а не из клиентской строки.
     *
     * @return void
     */
    public function testCreateBindsCrystalVolumeFromDonor(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::once())->method('add')->with(self::callback(
            static function (NewCharacter $new): bool {
                $rows = is_array($new->getChoices()['inventory'] ?? null) ? $new->getChoices()['inventory'] : [];
                $power = $rows[0]['parameters']['max_power'] ?? null;
                $volume = $rows[0]['payload']['volume'] ?? null;

                return $power === ['base' => 4, 'size' => 0] && $volume === 30;
            },
        ))->willReturn(9);
        $characters->method('get')->willReturn($this->record(9, 1, ['money' => 0]));
        $validation = new CharacterValidation([], ['magic-crystal-capacity' => 1], [], 0, [], [], [], true);
        $save = $this->save($characters, $this->sheetsWith($validation), $this->crystalSlice());
        $save->create($this->createInput([
            'abilities' => [[
                'ruleCode' => 'magic-crystal-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => 0], 'volume' => 30],
            ]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-crystal',
                'grantedBy' => ['ruleCode' => 'magic-crystal-capacity'],
                'parameters' => ['max_power' => ['base' => 5, 'size' => 1]],
                'payload' => ['volume' => 200],
            ]],
        ]));
    }

    /**
     * Update отвечает версией строки после записи.
     *
     * @return void
     */
    public function testUpdateReturnsBumpedVersion(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($this->record(4, 1, ['money' => 2]));
        $characters->expects(self::once())->method('replaceSaved')->willReturn($this->record(4, 1, ['money' => 2], 2));
        $save = $this->save($characters, $this->sheetsWith($this->cleanValidation()), new CharacterRuleSlice(1, 1, 'world', [], []));
        $view = $save->update($this->updateInput());
        self::assertSame(2, $view['actualVersion']);
        self::assertSame(2, $view['sheet']['money']);
    }

    /**
     * Validate с id не считает лист по чужой ревизии.
     *
     * @return void
     */
    public function testValidateRejectsRevisionChange(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($this->record(4, 1, ['money' => 2]));
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->expects(self::never())->method('validate');
        $save = $this->save($characters, $sheets, new CharacterRuleSlice(1, 1, 'world', [], []));
        $this->expectException(CharacterInvalidException::class);
        $save->validate($this->validateInput(['id' => 4, 'revision' => 2]));
    }

    /**
     * Денежный грант уровня 2 не входит в остаток на уровне 1.
     *
     * @return void
     */
    public function testShopMoneyUsesPurchasedLevel(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('purse', 'ability', ['grants' => [[
                'level' => 2,
                'grants' => [['type' => 'money', 'fixed' => 40, 'percent' => 0, 'apply' => 'shop']],
            ]]]),
        ], []);
        $balance = (new CharacterShopBalance(new CharacterSpecReader(), new CharacterDonorGrants()))->getBalance(
            $slice,
            [new CharacterAbilityChoice('purse', 1, '', '', null, null, null)],
            [],
            0,
        );
        self::assertSame(0, $balance['money']);
        self::assertSame([], $balance['problems']);
    }

    /**
     * Update без ключа money сохраняет отрицательный остаток строки.
     *
     * @return void
     */
    public function testUpdateKeepsStoredNegativeMoney(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($this->record(4, 1, ['money' => -3]));
        $characters->expects(self::once())->method('replaceSaved')->willReturnCallback(
            function (int $id, string $name, bool $active, array $choices, array $sheet, int $expectedVersion): CharacterRecord {
                self::assertSame(-3, $sheet['money']);
                self::assertSame(-3, $choices['money']);

                return $this->record($id, 1, $sheet, $expectedVersion + 1);
            },
        );
        $save = $this->save($characters, $this->sheetsWith($this->cleanValidation()), new CharacterRuleSlice(1, 1, 'world', [], []));
        $view = $save->update($this->updateInput());
        self::assertSame(-3, $view['sheet']['money']);
    }

    /**
     * Чужой id не получает problems.
     *
     * @return void
     */
    public function testForeignOwnerIsNotFound(): void
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->method('get')->willReturn($this->record(3, 1, []));
        $characters->expects(self::never())->method('replaceSaved');
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->expects(self::never())->method('validate');
        $save = $this->save($characters, $sheets, new CharacterRuleSlice(1, 1, 'world', [], []), 8);
        $this->expectException(CharacterNotFoundException::class);
        $save->validate($this->validateInput(['id' => 3]));
    }

    /**
     * Отказ настоящего валидатора и без add.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $stage Стадия.
     * @param array<int, array<string, mixed>> $abilities Способности.
     *
     * @return void
     */
    private function assertRejectedStage(CharacterRuleSlice $slice, string $stage, array $abilities): void
    {
        $characters = $this->charactersNeverWrites();
        $save = $this->save($characters, $this->realSheets(), $slice);
        try {
            $save->create($this->createInput(['abilities' => $abilities]));
            self::fail('Problems must reject');
        } catch (CharacterSaveRejectedException $exception) {
            self::assertSame($stage, $exception->getErrorDetails()['problems'][0]['stage']);
        }
    }

    /**
     * Фасад, который не пишет.
     *
     * @return ICharacters&MockObject Фасад.
     */
    private function charactersNeverWrites(): ICharacters
    {
        $characters = $this->createMock(ICharacters::class);
        $characters->expects(self::never())->method('add');
        $characters->expects(self::never())->method('replaceSaved');

        return $characters;
    }

    /**
     * Сценарий с актором.
     *
     * @param ICharacters $characters Фасад.
     * @param ICharacterSheets $sheets Валидатор.
     * @param CharacterRuleSlice $slice Срез.
     * @param int $actorUserId Актор.
     *
     * @return CharacterSave Сценарий.
     */
    private function save(ICharacters $characters, ICharacterSheets $sheets, CharacterRuleSlice $slice, int $actorUserId = 1): CharacterSave
    {
        $access = $this->createMock(IUserAccess::class);
        $actor = new RequestActor($actorUserId, ['character.create'], false);
        $access->method('requireKey')->willReturn($actor);
        $access->method('requireActor')->willReturn($actor);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturn($slice);

        return new CharacterSave($access, $characters, $slices, $sheets, new CharacterShopBalance(new CharacterSpecReader(), new CharacterDonorGrants()));
    }

    /**
     * Валидатор с фиксированным результатом.
     *
     * @param CharacterValidation $validation Результат.
     *
     * @return ICharacterSheets Валидатор.
     */
    private function sheetsWith(CharacterValidation $validation): ICharacterSheets
    {
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturn($validation);

        return $sheets;
    }

    /**
     * Пустой успешный снимок.
     *
     * @return CharacterValidation Результат.
     */
    private function cleanValidation(): CharacterValidation
    {
        return new CharacterValidation([], [], [], 0, [], [], [], true);
    }

    /**
     * Предмет дороже бюджета.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function itemSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(10, 1, 'sword', true, 'item', 'sword', '', ['cost_gm' => 10], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
        ], []);
    }

    /**
     * Срез группы рогов: лимит 1 и две черты.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function hornGroupSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('human', 'race', ['abilities' => []]),
            $this->rule('horns', 'ability', ['type' => 'group', 'selectLimit' => 1]),
            $this->rule('horn-power', 'ability', ['type' => 'trait', 'group_code' => 'horns']),
            $this->rule('horn-advantage', 'ability', ['type' => 'trait', 'group_code' => 'horns']),
        ], []);
    }

    /**
     * Срез ядра: способность с привязкой `power` и предмет с грантом характеристики.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function coreSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(1, 1, 'magic-core-capacity', true, 'ability', 'Ядро', '', [
                    'type' => 'trait',
                    'parameters' => [[
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'dimensional',
                        'resolution' => 'purchase',
                        'default' => ['base' => 3, 'size' => 0],
                        'min' => ['base' => 3, 'size' => -1],
                        'max' => ['base' => 5, 'size' => 1],
                    ]],
                    'grants' => [[
                        'level' => 1,
                        'grants' => [[
                            'type' => 'item',
                            'item_code' => 'magic-core',
                            'quantity' => 1,
                            'parameters' => ['power' => 'x'],
                        ]],
                    ]],
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(2, 1, 'magic-core', true, 'item', 'Ядро', '', [
                    'category' => 'equipment',
                    'innate' => true,
                    'special_rule_codes' => [],
                    'grants' => [[
                        'type' => 'characteristic_parameter',
                        'characteristic_code' => 'magic-power',
                        'parameter_code' => 'power',
                        'per_unit' => 1,
                        'permanent' => true,
                    ]],
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(3, 1, 'magic-power', true, 'characteristic', 'Мощь', '', ['group' => 'magic'], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
        ], []);
    }

    /**
     * Срез кристалла: трейт с привязкой мощи и Объёма и предмет-хранилище.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function crystalSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(1, 1, 'magic-crystal-capacity', true, 'ability', 'Кристалл', '', [
                    'type' => 'trait',
                    'parameters' => [[
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'dimensional',
                        'resolution' => 'purchase',
                        'default' => ['base' => 3, 'size' => 0],
                        'min' => ['base' => 3, 'size' => -1],
                        'max' => ['base' => 5, 'size' => 1],
                    ], [
                        'code' => 'volume',
                        'label' => 'Объём',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 20,
                        'min' => 20,
                        'max' => 200,
                    ]],
                    'grants' => [[
                        'level' => 1,
                        'grants' => [[
                            'type' => 'item',
                            'item_code' => 'magic-crystal',
                            'quantity' => 1,
                            'parameters' => ['max_power' => 'x'],
                            'payload' => ['volume' => 'volume'],
                        ]],
                    ]],
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(2, 1, 'magic-crystal', true, 'item', 'Кристалл', '', [
                    'category' => 'equipment',
                    'innate' => true,
                    'special_rule_codes' => [],
                    'storage' => [
                        'power_parameter' => 'max_power',
                        'volume_parameter' => 'volume',
                        'recorded_parameter' => 'recorded_spells',
                        'volume_base' => 20,
                        'volume_increment' => 10,
                        'min_volume_power_delta' => 3,
                    ],
                ], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
        ], []);
    }

    /**
     * Валидатор C4 с движком из контейнера.
     *
     * @return ICharacterSheets Валидатор.
     */
    private function realSheets(): ICharacterSheets
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $engine = $application->getLocator()->get(IMechanicContainer::class)->get(IMechanicEngine::class);
        self::assertInstanceOf(IMechanicEngine::class, $engine);
        $mechanics = $this->createMock(IMechanics::class);
        $mechanics->method('get')->willReturn(MechanicRecord::fromNormalized([
            'id' => 4,
            'code' => 'other',
            'name' => 'Чужое',
            'description' => '',
            'handler_version' => '9.0.0',
        ]));

        return new CharacterSheets(
            new CharacterOsSteps($engine, $mechanics),
            $mechanics,
            $this->createMock(ICharacterRuleSlices::class),
        );
    }

    /**
     * Расы в срезе нет.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function brokenRaceSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [], []);
    }

    /**
     * Два денежных гранта без указателя.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function ambiguousGrantSlice(): CharacterRuleSlice
    {
        $grant = [
            'level' => 1,
            'grants' => [['type' => 'money', 'fixed' => 1, 'percent' => 0, 'apply' => 'shop']],
        ];

        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('human', 'race', ['abilities' => []]),
            $this->rule('lore', 'ability', ['grants' => [$grant]]),
            $this->rule('lore-2', 'ability', ['grants' => [$grant]]),
        ], []);
    }

    /**
     * Поставка не purchase_surcharge 1.0.0.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function badHandlerSlice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('human', 'race', ['abilities' => []]),
            $this->rule('priced', 'ability', [], [[
                'mechanic_id' => 4,
                'mechanic_payload' => [
                    'type' => 'purchase_surcharge',
                    'filter' => [],
                    'free_count' => 1,
                    'surcharge' => 1,
                ],
            ]]),
        ], []);
    }

    /**
     * Срез ресурса с бонусом от производной характеристики.
     *
     * @param int $size Размер `attention`/`reaction`.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function derivedPerceptionSlice(int $size): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('attention', 'characteristic', [
                'automatic' => ['value' => ['base' => 4, 'size' => $size]],
            ]),
            $this->rule('reaction', 'characteristic', [
                'automatic' => ['value' => ['base' => 4, 'size' => $size]],
            ]),
            $this->rule('perception', 'characteristic', [
                'formula' => 'min(attention, reaction)',
                'group' => 'primary',
            ]),
            $this->rule('action-points', 'resource', [
                'limit' => [
                    'base' => 5,
                    'adjustments' => [[
                        'value' => [
                            'type' => 'characteristic_size',
                            'characteristic_code' => 'perception',
                        ],
                        'source_code' => 'perception_source',
                    ]],
                ],
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'is_dimensional' => false,
            ]),
        ], []);
    }

    /**
     * Правило среза.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Spec.
     * @param array<int, array<string, mixed>> $mechanics Механики.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec, array $mechanics = []): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(10, 1, $code, true, $type, $code, '', $spec, [], $mechanics, 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Минимальный create.
     *
     * @param array<string, mixed> $overrides Поля.
     *
     * @return CreateCharacterInput Вход.
     */
    private function createInput(array $overrides = []): CreateCharacterInput
    {
        return new CreateCharacterInput(
            1,
            1,
            'Hero',
            $overrides['limits'] ?? ['os' => null, 'or' => null],
            'human',
            '',
            '',
            null,
            [],
            $overrides['abilities'] ?? [],
            $overrides['inventory'] ?? [],
            [],
            true,
            $overrides['expectedSheet'] ?? null,
        );
    }

    /**
     * Update той же ревизии.
     *
     * @return UpdateCharacterInput Вход.
     */
    private function updateInput(): UpdateCharacterInput
    {
        return new UpdateCharacterInput(4, 1, 1, 'Hero', ['os' => null, 'or' => null], 'human', OptionalInt::absent(), 1);
    }

    /**
     * Validate без записи.
     *
     * @param array<string, mixed> $overrides Поля.
     *
     * @return ValidateCharacterInput Вход.
     */
    private function validateInput(array $overrides = []): ValidateCharacterInput
    {
        return new ValidateCharacterInput(
            1,
            $overrides['revision'] ?? 1,
            'Hero',
            ['os' => null, 'or' => null],
            'human',
            OptionalInt::absent(),
            $overrides['id'] ?? null,
            '',
            '',
            null,
            [],
            [],
            [],
            [],
            true,
            $overrides['expectedSheet'] ?? null,
        );
    }

    /**
     * Строка персонажа.
     *
     * @param int $id Идентификатор.
     * @param int $ownerId Владелец.
     * @param array<string, mixed> $sheet Снимок.
     * @param int $actualVersion Версия строки.
     *
     * @return CharacterRecord Запись.
     */
    private function record(int $id, int $ownerId, array $sheet, int $actualVersion = 1): CharacterRecord
    {
        $moment = DateTime::now();

        return CharacterRecord::fromNormalized([
            'id' => $id,
            'owner_id' => $ownerId,
            'space_id' => 1,
            'rules_revision' => 1,
            'name' => 'Hero',
            'active' => true,
            'actual_version' => $actualVersion,
            'choices' => [],
            'sheet' => $sheet,
            'visibility_fields' => [],
            'is_public' => false,
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);
    }
}
