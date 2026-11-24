<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackQuery;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Строки `bestiary_pack`: CRUD, уникальность кода в области, выборки.
 */
final class BestiaryPackRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки паков.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
    ) {
    }

    /**
     * Вставляет пак.
     *
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     * @param int $sortOrder Порядок.
     *
     * @return BestiaryPackRecord Строка.
     *
     * @throws BestiaryConflictException Если код уже занят.
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если вставка не вернула строку.
     */
    public function add(
        string $code,
        string $name,
        string $description,
        string $icon,
        string $scope,
        ?int $ownerId,
        int $sortOrder,
    ): BestiaryPackRecord {
        try {
            $id = $this->records->add([
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'icon' => $icon,
                'scope' => $scope,
                'owner_id' => $ownerId,
                'active' => true,
                'sort_order' => $sortOrder,
            ]);
        } catch (UniqueConstraintException $exception) {
            throw new BestiaryConflictException('Pack code is already used', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack field is invalid', $exception);
        }

        return $this->getById($id);
    }

    /**
     * Пак по id.
     *
     * @param int $packId Id.
     *
     * @return BestiaryPackRecord Строка.
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getById(int $packId): BestiaryPackRecord
    {
        $row = $this->records->getById($packId);
        if ($row === null) {
            throw new BestiaryNotFoundException('Pack was not found');
        }

        return BestiaryPackRecord::fromNormalized($row);
    }

    /**
     * Пак по области и коду.
     *
     * @param string $scope Область.
     * @param string $code Код.
     * @param int|null $ownerId Владелец или null.
     *
     * @return BestiaryPackRecord|null Строка или null.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function findByScopeAndCode(string $scope, string $code, ?int $ownerId): ?BestiaryPackRecord
    {
        $conditions = [
            new FilterCondition('scope', '=', $scope),
            new FilterCondition('code', '=', $code),
        ];
        if ($ownerId !== null) {
            $conditions[] = new FilterCondition('owner_id', '=', $ownerId);
        }

        try {
            $row = $this->records->getFirst(new ListQuery(
                new FilterGroup('AND', $conditions),
                ['id' => 'ASC'],
                1,
                0,
                false,
                null,
            ));
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack query is invalid', $exception);
        }

        return $row === null ? null : BestiaryPackRecord::fromNormalized($row);
    }

    /**
     * Страница активных паков.
     *
     * @param BestiaryPackQuery $query Фильтр.
     *
     * @return array<int, BestiaryPackRecord> Строки.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function findPage(BestiaryPackQuery $query): array
    {
        $listQuery = $this->listQuery($query);
        try {
            $rows = $this->records->getList($listQuery)->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): BestiaryPackRecord => BestiaryPackRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Число активных паков по фильтру.
     *
     * @param BestiaryPackQuery $query Фильтр.
     *
     * @return int Число.
     *
     * @throws BestiaryInvalidException Если запрос битый.
     */
    public function count(BestiaryPackQuery $query): int
    {
        $listQuery = new ListQuery(
            $this->listQuery($query)->filter(),
            ['id' => 'ASC'],
            1,
            0,
            true,
            ['id'],
        );

        try {
            return (int) $this->records->getList($listQuery)->total();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack query is invalid', $exception);
        }
    }

    /**
     * Обновляет редактируемые поля пака.
     *
     * @param int $packId Пак.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param int $sortOrder Порядок.
     * @param DateTime $now Время.
     *
     * @return BestiaryPackRecord Строка.
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function update(
        int $packId,
        string $name,
        string $description,
        string $icon,
        int $sortOrder,
        DateTime $now,
    ): BestiaryPackRecord {
        $this->write($packId, [
            'name' => $name,
            'description' => $description,
            'icon' => $icon,
            'sort_order' => $sortOrder,
            'updated_at' => $now,
        ]);

        return $this->getById($packId);
    }

    /**
     * Включает или выключает пак.
     *
     * @param int $packId Пак.
     * @param bool $active Активность.
     * @param DateTime $now Время.
     *
     * @return BestiaryPackRecord Строка.
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function setActive(int $packId, bool $active, DateTime $now): BestiaryPackRecord
    {
        $this->write($packId, ['active' => $active, 'updated_at' => $now]);

        return $this->getById($packId);
    }

    /**
     * Безопасная запись полей пака.
     *
     * @param int $packId Пак.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    private function write(int $packId, array $values): void
    {
        try {
            $this->records->update($packId, $values);
        } catch (RowNotFoundException $exception) {
            throw new BestiaryNotFoundException('Pack was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Pack field is invalid', $exception);
        }
    }

    /**
     * Запрос списка активных паков.
     *
     * @param BestiaryPackQuery $query Фильтр.
     *
     * @return ListQuery Запрос.
     */
    private function listQuery(BestiaryPackQuery $query): ListQuery
    {
        $conditions = [
            new FilterCondition('scope', '=', $query->scope),
            new FilterCondition('active', '=', true),
        ];
        if ($query->ownerId !== null) {
            $conditions[] = new FilterCondition('owner_id', '=', $query->ownerId);
        }

        $queryLike = $query->queryLike();
        if ($queryLike !== null) {
            $conditions[] = new FilterGroup('OR', [
                new FilterCondition('name', '%', $queryLike),
                new FilterCondition('code', '%', $queryLike),
            ]);
        }

        if ($query->cursor > 0) {
            $conditions[] = new FilterCondition('id', '>', $query->cursor);
        }

        return new ListQuery(
            new FilterGroup('AND', $conditions),
            ['sort_order' => 'ASC', 'id' => 'ASC'],
            $query->limit,
            0,
            false,
            null,
        );
    }
}
