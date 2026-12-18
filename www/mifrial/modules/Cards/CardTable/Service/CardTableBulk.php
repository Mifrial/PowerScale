<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Массовые атомарные команды: развернуть мои и сбросить руку.
 */
final class CardTableBulk implements ICardTableBulk
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardTableZoneOrder $zoneOrder Порядок карт.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableZoneOrder $zoneOrder,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
    ) {
    }

    /**
     * Разворачивает повёрнутые карты своих зон.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function untapMine(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.untapMine',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (CardTableRecord $table, ?CardTableSeatRecord $seat, array $_seats, int $expected): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $zones = array_values(array_filter(
                    $this->zones->findByTableId($table->getId()),
                    static fn (CardZoneRecord $zone): bool => $zone->getSeatId() === $seat->getId(),
                ));
                $zoneById = [];
                $manifests = [];
                foreach ($zones as $zone) {
                    $zoneById[$zone->getId()] = $zone;
                    $manifests[$zone->getId()] = $this->zoneResolver->requireManifestZone($table, $zone);
                }

                $zoneIds = array_keys($zoneById);
                $cards = $zoneIds === [] ? [] : $this->instances->findByZoneIds($zoneIds);
                $affected = [];
                $allPublic = true;
                foreach ($cards as $card) {
                    if (!$card->isRotated()) {
                        continue;
                    }

                    $affected[] = $card;
                    $zone = $zoneById[$card->getZoneId()];
                    $manifestZone = $manifests[$card->getZoneId()];
                    if (
                        $this->toolRules->isPrivateZone($manifestZone, $zone)
                        || !$this->toolRules->isPublicCardFace($card, $zone, $manifestZone)
                    ) {
                        $allPublic = false;
                    }
                }

                $this->rulesAssertVersion($table, $expected);
                foreach ($affected as $card) {
                    $this->instances->update($card->getId(), ['rotated' => false]);
                }

                $draftCard = null;
                if ($allPublic && count($affected) === 1) {
                    $single = $affected[0];
                    $zone = $zoneById[$single->getZoneId()];
                    $manifestZone = $manifests[$single->getZoneId()];
                    $draftCard = [
                        'id' => $single->getId(),
                        'definitionId' => $single->getDefinitionId(),
                        'publicFace' => $this->toolRules->isPublicCardFace($single, $zone, $manifestZone),
                    ];
                }

                $keys = [['type' => 'seat', 'id' => $seat->getId()]];
                foreach ($affected as $card) {
                    $keys[] = ['type' => 'card', 'id' => $card->getId()];
                    $keys[] = ['type' => 'zone', 'id' => $card->getZoneId()];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $allPublic ? 'public' : 'private',
                        'affectedCount' => count($affected),
                        'card' => $draftCard,
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Переносит руку в своё кладбище.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $handZoneId Рука.
     * @param int $graveyardZoneId Кладбище.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function resetHand(
        RequestActor $actor,
        int $tableId,
        int $handZoneId,
        int $graveyardZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.resetHand',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $handZoneId,
                $graveyardZoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                [$hand, $handManifest] = $this->requireOwnKindZone(
                    $table,
                    $seat,
                    $handZoneId,
                    ZoneKind::HAND,
                    'handZoneId',
                );
                [$graveyard, $graveyardManifest] = $this->requireOwnKindZone(
                    $table,
                    $seat,
                    $graveyardZoneId,
                    ZoneKind::GRAVEYARD,
                    'graveyardZoneId',
                );
                unset($graveyardManifest);
                $handCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$hand->getId()]));
                $graveyardCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$graveyard->getId()]));
                if ($handCards !== []) {
                    $this->assertGraveyardCapacity($graveyardCards, count($handCards));
                }

                $this->rulesAssertVersion($table, $expected);
                $base = count($graveyardCards);
                foreach ($graveyardCards as $index => $existing) {
                    $this->instances->update($existing->getId(), ['position' => $index]);
                }

                foreach ($handCards as $offset => $card) {
                    $this->instances->update($card->getId(), [
                        'zone_id' => $graveyard->getId(),
                        'controller_seat_id' => $seat->getId(),
                        'position' => $base + $offset,
                    ]);
                }

                $keys = [
                    ['type' => 'zone', 'id' => $hand->getId()],
                    ['type' => 'zone', 'id' => $graveyard->getId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                ];
                foreach ($handCards as $card) {
                    $keys[] = ['type' => 'card', 'id' => $card->getId()];
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'private',
                        'affectedCount' => count($handCards),
                        'card' => null,
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Требует свою личную зону нужного вида.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableSeatRecord $seat Стул.
     * @param int $zoneId Зона.
     * @param ZoneKind $kind Вид.
     * @param string $field Поле ошибки.
     *
     * @return array{0: CardZoneRecord, 1: ManifestZone} Зона и объявление.
     */
    private function requireOwnKindZone(
        CardTableRecord $table,
        CardTableSeatRecord $seat,
        int $zoneId,
        ZoneKind $kind,
        string $field,
    ): array {
        try {
            $zone = $this->zones->getById($zoneId);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card zone was not found');
        }

        if ($zone->getTableId() !== $table->getId()) {
            throw new CardNotFoundException('Card zone was not found');
        }

        $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
        if ($zone->getSeatId() !== $seat->getId() || $manifestZone->getScope() !== ZoneScope::SEAT) {
            throw new CardTableDeniedException('Zone belongs to another seat', null, ['field' => $field]);
        }

        if ($manifestZone->getKind() !== $kind) {
            throw new CardInvalidException('Zone kind is invalid', null, ['field' => $field]);
        }

        return [$zone, $manifestZone];
    }

    /**
     * Проверяет переполнение позиции кладбища.
     *
     * @param array<int, CardInstanceRecord> $cards Карты кладбища.
     * @param int $addCount Число добавляемых карт.
     *
     * @return void
     */
    private function assertGraveyardCapacity(array $cards, int $addCount): void
    {
        $max = null;
        foreach ($cards as $card) {
            if ($max === null || $card->getPosition() > $max) {
                $max = $card->getPosition();
            }
        }

        $last = $max === null ? $addCount - 1 : $max + $addCount;
        if ($last > CardTableLimits::MAX_POSITION) {
            throw new CardInvalidException('Card position overflow', null, ['field' => 'graveyardZoneId']);
        }
    }

    /**
     * Проверяет версию стола.
     *
     * @param CardTableRecord $table Стол.
     * @param int $expected Ожидаемая версия.
     *
     * @return void
     */
    private function rulesAssertVersion(CardTableRecord $table, int $expected): void
    {
        if ($table->getVersion() !== $expected) {
            throw new CardTableConflictException($expected, $table->getVersion());
        }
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
}
