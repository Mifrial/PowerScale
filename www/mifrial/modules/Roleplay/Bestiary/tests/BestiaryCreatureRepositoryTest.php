<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use PHPUnit\Framework\TestCase;

/**
 * CRUD, выборки и CAS строк существа.
 */
final class BestiaryCreatureRepositoryTest extends TestCase
{
    /**
     * Вставка проставляет происхождение и читает строку.
     *
     * @return void
     */
    public function testAddStoresLineage(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::once())->method('add')->with(self::callback(
            static fn (array $values): bool => $values['scope'] === 'game'
                && $values['game_id'] === 9
                && $values['base_race_code'] === 'mutant'
                && $values['source_creature_id'] === 4
                && $values['actual_version'] === 1,
        ))->willReturn(7);
        $records->method('getById')->with(7)->willReturn($this->row([
            'scope' => 'game',
            'game_id' => 9,
            'base_race_code' => 'mutant',
            'source_creature_id' => 4,
        ]));
        $conditional = $this->createMock(IConditionalOpenedRecords::class);

        $repository = new BestiaryCreatureRepository($records, $conditional);
        $creature = $repository->add('Волк-мутант', 'game', null, 9, 'mutant', 4, $this->version());

        self::assertSame(7, $creature->getId());
        self::assertSame(9, $creature->getGameId());
        self::assertSame(4, $creature->getSourceCreatureId());
    }

    /**
     * Выборка области сужается по владельцу.
     *
     * @return void
     */
    public function testGetListByScopeFiltersOwner(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::once())->method('getList')->with(self::callback(
            static fn (object $query): bool => $query->filter()?->children() !== [],
        ))->willReturn(new ListResult([$this->row()], 1));
        $conditional = $this->createMock(IConditionalOpenedRecords::class);

        $repository = new BestiaryCreatureRepository($records, $conditional);
        $items = $repository->getListByScope('personal', 5);

        self::assertCount(1, $items);
        self::assertSame('Волк', $items[0]->getName());
    }

    /**
     * Устаревший CAS не перезаписывает строку.
     *
     * @return void
     */
    public function testSaveConflict(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $conditional = $this->createMock(IConditionalOpenedRecords::class);
        $conditional->expects(self::once())->method('updateConditional')
            ->with(
                7,
                self::callback(static fn (ConditionalCas $cas): bool => $cas->expectedValue === 1),
            )
            ->willReturn(false);

        $repository = new BestiaryCreatureRepository($records, $conditional);

        $this->expectException(BestiaryConflictException::class);
        $repository->save($this->record(), 'Волк', $this->version());
    }

    /**
     * Удаление отсутствующей строки даёт доменную ошибку.
     *
     * @return void
     */
    public function testDeleteMissing(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('delete')->willThrowException(new RowNotFoundException());
        $conditional = $this->createMock(IConditionalOpenedRecords::class);

        $repository = new BestiaryCreatureRepository($records, $conditional);

        $this->expectException(BestiaryNotFoundException::class);
        $repository->delete(7);
    }

    /**
     * Запись для тестов.
     *
     * @return BestiaryCreatureRecord Запись.
     */
    private function record(): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized($this->row());
    }

    /**
     * Лист для тестов.
     *
     * @return array<string, mixed> Лист.
     */
    private function version(): array
    {
        return [
            'choices' => ['raceCode' => 'wolf'],
            'sheet' => [],
            'spaceId' => 3,
            'spaceCode' => 'ru',
            'rulesRevision' => 2,
        ];
    }

    /**
     * Нормализованная строка существа.
     *
     * @param array<string, mixed> $overrides Замены полей.
     *
     * @return array<string, mixed> Строка.
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => 7,
            'name' => 'Волк',
            'scope' => 'game',
            'owner_id' => null,
            'game_id' => 9,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => $this->version(),
            'actual_version' => 1,
            'meta' => null,
        ], $overrides);
    }
}
