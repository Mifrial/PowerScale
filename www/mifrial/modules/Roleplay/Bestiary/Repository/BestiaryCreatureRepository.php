<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryListQuery;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Строки `bestiary_creature`: CRUD, выборки и CAS.
 */
final class BestiaryCreatureRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $creatureRecords Строки существ.
     * @param IConditionalOpenedRecords $conditionalRecords Условная запись CAS.
     * @param BestiaryCreatureTagRepository|null $tagRepository Хранение тегов или null.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $creatureRecords,
        private readonly IConditionalOpenedRecords $conditionalRecords,
        private readonly ?BestiaryCreatureTagRepository $tagRepository = null,
    ) {
    }

    /**
     * Вставляет существо.
     *
     * @param string $name Имя.
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     * @param int|null $gameId Игра.
     * @param string|null $baseRaceCode Раса-основа.
     * @param int|null $sourceCreatureId Происхождение.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed>|null $meta Описание.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если вставка не вернула строку.
     */
    public function add(
        string $name,
        string $scope,
        ?int $ownerId,
        ?int $gameId,
        ?string $baseRaceCode,
        ?int $sourceCreatureId,
        array $version,
        ?array $meta = null,
    ): BestiaryCreatureRecord {
        try {
            $creatureId = $this->creatureRecords->add(
                $this->rowValues($name, $scope, $ownerId, $gameId, $baseRaceCode, $sourceCreatureId, $version, $meta),
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Creature field is invalid', $exception);
        }

        return $this->getById($creatureId);
    }

    /**
     * Существо по id.
     *
     * @param int $creatureId Id.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getById(int $creatureId): BestiaryCreatureRecord
    {
        $row = $this->creatureRecords->getById($creatureId);
        if ($row === null) {
            throw new BestiaryNotFoundException();
        }

        return BestiaryCreatureRecord::fromNormalized($row);
    }

    /**
     * Существа области, опционально одного владельца.
     *
     * @param string $scope Область.
     * @param int|null $ownerId Владелец или null.
     *
     * @return array<int, BestiaryCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function getListByScope(string $scope, ?int $ownerId = null): array
    {
        $conditions = [new FilterCondition('scope', '=', $scope)];
        if ($ownerId !== null) {
            $conditions[] = new FilterCondition('owner_id', '=', $ownerId);
        }

        return $this->collect(new ListQuery(
            new FilterGroup('AND', $conditions),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
    }

    /**
     * Существа одной игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, BestiaryCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function getListByGame(int $gameId): array
    {
        return $this->collect(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('game_id', '=', $gameId)]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
    }

    /**
     * Страница существ по фильтру.
     *
     * @param BestiaryListQuery $query Фильтр.
     *
     * @return array<int, BestiaryCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function findPage(BestiaryListQuery $query): array
    {
        $ids = $this->candidateIds($query);
        if ($ids === []) {
            return [];
        }

        return $this->collect(new ListQuery(
            new FilterGroup('AND', $this->conditions($query, $ids)),
            ['id' => 'ASC'],
            $query->limit,
            0,
            false,
            null,
        ));
    }

    /**
     * Страница существ из заданного набора id (для выборки по вариациям паков).
     *
     * @param array<int, int> $ids Допустимые id.
     * @param BestiaryListQuery $query Фильтр.
     *
     * @return array<int, BestiaryCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function findPageInIds(array $ids, BestiaryListQuery $query): array
    {
        if ($ids === []) {
            return [];
        }

        $candidates = $this->candidateIds($query);
        $allowed = $candidates === null ? $ids : array_values(array_intersect($ids, $candidates));
        if ($allowed === []) {
            return [];
        }

        $conditions = $this->conditions($query, null);
        $conditions[] = new FilterCondition('id', '=', $allowed);

        return $this->collect(new ListQuery(
            new FilterGroup('AND', $conditions),
            ['id' => 'ASC'],
            $query->limit,
            0,
            false,
            null,
        ));
    }

    /**
     * Число существ из заданного набора id.
     *
     * @param array<int, int> $ids Допустимые id.
     * @param BestiaryListQuery $query Фильтр.
     *
     * @return int Число.
     *
     * @throws BestiaryInvalidException Если запрос битый.
     */
    public function countInIds(array $ids, BestiaryListQuery $query): int
    {
        if ($ids === []) {
            return 0;
        }

        $candidates = $this->candidateIds($query);
        $allowed = $candidates === null ? $ids : array_values(array_intersect($ids, $candidates));
        if ($allowed === []) {
            return 0;
        }

        $conditions = $this->conditions($query, null);
        $conditions[] = new FilterCondition('id', '=', $allowed);
        try {
            $result = $this->creatureRecords->getList(new ListQuery(
                new FilterGroup('AND', $conditions),
                ['id' => 'ASC'],
                1,
                0,
                true,
                ['id'],
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Creature query is invalid', $exception);
        }

        return (int) $result->total();
    }

    /**
     * Число существ по фильтру.
     *
     * @param BestiaryListQuery $query Фильтр.
     *
     * @return int Число.
     *
     * @throws BestiaryInvalidException Если запрос битый.
     */
    public function count(BestiaryListQuery $query): int
    {
        $ids = $this->candidateIds($query);
        if ($ids === []) {
            return 0;
        }

        try {
            $result = $this->creatureRecords->getList(new ListQuery(
                new FilterGroup('AND', $this->conditions($query, $ids)),
                ['id' => 'ASC'],
                1,
                0,
                true,
                ['id'],
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Creature query is invalid', $exception);
        }

        return (int) $result->total();
    }

    /**
     * Пишет имя, лист и описание с CAS.
     *
     * @param BestiaryCreatureRecord $record Текущая строка.
     * @param string $name Имя.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed>|null $meta Описание.
     *
     * @return BestiaryCreatureRecord Строка после записи.
     *
     * @throws BestiaryConflictException Если CAS устарел.
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function save(
        BestiaryCreatureRecord $record,
        string $name,
        array $version,
        ?array $meta = null,
    ): BestiaryCreatureRecord {
        try {
            $updated = $this->conditionalRecords->updateConditional(
                $record->getId(),
                new ConditionalCas('actual_version', $record->getActualVersion()),
                ['name' => $name, 'version' => $version, 'meta' => $meta],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Creature field is invalid', $exception);
        }

        if (!$updated) {
            throw new BestiaryConflictException();
        }

        return $this->getById($record->getId());
    }

    /**
     * Удаляет существо.
     *
     * @param int $creatureId Id.
     *
     * @return void
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если delete не удался.
     */
    public function delete(int $creatureId): void
    {
        try {
            $this->creatureRecords->delete($creatureId);
        } catch (RowNotFoundException $exception) {
            throw new BestiaryNotFoundException('Creature was not found', $exception);
        } catch (RowWriteFailedException $exception) {
            throw new BestiaryInvalidException('Creature delete failed', $exception);
        }
    }

    /**
     * Ид существ, прошедших фильтр по тегам: пересечение по code.
     *
     * @param BestiaryListQuery $query Фильтр.
     *
     * @return array<int, int>|null Список id или null, если фильтра нет.
     */
    private function candidateIds(BestiaryListQuery $query): ?array
    {
        if ($query->tagCodes === [] || !$this->tagRepository instanceof BestiaryCreatureTagRepository) {
            return null;
        }

        $ids = [];
        foreach ($query->tagCodes as $index => $code) {
            $byCode = $this->tagRepository->creatureIdsByCode($code);
            $ids = $index === 0 ? $byCode : array_values(array_intersect($ids, $byCode));
        }

        return $ids;
    }

    /**
     * Условия выборки списка.
     *
     * @param BestiaryListQuery $query Фильтр.
     * @param array<int, int>|null $candidateIds Ид по тегам или null.
     *
     * @return array<int, FilterCondition> Условия.
     */
    private function conditions(BestiaryListQuery $query, ?array $candidateIds): array
    {
        $conditions = [];
        if ($candidateIds !== null) {
            $conditions[] = new FilterCondition('id', '=', $candidateIds);
        }

        if ($query->scope !== null) {
            $conditions[] = new FilterCondition('scope', '=', $query->scope);
        }

        if ($query->ownerId !== null) {
            $conditions[] = new FilterCondition('owner_id', '=', $query->ownerId);
        }

        if ($query->gameId !== null) {
            $conditions[] = new FilterCondition('game_id', '=', $query->gameId);
        }

        if ($query->cursor > 0) {
            $conditions[] = new FilterCondition('id', '>', $query->cursor);
        }

        if ($query->nameLike() !== null) {
            $conditions[] = new FilterCondition('name', '%', $query->nameLike());
        }

        return $conditions;
    }

    /**
     * Карта значений вставки.
     *
     * @param string $name Имя.
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     * @param int|null $gameId Игра.
     * @param string|null $baseRaceCode Раса-основа.
     * @param int|null $sourceCreatureId Происхождение.
     * @param array<string, mixed> $version Лист.
     * @param array<string, mixed>|null $meta Описание.
     *
     * @return array<string, mixed> Значения.
     */
    private function rowValues(
        string $name,
        string $scope,
        ?int $ownerId,
        ?int $gameId,
        ?string $baseRaceCode,
        ?int $sourceCreatureId,
        array $version,
        ?array $meta,
    ): array {
        return [
            'name' => $name,
            'scope' => $scope,
            'owner_id' => $ownerId,
            'game_id' => $gameId,
            'base_race_code' => $baseRaceCode,
            'source_creature_id' => $sourceCreatureId,
            'version' => $version,
            'actual_version' => 1,
            'meta' => $meta,
        ];
    }

    /**
     * Собирает страницу строк.
     *
     * @param ListQuery $listQuery Запрос.
     *
     * @return array<int, BestiaryCreatureRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    private function collect(ListQuery $listQuery): array
    {
        try {
            $rows = $this->creatureRecords->getList($listQuery)->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Creature query is invalid', $exception);
        }

        $records = [];
        foreach ($rows as $row) {
            $records[] = BestiaryCreatureRecord::fromNormalized($row);
        }

        return $records;
    }
}
