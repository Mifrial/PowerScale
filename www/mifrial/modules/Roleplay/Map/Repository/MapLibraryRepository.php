<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException as SmartMapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Map\Dto\MapLibraryRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;

/**
 * Строки `map_library`: одна библиотека на владельца.
 */
final class MapLibraryRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $libraryRecords Строки библиотек.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $libraryRecords,
    ) {
    }

    /**
     * Библиотека владельца.
     *
     * @param int $ownerId Владелец.
     *
     * @return MapLibraryRecord|null Библиотека или null.
     *
     * @throws MapInvalidException Если строка битая.
     */
    public function getByOwner(int $ownerId): ?MapLibraryRecord
    {
        $result = $this->listResult([
            'filter' => ['LOGIC' => 'AND', ['=owner_id' => $ownerId]],
            'sort' => ['id' => 'asc'],
            'limit' => 1,
            'offset' => 0,
            'countTotal' => false,
        ]);
        $row = $result->rows()[0] ?? null;

        return $row === null ? null : MapLibraryRecord::fromNormalized($row);
    }

    /**
     * Добавляет библиотеку.
     *
     * @param int $ownerId Владелец.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $visibility Видимость: public или private.
     *
     * @return int Id.
     *
     * @throws MapInvalidException Если поля недопустимы.
     */
    public function add(int $ownerId, string $name, string $description, string $visibility): int
    {
        try {
            return $this->libraryRecords->add([
                'owner_id' => $ownerId,
                'name' => $name,
                'description' => $description,
                'visibility' => $visibility,
                'slot' => 1,
                'created_at' => DateTime::now(),
                'updated_at' => DateTime::now(),
            ]);
        } catch (
            FieldInvalidException
            | SmartMapInvalidException
            | RowWriteFailedException
            | UniqueConstraintException $exception
        ) {
            throw new MapInvalidException('Map library row is invalid', $exception);
        }
    }

    /**
     * Пишет поля библиотеки.
     *
     * @param int $libraryId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws MapNotFoundException Если строки нет.
     * @throws MapInvalidException Если поле недопустимо.
     */
    public function update(int $libraryId, array $fields): void
    {
        try {
            $this->libraryRecords->update($libraryId, $fields);
        } catch (RowNotFoundException $exception) {
            throw new MapNotFoundException('Map library was not found', $exception);
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map library field is invalid', $exception);
        }
    }

    /**
     * Страница публичных библиотек.
     *
     * @param int $limit Размер.
     * @param int $offset Сдвиг.
     * @param string|null $searchQuery Подстрока названия.
     *
     * @return ListResult Страница.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    public function findPublicPage(int $limit, int $offset, ?string $searchQuery): ListResult
    {
        return $this->listResult([
            'filter' => $this->publicFilter($searchQuery),
            'sort' => ['updated_at' => 'desc', 'id' => 'desc'],
            'limit' => $limit,
            'offset' => $offset,
            'countTotal' => true,
        ]);
    }

    /**
     * Фильтр публичных библиотек.
     *
     * @param string|null $searchQuery Подстрока названия.
     *
     * @return array<int|string, mixed> Фильтр.
     */
    private function publicFilter(?string $searchQuery): array
    {
        $filter = ['LOGIC' => 'AND', ['=visibility' => 'public']];
        if ($searchQuery !== null) {
            $filter[] = ['%name' => '%' . $searchQuery . '%'];
        }

        return $filter;
    }

    /**
     * Собирает ListQuery.
     *
     * @param array<string, mixed> $options Опции.
     *
     * @return ListResult Страница.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    private function listResult(array $options): ListResult
    {
        try {
            return $this->libraryRecords->getList(ListQuery::fromOptions($options));
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map library query is invalid', $exception);
        }
    }
}
