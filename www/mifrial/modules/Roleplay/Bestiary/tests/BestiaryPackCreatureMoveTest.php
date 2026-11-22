<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackVariationRepository;
use PHPUnit\Framework\TestCase;

/**
 * Перенос вхождения в другой раздел без изменения существа.
 */
final class BestiaryPackCreatureMoveTest extends TestCase
{
    /**
     * Новый порядок считается только по целевому разделу.
     *
     * @return void
     */
    public function testNextSortOrderAppendsWithinSection(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getList')->willReturn(new ListResult([
            $this->row(['id' => 1, 'section_code' => 'rank-and-file', 'sort_order' => 0]),
            $this->row(['id' => 2, 'section_code' => 'rank-and-file', 'sort_order' => 2]),
            $this->row(['id' => 3, 'section_code' => 'leaders', 'sort_order' => 5]),
        ], 3));
        $repository = $this->repository($records);

        self::assertSame(3, $repository->nextSortOrder(10, 'rank-and-file'));
        self::assertSame(6, $repository->nextSortOrder(10, 'leaders'));
        self::assertSame(0, $repository->nextSortOrder(10, null));
    }

    /**
     * Перенос пишет section_code/sort_order и возвращает строку.
     *
     * @return void
     */
    public function testSetSectionUpdatesRow(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getFirst')->willReturn($this->row(['sort_order' => 0]));
        $records->expects(self::once())->method('update')->with(1, [
            'section_code' => 'leaders',
            'sort_order' => 3,
        ]);
        $records->method('getById')->with(1)->willReturn($this->row([
            'section_code' => 'leaders',
            'sort_order' => 3,
        ]));
        $repository = $this->repository($records);

        $moved = $repository->setSection(10, 2, 'leaders', 3);

        self::assertSame('leaders', $moved->getSectionCode());
        self::assertSame(3, $moved->getSortOrder());
        self::assertSame(2, $moved->getCreatureId());
    }

    /**
     * Перенос отсутствующего вхождения — доменная ошибка.
     *
     * @return void
     */
    public function testSetSectionMissingThrows(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getFirst')->willReturn(null);
        $repository = $this->repository($records);

        $this->expectException(BestiaryNotFoundException::class);
        $repository->setSection(10, 2, 'leaders', 0);
    }

    /**
     * Собирает репозиторий с общим моком строк.
     *
     * @param IOpenedRecords $records Строки.
     *
     * @return BestiaryPackCreatureRepository Репозиторий.
     */
    private function repository(IOpenedRecords $records): BestiaryPackCreatureRepository
    {
        return new BestiaryPackCreatureRepository($records, new BestiaryPackVariationRepository($records));
    }

    /**
     * Нормализованная строка вхождения.
     *
     * @param array<string, mixed> $overrides Замены полей.
     *
     * @return array<string, mixed> Строка.
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'variation_id' => 10,
            'creature_id' => 2,
            'section_code' => null,
            'sort_order' => 0,
        ], $overrides);
    }
}
