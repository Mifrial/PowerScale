<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Map\Dto\MapFolderRecord;
use Mifrial\Roleplay\Map\Dto\MapFolderValues;
use Mifrial\Roleplay\Map\Exception\MapInvalidException as MapDomainInvalidException;
use Mifrial\Roleplay\Map\Table\MapFolderTable;
use Mifrial\Roleplay\Map\Table\MapTable;

/**
 * Дерево папок библиотеки. Замена дерева обнуляет folder_code исчезнувших папок.
 */
final class MapFolderRepository
{
    private readonly IOpenedRecords $folderRecords;

    private readonly IOpenedRecords $mapRecords;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(
        ISmartTableGateway $smartTableGateway,
    ) {
        $this->folderRecords = $smartTableGateway->open(MapFolderTable::class)->records();
        $this->mapRecords = $smartTableGateway->open(MapTable::class)->records();
    }

    /**
     * Папки библиотеки в порядке дерева.
     *
     * @param int $ownerId Владелец.
     *
     * @return array<int, MapFolderRecord> Папки.
     *
     * @throws MapDomainInvalidException Если строка битая.
     */
    public function getListByOwner(int $ownerId): array
    {
        try {
            $rows = $this->folderRecords->getList(new ListQuery(
                new FilterGroup('AND', [new FilterCondition('owner_id', '=', $ownerId)]),
                ['sort_order' => 'ASC', 'id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                null,
            ))->rows();
        } catch (FieldInvalidException | MapInvalidException | RowWriteFailedException $exception) {
            throw new MapDomainInvalidException('Map folder query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): MapFolderRecord => MapFolderRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Коды папок библиотеки.
     *
     * @param int $ownerId Владелец.
     *
     * @return array<int, string> Коды.
     *
     * @throws MapDomainInvalidException Если строка битая.
     */
    public function codesForOwner(int $ownerId): array
    {
        return array_map(
            static fn (MapFolderRecord $folder): string => $folder->getCode(),
            $this->getListByOwner($ownerId),
        );
    }

    /**
     * Атомарно заменяет дерево папок и обнуляет ссылки на исчезнувшие коды.
     *
     * @param int $ownerId Владелец.
     * @param array<int, MapFolderValues> $folders Новое дерево.
     *
     * @return void
     *
     * @throws MapDomainInvalidException Если поле/batch недопустимо.
     */
    public function replaceTree(int $ownerId, array $folders): void
    {
        $oldCodes = $this->codesForOwner($ownerId);
        $newCodes = array_map(static fn (MapFolderValues $folder): string => $folder->code, $folders);

        $this->deleteTree($ownerId);
        $this->addTree($ownerId, $folders);
        $this->clearFolderCodes($ownerId, array_values(array_diff($oldCodes, $newCodes)));
    }

    /**
     * Проверяет, что коды принадлежат библиотеке ('' — корень).
     *
     * @param int $ownerId Владелец.
     * @param array<int, string> $codes Коды.
     *
     * @return void
     *
     * @throws MapDomainInvalidException Если код неизвестен или строка битая.
     */
    public function assertCodes(int $ownerId, array $codes): void
    {
        $known = array_merge([''], $this->codesForOwner($ownerId));
        foreach ($codes as $code) {
            if (!in_array($code, $known, true)) {
                throw new MapDomainInvalidException('Map folder code is unknown');
            }
        }
    }

    /**
     * Удаляет все папки библиотеки.
     *
     * @param int $ownerId Владелец.
     *
     * @return void
     *
     * @throws MapDomainInvalidException Если строка битая.
     */
    private function deleteTree(int $ownerId): void
    {
        foreach ($this->getListByOwner($ownerId) as $folder) {
            try {
                $this->folderRecords->delete($folder->getId());
            } catch (RowWriteFailedException | MapInvalidException $exception) {
                throw new MapDomainInvalidException('Map folder delete failed', $exception);
            }
        }
    }

    /**
     * Вставляет узлы дерева.
     *
     * @param int $ownerId Владелец.
     * @param array<int, MapFolderValues> $folders Узлы.
     *
     * @return void
     *
     * @throws MapDomainInvalidException Если batch недопустим.
     */
    private function addTree(int $ownerId, array $folders): void
    {
        if ($folders === []) {
            return;
        }

        try {
            $this->folderRecords->addMany(array_map(
                static fn (MapFolderValues $folder): array => $folder->toRow($ownerId),
                $folders,
            ));
        } catch (FieldInvalidException | MapInvalidException | RowWriteFailedException $exception) {
            throw new MapDomainInvalidException('Map folder batch is invalid', $exception);
        }
    }

    /**
     * Обнуляет folder_code карт для исчезнувших папок.
     *
     * @param int $ownerId Владелец.
     * @param array<int, string> $codes Удалённые коды.
     *
     * @return void
     *
     * @throws MapDomainInvalidException Если строка битая.
     */
    private function clearFolderCodes(int $ownerId, array $codes): void
    {
        if ($codes === []) {
            return;
        }

        try {
            $rows = $this->mapRecords->getList(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('owner_id', '=', $ownerId),
                    new FilterCondition('folder_code', '=', array_values($codes)),
                ]),
                ['id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                ['id'],
            ))->rows();
        } catch (FieldInvalidException | MapInvalidException | RowWriteFailedException $exception) {
            throw new MapDomainInvalidException('Map folder backfill query is invalid', $exception);
        }

        foreach ($rows as $row) {
            try {
                $this->mapRecords->update((int) $row['id'], ['folder_code' => '']);
            } catch (FieldInvalidException | MapInvalidException | RowWriteFailedException $exception) {
                throw new MapDomainInvalidException('Map folder backfill failed', $exception);
            }
        }
    }
}
