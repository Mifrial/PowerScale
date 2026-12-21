<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\Theme\Dto\ThemePageRecord;
use Mifrial\Core\Theme\Exception\ThemeConflictException;
use Mifrial\Core\Theme\Repository\ThemePageRepository;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use PHPUnit\Framework\TestCase;

final class ThemePageRepositoryTest extends TestCase
{
    /**
     * findByUser читает страницы, пока они полные.
     *
     * @return void
     */
    public function testFindByUserReadsPagesUntilShortPage(): void
    {
        $pages = [
            0 => [
                ThemeFixtures::pageRow(1, 7, 'A', 'fairy'),
                ThemeFixtures::pageRow(2, 7, 'B', 'orkhan'),
            ],
            2 => [ThemeFixtures::pageRow(3, 7, 'C', 'user-9')],
            4 => [],
        ];
        $offsets = [];
        $pageRecords = $this->createMock(IOpenedRecords::class);
        $pageRecords->method('getList')->willReturnCallback(
            static function (ListQuery $query) use ($pages, &$offsets): ListResult {
                $offsets[] = $query->offset();

                return new ListResult($pages[$query->offset()] ?? [], null);
            },
        );

        $found = (new ThemePageRepository($pageRecords, 2))->findByUser(7);

        self::assertSame(['A', 'B', 'C'], array_map(
            static fn (ThemePageRecord $record): string => $record->getPageKey(),
            $found,
        ));
        self::assertSame([0, 2], $offsets);
    }

    /**
     * deleteByThemeRef удаляет пачками и не трогает чужие строки.
     *
     * @return void
     */
    public function testDeleteByThemeRefDeletesRowsInBatches(): void
    {
        $rows = [
            1 => ThemeFixtures::pageRow(1, 7, 'CardTable', 'user-5'),
            2 => ThemeFixtures::pageRow(2, 7, 'UserProfile', 'user-5'),
            3 => ThemeFixtures::pageRow(3, 7, 'Notes', 'user-5'),
            4 => ThemeFixtures::pageRow(4, 8, 'Game', 'user-5'),
            5 => ThemeFixtures::pageRow(5, 7, 'Chat', 'fairy'),
        ];
        $pageRecords = $this->createMock(IOpenedRecords::class);
        $pageRecords->method('getList')->willReturnCallback(
            static function (ListQuery $query) use (&$rows): ListResult {
                $filter = self::filterMap($query);
                $matched = array_values(array_filter(
                    $rows,
                    static fn (array $row): bool => $row['user_id'] === $filter['user_id']
                        && $row['theme_ref'] === $filter['theme_ref'],
                ));
                usort(
                    $matched,
                    static fn (array $left, array $right): int => $left['id'] <=> $right['id'],
                );

                return new ListResult(array_slice($matched, $query->offset(), $query->limit()), null);
            },
        );
        $pageRecords->method('delete')->willReturnCallback(
            static function (int $rowId) use (&$rows): void {
                if (!isset($rows[$rowId])) {
                    throw new RowNotFoundException();
                }

                unset($rows[$rowId]);
            },
        );

        (new ThemePageRepository($pageRecords, 2))->deleteByThemeRef(7, 'user-5');

        self::assertSame([4, 5], array_keys($rows));
    }

    /**
     * Успешный upsert существующей строки перезаписывает ref и updated_at.
     *
     * @return void
     */
    public function testSetUpdatesExistingRow(): void
    {
        $capturedValues = null;
        $pageRecords = $this->createMock(IOpenedRecords::class);
        $pageRecords->method('getUnique')->willReturn(['id' => 5]);
        $pageRecords->expects(self::once())->method('update')->willReturnCallback(
            static function (int $rowId, array $values) use (&$capturedValues): void {
                $capturedValues = ['rowId' => $rowId, 'values' => $values];
            },
        );
        $now = DateTime::fromUnix(10);

        (new ThemePageRepository($pageRecords, 2))->set(7, 'CardTable', 'orkhan', $now);

        self::assertNotNull($capturedValues);
        self::assertSame(5, $capturedValues['rowId']);
        self::assertSame('orkhan', $capturedValues['values']['theme_ref']);
        self::assertSame($now, $capturedValues['values']['updated_at']);
    }

    /**
     * Три unique-конфликта подряд дают THEME_CONFLICT.
     *
     * @return void
     */
    public function testSetThrowsConflictAfterThreeUniqueFailures(): void
    {
        $pageRecords = $this->createMock(IOpenedRecords::class);
        $pageRecords->method('getUnique')->willReturn(null);
        $pageRecords->expects(self::exactly(3))->method('add')->willThrowException(
            new UniqueConstraintException(),
        );

        $this->expectException(ThemeConflictException::class);
        (new ThemePageRepository($pageRecords, 2))->set(7, 'CardTable', 'fairy', DateTime::fromUnix(10));
    }

    /**
     * Плоская карта условий AND-фильтра.
     *
     * @param ListQuery $query Запрос.
     *
     * @return array<string, mixed> Поле → операнд.
     */
    private static function filterMap(ListQuery $query): array
    {
        $filterMap = [];
        $filterGroup = $query->filter();
        if (!$filterGroup instanceof FilterGroup) {
            return $filterMap;
        }

        foreach ($filterGroup->children() as $child) {
            if ($child instanceof FilterCondition) {
                $filterMap[$child->fieldName()] = $child->operand();
            }
        }

        return $filterMap;
    }
}
