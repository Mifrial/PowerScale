<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableOfferRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardTableOfferRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Показ карт из руки, заявки оппонентов и их подтверждение владельцем.
 */
final class CardTableOffers implements ICardTableOffers
{
    private const CLAIM_TAKE = 'take';

    private const CLAIM_PLAY = 'play';

    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableZoneOrder $zoneOrder Порядок карт.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardTableOfferRepository $offers Показы.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableZoneOrder $zoneOrder,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardTableOfferRepository $offers,
    ) {
    }

    /**
     * Показывает выбранные карты руки другому стулу или всем.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param array<int, int> $cardIds Карты своей руки.
     * @param int|null $targetSeatId Целевой стул (null — всем).
     * @param bool $faceUp Лицом вверх.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function showHand(
        RequestActor $actor,
        int $tableId,
        array $cardIds,
        ?int $targetSeatId,
        bool $faceUp,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.showHand',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $tableId,
                $cardIds,
                $targetSeatId,
                $faceUp,
            ): array {
                $seat = $this->requireSeated($seat);
                $unique = $this->normalizeCardIds($cardIds);
                $target = $this->resolveTargetSeat($table, $seats, $seat, $targetSeatId);
                $this->rules->assertVersion($table, $expected);
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                ];
                foreach ($this->recipientSeatIds($table, $seats, $seat, $targetSeatId) as $recipientId) {
                    $keys[] = ['type' => 'seat', 'id' => $recipientId];
                }

                foreach ($unique as $cardId) {
                    $card = $this->instances->getById($cardId);
                    $zone = $this->zones->getById($card->getZoneId());
                    if ($zone->getTableId() !== $tableId) {
                        throw new CardInvalidException('Card is not in this table', null, ['field' => 'cardIds']);
                    }

                    $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
                    if ($zone->getSeatId() !== $seat->getId() || $manifestZone->getKind() !== ZoneKind::HAND) {
                        throw new CardTableDeniedException(
                            'Only own hand cards may be shown',
                            null,
                            ['field' => 'cardIds'],
                        );
                    }

                    $this->offers->deleteByInstanceId($cardId);
                    $this->offers->add($tableId, $cardId, $seat->getId(), $targetSeatId, $faceUp);
                    $keys[] = ['type' => 'card', 'id' => $cardId];
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'private',
                        'affectedCount' => count($unique),
                        'card' => null,
                        'details' => [
                            'faceUp' => $faceUp,
                            'targetPosition' => $target?->getPosition(),
                        ],
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Оставляет заявку на показанную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param string $kind Вид заявки take|play.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function claimOffer(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        string $kind,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.claimOffer',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $tableId,
                $offerId,
                $kind,
            ): array {
                $seat = $this->requireSeated($seat);
                $claimKind = $this->normalizeClaimKind($kind);
                $offer = $this->requireOffer($tableId, $offerId);
                $this->assertRecipient($offer, $seat);
                if ($offer->getClaimSeatId() !== null && $offer->getClaimSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException('Offer is already claimed', null, ['field' => 'offerId']);
                }

                $this->rules->assertVersion($table, $expected);
                $this->assertOfferCardInOwnerHand($table, $offer);
                $this->offers->setClaim($offer->getId(), $seat->getId(), $claimKind);
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'seat', 'id' => $offer->getFromSeatId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                    ['type' => 'card', 'id' => $offer->getInstanceId()],
                ];
                $owner = $this->seatById($seats, $offer->getFromSeatId());
                foreach ($this->recipientSeatIds($table, $seats, $owner, $offer->getTargetSeatId()) as $recipientId) {
                    $keys[] = ['type' => 'seat', 'id' => $recipientId];
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'private',
                        'affectedCount' => 1,
                        'card' => null,
                        'details' => ['claimKind' => $claimKind],
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Подтверждает или отклоняет заявку на свою показанную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param bool $accept Подтвердить.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function resolveOfferClaim(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        bool $accept,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.resolveOfferClaim',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $tableId,
                $offerId,
                $accept,
            ): array {
                $seat = $this->requireSeated($seat);
                $offer = $this->requireOffer($tableId, $offerId);
                if ($offer->getFromSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException(
                        'Only offer owner may resolve claim',
                        null,
                        ['field' => 'offerId'],
                    );
                }

                $claimSeatId = $offer->getClaimSeatId();
                $claimKind = $offer->getClaimKind();
                if ($claimSeatId === null || $claimKind === null) {
                    throw new CardInvalidException('Offer has no claim', null, ['field' => 'offerId']);
                }

                if (!$accept) {
                    $this->rules->assertVersion($table, $expected);
                    $this->offers->setClaim($offer->getId(), null, null);
                    $keys = [
                        ['type' => 'table', 'id' => $table->getId()],
                        ['type' => 'seat', 'id' => $seat->getId()],
                        ['type' => 'seat', 'id' => $claimSeatId],
                        ['type' => 'card', 'id' => $offer->getInstanceId()],
                    ];
                    foreach (
                        $this->recipientSeatIds($table, $seats, $seat, $offer->getTargetSeatId()) as $recipientId
                    ) {
                        $keys[] = ['type' => 'seat', 'id' => $recipientId];
                    }

                    return [
                        'metaDraft' => [
                            'visibility' => 'private',
                            'affectedCount' => 1,
                            'card' => null,
                            'details' => ['accepted' => false],
                        ],
                        'tableValues' => [],
                        'keys' => $keys,
                    ];
                }

                $claimant = $this->seatById($seats, $claimSeatId);
                if (!$claimant instanceof CardTableSeatRecord || !$this->rules->isSeatOccupied($table, $claimant)) {
                    throw new CardInvalidException('Claimant seat is invalid', null, ['field' => 'offerId']);
                }

                [$card, $source, $target, $targetManifest] = $this->resolveClaimMove(
                    $table,
                    $offer,
                    $claimant,
                    $claimKind,
                );
                $this->rules->assertVersion($table, $expected);
                $this->moveCard(
                    $card,
                    $source,
                    $target,
                    $targetManifest,
                    $claimKind === self::CLAIM_PLAY && $offer->isFaceUp(),
                );
                $this->offers->delete($offer->getId());
                $publicFace = $claimKind === self::CLAIM_PLAY && $offer->isFaceUp();
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'card', 'id' => $card->getId()],
                    ['type' => 'zone', 'id' => $source->getId()],
                    ['type' => 'zone', 'id' => $target->getId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                    ['type' => 'seat', 'id' => $claimant->getId()],
                ];
                foreach ($this->recipientSeatIds($table, $seats, $seat, $offer->getTargetSeatId()) as $recipientId) {
                    $keys[] = ['type' => 'seat', 'id' => $recipientId];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $publicFace ? 'public' : 'private',
                        'affectedCount' => 1,
                        'card' => $publicFace
                            ? ['id' => $card->getId(), 'definitionId' => $card->getDefinitionId(), 'publicFace' => true]
                            : null,
                        'details' => ['claimKind' => $claimKind, 'accepted' => true],
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Убирает показ карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function cancelOffer(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.cancelOffer',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $tableId,
                $offerId,
            ): array {
                $seat = $this->requireSeated($seat);
                $offer = $this->requireOffer($tableId, $offerId);
                if ($offer->getFromSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException('Only offer owner may cancel it', null, ['field' => 'offerId']);
                }

                $this->rules->assertVersion($table, $expected);
                $this->offers->delete($offer->getId());
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                    ['type' => 'card', 'id' => $offer->getInstanceId()],
                ];
                foreach ($this->recipientSeatIds($table, $seats, $seat, $offer->getTargetSeatId()) as $recipientId) {
                    $keys[] = ['type' => 'seat', 'id' => $recipientId];
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'private',
                        'affectedCount' => 1,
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
     * Убирает все показы активного стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function cancelOffers(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.cancelOffers',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $tableId,
            ): array {
                $seat = $this->requireSeated($seat);
                $this->rules->assertVersion($table, $expected);
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'seat', 'id' => $seat->getId()],
                ];
                $affected = 0;
                foreach ($this->offers->findByTableId($tableId) as $offer) {
                    if ($offer->getFromSeatId() !== $seat->getId()) {
                        continue;
                    }

                    $this->offers->delete($offer->getId());
                    $keys[] = ['type' => 'card', 'id' => $offer->getInstanceId()];
                    foreach (
                        $this->recipientSeatIds($table, $seats, $seat, $offer->getTargetSeatId()) as $recipientId
                    ) {
                        $keys[] = ['type' => 'seat', 'id' => $recipientId];
                    }

                    $affected++;
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'private',
                        'affectedCount' => $affected,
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
     * Проверяет и нормализует список карт.
     *
     * @param array<mixed> $cardIds Карты.
     *
     * @return array<int, int> Уникальные карты.
     */
    private function normalizeCardIds(array $cardIds): array
    {
        if ($cardIds === [] || count($cardIds) > CardTableLimits::SHOW_HAND_MAX) {
            throw new CardInvalidException('Card list is invalid', null, ['field' => 'cardIds']);
        }

        $unique = [];
        foreach ($cardIds as $cardId) {
            if (!is_int($cardId) || $cardId < 1 || isset($unique[$cardId])) {
                throw new CardInvalidException('Card list is invalid', null, ['field' => 'cardIds']);
            }

            $unique[$cardId] = $cardId;
        }

        return array_values($unique);
    }

    /**
     * Проверяет и возвращает явный целевой стул.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CardTableSeatRecord $seat Активный стул.
     * @param int|null $targetSeatId Целевой стул.
     *
     * @return CardTableSeatRecord|null Стул или null для всех.
     */
    private function resolveTargetSeat(
        CardTableRecord $table,
        array $seats,
        CardTableSeatRecord $seat,
        ?int $targetSeatId,
    ): ?CardTableSeatRecord {
        if ($targetSeatId === null) {
            return null;
        }

        $target = $this->seatById($seats, $targetSeatId);
        if (
            !$target instanceof CardTableSeatRecord
            || $target->getId() === $seat->getId()
            || !$this->rules->isSeatOccupied($table, $target)
        ) {
            throw new CardInvalidException('Target seat is invalid', null, ['field' => 'targetSeatId']);
        }

        return $target;
    }

    /**
     * Стулы, которым адресован показ.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param CardTableSeatRecord|null $owner Владелец показа.
     * @param int|null $targetSeatId Целевой стул.
     *
     * @return array<int, int> Id стульев.
     */
    private function recipientSeatIds(
        CardTableRecord $table,
        array $seats,
        ?CardTableSeatRecord $owner,
        ?int $targetSeatId,
    ): array {
        if ($targetSeatId !== null) {
            return [$targetSeatId];
        }

        $ids = [];
        foreach ($seats as $seat) {
            if ($owner instanceof CardTableSeatRecord && $seat->getId() === $owner->getId()) {
                continue;
            }

            if ($this->rules->isSeatOccupied($table, $seat)) {
                $ids[] = $seat->getId();
            }
        }

        return $ids;
    }

    /**
     * Проверяет, что стул может видеть и заявлять показ.
     *
     * @param CardTableOfferRecord $offer Показ.
     * @param CardTableSeatRecord $seat Стул.
     *
     * @return void
     */
    private function assertRecipient(CardTableOfferRecord $offer, CardTableSeatRecord $seat): void
    {
        if ($offer->getFromSeatId() === $seat->getId()) {
            throw new CardTableDeniedException('Owner cannot claim own offer', null, ['field' => 'offerId']);
        }

        if ($offer->getTargetSeatId() !== null && $offer->getTargetSeatId() !== $seat->getId()) {
            throw new CardTableDeniedException('Offer is addressed to another seat', null, ['field' => 'offerId']);
        }
    }

    /**
     * Проверяет, что карта показа всё ещё в руке владельца.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableOfferRecord $offer Показ.
     *
     * @return void
     */
    private function assertOfferCardInOwnerHand(CardTableRecord $table, CardTableOfferRecord $offer): void
    {
        $card = $this->instances->getById($offer->getInstanceId());
        $zone = $this->zones->getById($card->getZoneId());
        $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
        if ($zone->getSeatId() !== $offer->getFromSeatId() || $manifestZone->getKind() !== ZoneKind::HAND) {
            $this->offers->delete($offer->getId());
            throw new CardInvalidException('Offered card is no longer in hand', null, ['field' => 'offerId']);
        }
    }

    /**
     * Определяет зоны и карту для подтверждённой заявки.
     *
     * @param CardTableRecord $table Стол.
     * @param CardTableOfferRecord $offer Показ.
     * @param CardTableSeatRecord $claimant Заявитель.
     * @param string $claimKind Вид заявки.
     *
     * @return array{0: CardInstanceRecord, 1: CardZoneRecord, 2: CardZoneRecord, 3: ManifestZone} Контекст.
     */
    private function resolveClaimMove(
        CardTableRecord $table,
        CardTableOfferRecord $offer,
        CardTableSeatRecord $claimant,
        string $claimKind,
    ): array {
        $card = $this->instances->getById($offer->getInstanceId());
        $source = $this->zones->getById($card->getZoneId());
        $sourceManifest = $this->zoneResolver->requireManifestZone($table, $source);
        if ($source->getSeatId() !== $offer->getFromSeatId() || $sourceManifest->getKind() !== ZoneKind::HAND) {
            throw new CardInvalidException('Offered card is no longer in hand', null, ['field' => 'offerId']);
        }

        $kind = $claimKind === self::CLAIM_PLAY ? ZoneKind::BATTLEFIELD : ZoneKind::HAND;
        $candidates = [];
        foreach ($this->zones->findByTableId($table->getId()) as $zone) {
            if ($zone->getSeatId() !== $claimant->getId()) {
                continue;
            }

            $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
            if ($manifestZone->getKind() === $kind) {
                $candidates[] = [$zone, $manifestZone];
            }
        }

        usort(
            $candidates,
            static fn (array $left, array $right): int => [$left[0]->getPosition(), $left[0]->getId()]
                <=> [$right[0]->getPosition(), $right[0]->getId()],
        );
        $target = $candidates[0][0] ?? null;
        $targetManifest = $candidates[0][1] ?? null;
        if (!$target instanceof CardZoneRecord || !$targetManifest instanceof ManifestZone) {
            throw new CardInvalidException('Claimant has no target zone', null, ['field' => 'offerId']);
        }

        return [$card, $source, $target, $targetManifest];
    }

    /**
     * Переносит карту в целевую зону заявителя.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $source Исходная зона.
     * @param CardZoneRecord $target Целевая зона.
     * @param ManifestZone $targetManifest Объявление цели.
     * @param bool $faceUp Лицом вверх.
     *
     * @return void
     */
    private function moveCard(
        CardInstanceRecord $card,
        CardZoneRecord $source,
        CardZoneRecord $target,
        ManifestZone $targetManifest,
        bool $faceUp,
    ): void {
        $sourceCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$source->getId()]));
        $remaining = $this->zoneOrder->withoutCard($sourceCards, $card->getId());
        foreach (array_values($remaining) as $position => $item) {
            $this->instances->update($item->getId(), ['position' => $position]);
        }

        $targetCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$target->getId()]));
        $desired = $this->zoneOrder->insert($targetCards, $card, count($targetCards));
        $isHand = $targetManifest->getKind() === ZoneKind::HAND;
        foreach (array_values($desired) as $position => $item) {
            if ($item->getId() !== $card->getId()) {
                $this->instances->update($item->getId(), ['position' => $position]);
                continue;
            }

            $this->instances->update($item->getId(), [
                'zone_id' => $target->getId(),
                'position' => $position,
                'controller_seat_id' => $target->getSeatId(),
                'face_up' => $isHand ? false : $faceUp,
                'rotated' => false,
            ]);
        }
    }

    /**
     * Проверяет вид заявки.
     *
     * @param string $kind Вид.
     *
     * @return string take|play.
     */
    private function normalizeClaimKind(string $kind): string
    {
        $normalized = trim($kind);
        if (!in_array($normalized, [self::CLAIM_TAKE, self::CLAIM_PLAY], true)) {
            throw new CardInvalidException('Claim kind is invalid', null, ['field' => 'kind']);
        }

        return $normalized;
    }

    /**
     * Показ стола по id.
     *
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     *
     * @return CardTableOfferRecord Показ.
     */
    private function requireOffer(int $tableId, int $offerId): CardTableOfferRecord
    {
        $offer = $this->offers->findById($offerId);
        if (!$offer instanceof CardTableOfferRecord || $offer->getTableId() !== $tableId) {
            throw new CardInvalidException('Card table offer was not found', null, ['field' => 'offerId']);
        }

        return $offer;
    }

    /**
     * Стул по id.
     *
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param int $seatId Id.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    private function seatById(array $seats, int $seatId): ?CardTableSeatRecord
    {
        foreach ($seats as $seat) {
            if ($seat->getId() === $seatId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Требует занятый активный стул.
     *
     * @param CardTableSeatRecord|null $seat Стул.
     *
     * @return CardTableSeatRecord Стул.
     */
    private function requireSeated(?CardTableSeatRecord $seat): CardTableSeatRecord
    {
        if (!$seat instanceof CardTableSeatRecord) {
            throw new CardTableDeniedException('Only seated actor may run commands');
        }

        return $seat;
    }
}
