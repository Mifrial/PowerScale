<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use Mifrial\Roleplay\Bestiary\Service\BestiaryAccess;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCreatures;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use PHPUnit\Framework\TestCase;

/**
 * Сборка листа существа и запись с CAS.
 */
final class BestiaryCreaturesTest extends TestCase
{
    /**
     * Лист собирается на заданных мире и ревизии и хранится вместе с choices.
     *
     * @return void
     */
    public function testCreateStoresChoicesAndSheet(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $written = [];
        $records->expects(self::once())->method('add')->willReturnCallback(
            static function (array $values) use (&$written): int {
                $written = $values;

                return 7;
            },
        );
        $records->method('getById')->with(7)->willReturn($this->row());
        $conditional = $this->createMock(IConditionalOpenedRecords::class);

        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::once())->method('build')
            ->with(['raceCode' => 'wolf'], 3, 2, null, null)
            ->willReturn([
                'kind' => 'ok',
                'choices' => ['raceCode' => 'wolf'],
                'sheet' => ['race' => ['code' => 'wolf']],
                'revision' => 2,
            ]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->expects(self::once())->method('get')->with(3, 2)
            ->willReturn(new CharacterRuleSlice(3, 2, 'ru', [], []));

        $service = new BestiaryCreatures(
            new BestiaryCreatureRepository($records, $conditional),
            $sheets,
            $slices,
            $this->access(),
        );
        $creature = $service->create(BestiaryCreatureNew::fromNormalized([
            'name' => 'Волк',
            'scope' => 'personal',
            'ownerId' => 5,
            'choices' => ['raceCode' => 'wolf'],
            'spaceId' => 3,
            'revision' => 2,
        ]));

        self::assertSame(7, $creature->getId());
        self::assertSame([
            'choices' => ['raceCode' => 'wolf'],
            'sheet' => ['race' => ['code' => 'wolf']],
            'spaceId' => 3,
            'spaceCode' => 'ru',
            'rulesRevision' => 2,
        ], $written['version']);
        self::assertSame('Волк', $written['name']);
        self::assertSame('personal', $written['scope']);
        self::assertSame(5, $written['owner_id']);
        self::assertNull($written['game_id']);
        self::assertNull($written['source_creature_id']);
        self::assertSame(1, $written['actual_version']);
    }

    /**
     * Конфликтующие choices не создают запись.
     *
     * @return void
     */
    public function testCreateRejectsConflicts(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::never())->method('add');
        $conditional = $this->createMock(IConditionalOpenedRecords::class);

        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('build')->willReturn(['kind' => 'conflicts', 'problems' => [['code' => 'X']]]);
        $slices = $this->createMock(ICharacterRuleSlices::class);

        $service = new BestiaryCreatures(
            new BestiaryCreatureRepository($records, $conditional),
            $sheets,
            $slices,
            $this->access(),
        );

        $this->expectException(BestiaryInvalidException::class);
        $service->create(BestiaryCreatureNew::fromNormalized([
            'name' => 'Волк',
            'scope' => 'personal',
            'choices' => [],
            'spaceId' => 3,
            'revision' => 2,
        ]));
    }

    /**
     * Правка пересобирает лист на ревизии существа и идёт через CAS.
     *
     * @return void
     */
    public function testSaveUsesStoredRevision(): void
    {
        $row = $this->row();
        $row['actual_version'] = 2;

        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::never())->method('add');
        $records->method('getById')->with(7)->willReturn($row);
        $conditional = $this->createMock(IConditionalOpenedRecords::class);
        $conditional->expects(self::once())->method('updateConditional')
            ->with(
                7,
                self::callback(static fn (ConditionalCas $cas): bool => $cas->expectedValue === 1),
                self::callback(
                    static fn (array $values): bool => $values['version']['rulesRevision'] === 2
                        && $values['name'] === 'Волк',
                ),
            )
            ->willReturn(true);

        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::once())->method('build')
            ->with(['abilities' => []], 3, 2, null, null)
            ->willReturn([
                'kind' => 'ok',
                'choices' => ['abilities' => []],
                'sheet' => ['abilities' => []],
                'revision' => 2,
            ]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->with(3, 2)->willReturn(new CharacterRuleSlice(3, 2, 'ru', [], []));

        $service = new BestiaryCreatures(
            new BestiaryCreatureRepository($records, $conditional),
            $sheets,
            $slices,
            $this->access(),
        );
        $saved = $service->save(BestiaryCreatureRecord::fromNormalized($this->row()), ['abilities' => []]);

        self::assertSame(2, $saved->getActualVersion());
    }

    /**
     * Правка переименовывает существо по имени из choices, как game.updateNpc.
     *
     * @return void
     */
    public function testSaveRenamesFromChoices(): void
    {
        $conditional = $this->createMock(IConditionalOpenedRecords::class);
        $conditional->expects(self::once())->method('updateConditional')
            ->with(
                7,
                self::callback(static fn (ConditionalCas $cas): bool => $cas->expectedValue === 1),
                self::callback(static fn (array $values): bool => $values['name'] === 'Волк-охотник'),
            )
            ->willReturn(true);
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getById')->with(7)->willReturn($this->row());

        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::once())->method('build')
            ->with(['name' => 'Волк-охотник'], 3, 2, null, null)
            ->willReturn([
                'kind' => 'ok',
                'choices' => ['name' => 'Волк-охотник'],
                'sheet' => [],
                'revision' => 2,
            ]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->with(3, 2)->willReturn(new CharacterRuleSlice(3, 2, 'ru', [], []));

        $service = new BestiaryCreatures(
            new BestiaryCreatureRepository($records, $conditional),
            $sheets,
            $slices,
            $this->access(),
        );
        $service->save(BestiaryCreatureRecord::fromNormalized($this->row()), ['name' => 'Волк-охотник']);
    }

    /**
     * Проверка прав с разрешающей игровой областью.
     *
     * @return BestiaryAccess Проверка.
     */
    private function access(): BestiaryAccess
    {
        $scope = $this->createMock(IBestiaryGameScope::class);
        $scope->method('isGameEditor')->willReturn(true);
        $scope->method('isGameOpen')->willReturn(true);

        return new BestiaryAccess($scope);
    }

    /**
     * Нормализованная строка существа.
     *
     * @return array<string, mixed> Строка.
     */
    private function row(): array
    {
        return [
            'id' => 7,
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => [
                'choices' => ['raceCode' => 'wolf'],
                'sheet' => ['race' => ['code' => 'wolf']],
                'spaceId' => 3,
                'spaceCode' => 'ru',
                'rulesRevision' => 2,
            ],
            'actual_version' => 1,
            'meta' => null,
        ];
    }
}
