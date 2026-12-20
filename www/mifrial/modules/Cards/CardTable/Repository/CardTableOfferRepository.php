<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableOfferRecord;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_table_offer`.
 */
final class CardTableOfferRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Показы стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, CardTableOfferRecord> Показы.
     */
    public function findByTableId(int $tableId): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(
            static fn (array $row): CardTableOfferRecord => CardTableOfferRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Показ по id.
     *
     * @param int $id Id.
     *
     * @return CardTableOfferRecord|null Показ.
     */
    public function findById(int $id): ?CardTableOfferRecord
    {
        $row = $this->recordStore->getById($id, null);

        return $row === null ? null : CardTableOfferRecord::fromNormalized($row);
    }

    /**
     * Показ экземпляра.
     *
     * @param int $instanceId Экземпляр.
     *
     * @return CardTableOfferRecord|null Показ.
     */
    public function findByInstanceId(int $instanceId): ?CardTableOfferRecord
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=instance_id' => $instanceId],
            'sort' => ['id' => 'asc'],
            'limit' => 1,
        ]))->rows();
        $row = $rows[0] ?? null;

        return $row === null ? null : CardTableOfferRecord::fromNormalized($row);
    }

    /**
     * Добавляет показ.
     *
     * @param int $tableId Стол.
     * @param int $instanceId Экземпляр.
     * @param int $fromSeatId Стул владельца.
     * @param int|null $targetSeatId Целевой стул.
     * @param bool $faceUp Лицом вверх.
     *
     * @return int Id.
     */
    public function add(
        int $tableId,
        int $instanceId,
        int $fromSeatId,
        ?int $targetSeatId,
        bool $faceUp,
    ): int {
        try {
            return $this->recordStore->add([
                'table_id' => $tableId,
                'instance_id' => $instanceId,
                'from_seat_id' => $fromSeatId,
                'target_seat_id' => $targetSeatId,
                'face_up' => $faceUp,
                'claim_seat_id' => null,
                'claim_kind' => null,
            ]);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table offer field is invalid', $exception);
        }
    }

    /**
     * Записывает или снимает заявку.
     *
     * @param int $id Id.
     * @param int|null $claimSeatId Стул заявителя.
     * @param string|null $claimKind Вид заявки.
     *
     * @return void
     */
    public function setClaim(int $id, ?int $claimSeatId, ?string $claimKind): void
    {
        try {
            $this->recordStore->update($id, [
                'claim_seat_id' => $claimSeatId,
                'claim_kind' => $claimKind,
            ]);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card table offer was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table offer update is invalid', $exception);
        }
    }

    /**
     * Удаляет показ.
     *
     * @param int $id Id.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException) {
            return;
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card table offer delete is invalid', $exception);
        }
    }

    /**
     * Удаляет показы экземпляра.
     *
     * @param int $instanceId Экземпляр.
     *
     * @return void
     */
    public function deleteByInstanceId(int $instanceId): void
    {
        $offer = $this->findByInstanceId($instanceId);
        if ($offer !== null) {
            $this->delete($offer->getId());
        }
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $query Запрос.
     *
     * @return ListResult Результат.
     */
    private function readList(ListQuery $query): ListResult
    {
        try {
            return $this->recordStore->getList($query, null);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card table offer list is invalid', $exception);
        }
    }
}
