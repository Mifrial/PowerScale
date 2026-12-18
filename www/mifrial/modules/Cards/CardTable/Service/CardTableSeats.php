<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Сценарий агрегирует порты и репозитории шага 4.

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupZoneInput;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSetupRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Стулья, резервы, выбор деки и TableSetup стола.
 */
final class CardTableSeats implements ICardTableSeats
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param CardTableSetupRepository $setup Сетап.
     * @param CardTableRules $rules Правила.
     * @param CardTableSetupRules $setupRules Правила сетапа.
     * @param ITransactionRunner $transactionRunner Транзакции.
     * @param CardTableCommandMetaFactory $metaFactory Фабрика метаданных.
     * @param CardTableDeliveryRepository $delivery Outbox-строки доставки.
     * @param CardCounterRepository $counters Счётчики (очистка seat-целей при удалении стула).
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly CardTableSetupRepository $setup,
        private readonly CardTableRules $rules,
        private readonly CardTableSetupRules $setupRules,
        private readonly ITransactionRunner $transactionRunner,
        private readonly CardTableCommandMetaFactory $metaFactory,
        private readonly CardTableDeliveryRepository $delivery,
        private readonly CardCounterRepository $counters,
    ) {
    }

    /**
     * Добавляет стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $position Позиция.
     * @param int|null $reservedUserId Резерв.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function addSeat(
        RequestActor $actor,
        int $tableId,
        int $position,
        ?int $reservedUserId,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $this->transactionRunner->run(function () use (
            $actor,
            $tableId,
            $position,
            $reservedUserId,
            $expectedVersion,
        ): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $this->validateAddSeat($table, $seats, $position, $reservedUserId);
            $this->rules->assertVersion($table, $expectedVersion);
            $seatId = $this->seats->add($tableId, $position, null, $reservedUserId);
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.addSeat',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null, 'details' => ['position' => $position]],
        );
    }

    /**
     * Удаляет свободный не-хост стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeSeat(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $position = 0;
        $this->transactionRunner->run(function () use ($actor, $tableId, $seatId, $expectedVersion, &$position): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $target = $this->requireSeat($seats, $seatId);
            $this->validateRemoveSeat($table, $seats, $target);
            $this->rules->assertVersion($table, $expectedVersion);
            $position = $target->getPosition();
            $this->counters->deleteByTarget($tableId, CounterTargetType::SEAT, [$seatId]);
            $this->seats->delete($seatId);
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.removeSeat',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null, 'details' => ['position' => $position]],
        );
    }

    /**
     * Меняет резерв стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int|null $reservedUserId Резерв.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setReservation(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        ?int $reservedUserId,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $position = 0;
        $this->transactionRunner->run(function () use (
            $actor,
            $tableId,
            $seatId,
            $reservedUserId,
            $expectedVersion,
            &$position,
        ): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            if ($table->isHotSeat()) {
                throw new CardInvalidException(
                    'Hot-seat table does not support reservations',
                    null,
                    ['field' => 'seatId'],
                );
            }

            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $target = $this->requireSeat($seats, $seatId);
            if ($target->getPosition() === 1 || $target->getUserId() !== null) {
                throw new CardInvalidException('Seat cannot be reserved', null, ['field' => 'seatId']);
            }

            if (
                $reservedUserId !== null
                && !$this->rules->isReservationUserUsable($reservedUserId, $table->getHostId(), $seats, $seatId)
            ) {
                throw new CardInvalidException('Reserved user is invalid', null, ['field' => 'seats']);
            }

            $this->rules->assertVersion($table, $expectedVersion);
            $position = $target->getPosition();
            $this->seats->update($seatId, ['reserved_user_id' => $reservedUserId]);
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.setReservation',
            $tableId,
            $expectedVersion + 1,
            [
                'visibility' => 'public',
                'affectedCount' => 1,
                'card' => null,
                'details' => ['position' => $position, 'reserved' => $reservedUserId !== null],
            ],
        );
    }

    /**
     * Выбирает деку своего стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int|null $deckId Дека.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setSeatDeck(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        ?int $deckId,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $position = 0;
        $this->transactionRunner->run(function () use (
            $actor,
            $tableId,
            $seatId,
            $deckId,
            $expectedVersion,
            &$position,
        ): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $target = $this->rules->assertControlledSeat($table, $seats, $actor, $seatId);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $manifest = $this->setupRules->requireActiveTableManifest($table);
            if ($deckId !== null) {
                $this->setupRules->validateDeck($table, $deckId);
            }

            $this->rules->assertVersion($table, $expectedVersion);
            $position = $target->getPosition();
            $this->seats->update($seatId, ['deck_id' => $deckId]);
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.setSeatDeck',
            $tableId,
            $expectedVersion + 1,
            [
                'visibility' => 'public',
                'affectedCount' => 1,
                'card' => null,
                'details' => ['position' => $position, 'hasDeck' => $deckId !== null],
            ],
        );
    }

    /**
     * Заменяет ручные выборы своего стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param mixed $zones Выборы.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setSeatSetup(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        mixed $zones,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $position = 0;
        $this->transactionRunner->run(function () use (
            $actor,
            $tableId,
            $seatId,
            $zones,
            $expectedVersion,
            &$position,
        ): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $target = $this->rules->assertControlledSeat($table, $seats, $actor, $seatId);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $manifest = $this->setupRules->requireActiveTableManifest($table);
            $parsed = $this->parseZonesInput($zones);
            $this->setupRules->validateZoneChoices(
                $table,
                $manifest['record'],
                $manifest['mode'],
                ZoneScope::SEAT,
                $parsed,
            );
            $this->rules->assertVersion($table, $expectedVersion);
            $position = $target->getPosition();
            $this->deleteScope('seat:' . $seatId, $tableId);
            $this->setup->addMany($this->choiceRows($tableId, $seatId, 'seat:' . $seatId, $parsed));
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.setSeatSetup',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null, 'details' => ['position' => $position]],
        );
    }

    /**
     * Заменяет ручные выборы табличных зон.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param mixed $zones Выборы.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setTableSetup(
        RequestActor $actor,
        int $tableId,
        mixed $zones,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $this->transactionRunner->run(function () use ($actor, $tableId, $zones, $expectedVersion): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $manifest = $this->setupRules->requireActiveTableManifest($table);
            $parsed = $this->parseZonesInput($zones);
            $this->setupRules->validateZoneChoices(
                $table,
                $manifest['record'],
                $manifest['mode'],
                ZoneScope::TABLE,
                $parsed,
            );
            $this->rules->assertVersion($table, $expectedVersion);
            $this->deleteScope('table', $tableId);
            $this->setup->addMany($this->choiceRows($tableId, null, 'table', $parsed));
            $this->updateConditional($tableId, $expectedVersion);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.setTableSetup',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
        );
    }

    /**
     * Проверяет добавление стула.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $position Позиция.
     * @param int|null $reservedUserId Резерв.
     *
     * @return void
     */
    private function validateAddSeat(CardTableRecord $table, array $seats, int $position, ?int $reservedUserId): void
    {
        if (count($seats) >= CardTableLimits::MAX_SEATS) {
            throw new CardInvalidException('Card table has too many seats', null, ['field' => 'seats']);
        }

        if ($position < 1 || $position > CardTableLimits::MAX_SEATS || $this->positionTaken($seats, $position)) {
            throw new CardInvalidException('Card table seat position is invalid', null, ['field' => 'seats']);
        }

        if ($table->isHotSeat() && $reservedUserId !== null) {
            throw new CardInvalidException(
                'Hot-seat table does not support reservations',
                null,
                ['field' => 'reservedUserId'],
            );
        }

        if (
            $reservedUserId !== null
            && !$this->rules->isReservationUserUsable($reservedUserId, $table->getHostId(), $seats)
        ) {
            throw new CardInvalidException('Reserved user is invalid', null, ['field' => 'seats']);
        }
    }

    /**
     * Проверяет удаление стула.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CardTableSeatRecord $target Стул.
     *
     * @return void
     */
    private function validateRemoveSeat(CardTableRecord $table, array $seats, CardTableSeatRecord $target): void
    {
        if ($target->getPosition() === 1 || $target->getUserId() === $table->getHostId()) {
            throw new CardInvalidException('Host seat cannot be removed', null, ['field' => 'seatId']);
        }

        if (count($seats) <= CardTableLimits::MIN_SEATS) {
            throw new CardInvalidException('Card table requires at least two seats', null, ['field' => 'seats']);
        }

        if ($table->isHotSeat()) {
            return;
        }

        if ($target->getUserId() !== null) {
            throw new CardInvalidException('Occupied seat cannot be removed', null, ['field' => 'seatId']);
        }
    }

    /**
     * Есть ли уже стул с позицией.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $position Позиция.
     *
     * @return bool Признак.
     */
    private function positionTaken(array $seats, int $position): bool
    {
        foreach ($seats as $seat) {
            if ($seat->getPosition() === $position) {
                return true;
            }
        }

        return false;
    }

    /**
     * Заменяет строки сетапа области.
     *
     * @param string $scopeKey Ключ области.
     * @param int $tableId Стол.
     *
     * @return void
     */
    private function deleteScope(string $scopeKey, int $tableId): void
    {
        $this->setup->deleteByScope($tableId, $scopeKey);
    }

    /**
     * Разбирает вход зон (сырой JSON или уже разобранные DTO).
     *
     * @param mixed $zones Вход.
     *
     * @return array<int, TableSetupZoneInput> Выборы.
     */
    private function parseZonesInput(mixed $zones): array
    {
        if (is_array($zones) && array_is_list($zones)) {
            $allObjects = true;
            foreach ($zones as $zone) {
                if (!$zone instanceof TableSetupZoneInput) {
                    $allObjects = false;
                    break;
                }
            }

            if ($allObjects) {
                return $zones;
            }
        }

        return $this->rules->parseZones($zones);
    }

    /**
     * Строки сетапа из выборов.
     *
     * @param int $tableId Стол.
     * @param int|null $seatId Стул.
     * @param string $scopeKey Ключ области.
     * @param array<int, TableSetupZoneInput> $zones Выборы.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function choiceRows(int $tableId, ?int $seatId, string $scopeKey, array $zones): array
    {
        $rows = [];
        foreach ($zones as $zone) {
            foreach ($zone->definitionIds as $position => $definitionId) {
                $rows[] = [
                    'table_id' => $tableId,
                    'seat_id' => $seatId,
                    'scope_key' => $scopeKey,
                    'zone_code' => $zone->zoneCode,
                    'definition_id' => $definitionId,
                    'position' => $position,
                ];
            }
        }

        return $rows;
    }

    /**
     * Находит стул или бросает CARD_NOT_FOUND.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $seatId Стул.
     *
     * @return CardTableSeatRecord Стул.
     */
    private function requireSeat(array $seats, int $seatId): CardTableSeatRecord
    {
        $seat = $this->rules->getSeatById($seats, $seatId);
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardNotFoundException('Card table seat was not found');
        }

        return $seat;
    }

    /**
     * Читает стол с блокировкой и стулья.
     *
     * @param int $tableId Стол.
     *
     * @return array{0: CardTableRecord, 1: array<int, CardTableSeatRecord>} Контекст.
     */
    private function lockTable(int $tableId): array
    {
        $table = $this->tables->getCurrentConditional($tableId);
        if (!$table instanceof CardTableRecord) {
            throw new CardNotFoundException('Card table was not found');
        }

        return [$table, $this->seats->findByTableId($tableId)];
    }

    /**
     * Требует допущенного к столу актора.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return void
     */
    private function assertMember(RequestActor $actor, CardTableRecord $table, array $seats): void
    {
        if ($this->rules->getRelation($table, $seats, $actor->getUserId()) === 'none') {
            throw new CardNotFoundException('Card table was not found');
        }
    }

    /**
     * Требует хоста.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableRecord $table Стол.
     *
     * @return void
     */
    private function assertHost(RequestActor $actor, CardTableRecord $table): void
    {
        if ($table->getHostId() !== $actor->getUserId()) {
            throw new CardTableDeniedException('Only host may manage table');
        }
    }

    /**
     * Условно обновляет версию/updated_at.
     *
     * @param int $tableId Стол.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return void
     */
    private function updateConditional(int $tableId, int $expectedVersion): void
    {
        $ok = $this->tables->updateConditional(
            $tableId,
            $expectedVersion,
            ['updated_at' => DateTime::now()],
        );
        if ($ok) {
            return;
        }

        $current = $this->tables->getCurrentConditional($tableId);
        throw new CardTableConflictException($expectedVersion, $current?->getVersion() ?? $expectedVersion + 1);
    }
}
