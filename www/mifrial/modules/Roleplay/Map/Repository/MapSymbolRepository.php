<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Repository;

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException as SmartMapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Map\Dto\MapSymbolRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;

/**
 * Строки `map_symbol`: штампы на карте.
 */
final class MapSymbolRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $symbolRecords Строки штампов.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $symbolRecords,
    ) {
    }

    /**
     * Штампы карты.
     *
     * @param int $mapId Карта.
     *
     * @return array<int, MapSymbolRecord> Штампы.
     *
     * @throws MapInvalidException Если выборка битая.
     */
    public function findByMap(int $mapId): array
    {
        $listResult = $this->listResult(['=map_id' => $mapId]);
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = MapSymbolRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Добавляет штамп.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return int Id.
     *
     * @throws MapInvalidException Если поля недопустимы.
     */
    public function add(array $fields): int
    {
        try {
            return $this->symbolRecords->add($fields);
        } catch (FieldInvalidException | SmartMapInvalidException | RowWriteFailedException $exception) {
            throw new MapInvalidException('Map symbol row is invalid', $exception);
        }
    }

    /**
     * Пишет поля штампа.
     *
     * @param int $symbolId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws MapNotFoundException Если строки нет.
     * @throws MapInvalidException Если поле недопустимо.
     */
    public function update(int $symbolId, array $fields): void
    {
        try {
            $this->symbolRecords->update($symbolId, $fields);
        } catch (RowNotFoundException $exception) {
            throw new MapNotFoundException('Map symbol was not found', $exception);
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map symbol field is invalid', $exception);
        }
    }

    /**
     * Удаляет штамп.
     *
     * @param int $symbolId Id.
     *
     * @return void
     *
     * @throws MapNotFoundException Если строки нет.
     */
    public function delete(int $symbolId): void
    {
        try {
            $this->symbolRecords->delete($symbolId);
        } catch (RowNotFoundException $exception) {
            throw new MapNotFoundException('Map symbol was not found', $exception);
        }
    }

    /**
     * Читает штампы по фильтру.
     *
     * @param array<int|string, mixed> $filter Фильтр.
     *
     * @return ListResult Страница.
     *
     * @throws MapInvalidException Если запрос недопустим.
     */
    private function listResult(array $filter): ListResult
    {
        try {
            return $this->symbolRecords->getList(ListQuery::fromOptions([
                'filter' => $filter,
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => ListQuery::MAX_LIMIT,
            ]));
        } catch (FieldInvalidException | SmartMapInvalidException $exception) {
            throw new MapInvalidException('Map symbol list is invalid', $exception);
        }
    }
}
