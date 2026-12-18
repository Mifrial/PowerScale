<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardCounterNew;
use Mifrial\Cards\CardTable\Dto\CardCounterPatch;
use Mifrial\Cards\CardTable\Dto\CardCounterRecord;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Сценарии счётчиков на карту, стул, зону и стол.
 */
final class CardTableCounters implements ICardTableCounters
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardCounterRepository $counters Счётчики.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardCounterRepository $counters,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
    ) {
    }

    /**
     * Устанавливает счётчик.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип.
     * @param mixed $count Число.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        mixed $count,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.setCounter',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $targetType,
                $targetId,
                $type,
                $count,
            ): array {
                $seat = $this->requireSeat($seat);
                $parsedType = $this->parseTargetType($targetType);
                $normalizedTargetId = $this->toolRules->normalizeTargetId($parsedType, $targetId, $table->getId());
                $normalizedCount = $this->toolRules->normalizeCounterCount($count);
                $manifestRecord = $this->rules->getManifestRecord($table->getRuleset());
                $normalizedType = $this->toolRules->normalizeCounterType($manifestRecord, $type);
                $target = $this->resolveTarget($table, $seat, $seats, $parsedType, $normalizedTargetId);
                $this->rules->assertVersion($table, $expected);
                $existing = $this->counters->getByTargetAndType(
                    $table->getId(),
                    $parsedType,
                    $normalizedTargetId,
                    $normalizedType,
                );
                if ($existing instanceof CardCounterRecord) {
                    $this->counters->update($existing->getId(), CardCounterPatch::forCount($normalizedCount));
                } else {
                    $this->counters->add(CardCounterNew::fromNormalized([
                        'tableId' => $table->getId(),
                        'targetType' => $parsedType,
                        'targetId' => $normalizedTargetId,
                        'type' => $normalizedType,
                        'count' => $normalizedCount,
                    ]));
                }

                return [
                    'metaDraft' => $this->metaDraft($target, 1, [
                        'targetType' => $parsedType->value,
                        'type' => $normalizedType,
                        'count' => $normalizedCount,
                    ]),
                    'tableValues' => [],
                    'keys' => $target['keys'],
                ];
            },
            $seatId,
        );
    }

    /**
     * Меняет счётчик на дельту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип.
     * @param mixed $delta Дельта.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function adjustCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        mixed $delta,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.adjustCounter',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $targetType,
                $targetId,
                $type,
                $delta,
            ): array {
                $seat = $this->requireSeat($seat);
                $parsedType = $this->parseTargetType($targetType);
                $normalizedTargetId = $this->toolRules->normalizeTargetId($parsedType, $targetId, $table->getId());
                $normalizedDelta = $this->toolRules->normalizeCounterDelta($delta);
                $manifestRecord = $this->rules->getManifestRecord($table->getRuleset());
                $normalizedType = $this->toolRules->normalizeCounterType($manifestRecord, $type);
                $target = $this->resolveTarget($table, $seat, $seats, $parsedType, $normalizedTargetId);
                $this->rules->assertVersion($table, $expected);
                $existing = $this->counters->getByTargetAndType(
                    $table->getId(),
                    $parsedType,
                    $normalizedTargetId,
                    $normalizedType,
                );
                $current = $existing instanceof CardCounterRecord ? $existing->getCount() : 0;
                $next = $current + $normalizedDelta;
                if (
                    $next < 0
                    || $next > CardTableLimits::MAX_COUNTER_COUNT
                ) {
                    throw new CardInvalidException('Card counter count is invalid', null, ['field' => 'count']);
                }

                $affected = 0;
                if ($existing instanceof CardCounterRecord) {
                    $this->counters->update($existing->getId(), CardCounterPatch::forCount($next));
                    $affected = 1;
                } elseif ($normalizedDelta !== 0) {
                    $this->counters->add(CardCounterNew::fromNormalized([
                        'tableId' => $table->getId(),
                        'targetType' => $parsedType,
                        'targetId' => $normalizedTargetId,
                        'type' => $normalizedType,
                        'count' => $next,
                    ]));
                    $affected = 1;
                }

                return [
                    'metaDraft' => $this->metaDraft($target, $affected, [
                        'targetType' => $parsedType->value,
                        'type' => $normalizedType,
                        'delta' => $normalizedDelta,
                    ]),
                    'tableValues' => [],
                    'keys' => $target['keys'],
                ];
            },
            $seatId,
        );
    }

    /**
     * Удаляет счётчик.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param CounterTargetType|string $targetType Вид цели.
     * @param int|null $targetId Id цели.
     * @param string $type Тип.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeCounter(
        RequestActor $actor,
        int $tableId,
        CounterTargetType|string $targetType,
        ?int $targetId,
        string $type,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.removeCounter',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $targetType,
                $targetId,
                $type,
            ): array {
                $seat = $this->requireSeat($seat);
                $parsedType = $this->parseTargetType($targetType);
                $normalizedTargetId = $this->toolRules->normalizeTargetId($parsedType, $targetId, $table->getId());
                $normalizedType = $this->toolRules->normalizeCounterTypeCode($type);
                $target = $this->resolveTarget($table, $seat, $seats, $parsedType, $normalizedTargetId);
                $this->rules->assertVersion($table, $expected);
                $existing = $this->counters->getByTargetAndType(
                    $table->getId(),
                    $parsedType,
                    $normalizedTargetId,
                    $normalizedType,
                );
                $affected = 0;
                if ($existing instanceof CardCounterRecord) {
                    $this->counters->deleteById($existing->getId());
                    $affected = 1;
                }

                return [
                    'metaDraft' => $this->metaDraft($target, $affected, [
                        'targetType' => $parsedType->value,
                        'type' => $normalizedType,
                    ]),
                    'tableValues' => [],
                    'keys' => $target['keys'],
                ];
            },
            $seatId,
        );
    }

    /**
     * Требует занятый стул.
     *
     * @param CardTableSeatRecord|null $seat Стул.
     *
     * @return CardTableSeatRecord Стул.
     */
    private function requireSeat(?CardTableSeatRecord $seat): CardTableSeatRecord
    {
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        return $seat;
    }

    /**
     * Разбирает вид цели.
     *
     * @param CounterTargetType|string $raw Сырой вид.
     *
     * @return CounterTargetType Вид.
     */
    private function parseTargetType(CounterTargetType|string $raw): CounterTargetType
    {
        if ($raw instanceof CounterTargetType) {
            return $raw;
        }

        $parsed = CounterTargetType::tryFrom(trim($raw));
        if (!$parsed instanceof CounterTargetType) {
            throw new CardInvalidException('Card counter target type is invalid', null, ['field' => 'targetType']);
        }

        return $parsed;
    }

    /**
     * Проверяет существование и права цели.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул актора.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CounterTargetType $targetType Вид цели.
     * @param int $targetId Id цели.
     *
     * @return array{
     *     private: bool,
     *     card: array<string, mixed>|null,
     *     keys: array<int, array{type: string, id: int}>
     * } Контекст меты и ключей.
     */
    private function resolveTarget(
        CardTableRecord $table,
        CardTableSeatRecord $seat,
        array $seats,
        CounterTargetType $targetType,
        int $targetId,
    ): array {
        if ($targetType === CounterTargetType::TABLE) {
            return [
                'private' => false,
                'card' => null,
                'keys' => [['type' => 'table', 'id' => $targetId]],
            ];
        }

        if ($targetType === CounterTargetType::SEAT) {
            $targetSeat = $this->rules->getSeatById($seats, $targetId);
            if (!$targetSeat instanceof CardTableSeatRecord) {
                throw new CardNotFoundException('Card table seat was not found');
            }

            if ($targetSeat->getId() !== $seat->getId()) {
                throw new CardTableDeniedException(
                    'Seat counter belongs to another seat',
                    null,
                    ['field' => 'targetId'],
                );
            }

            return [
                'private' => false,
                'card' => null,
                'keys' => [['type' => 'seat', 'id' => $targetId]],
            ];
        }

        if ($targetType === CounterTargetType::ZONE) {
            $zone = $this->requireZone($table->getId(), $targetId);
            $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
            if (!$this->rules->canUseZone($manifestZone, $zone, $seat)) {
                throw new CardTableDeniedException('Zone counter access is denied', null, ['field' => 'targetId']);
            }

            return [
                'private' => $this->toolRules->isPrivateZone($manifestZone, $zone),
                'card' => null,
                'keys' => [['type' => 'zone', 'id' => $zone->getId()]],
            ];
        }

        $card = $this->requireCard($table->getId(), $targetId);
        $zone = $this->requireZone($table->getId(), $card->getZoneId());
        $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
        if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
            throw new CardTableDeniedException('Card counter access is denied', null, ['field' => 'targetId']);
        }

        $isPrivate = $this->toolRules->isPrivateZone($manifestZone, $zone);
        $publicFace = !$isPrivate && $this->toolRules->isPublicCardFace($card, $zone, $manifestZone);

        $keys = [
            ['type' => 'card', 'id' => $card->getId()],
            ['type' => 'zone', 'id' => $zone->getId()],
        ];
        if ($zone->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $zone->getSeatId()];
        }

        return [
            'private' => $isPrivate,
            'card' => [
                'id' => $card->getId(),
                'definitionId' => $card->getDefinitionId(),
                'publicFace' => $publicFace,
            ],
            'keys' => $keys,
        ];
    }

    /**
     * Карточка экземпляра стола.
     *
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     *
     * @return CardInstanceRecord Экземпляр.
     */
    private function requireCard(int $tableId, int $cardId): CardInstanceRecord
    {
        try {
            $card = $this->instances->getById($cardId);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card instance was not found');
        }

        $this->requireZone($tableId, $card->getZoneId());

        return $card;
    }

    /**
     * Зона стола.
     *
     * @param int $tableId Стол.
     * @param int $zoneId Зона.
     *
     * @return CardZoneRecord Зона.
     */
    private function requireZone(int $tableId, int $zoneId): CardZoneRecord
    {
        try {
            $zone = $this->zones->getById($zoneId);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card zone was not found');
        }

        if ($zone->getTableId() !== $tableId) {
            throw new CardNotFoundException('Card zone was not found');
        }

        return $zone;
    }

    /**
     * Черновик метаданных команды.
     *
     * @param array{private: bool, card: array<string, mixed>|null} $target Цель.
     * @param int $affectedCount Число затронутых.
     * @param array<string, mixed> $details Скалярные детали команды.
     *
     * @return array<string, mixed> Черновик.
     */
    private function metaDraft(array $target, int $affectedCount, array $details): array
    {
        return [
            'visibility' => $target['private'] ? 'private' : 'public',
            'affectedCount' => $affectedCount,
            'card' => $target['card'],
            'details' => $details,
        ];
    }
}
