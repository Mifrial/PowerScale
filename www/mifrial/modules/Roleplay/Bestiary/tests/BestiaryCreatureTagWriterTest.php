<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryListQuery;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureTagRepository;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCreatureTagNormalizer;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCreatureTagWriter;
use PHPUnit\Framework\TestCase;

/**
 * Нормализация, транзакционная запись и фильтрация тегов существа.
 */
final class BestiaryCreatureTagWriterTest extends TestCase
{
    /**
     * Теги нормализуются в code и уникальны.
     *
     * @return void
     */
    public function testNormalize(): void
    {
        $tags = (new BestiaryCreatureTagNormalizer())->normalize(['  Волк  ', 'волк', 'Огненный   дух', '']);

        self::assertSame([
            ['code' => 'волк', 'label' => 'Волк'],
            ['code' => 'огненный дух', 'label' => 'Огненный   дух'],
        ], $tags);
    }

    /**
     * Некорректный тип тега отклоняется.
     *
     * @return void
     */
    public function testNormalizeRejectsNonString(): void
    {
        $this->expectException(BestiaryInvalidException::class);
        (new BestiaryCreatureTagNormalizer())->normalize([7]);
    }

    /**
     * Теги пишутся в транзакции после строки и не меняют CAS.
     *
     * @return void
     */
    public function testWriteWithTagsReplacesAfterRow(): void
    {
        $order = [];
        $tagRecords = $this->createMock(IOpenedRecords::class);
        $tagRecords->method('getList')->willReturn(new ListResult([['id' => 3]], null));
        $tagRecords->expects(self::once())->method('delete')->with(3)->willReturnCallback(
            static function () use (&$order): void {
                $order[] = 'delete';
            },
        );
        $tagRecords->expects(self::once())->method('addMany')->with([
            ['creature_id' => 21, 'code' => 'волк', 'label' => 'Волк'],
        ])->willReturnCallback(static function () use (&$order): array {
            $order[] = 'add';

            return [4];
        });
        $gateway = $this->createMock(ISmartTableGateway::class);
        $gateway->method('transaction')->willReturnCallback(
            static fn (callable $work): mixed => $work(),
        );

        $record = self::record();
        $writer = new BestiaryCreatureTagWriter(
            new BestiaryCreatureTagRepository($tagRecords),
            new BestiaryCreatureTagNormalizer(),
            $gateway,
        );

        $written = $writer->writeWithTags(
            static function () use (&$order, $record): BestiaryCreatureRecord {
                $order[] = 'row';

                return $record;
            },
            ['Волк'],
        );

        self::assertSame(['row', 'delete', 'add'], $order);
        self::assertSame($record, $written);
        self::assertSame(1, $written->getActualVersion());
    }

    /**
     * Фильтр по тегам сужает выборку и счётчик пересечением кодов.
     *
     * @return void
     */
    public function testFindPageFiltersByTags(): void
    {
        $queries = [];
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getList')->willReturnCallback(
            static function (object $query) use (&$queries): ListResult {
                $queries[] = $query;

                return new ListResult([], 0);
            },
        );
        $tags = new BestiaryCreatureTagRepository($this->tagRecords([
            'волк' => [7, 9],
            'охотник' => [9, 11],
        ]));
        $repository = new BestiaryCreatureRepository(
            $records,
            $this->createMock(IConditionalOpenedRecords::class),
            $tags,
        );
        $query = new BestiaryListQuery('personal', 5, null, null, 0, 20, ['волк', 'охотник']);

        self::assertSame([], $repository->findPage($query));
        self::assertSame(0, $repository->count($query));
        foreach ($queries as $filterQuery) {
            $ids = null;
            foreach ($filterQuery->filter()?->children() ?? [] as $condition) {
                if ($condition->fieldName() === 'id') {
                    $ids = $condition->operand();
                }
            }
            self::assertSame([9], $ids);
        }
    }

    /**
     * Нет ни одного id с нужными тегами — запрос к таблице существ не идёт.
     *
     * @return void
     */
    public function testEmptyTagMatchSkipsQuery(): void
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->expects(self::never())->method('getList');
        $tags = new BestiaryCreatureTagRepository($this->tagRecords([
            'волк' => [1],
            'нет' => [],
        ]));
        $repository = new BestiaryCreatureRepository(
            $records,
            $this->createMock(IConditionalOpenedRecords::class),
            $tags,
        );

        self::assertSame([], $repository->findPage(new BestiaryListQuery('personal', 5, null, null, 0, 20, ['волк', 'нет'])));
    }

    /**
     * Хранение тегов с предопределёнными id по кодам.
     *
     * @param array<string, array<int, int>> $byCode Код => id существ.
     *
     * @return IOpenedRecords Строки тегов.
     */
    private function tagRecords(array $byCode): IOpenedRecords
    {
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getList')->willReturnCallback(
            static function (object $query) use ($byCode): ListResult {
                $code = null;
                foreach ($query->filter()?->children() ?? [] as $condition) {
                    if ($condition->fieldName() === 'code') {
                        $code = $condition->operand();
                    }
                }
                $rows = [];
                foreach ($byCode[is_string($code) ? $code : ''] ?? [] as $id) {
                    $rows[] = ['creature_id' => $id];
                }

                return new ListResult($rows, null);
            },
        );

        return $records;
    }

    /**
     * Строка существа.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private static function record(): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized([
            'id' => 21,
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => null,
            'source_creature_id' => null,
            'version' => ['choices' => [], 'sheet' => [], 'spaceId' => 3, 'spaceCode' => 'world', 'rulesRevision' => 2],
            'actual_version' => 1,
        ]);
    }
}
