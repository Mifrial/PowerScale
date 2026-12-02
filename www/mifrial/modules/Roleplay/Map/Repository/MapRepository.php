<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Repository;

use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\CountField;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException as SmartMapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Map\Dto\MapPage;
use Mifrial\Roleplay\Map\Dto\MapPageQuery;
use Mifrial\Roleplay\Map\Dto\MapRecord;
use Mifrial\Roleplay\Map\Dto\MapValues;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;

/**
 * Строки `map`: каталог, доступ и версия.
 */
final class MapRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $mapRecords Строки карт.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $mapRecords,
    ) {
    }

    /**
     * Добавляет карту.
     *
     * @param int $ownerId Владелец.
     * @param string $name Имя.
     * @param string $description Описание.
     * @param string $visibility Видимость public|private.
     * @param int $fillOpacity Плотность заливки объектов, 0–100.
     * @param string $folderCode Папка или '' для корня.
     * @param string $kind Вид карты art|region.
     *
     * @return int Id.
     *
     * @throws MapInvalidException Если поля или карта недопустимы.
     */
    public function add(
        int $ownerId,
        string $name,
        string $description,
        string $visibility,
        int $fillOpacity,
        string $folderCode = '',
        string $kind = 'art',
    ): int {
        try {
            return $this->mapRecords->add([
                'owner_id' => $ownerId,
                'name' => $name,
                'description' => $description,
                'visibility' => $visibility,
                'folder_code' => $folderCode,
                'kind' => $kind,
                'fill_opacity' => $fillOpacity,
                'is_archived' => false,
                'version' => 1,
            ]);
        } catch (FieldInvalidException | SmartMapInvalidException | RowWriteFailedException $exception) {
            throw new MapInvalidException('Map row is invalid', $exception);
        }
    }

    /**
     * Карта по id.
     *
     * @param int $mapId Id.
     *
     * @return MapRecord Карта.
     *
     * @throws MapNotFoundException Если строки нет.
     * @throws MapInvalidException Если строка битая.
     */
    public function getById(int $mapId): MapRecord
    {
        $row = $this->mapRecords->getById($mapId);
        if ($row === null) {
            throw new MapNotFoundException();
        }

        return MapRecord::fromNormalized($row);
    }

    /**
     * Страница видимых карт.
     *
     * @param MapPageQuery $pageQuery Запрос.
     *
     * @return MapPage Страница.
     *
     * @throws MapInvalidException Если фильтр или выборка недопустимы.
     */
    public function findPage(MapPageQuery $pageQuery): MapPage
    {
        $listResult = $this->listResult($pageQuery);
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = MapRecord::fromNormalized($row);
        }

        return new MapPage($records, $listResult->total() ?? 0);
    }

    /**
     * Пишет поля карты.
     *
     * @param int $mapId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws MapNotFoundException Если строки нет.
     * @throws MapInvalidException Если поле недопустимо.
     */
    public function update(int $mapId, array $fields): void
    {
        try {
            $this->mapRecords->update($mapId, $fields);
        } catch (RowNotFoundException $exception) {
            throw new MapNotFoundException('Map was not found', $exception);
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map field is invalid', $exception);
        }
    }

    /**
     * Меняет папку карты, не трогая версию публикации.
     *
     * @param int $mapId Id.
     * @param string $folderCode Папка или '' для корня.
     *
     * @return void
     *
     * @throws MapNotFoundException Если строки нет.
     * @throws MapInvalidException Если поле недопустимо.
     */
    public function setFolder(int $mapId, string $folderCode): void
    {
        $this->update($mapId, ['folder_code' => $folderCode]);
    }

    /**
     * Число карт по папкам библиотеки.
     *
     * @param int $ownerId Владелец.
     * @param string|null $searchQuery Подстрока имени.
     * @param bool $isArchived Архивные.
     * @param bool $publicOnly Только публичные карты.
     * @param array<int, string>|null $allowedFolderCodes Доступные папки или null.
     *
     * @return array<string, int> Код папки => число карт.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    public function countByFolder(
        int $ownerId,
        ?string $searchQuery,
        bool $isArchived,
        bool $publicOnly,
        ?array $allowedFolderCodes = null,
    ): array {
        $filter = [
            'LOGIC' => 'AND',
            ['=owner_id' => $ownerId],
            ['=is_archived' => $isArchived],
        ];
        if ($publicOnly) {
            $filter[] = ['=visibility' => 'public'];
        }

        if ($allowedFolderCodes !== null) {
            $filter[] = ['=folder_code' => array_values($allowedFolderCodes)];
        }

        if ($searchQuery !== null) {
            $filter[] = ['%name' => '%' . $searchQuery . '%'];
        }

        try {
            $rows = $this->mapRecords->aggregate(AggregateQuery::fromOptions([
                'filter' => $filter,
                'group' => ['folder_code'],
                'select' => ['folder_code', new CountField('map_count')],
                'limit' => 500,
            ]))->rows();
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map folder count query is invalid', $exception);
        }

        $counts = [];
        foreach ($rows as $row) {
            $code = $row['folder_code'] ?? null;
            $count = MapValues::intValue($row['map_count'] ?? null) ?? 0;
            if (is_string($code)) {
                $counts[$code] = $count;
            }
        }

        return $counts;
    }

    /**
     * Число публичных карт по владельцам.
     *
     * @param array<int, int> $ownerIds Владельцы.
     *
     * @return array<int, int> Id владельца => число карт.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    public function countPublicByOwners(array $ownerIds): array
    {
        if ($ownerIds === []) {
            return [];
        }

        try {
            $rows = $this->mapRecords->aggregate(AggregateQuery::fromOptions([
                'filter' => [
                    'LOGIC' => 'AND',
                    ['=owner_id' => array_values($ownerIds)],
                    ['=visibility' => 'public'],
                    ['=is_archived' => false],
                ],
                'group' => ['owner_id'],
                'select' => ['owner_id', new CountField('map_count')],
                'limit' => 500,
            ]))->rows();
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map library count query is invalid', $exception);
        }

        $counts = [];
        foreach ($rows as $row) {
            $ownerId = MapValues::intValue($row['owner_id'] ?? null);
            if ($ownerId !== null) {
                $counts[$ownerId] = MapValues::intValue($row['map_count'] ?? null) ?? 0;
            }
        }

        return $counts;
    }

    /**
     * Собирает ListQuery.
     *
     * @param MapPageQuery $pageQuery Запрос.
     *
     * @return ListResult Страница.
     *
     * @throws MapInvalidException Если фильтр недопустим.
     */
    private function listResult(MapPageQuery $pageQuery): ListResult
    {
        try {
            return $this->mapRecords->getList(ListQuery::fromOptions([
                'filter' => $this->pageFilter($pageQuery),
                'sort' => ['updated_at' => 'desc', 'id' => 'desc'],
                'limit' => $pageQuery->getLimit(),
                'offset' => $pageQuery->getOffset(),
                'countTotal' => true,
            ]));
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map page query is invalid', $exception);
        }
    }

    /**
     * Фильтр страницы карт.
     *
     * @param MapPageQuery $pageQuery Запрос.
     *
     * @return array<int|string, mixed> Фильтр.
     */
    private function pageFilter(MapPageQuery $pageQuery): array
    {
        $filter = [
            'LOGIC' => 'AND',
            ['=is_archived' => $pageQuery->isArchived()],
        ];

        $ownerId = $pageQuery->getOwnerId();
        if ($ownerId !== null) {
            $filter[] = ['=owner_id' => $ownerId];
        }

        if (!$pageQuery->canViewAll()) {
            $filter[] = ['=visibility' => 'public'];
        }

        $allowedCodes = $pageQuery->getAllowedFolderCodes();
        if ($allowedCodes !== null) {
            $filter[] = ['=folder_code' => array_values($allowedCodes)];
        }

        $folderCode = $pageQuery->getFolderCode();
        if ($folderCode !== null) {
            $filter[] = ['=folder_code' => $folderCode];
        }

        $searchQuery = $pageQuery->getSearchQuery();
        if ($searchQuery !== null) {
            $filter[] = ['%name' => '%' . $searchQuery . '%'];
        }

        return $filter;
    }
}
