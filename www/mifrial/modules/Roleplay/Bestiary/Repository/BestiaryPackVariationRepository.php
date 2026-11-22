<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Repository;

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
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;

/**
 * Строки `bestiary_pack_variation`.
 */
final class BestiaryPackVariationRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки вариаций.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
    ) {
    }

    /**
     * Вставляет вариацию.
     *
     * @param int $packId Пак.
     * @param int $spaceId Мир.
     * @param string $spaceCode Код мира.
     * @param int $revision Ревизия.
     * @param int|null $sourceVariationId Вариация-источник.
     *
     * @return BestiaryPackVariationRecord Строка.
     *
     * @throws BestiaryConflictException Если пара уже занята.
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если вставка не вернула строку.
     */
    public function add(
        int $packId,
        int $spaceId,
        string $spaceCode,
        int $revision,
        ?int $sourceVariationId,
    ): BestiaryPackVariationRecord {
        try {
            $id = $this->records->add([
                'pack_id' => $packId,
                'space_id' => $spaceId,
                'space_code' => $spaceCode,
                'revision' => $revision,
                'source_variation_id' => $sourceVariationId,
                'active' => true,
            ]);
        } catch (UniqueConstraintException $exception) {
            throw new BestiaryConflictException('Variation already exists', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Variation field is invalid', $exception);
        }

        return $this->getById($id);
    }

    /**
     * Вариация по id.
     *
     * @param int $variationId Id.
     *
     * @return BestiaryPackVariationRecord Строка.
     *
     * @throws BestiaryNotFoundException Если строки нет.
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getById(int $variationId): BestiaryPackVariationRecord
    {
        $row = $this->records->getById($variationId);
        if ($row === null) {
            throw new BestiaryNotFoundException('Variation was not found');
        }

        return BestiaryPackVariationRecord::fromNormalized($row);
    }

    /**
     * Вариация пака под пару мир/ревизия.
     *
     * @param int $packId Пак.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return BestiaryPackVariationRecord|null Строка или null.
     *
     * @throws BestiaryInvalidException Если запрос или строка биты.
     */
    public function findForPair(int $packId, int $spaceId, int $revision): ?BestiaryPackVariationRecord
    {
        try {
            $row = $this->records->getFirst(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('pack_id', '=', $packId),
                    new FilterCondition('space_id', '=', $spaceId),
                    new FilterCondition('revision', '=', $revision),
                ]),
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
            throw new BestiaryInvalidException('Variation query is invalid', $exception);
        }

        return $row === null ? null : BestiaryPackVariationRecord::fromNormalized($row);
    }

    /**
     * Все вариации пака.
     *
     * @param int $packId Пак.
     *
     * @return array<int, BestiaryPackVariationRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getListByPack(int $packId): array
    {
        return $this->collect(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('pack_id', '=', $packId)]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));
    }

    /**
     * Вариации по списку id.
     *
     * @param array<int, int> $ids Id.
     *
     * @return array<int, BestiaryPackVariationRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    public function getListByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->collect(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('id', '=', array_values($ids))]),
            ['id' => 'ASC'],
            count($ids),
            0,
            false,
            null,
        ));
    }

    /**
     * Включает или выключает вариацию.
     *
     * @param int $variationId Id.
     * @param bool $active Активность.
     *
     * @return BestiaryPackVariationRecord Строка.
     *
     * @throws BestiaryInvalidException Если поле недопустимо.
     * @throws BestiaryNotFoundException Если строки нет.
     */
    public function setActive(int $variationId, bool $active): BestiaryPackVariationRecord
    {
        try {
            $this->records->update($variationId, ['active' => $active]);
        } catch (RowNotFoundException $exception) {
            throw new BestiaryNotFoundException('Variation was not found', $exception);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Variation field is invalid', $exception);
        }

        return $this->getById($variationId);
    }

    /**
     * Собирает строки запроса.
     *
     * @param ListQuery $query Запрос.
     *
     * @return array<int, BestiaryPackVariationRecord> Строки.
     *
     * @throws BestiaryInvalidException Если строка битая.
     */
    private function collect(ListQuery $query): array
    {
        try {
            $rows = $this->records->getList($query)->rows();
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new BestiaryInvalidException('Variation query is invalid', $exception);
        }

        return array_map(
            static fn (array $row): BestiaryPackVariationRecord => BestiaryPackVariationRecord::fromNormalized($row),
            $rows,
        );
    }
}
