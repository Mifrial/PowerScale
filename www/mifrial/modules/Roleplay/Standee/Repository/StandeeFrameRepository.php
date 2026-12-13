<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Repository;

use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Exception\StandeeNotFoundException;

/**
 * Строки `standee_pack_frame`.
 */
final class StandeeFrameRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
    ) {
    }

    /**
     * Кадры набора.
     *
     * @param int $packId Набор.
     *
     * @return array<int, StandeeFrameRecord> Кадры.
     *
     * @throws StandeeInvalidException Если выборка битая.
     */
    public function findByPack(int $packId): array
    {
        return $this->findMany([$packId]);
    }

    /**
     * Кадры нескольких наборов одним чтением.
     *
     * @param array<int, int> $packIds Наборы.
     *
     * @return array<int, StandeeFrameRecord> Кадры всех наборов.
     *
     * @throws StandeeInvalidException Если выборка битая.
     */
    public function findMany(array $packIds): array
    {
        $ids = array_values(array_unique(array_filter(
            $packIds,
            static fn (int $packId): bool => $packId > 0,
        )));
        if ($ids === []) {
            return [];
        }

        try {
            $listResult = $this->records->getList(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('pack_id', '=', $ids),
                ]),
                ['id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                null,
            ));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee frame list is invalid', $exception);
        }

        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = StandeeFrameRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Кадр вида в наборе.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     *
     * @return StandeeFrameRecord|null Кадр или null.
     *
     * @throws StandeeInvalidException Если выборка битая.
     */
    public function findOne(int $packId, string $view): ?StandeeFrameRecord
    {
        try {
            $row = $this->records->getUnique(ListQuery::fromOptions([
                'filter' => ['=pack_id' => $packId, '=view' => $view],
                'limit' => 1,
            ]));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee frame query is invalid', $exception);
        }

        if ($row === null) {
            return null;
        }

        return StandeeFrameRecord::fromNormalized($row);
    }

    /**
     * Пишет кадр вида: создаёт или обновляет.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param int $assetId Ассет.
     * @param int|null $offsetX Свой сдвиг.
     * @param int|null $offsetY Свой сдвиг.
     * @param int|null $scale Свой масштаб.
     * @param array<string, mixed> $meta Данные сборки.
     *
     * @return int Id кадра.
     *
     * @throws StandeeInvalidException Если поле, карта или unique.
     * @throws StandeeNotFoundException Если обновляемой строки нет.
     */
    public function save(
        int $packId,
        string $view,
        int $assetId,
        ?int $offsetX,
        ?int $offsetY,
        ?int $scale,
        array $meta,
    ): int {
        $values = [
            'asset_id' => $assetId,
            'offset_x' => $offsetX,
            'offset_y' => $offsetY,
            'scale' => $scale,
            'meta' => $meta,
        ];

        $existing = $this->findOne($packId, $view);
        if ($existing === null) {
            try {
                return $this->records->add($values + [
                    'pack_id' => $packId,
                    'view' => $view,
                ]);
            } catch (UniqueConstraintException $exception) {
                throw new StandeeInvalidException('Standee frame view is already used', $exception);
            } catch (FieldInvalidException | MapInvalidException $exception) {
                throw new StandeeInvalidException('Standee frame field is invalid', $exception);
            }
        }

        try {
            $this->records->update($existing->getId(), $values);
        } catch (RowNotFoundException $exception) {
            throw new StandeeNotFoundException('Standee frame was not found', $exception);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee frame field is invalid', $exception);
        }

        return $existing->getId();
    }
}
