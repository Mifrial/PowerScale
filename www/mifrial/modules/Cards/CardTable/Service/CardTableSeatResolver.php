<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatResolution;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Единый источник правил членства, занятости и выбора активного стула.
 *
 * В хот-сит-столе только position 1 хранит `user_id = host_id`, остальные стулья
 * имеют `user_id = NULL`, но считаются занятыми и принадлежащими хосту. Правила
 * не зависят от контейнеров и `CardTableRules`, чтобы избежать циклов.
 */
final class CardTableSeatResolver
{
    /**
     * Роль пользователя в столе.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $userId Учётка.
     *
     * @return string host|seat|reserved|open|none.
     */
    public function getRelation(CardTableRecord $table, array $seats, int $userId): string
    {
        if ($table->getHostId() === $userId) {
            return 'host';
        }

        if ($table->isHotSeat()) {
            return 'none';
        }

        if ($this->findSeatByUser($seats, $userId) !== null) {
            return 'seat';
        }

        if ($table->getStatus() !== TableStatus::PREPARING) {
            return 'none';
        }

        foreach ($seats as $seat) {
            if ($seat->getReservedUserId() === $userId) {
                return 'reserved';
            }
        }

        return $this->hasOpenSeat($table, $seats) ? 'open' : 'none';
    }

    /**
     * Выбирает активный стул актора или бросает ошибку доступа.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param RequestActor $actor Актор.
     * @param int|null $requestedSeatId Явно запрошенный стул.
     *
     * @return CardTableSeatResolution Результат.
     *
     * @throws CardNotFoundException Если стол скрыт или стул не найден.
     * @throws CardTableDeniedException Если стул не контролируется актором.
     */
    public function resolve(
        CardTableRecord $table,
        array $seats,
        RequestActor $actor,
        ?int $requestedSeatId = null,
    ): CardTableSeatResolution {
        $relation = $this->getRelation($table, $seats, $actor->getUserId());
        if ($relation === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }

        if ($table->isHotSeat()) {
            return $this->resolveHotSeat($seats, $relation, $requestedSeatId);
        }

        return $this->resolveNormal($seats, $actor, $relation, $requestedSeatId);
    }

    /**
     * Требует стул, контролируемый актором для целевой операции подготовки.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param RequestActor $actor Актор.
     * @param int $seatId Целевой стул.
     *
     * @return CardTableSeatRecord Стул.
     *
     * @throws CardNotFoundException Если стол или стул не найдены.
     * @throws CardTableDeniedException Если стул не контролируется актором.
     */
    public function assertControlledSeat(
        CardTableRecord $table,
        array $seats,
        RequestActor $actor,
        int $seatId,
    ): CardTableSeatRecord {
        if ($this->getRelation($table, $seats, $actor->getUserId()) === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }

        $seat = $this->findSeatById($seats, $seatId);
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardNotFoundException('Card table seat was not found');
        }

        if (!$this->isSeatControlled($table, $seat, $actor->getUserId())) {
            throw new CardTableDeniedException('Seat belongs to another user', null, ['field' => 'seatId']);
        }

        return $seat;
    }

    /**
     * Занят ли стул в доменном смысле режима стола.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул.
     *
     * @return bool Признак занятости.
     */
    public function isSeatOccupied(CardTableRecord $table, CardTableSeatRecord $seat): bool
    {
        return $table->isHotSeat() || $seat->getUserId() !== null;
    }

    /**
     * Контролирует ли актор стул.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул.
     * @param int $actorId Учётка.
     *
     * @return bool Признак контроля.
     */
    public function isSeatControlled(CardTableRecord $table, CardTableSeatRecord $seat, int $actorId): bool
    {
        if ($table->isHotSeat()) {
            return $table->getHostId() === $actorId;
        }

        return $seat->getUserId() === $actorId;
    }

    /**
     * Есть ли свободный незарезервированный стул.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return bool Признак; в хот-сит-столе всегда false.
     */
    public function hasOpenSeat(CardTableRecord $table, array $seats): bool
    {
        if ($table->isHotSeat()) {
            return false;
        }

        foreach ($seats as $seat) {
            if ($seat->getUserId() === null && $seat->getReservedUserId() === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Выбирает активный стул хот-сит-стола.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param string $relation Роль уже равная host.
     * @param int|null $requestedSeatId Явно запрошенный стул.
     *
     * @return CardTableSeatResolution Результат.
     *
     * @throws CardNotFoundException Если стул не найден.
     * @throws CardTableDeniedException Если роль не host.
     */
    private function resolveHotSeat(
        array $seats,
        string $relation,
        ?int $requestedSeatId,
    ): CardTableSeatResolution {
        if ($relation !== 'host') {
            throw new CardTableDeniedException();
        }

        if ($requestedSeatId === null) {
            $seat = $this->findHostSeat($seats);
            if (!$seat instanceof CardTableSeatRecord) {
                throw new CardNotFoundException('Card table seat was not found');
            }

            return new CardTableSeatResolution($relation, $seat);
        }

        $seat = $this->findSeatById($seats, $requestedSeatId);
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardNotFoundException('Card table seat was not found');
        }

        return new CardTableSeatResolution($relation, $seat);
    }

    /**
     * Выбирает активный стул обычного стола.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param RequestActor $actor Актор.
     * @param string $relation Роль актора.
     * @param int|null $requestedSeatId Явно запрошенный стул.
     *
     * @return CardTableSeatResolution Результат.
     *
     * @throws CardNotFoundException Если явный стул не найден.
     * @throws CardTableDeniedException Если явный стул не собственный занятый стул актора.
     */
    private function resolveNormal(
        array $seats,
        RequestActor $actor,
        string $relation,
        ?int $requestedSeatId,
    ): CardTableSeatResolution {
        $ownSeat = $this->findSeatByUser($seats, $actor->getUserId());
        if ($requestedSeatId === null) {
            return new CardTableSeatResolution($relation, $ownSeat);
        }

        $seat = $this->findSeatById($seats, $requestedSeatId);
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardNotFoundException('Card table seat was not found');
        }

        if (!$ownSeat instanceof CardTableSeatRecord || $ownSeat->getId() !== $seat->getId()) {
            throw new CardTableDeniedException('Seat belongs to another user', null, ['field' => 'seatId']);
        }

        return new CardTableSeatResolution($relation, $ownSeat);
    }

    /**
     * Находит занятый стул пользователя.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $userId Учётка.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    private function findSeatByUser(array $seats, int $userId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getUserId() === $userId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Находит стул по id.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $seatId Id.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    private function findSeatById(array $seats, int $seatId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getId() === $seatId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Находит стул хоста по позиции 1.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    private function findHostSeat(array $seats): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getPosition() === 1) {
                return $seat;
            }
        }

        return null;
    }
}
