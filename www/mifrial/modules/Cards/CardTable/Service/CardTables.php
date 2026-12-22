<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Сценарий агрегирует порты и репозитории шага 4.

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestDeck;
use Mifrial\Cards\Card\Dto\ManifestDeckSection;
use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardTable\Dto\CardCounterNew;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableNew;
use Mifrial\Cards\CardTable\Dto\CardTablePage;
use Mifrial\Cards\CardTable\Dto\CardTableQuery;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Dto\CardTableSummary;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSetupRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Жизненный цикл карточного стола, материализация и снимки.
 */
final class CardTables implements ICardTables
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param CardTableSetupRepository $setup Сетап.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardTableRules $rules Правила.
     * @param CardTableSetupRules $setupRules Правила сетапа.
     * @param CardTableSnapshotReader $snapshotReader Читатель снимка.
     * @param ICardDecks $decks Деки.
     * @param CardTableShuffler $shuffler Перемешивание.
     * @param ITransactionRunner $transactionRunner Транзакции.
     * @param CardTableCommandMetaFactory $metaFactory Фабрика метаданных.
     * @param CardTableDeliveryRepository $delivery Outbox-строки доставки.
     * @param ICardDefinitions $definitions Определения карт.
     * @param CardCounterRepository $counters Счётчики стола.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly CardTableSetupRepository $setup,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardTableRules $rules,
        private readonly CardTableSetupRules $setupRules,
        private readonly CardTableSnapshotReader $snapshotReader,
        private readonly ICardDecks $decks,
        private readonly CardTableShuffler $shuffler,
        private readonly ITransactionRunner $transactionRunner,
        private readonly CardTableCommandMetaFactory $metaFactory,
        private readonly CardTableDeliveryRepository $delivery,
        private readonly ICardDefinitions $definitions,
        private readonly CardCounterRepository $counters,
    ) {
    }

    /**
     * Страница доступных актору столов.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableQuery $query Фильтр.
     *
     * @return CardTablePage Страница.
     */
    public function findPage(RequestActor $actor, CardTableQuery $query): CardTablePage
    {
        $tables = $this->tables->findAll();
        $seatGroups = $this->seats->findByTableIds(array_map(
            static fn (CardTableRecord $table): int => $table->getId(),
            $tables,
        ));
        $summaries = [];
        foreach ($tables as $table) {
            $summary = $this->buildSummary($actor, $table, $seatGroups[$table->getId()] ?? [], $query);
            if ($summary instanceof CardTableSummary) {
                $summaries[] = $summary;
            }
        }

        usort($summaries, [$this, 'compareSummaries']);
        $total = count($summaries);
        $items = array_slice($summaries, $query->offset, $query->limit);

        return new CardTablePage($items, $total);
    }

    /**
     * Снимок стола под актора.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableSnapshot Снимок.
     */
    public function getSnapshot(RequestActor $actor, int $tableId, ?int $seatId = null): CardTableSnapshot
    {
        return $this->snapshotReader->read($actor, $tableId, $seatId);
    }

    /**
     * Создаёт стол с хостом на стуле 1.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableNew $new Поля.
     *
     * @return int Id.
     */
    public function createTable(RequestActor $actor, CardTableNew $new): int
    {
        $record = $this->rules->resolveActiveRuleset($new->getRuleset(), $new->getMode());
        $name = $this->rules->normalizeName($new->getName());
        $hotSeat = $new->isHotSeat();
        $seats = $this->rules->parseSeats($new->getSeats(), $actor->getUserId(), $hotSeat);

        return (int) $this->transactionRunner->run(function () use (
            $actor,
            $record,
            $new,
            $name,
            $seats,
            $hotSeat,
        ): int {
            $tableId = $this->tables->add(
                $actor->getUserId(),
                $record->getCode(),
                trim($new->getMode()),
                $name,
                $hotSeat,
            );
            $rows = [];
            foreach ($seats as $index => $seat) {
                $rows[] = [
                    'table_id' => $tableId,
                    'position' => $index + 1,
                    'user_id' => $index === 0 ? $actor->getUserId() : null,
                    'reserved_user_id' => $hotSeat || $index === 0 ? null : $seat['reservedUserId'],
                    'deck_id' => null,
                ];
            }

            $this->seats->addMany($rows);
            $this->delivery->add($tableId, 1, [['type' => 'table', 'id' => $tableId]]);

            return $tableId;
        });
    }

    /**
     * Переименовывает стол.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param string $name Название.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function updateTable(
        RequestActor $actor,
        int $tableId,
        string $name,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $this->transactionRunner->run(function () use ($actor, $tableId, $name, $expectedVersion): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $normalized = $this->rules->normalizeName($name);
            $this->rules->assertVersion($table, $expectedVersion);
            $this->updateConditional($tableId, $expectedVersion, [
                'name' => $normalized,
                'updated_at' => DateTime::now(),
            ]);
            $this->delivery->add($tableId, $expectedVersion + 1, [['type' => 'table', 'id' => $tableId]]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.update',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
        );
    }

    /**
     * Физически удаляет стол в подготовке.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function deleteTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta
    {
        $chatId = null;
        $name = '';
        $this->transactionRunner->run(function () use (
            $actor,
            $tableId,
            $expectedVersion,
            &$chatId,
            &$name,
        ): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $this->rules->assertVersion($table, $expectedVersion);
            $chatId = $table->getChatId();
            $name = $table->getName();
            $this->tables->delete($tableId);
        });

        return $this->metaFactory->forDeletedTable($actor, $tableId, $expectedVersion, $chatId, $name);
    }

    /**
     * Занимает стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function joinTable(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        int $expectedVersion,
    ): CardTableCommandMeta {
        $position = 0;
        $this->transactionRunner->run(function () use ($actor, $tableId, $seatId, $expectedVersion, &$position): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            if ($table->isHotSeat()) {
                throw new CardTableDeniedException('Hot-seat table cannot be joined', null, ['field' => 'seatId']);
            }

            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $target = $this->rules->getSeatById($seats, $seatId);
            if (!$target instanceof CardTableSeatRecord) {
                throw new CardInvalidException('Card table seat was not found', null, ['field' => 'seatId']);
            }

            $this->assertCanJoin($actor, $table, $seats, $target);
            $this->rules->assertVersion($table, $expectedVersion);
            $position = $target->getPosition();
            $this->seats->update($seatId, ['user_id' => $actor->getUserId()]);
            $this->updateConditional($tableId, $expectedVersion, ['updated_at' => DateTime::now()]);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seatId],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.join',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null, 'details' => ['position' => $position]],
        );
    }

    /**
     * Освобождает свой не-хост стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function leaveTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta
    {
        $position = 0;
        $this->transactionRunner->run(function () use ($actor, $tableId, $expectedVersion, &$position): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            if ($table->getHostId() === $actor->getUserId()) {
                throw new CardTableDeniedException('Host cannot leave table');
            }

            $seat = $this->rules->getSeatByUser($seats, $actor->getUserId());
            if (!$seat instanceof CardTableSeatRecord) {
                throw new CardTableDeniedException('Actor does not occupy a seat');
            }

            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $this->rules->assertVersion($table, $expectedVersion);
            $position = $seat->getPosition();
            $this->seats->update($seat->getId(), ['user_id' => null, 'deck_id' => null]);
            $this->setup->deleteByScope($tableId, 'seat:' . $seat->getId());
            $this->updateConditional($tableId, $expectedVersion, ['updated_at' => DateTime::now()]);
            $this->delivery->add($tableId, $expectedVersion + 1, [
                ['type' => 'table', 'id' => $tableId],
                ['type' => 'seat', 'id' => $seat->getId()],
            ]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.leave',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null, 'details' => ['position' => $position]],
        );
    }

    /**
     * Запускает стол и материализует зоны/экземпляры.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param bool $randomTurnOrder Случайный порядок хода.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function startTable(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        bool $randomTurnOrder = false,
    ): CardTableCommandMeta {
        $this->transactionRunner->run(function () use ($actor, $tableId, $expectedVersion, $randomTurnOrder): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::PREPARING);
            $manifest = $this->setupRules->requireActiveTableManifest($table);
            $choices = $this->setup->findByTableId($tableId);
            $this->setupRules->validateStart($table, $manifest['record'], $manifest['mode'], $seats, $choices);
            $deckData = $this->collectDeckData($table, $seats, $manifest['mode']);
            $this->setupRules->validateDrawCounts($manifest['mode'], $deckData['deck']);
            $this->rules->assertVersion($table, $expectedVersion);
            $created = $this->materialize(
                $table,
                $seats,
                $manifest['mode'],
                $choices,
                $deckData['deck'],
                $deckData['sections'],
            );
            $this->setup->deleteByTableId($tableId);
            $turnSeatId = $this->rules->getHostSeat($seats)?->getId();
            if ($randomTurnOrder) {
                $turnSeatId = $this->shuffleTurnOrder($table, $seats) ?? $turnSeatId;
            }

            $this->updateConditional($tableId, $expectedVersion, [
                'status' => TableStatus::RUNNING->value,
                'turn_seat_id' => $turnSeatId,
                'round' => 1,
                'updated_at' => DateTime::now(),
            ]);
            $this->delivery->add($tableId, $expectedVersion + 1, $this->startKeys($tableId, $seats, $created));
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.start',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
        );
    }

    /**
     * Перемешивает порядок хода занятых стульев и возвращает первый.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return int|null Id стула, который ходит первым.
     */
    private function shuffleTurnOrder(CardTableRecord $table, array $seats): ?int
    {
        $order = array_values(array_filter(
            $seats,
            fn (CardTableSeatRecord $seat): bool => $this->rules->isSeatOccupied($table, $seat),
        ));
        if ($order === []) {
            return null;
        }

        for ($index = count($order) - 1; $index > 0; $index--) {
            $swap = random_int(0, $index);
            [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
        }

        foreach ($order as $index => $seat) {
            $this->seats->update($seat->getId(), ['turn_order' => $index + 1]);
        }

        return $order[0]->getId();
    }

    /**
     * Завершает идущий стол.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function finishTable(RequestActor $actor, int $tableId, int $expectedVersion): CardTableCommandMeta
    {
        $this->transactionRunner->run(function () use ($actor, $tableId, $expectedVersion): void {
            [$table, $seats] = $this->lockTable($tableId);
            $this->assertMember($actor, $table, $seats);
            $this->assertHost($actor, $table);
            $this->rules->assertStatus($table, TableStatus::RUNNING);
            $this->rules->assertVersion($table, $expectedVersion);
            $this->updateConditional($tableId, $expectedVersion, [
                'status' => TableStatus::FINISHED->value,
                'updated_at' => DateTime::now(),
            ]);
            $this->delivery->add($tableId, $expectedVersion + 1, [['type' => 'table', 'id' => $tableId]]);
        });
        return $this->metaFactory->forCommand(
            $actor,
            'cardTable.finish',
            $tableId,
            $expectedVersion + 1,
            ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
        );
    }

    /**
     * Собирает сводку стола для списка или null.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CardTableQuery $query Фильтр.
     *
     * @return CardTableSummary|null Сводка.
     */
    private function buildSummary(
        RequestActor $actor,
        CardTableRecord $table,
        array $seats,
        CardTableQuery $query,
    ): ?CardTableSummary {
        if ($table->getStatus() === TableStatus::FINISHED && !$query->includeFinished) {
            return null;
        }

        $relation = $this->rules->getRelation($table, $seats, $actor->getUserId());
        if ($relation === 'none') {
            return null;
        }

        $mySeat = null;
        if ($table->isHotSeat()) {
            $mySeat = $relation === 'host' ? $this->rules->getHostSeat($seats) : null;
        } elseif ($relation === 'host' || $relation === 'seat') {
            $mySeat = $this->rules->getSeatByUser($seats, $actor->getUserId());
        }

        $occupied = 0;
        $free = 0;
        foreach ($seats as $seat) {
            if ($this->rules->isSeatOccupied($table, $seat)) {
                $occupied++;
            } elseif ($seat->getReservedUserId() === null) {
                $free++;
            }
        }

        return new CardTableSummary(
            $table->getId(),
            $table->getHostId(),
            $table->getRuleset(),
            $table->getMode(),
            $table->getName(),
            $table->getStatus()->value,
            $table->getVersion(),
            count($seats),
            $occupied,
            $free,
            $mySeat?->getId(),
            $relation,
            $table->getCreatedAt()->toUnix(),
            $table->getUpdatedAt()->toUnix(),
            $table->isHotSeat(),
        );
    }

    /**
     * Сравнивает сводки: мои раньше открытых, затем updatedAt DESC, id DESC.
     *
     * @param CardTableSummary $left Левая.
     * @param CardTableSummary $right Правая.
     *
     * @return int Знак сравнения.
     */
    private function compareSummaries(CardTableSummary $left, CardTableSummary $right): int
    {
        $leftOpen = $left->getRelation() === 'open' ? 1 : 0;
        $rightOpen = $right->getRelation() === 'open' ? 1 : 0;

        return [$leftOpen, -$left->getUpdatedAt(), -$left->getId()]
            <=> [$rightOpen, -$right->getUpdatedAt(), -$right->getId()];
    }

    /**
     * Читает стол с блокировкой и его стулья.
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
     * Требует, что актор допущен к столу (участник/open/reserved).
     *
     * @param RequestActor $actor Актор.
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return void
     */
    private function assertMember(RequestActor $actor, CardTableRecord $table, array $seats): void
    {
        $relation = $this->rules->getRelation($table, $seats, $actor->getUserId());
        if ($relation === 'none') {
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
     * Проверяет возможность занять стул.
     *
     * @param RequestActor $actor Актор.
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CardTableSeatRecord $target Целевой стул.
     *
     * @return void
     */
    private function assertCanJoin(
        RequestActor $actor,
        CardTableRecord $table,
        array $seats,
        CardTableSeatRecord $target,
    ): void {
        if ($this->rules->getSeatByUser($seats, $actor->getUserId()) instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Actor already occupies a seat', null, ['field' => 'seatId']);
        }

        $reservedSeat = $this->findReservedSeat($seats, $actor->getUserId());
        if ($reservedSeat instanceof CardTableSeatRecord) {
            if ($reservedSeat->getId() !== $target->getId() || $target->getUserId() !== null) {
                throw new CardTableDeniedException('Seat is not actor reserved seat', null, ['field' => 'seatId']);
            }

            return;
        }

        if ($target->getUserId() !== null || $target->getReservedUserId() !== null) {
            throw new CardTableDeniedException('Seat is occupied or reserved', null, ['field' => 'seatId']);
        }

        if ($table->getStatus() !== TableStatus::PREPARING) {
            throw new CardInvalidException('Card table status does not permit operation', null, ['field' => 'status']);
        }
    }

    /**
     * Находит зарезервированный стул пользователя.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $userId Пользователь.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    private function findReservedSeat(array $seats, int $userId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getReservedUserId() === $userId && $seat->getUserId() === null) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Условно обновляет строку стола или бросает конфликт.
     *
     * @param int $tableId Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    private function updateConditional(int $tableId, int $expectedVersion, array $values): void
    {
        if ($this->tables->updateConditional($tableId, $expectedVersion, $values)) {
            return;
        }

        $current = $this->tables->getCurrentConditional($tableId);
        $actual = $current?->getVersion() ?? $expectedVersion + 1;
        throw new CardTableConflictException($expectedVersion, $actual);
    }

    /**
     * Ключи outbox старта: стол, все стулья, созданные зоны и экземпляры.
     *
     * @param int $tableId Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param array{zoneIds: array<int, int>, instanceIds: array<int, int>} $created Созданные id.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function startKeys(int $tableId, array $seats, array $created): array
    {
        $keys = [['type' => 'table', 'id' => $tableId]];
        foreach ($seats as $seat) {
            $keys[] = ['type' => 'seat', 'id' => $seat->getId()];
        }

        foreach ($created['zoneIds'] as $zoneId) {
            $keys[] = ['type' => 'zone', 'id' => $zoneId];
        }

        foreach ($created['instanceIds'] as $instanceId) {
            $keys[] = ['type' => 'card', 'id' => $instanceId];
        }

        return $keys;
    }

    /**
     * Собирает определения колоды для зоны колоды/добора и секции других зон.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param ManifestMode $mode Режим.
     *
     * @return array{deck: array<int, array<int, int>>,
     *     sections: array<int, array<int, array{section: ManifestDeckSection, definitionIds: array<int, int>}>>} Данные.
     */
    private function collectDeckData(CardTableRecord $table, array $seats, ManifestMode $mode): array
    {
        $plan = $this->setupRules->getDeckPlan($mode);
        $deckConfig = $mode->getDeck();
        if (!$plan['hasSource'] && !$deckConfig instanceof ManifestDeck) {
            return ['deck' => [], 'sections' => []];
        }

        $deckZoneCode = $plan['deckZone']?->getCode();
        $result = ['deck' => [], 'sections' => []];
        foreach ($seats as $seat) {
            if (!$this->rules->isSeatOccupied($table, $seat) || $seat->getDeckId() === null) {
                continue;
            }

            $entries = $this->decks->findDeckEntries($seat->getDeckId());
            if (!$deckConfig instanceof ManifestDeck) {
                $result['deck'][$seat->getId()] = $this->expandEntryIds($entries);

                continue;
            }

            $bySection = [];
            foreach ($entries as $entry) {
                $code = $entry->getSectionCode();
                if ($code === null) {
                    throw new CardInvalidException('Card deck section is invalid', null, ['field' => 'deckId']);
                }

                $bySection[$code][] = $entry;
            }

            $known = [];
            $deckIds = [];
            foreach ($deckConfig->getSections() as $section) {
                $known[$section->getCode()] = true;
                $sectionIds = $this->expandEntryIds($bySection[$section->getCode()] ?? []);
                if ($section->isShuffle()) {
                    $sectionIds = $this->shuffler->shuffle($sectionIds);
                }

                if ($deckZoneCode !== null && $section->getTargetZone() === $deckZoneCode) {
                    $deckIds = array_merge($deckIds, $sectionIds);
                } elseif ($sectionIds !== []) {
                    $result['sections'][$seat->getId()][] = [
                        'section' => $section,
                        'definitionIds' => $sectionIds,
                    ];
                }
            }

            foreach (array_keys($bySection) as $code) {
                if (!isset($known[$code])) {
                    throw new CardInvalidException('Card deck section is invalid', null, ['field' => 'deckId']);
                }
            }

            $result['deck'][$seat->getId()] = $deckIds;
        }

        return $result;
    }

    /**
     * Разворачивает записи состава в плоский список определений.
     *
     * @param array<int, CardDeckEntryRecord> $entries Записи.
     *
     * @return array<int, int> Id определений.
     */
    private function expandEntryIds(array $entries): array
    {
        $ids = [];
        foreach ($entries as $entry) {
            for ($index = 0; $index < $entry->getCount(); $index++) {
                $ids[] = $entry->getDefinitionId();
            }
        }

        return $ids;
    }

    /**
     * Материализует зоны и экземпляры стола.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param ManifestMode $mode Режим.
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     * @param array<int, array<int, int>> $deckDefinitions Деки.
     * @param array<int, array<int, array{section: ManifestDeckSection, definitionIds: array<int, int>}>> $seatSections Секции.
     *
     * @return array{zoneIds: array<int, int>, instanceIds: array<int, int>} Созданные id.
     */
    private function materialize(
        CardTableRecord $table,
        array $seats,
        ManifestMode $mode,
        array $choices,
        array $deckDefinitions,
        array $seatSections,
    ): array {
        $createdZones = $this->createZones($table, $seats, $mode);
        $zoneMap = $createdZones['map'];
        $definitions = $this->loadStartDefinitions($deckDefinitions, $seatSections, $choices);
        $bundleCache = [];
        $placements = [];
        $nextPositions = [];
        $plan = $this->setupRules->getDeckPlan($mode);
        foreach ($seats as $seat) {
            if (!$this->rules->isSeatOccupied($table, $seat)) {
                continue;
            }

            $this->appendSeatDeckPlacements(
                $placements,
                $nextPositions,
                $seat,
                $zoneMap,
                $plan,
                $deckDefinitions,
            );
            foreach ($seatSections[$seat->getId()] ?? [] as $sectionData) {
                $section = $sectionData['section'];
                $zone = $this->findZone($mode, $section->getTargetZone());
                $zoneId = $zoneMap['seat:' . $seat->getId() . '|' . $section->getTargetZone()] ?? null;
                if ($zone === null || !is_int($zoneId)) {
                    throw new CardInvalidException('Card deck section zone is missing');
                }

                $faceUp = $section->getFaceUp() ?? $this->defaultFaceUp($zone);
                foreach ($sectionData['definitionIds'] as $definitionId) {
                    $this->queueWithBundle(
                        $placements,
                        $nextPositions,
                        $zoneId,
                        $definitionId,
                        $seat->getId(),
                        $seat->getId(),
                        $faceUp,
                        $zone,
                        $definitions,
                        $bundleCache,
                    );
                }
            }

            $this->appendManualSeatPlacements(
                $placements,
                $nextPositions,
                $seat,
                $mode,
                $zoneMap,
                $choices,
                $definitions,
                $bundleCache,
            );
        }

        $this->appendManualTablePlacements(
            $placements,
            $nextPositions,
            $mode,
            $zoneMap,
            $choices,
            $definitions,
            $bundleCache,
        );
        $rows = [];
        foreach ($placements as $placement) {
            $rows[] = $this->instanceRow(
                $placement['zoneId'],
                $placement['definitionId'],
                $placement['ownerSeatId'],
                $placement['controllerSeatId'],
                $placement['faceUp'],
                $placement['position'],
            );
        }

        $instanceIds = $rows === [] ? [] : $this->instances->addMany($rows);
        foreach ($placements as $index => $placement) {
            $instanceId = $instanceIds[$index] ?? null;
            if (!is_int($instanceId) || !$placement['applyCounters']) {
                continue;
            }

            $definition = $definitions[$placement['definitionId']] ?? null;
            if (!$definition instanceof CardDefinitionRecord) {
                continue;
            }

            foreach ($definition->getStartingCounters() as $counter) {
                $this->counters->add(CardCounterNew::fromNormalized([
                    'tableId' => $table->getId(),
                    'targetType' => CounterTargetType::CARD,
                    'targetId' => $instanceId,
                    'type' => $counter['type'],
                    'count' => $counter['count'],
                ]));
            }
        }

        return ['zoneIds' => $createdZones['ids'], 'instanceIds' => $instanceIds];
    }

    /**
     * Загружает определения стартовых карт и комплектов.
     *
     * @param array<int, array<int, int>> $deckDefinitions Деки.
     * @param array<int, array<int, array{section: ManifestDeckSection, definitionIds: array<int, int>}>> $seatSections Секции.
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     *
     * @return array<int, CardDefinitionRecord> Определения по id.
     */
    private function loadStartDefinitions(
        array $deckDefinitions,
        array $seatSections,
        array $choices,
    ): array {
        $ids = [];
        foreach ($deckDefinitions as $list) {
            foreach ($list as $id) {
                $ids[$id] = $id;
            }
        }

        foreach ($seatSections as $sections) {
            foreach ($sections as $sectionData) {
                foreach ($sectionData['definitionIds'] as $id) {
                    $ids[$id] = $id;
                }
            }
        }

        foreach ($choices as $choice) {
            $id = $choice->getDefinitionId();
            $ids[$id] = $id;
        }

        if ($ids === []) {
            return [];
        }

        $definitions = $this->definitions->findByIds(array_values($ids), true);
        $childIds = [];
        foreach ($definitions as $definition) {
            foreach ($definition->getStartingCards() as $entry) {
                $childIds[$entry['definitionId']] = true;
            }
        }

        if ($childIds !== []) {
            $active = $this->definitions->findByIds(array_keys($childIds), false);
            foreach ($active as $id => $definition) {
                if (!isset($definitions[$id])) {
                    $definitions[$id] = $definition;
                }
            }
        }

        return $definitions;
    }

    /**
     * Создаёт материализованные зоны и возвращает карту id.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param ManifestMode $mode Режим.
     *
     * @return array{map: array<string, int>, ids: array<int, int>} Карта id и список id.
     */
    private function createZones(CardTableRecord $table, array $seats, ManifestMode $mode): array
    {
        $zoneRows = [];
        $keys = [];
        foreach ($mode->getZones() as $index => $zone) {
            if (!$zone->isActive()) {
                continue;
            }

            if ($zone->getScope() === ZoneScope::TABLE) {
                $keys[] = ['scopeKey' => 'table', 'code' => $zone->getCode()];
                $zoneRows[] = [
                    'table_id' => $table->getId(),
                    'seat_id' => null,
                    'scope_key' => 'table',
                    'code' => $zone->getCode(),
                    'position' => $index,
                ];
                continue;
            }

            foreach ($seats as $seat) {
                if (!$this->rules->isSeatOccupied($table, $seat)) {
                    continue;
                }

                $scopeKey = 'seat:' . $seat->getId();
                $keys[] = ['scopeKey' => $scopeKey, 'code' => $zone->getCode()];
                $zoneRows[] = [
                    'table_id' => $table->getId(),
                    'seat_id' => $seat->getId(),
                    'scope_key' => $scopeKey,
                    'code' => $zone->getCode(),
                    'position' => $index,
                ];
            }
        }

        $ids = $zoneRows === [] ? [] : $this->zones->addMany($zoneRows);
        $map = [];
        foreach ($ids as $offset => $id) {
            $key = $keys[$offset] ?? null;
            if (is_array($key)) {
                $map[$key['scopeKey'] . '|' . $key['code']] = $id;
            }
        }

        return ['map' => $map, 'ids' => array_values($ids)];
    }

    /**
     * Добавляет размещения колоды и drawFromDeck для стула.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param CardTableSeatRecord $seat Стул.
     * @param array<string, int> $zoneMap Зоны.
     * @param array{hasSource: bool, deckZone: ManifestZone|null, drawZones: array<int, ManifestZone>} $plan План.
     * @param array<int, array<int, int>> $deckDefinitions Деки.
     *
     * @return void
     */
    private function appendSeatDeckPlacements(
        array &$placements,
        array &$nextPositions,
        CardTableSeatRecord $seat,
        array $zoneMap,
        array $plan,
        array $deckDefinitions,
    ): void {
        $deckZone = $plan['deckZone'];
        if (!$plan['hasSource'] || !$deckZone instanceof ManifestZone) {
            return;
        }

        $definitions = $deckDefinitions[$seat->getId()] ?? [];
        if ($deckZone->getStarting()->getShuffle() === true) {
            $definitions = $this->shuffler->shuffle($definitions);
        }

        $deckZoneId = $zoneMap['seat:' . $seat->getId() . '|' . $deckZone->getCode()] ?? null;
        if (!is_int($deckZoneId)) {
            throw new CardInvalidException('Card deck zone is missing');
        }

        $remaining = array_values($definitions);
        foreach ($plan['drawZones'] as $drawZone) {
            $count = $drawZone->getStarting()->getCount() ?? 0;
            $targetId = $zoneMap['seat:' . $seat->getId() . '|' . $drawZone->getCode()] ?? null;
            if (!is_int($targetId)) {
                throw new CardInvalidException('Card draw zone is missing');
            }

            for ($index = 0; $index < $count; $index++) {
                $definitionId = array_shift($remaining);
                if (!is_int($definitionId)) {
                    throw new CardInvalidException('Card deck has not enough cards', null, ['field' => 'deck']);
                }

                $this->queuePlacement(
                    $placements,
                    $nextPositions,
                    $targetId,
                    $definitionId,
                    $seat->getId(),
                    $seat->getId(),
                    false,
                    false,
                );
            }
        }

        foreach ($remaining as $definitionId) {
            $this->queuePlacement(
                $placements,
                $nextPositions,
                $deckZoneId,
                $definitionId,
                $seat->getId(),
                $seat->getId(),
                false,
                false,
            );
        }
    }

    /**
     * Добавляет размещения ручных зон стула.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param CardTableSeatRecord $seat Стул.
     * @param ManifestMode $mode Режим.
     * @param array<string, int> $zoneMap Зоны.
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardDefinitionRecord> $bundleCache Кэш активных карт комплектов.
     *
     * @return void
     */
    private function appendManualSeatPlacements(
        array &$placements,
        array &$nextPositions,
        CardTableSeatRecord $seat,
        ManifestMode $mode,
        array $zoneMap,
        array $choices,
        array &$definitions,
        array &$bundleCache,
    ): void {
        foreach ($mode->getZones() as $zone) {
            if (!$this->isActiveManual($zone, ZoneScope::SEAT)) {
                continue;
            }

            $zoneChoiceRows = $this->choicesFor($choices, $seat->getId(), $zone->getCode());
            $zoneId = $zoneMap['seat:' . $seat->getId() . '|' . $zone->getCode()] ?? null;
            if (!is_int($zoneId)) {
                continue;
            }

            $this->appendChoicePlacements(
                $placements,
                $nextPositions,
                $zoneId,
                $zoneChoiceRows,
                $zone,
                $seat->getId(),
                $definitions,
                $bundleCache,
            );
        }
    }

    /**
     * Добавляет размещения ручных табличных зон.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param ManifestMode $mode Режим.
     * @param array<string, int> $zoneMap Зоны.
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardDefinitionRecord> $bundleCache Кэш активных карт комплектов.
     *
     * @return void
     */
    private function appendManualTablePlacements(
        array &$placements,
        array &$nextPositions,
        ManifestMode $mode,
        array $zoneMap,
        array $choices,
        array &$definitions,
        array &$bundleCache,
    ): void {
        foreach ($mode->getZones() as $zone) {
            if (!$this->isActiveManual($zone, ZoneScope::TABLE)) {
                continue;
            }

            $zoneChoiceRows = $this->choicesFor($choices, null, $zone->getCode());
            $zoneId = $zoneMap['table|' . $zone->getCode()] ?? null;
            if (!is_int($zoneId)) {
                continue;
            }

            $this->appendChoicePlacements(
                $placements,
                $nextPositions,
                $zoneId,
                $zoneChoiceRows,
                $zone,
                null,
                $definitions,
                $bundleCache,
            );
        }
    }

    /**
     * Добавляет размещения выбранных карт зоны.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param int $zoneId Зона.
     * @param array<int, TableSetupChoiceRecord> $choiceRows Выборы.
     * @param ManifestZone $zone Объявление зоны.
     * @param int|null $seatId Стул или null.
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardDefinitionRecord> $bundleCache Кэш активных карт комплектов.
     *
     * @return void
     */
    private function appendChoicePlacements(
        array &$placements,
        array &$nextPositions,
        int $zoneId,
        array $choiceRows,
        ManifestZone $zone,
        ?int $seatId,
        array &$definitions,
        array &$bundleCache,
    ): void {
        usort(
            $choiceRows,
            static fn (TableSetupChoiceRecord $a, TableSetupChoiceRecord $b): int => $a->getPosition()
                <=> $b->getPosition(),
        );
        $faceUp = $this->defaultFaceUp($zone);
        foreach ($choiceRows as $row) {
            $this->queueWithBundle(
                $placements,
                $nextPositions,
                $zoneId,
                $row->getDefinitionId(),
                $seatId,
                $seatId,
                $faceUp,
                $zone,
                $definitions,
                $bundleCache,
            );
        }
    }

    /**
     * Добавляет карту и её стартовый комплект в одну зону.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param int $zoneId Зона.
     * @param int $definitionId Определение.
     * @param int|null $ownerSeatId Владелец.
     * @param int|null $controllerSeatId Контроллер.
     * @param bool $faceUp Лицом вверх.
     * @param ManifestZone $zone Зона.
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardDefinitionRecord> $bundleCache Кэш активных карт комплектов.
     *
     * @return void
     */
    private function queueWithBundle(
        array &$placements,
        array &$nextPositions,
        int $zoneId,
        int $definitionId,
        ?int $ownerSeatId,
        ?int $controllerSeatId,
        bool $faceUp,
        ManifestZone $zone,
        array &$definitions,
        array &$bundleCache,
    ): void {
        $startingZone = $zone->getKind() !== ZoneKind::DECK && $zone->getKind() !== ZoneKind::HAND;
        $this->queuePlacement(
            $placements,
            $nextPositions,
            $zoneId,
            $definitionId,
            $ownerSeatId,
            $controllerSeatId,
            $faceUp,
            $startingZone,
        );
        if (!$startingZone) {
            return;
        }

        $host = $definitions[$definitionId] ?? null;
        if (!$host instanceof CardDefinitionRecord) {
            throw new CardInvalidException('Card definition is unavailable', null, ['field' => 'startingCards']);
        }

        foreach ($host->getStartingCards() as $entry) {
            $childId = $entry['definitionId'];
            if (!isset($bundleCache[$childId])) {
                $active = $this->definitions->findByIds([$childId], false);
                $child = $active[$childId] ?? null;
                if (!$child instanceof CardDefinitionRecord) {
                    throw new CardInvalidException(
                        'Card starting card is unavailable',
                        null,
                        ['field' => 'startingCards'],
                    );
                }

                $bundleCache[$childId] = $child;
                $definitions[$childId] = $child;
            }

            for ($index = 0; $index < $entry['count']; $index++) {
                $this->queuePlacement(
                    $placements,
                    $nextPositions,
                    $zoneId,
                    $childId,
                    $ownerSeatId,
                    $controllerSeatId,
                    $faceUp,
                    true,
                );
            }
        }
    }

    /**
     * Добавляет одно размещение в очередь.
     *
     * @param array<int, array<string, mixed>> $placements Размещения.
     * @param array<int, int> $nextPositions Следующие позиции зон.
     * @param int $zoneId Зона.
     * @param int $definitionId Определение.
     * @param int|null $ownerSeatId Владелец.
     * @param int|null $controllerSeatId Контроллер.
     * @param bool $faceUp Лицом вверх.
     * @param bool $applyCounters Накладывать стартовые жетоны.
     *
     * @return void
     */
    private function queuePlacement(
        array &$placements,
        array &$nextPositions,
        int $zoneId,
        int $definitionId,
        ?int $ownerSeatId,
        ?int $controllerSeatId,
        bool $faceUp,
        bool $applyCounters,
    ): void {
        $position = $nextPositions[$zoneId] ?? 0;
        $nextPositions[$zoneId] = $position + 1;
        $placements[] = [
            'zoneId' => $zoneId,
            'definitionId' => $definitionId,
            'ownerSeatId' => $ownerSeatId,
            'controllerSeatId' => $controllerSeatId,
            'faceUp' => $faceUp,
            'applyCounters' => $applyCounters,
            'position' => $position,
        ];
    }

    /**
     * Лицом вверх по умолчанию для зоны.
     *
     * @param ManifestZone $zone Зона.
     *
     * @return bool Признак.
     */
    private function defaultFaceUp(ManifestZone $zone): bool
    {
        return $zone->getKind() !== ZoneKind::DECK && $zone->getKind() !== ZoneKind::HAND;
    }

    /**
     * Строка экземпляра карты.
     *
     * @param int $zoneId Зона.
     * @param int $definitionId Определение.
     * @param int|null $ownerSeatId Владелец.
     * @param int|null $controllerSeatId Контроллер.
     * @param bool $faceUp Лицом вверх.
     * @param int $position Позиция.
     *
     * @return array<string, mixed> Строка.
     */
    private function instanceRow(
        int $zoneId,
        int $definitionId,
        ?int $ownerSeatId,
        ?int $controllerSeatId,
        bool $faceUp,
        int $position,
    ): array {
        return [
            'zone_id' => $zoneId,
            'definition_id' => $definitionId,
            'source_instance_id' => null,
            'owner_seat_id' => $ownerSeatId,
            'controller_seat_id' => $controllerSeatId,
            'face_up' => $faceUp,
            'rotated' => false,
            'is_token' => false,
            'position' => $position,
        ];
    }

    /**
     * Активная manual-зона scope.
     *
     * @param ManifestZone $zone Зона.
     * @param ZoneScope $scope Область.
     *
     * @return bool Признак.
     */
    private function isActiveManual(ManifestZone $zone, ZoneScope $scope): bool
    {
        return $zone->isActive() && $zone->getScope() === $scope
            && $zone->getStarting()->getSource() === StartingSource::MANUAL;
    }

    /**
     * Выборы конкретной зоны и стула/таблицы.
     *
     * @param array<int, TableSetupChoiceRecord> $choices Все выборы.
     * @param int|null $seatId Стул или null.
     * @param string $zoneCode Код зоны.
     *
     * @return array<int, TableSetupChoiceRecord> Выборы зоны.
     */
    private function choicesFor(array $choices, ?int $seatId, string $zoneCode): array
    {
        $scopeKey = $seatId === null ? 'table' : 'seat:' . $seatId;

        return array_values(array_filter(
            $choices,
            static fn (TableSetupChoiceRecord $row): bool => $row->getScopeKey() === $scopeKey
                && $row->getZoneCode() === $zoneCode
                && $row->getSeatId() === $seatId,
        ));
    }

    /**
     * Находит зону режима по коду.
     *
     * @param ManifestMode $mode Режим.
     * @param string $code Код.
     *
     * @return ManifestZone|null Зона или null.
     */
    private function findZone(ManifestMode $mode, string $code): ?ManifestZone
    {
        foreach ($mode->getZones() as $zone) {
            if ($zone->getCode() === $code) {
                return $zone;
            }
        }

        return null;
    }
}
