<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Сценарий реализует восемь команд шага 4 поверх общих правил и репозиториев.

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Базовые команды шага 4: перемешивание, перенос, добор, поворот/переворот,
 * передача, раздача из общей колоды и маркер хода.
 */
final class CardTableCommands implements ICardTableCommands
{
    /**
     * Создаёт сценарий.
     *
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardTableZoneOrder $zoneOrder Порядок карт.
     * @param CardTableShuffler $shuffler Перемешивание.
     * @param CardTableMutationRunner $runner Каркас мутаций.
     *
     * @return void
     */
    public function __construct(
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableZoneOrder $zoneOrder,
        private readonly CardTableShuffler $shuffler,
        private readonly CardTableMutationRunner $runner,
    ) {
    }

    /**
     * Перемешивает колоду.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $zoneId Зона.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function shuffleDeck(
        RequestActor $actor,
        int $tableId,
        int $zoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.shuffleDeck',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $tableId,
                $zoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeated($seat);
                $zone = $this->requireZone($tableId, $zoneId);
                $manifestZone = $this->requireManifestZone($table, $zone);
                if ($manifestZone->getKind() !== ZoneKind::DECK) {
                    throw new CardInvalidException('Zone is not a deck', null, ['field' => 'zoneId']);
                }

                if (!$this->rules->canUseZone($manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Zone access is denied', null, ['field' => 'zoneId']);
                }

                $cards = $this->zoneOrder->sort($this->instances->findByZoneIds([$zoneId]));
                $this->rules->assertVersion($table, $expected);
                $shuffled = $cards === [] ? [] : $this->shuffler->shuffle($cards);
                $this->applyPositions($shuffled);
                $isPrivate = $this->toolRules->isPrivateZone($manifestZone, $zone);
                $keys = [['type' => 'zone', 'id' => $zone->getId()]];
                foreach ($cards as $card) {
                    $keys[] = ['type' => 'card', 'id' => $card->getId()];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => count($cards),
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
     * Перемещает карту между зонами или внутри зоны.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Зона.
     * @param int $targetPosition Позиция.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     * @param bool|null $faceUp Лицом вверх после переноса (null — рука→поле лицом вверх, иначе по правилам зоны).
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function moveCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $targetZoneId,
        int $targetPosition,
        int $expectedVersion,
        ?int $seatId = null,
        ?bool $faceUp = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.moveCard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $tableId,
                $cardId,
                $targetZoneId,
                $targetPosition,
                $faceUp,
            ): array {
                unset($_seats);
                $seat = $this->requireSeated($seat);
                $card = $this->requireCard($cardId);
                $source = $this->requireZone($tableId, $card->getZoneId());
                $target = $this->requireZone($tableId, $targetZoneId);
                $sourceManifest = $this->requireManifestZone($table, $source);
                $targetManifest = $this->requireManifestZone($table, $target);
                $this->assertMovePermissions($card, $sourceManifest, $source, $targetManifest, $target, $seat);
                $state = $this->toolRules->normalizeMoveState($card, $target, $targetManifest);
                $faceUpOverride = $faceUp;
                if (
                    $faceUpOverride === null
                    && $sourceManifest->getKind() === ZoneKind::HAND
                    && $targetManifest->getKind() === ZoneKind::BATTLEFIELD
                ) {
                    $faceUpOverride = true;
                }
                if (
                    $faceUpOverride !== null
                    && $targetManifest->getKind() !== ZoneKind::HAND
                    && $targetManifest->getKind() !== ZoneKind::DECK
                ) {
                    $state['face_up'] = $faceUpOverride;
                }
                if ($source->getId() === $target->getId()) {
                    if ($targetManifest->getKind() === ZoneKind::STACK) {
                        throw new CardInvalidException(
                            'Stack cannot be reordered',
                            null,
                            ['field' => 'targetPosition'],
                        );
                    }

                    $this->applySameZoneMove($table, $card, $source, $targetPosition, $expected);
                } else {
                    if ($sourceManifest->getKind() === ZoneKind::STACK) {
                        $sourceCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$source->getId()]));
                        $top = $this->zoneOrder->stackTop($sourceCards);
                        if (!$top instanceof CardInstanceRecord || $top->getId() !== $card->getId()) {
                            throw new CardInvalidException('Only stack top may be moved', null, ['field' => 'cardId']);
                        }
                    }

                    if ($targetManifest->getKind() === ZoneKind::STACK) {
                        $targetCards = $this->instances->findByZoneIds([$target->getId()]);
                        if ($targetPosition !== count($targetCards)) {
                            throw new CardInvalidException(
                                'Card may only be pushed on stack top',
                                null,
                                ['field' => 'targetPosition'],
                            );
                        }
                    }

                    $this->applyCrossZoneMove(
                        $table,
                        $card,
                        $source,
                        $target,
                        $targetManifest,
                        $targetPosition,
                        $expected,
                        $faceUpOverride,
                    );
                }

                $isPrivate = $this->toolRules->isPrivateZone($sourceManifest, $source)
                    || $this->toolRules->isPrivateZone($targetManifest, $target)
                    || !$card->isFaceUp();
                $publicFace = !$isPrivate
                    && $this->toolRules->isPublicCardFace(
                        $card,
                        $target,
                        $targetManifest,
                        (bool) $state['face_up'],
                    );
                $keys = [
                    ['type' => 'card', 'id' => $card->getId()],
                    ['type' => 'zone', 'id' => $source->getId()],
                    ['type' => 'zone', 'id' => $target->getId()],
                ];
                if ($source->getSeatId() !== null) {
                    $keys[] = ['type' => 'seat', 'id' => $source->getSeatId()];
                }

                if ($target->getSeatId() !== null) {
                    $keys[] = ['type' => 'seat', 'id' => $target->getSeatId()];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $publicFace ? 'public' : 'private',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $card->getId(),
                            'definitionId' => $card->getDefinitionId(),
                            'publicFace' => $publicFace,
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
     * Берёт верх своей колоды в руку.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $deckZoneId Колода.
     * @param int $handZoneId Рука.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function drawTop(
        RequestActor $actor,
        int $tableId,
        int $deckZoneId,
        int $handZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.drawTop',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $tableId,
                $deckZoneId,
                $handZoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeated($seat);
                $deck = $this->requireOwnZone($table, $tableId, $deckZoneId, $seat, ZoneKind::DECK, 'deckZoneId');
                $hand = $this->requireOwnZone($table, $tableId, $handZoneId, $seat, ZoneKind::HAND, 'handZoneId');
                $deckCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$deck->getId()]));
                $top = $deckCards[0] ?? null;
                if (!$top instanceof CardInstanceRecord) {
                    throw new CardInvalidException('Deck is empty', null, ['field' => 'deckZoneId']);
                }

                $handCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$hand->getId()]));
                $newPosition = $handCards === [] ? 0 : max(array_map(
                    static fn (CardInstanceRecord $item): int => $item->getPosition(),
                    $handCards,
                )) + 1;
                $this->rules->assertVersion($table, $expected);
                $this->applyPositions(array_slice($deckCards, 1));
                $this->instances->update($top->getId(), [
                    'zone_id' => $hand->getId(),
                    'controller_seat_id' => $seat->getId(),
                    'face_up' => false,
                    'rotated' => false,
                    'position' => $newPosition,
                ]);

                return [
                    'metaDraft' => ['visibility' => 'private', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [
                        ['type' => 'card', 'id' => $top->getId()],
                        ['type' => 'zone', 'id' => $deck->getId()],
                        ['type' => 'zone', 'id' => $hand->getId()],
                        ['type' => 'seat', 'id' => $seat->getId()],
                    ],
                ];
            },
            $seatId,
        );
    }

    /**
     * Меняет поворот карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param bool $rotated Повёрнута.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function rotateCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        bool $rotated,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.rotateCard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $tableId,
                $cardId,
                $rotated,
            ): array {
                unset($_seats);
                $seat = $this->requireSeated($seat);
                [$card, $zone, $manifestZone] = $this->cardContext($table, $tableId, $cardId);
                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                $this->rules->assertVersion($table, $expected);
                $this->instances->update($card->getId(), ['rotated' => $rotated]);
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
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $card->getId(),
                            'definitionId' => $card->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'details' => ['rotated' => $rotated],
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Переворачивает карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param bool $faceUp Лицом вверх.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function flipCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        bool $faceUp,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.flipCard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $tableId,
                $cardId,
                $faceUp,
            ): array {
                unset($_seats);
                $seat = $this->requireSeated($seat);
                [$card, $zone, $manifestZone] = $this->cardContext($table, $tableId, $cardId);
                if ($zone->getSeatId() === null && $manifestZone->getKind() === ZoneKind::DECK) {
                    throw new CardTableDeniedException('Shared deck card cannot be flipped');
                }

                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                $controller = $card->getControllerSeatId();
                if (!$faceUp && $controller === null) {
                    $controller = $seat->getId();
                }

                $this->rules->assertVersion($table, $expected);
                $this->instances->update($card->getId(), [
                    'face_up' => $faceUp,
                    'controller_seat_id' => $controller,
                ]);
                $isPrivate = $this->toolRules->isPrivateZone($manifestZone, $zone);
                $publicFace = !$isPrivate
                    && $this->toolRules->isPublicCardFace($card, $zone, $manifestZone, $faceUp);
                $keys = [
                    ['type' => 'card', 'id' => $card->getId()],
                    ['type' => 'zone', 'id' => $zone->getId()],
                ];
                if ($zone->getSeatId() !== null) {
                    $keys[] = ['type' => 'seat', 'id' => $zone->getSeatId()];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $card->getId(),
                            'definitionId' => $card->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'details' => ['faceUp' => $faceUp],
                    ],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Передаёт карту из своей руки в руку другого стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Целевая рука.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function transferCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $targetZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.transferCard',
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
                $cardId,
                $targetZoneId,
            ): array {
                $seat = $this->requireSeated($seat);
                $card = $this->requireCard($cardId);
                $source = $this->requireZone($tableId, $card->getZoneId());
                $target = $this->requireZone($tableId, $targetZoneId);
                $sourceManifest = $this->requireManifestZone($table, $source);
                $targetManifest = $this->requireManifestZone($table, $target);
                $this->assertOwnHand($source, $sourceManifest, $seat);
                $targetSeatId = $this->assertTargetHand($table, $target, $targetManifest, $seat, $seats);
                $this->moveToTargetHand($table, $card, $source, $target, $targetSeatId, $expected);
                $keys = [
                    ['type' => 'card', 'id' => $card->getId()],
                    ['type' => 'zone', 'id' => $source->getId()],
                    ['type' => 'zone', 'id' => $target->getId()],
                    ['type' => 'seat', 'id' => $targetSeatId],
                ];
                if ($source->getSeatId() !== null) {
                    $keys[] = ['type' => 'seat', 'id' => $source->getSeatId()];
                }

                return [
                    'metaDraft' => ['visibility' => 'private', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Раздаёт верхнюю карту общей колоды в руку другого стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $deckZoneId Общая колода.
     * @param int $targetZoneId Рука.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function dealFromSharedDeck(
        RequestActor $actor,
        int $tableId,
        int $deckZoneId,
        int $targetZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.dealFromSharedDeck',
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
                $deckZoneId,
                $targetZoneId,
            ): array {
                $seat = $this->requireSeated($seat);
                $deck = $this->requireZone($tableId, $deckZoneId);
                $deckManifest = $this->requireManifestZone($table, $deck);
                if ($deck->getSeatId() !== null || $deckManifest->getScope() !== ZoneScope::TABLE) {
                    throw new CardTableDeniedException(
                        'Only shared deck may be dealt',
                        null,
                        ['field' => 'deckZoneId'],
                    );
                }

                if (!$this->rules->canUseZone($deckManifest, $deck, $seat)) {
                    throw new CardTableDeniedException('Zone access is denied', null, ['field' => 'deckZoneId']);
                }

                if ($deckManifest->getKind() !== ZoneKind::DECK) {
                    throw new CardInvalidException('Zone is not a deck', null, ['field' => 'deckZoneId']);
                }

                $target = $this->requireZone($tableId, $targetZoneId);
                $targetManifest = $this->requireManifestZone($table, $target);
                $targetSeatId = $this->assertTargetHand($table, $target, $targetManifest, $seat, $seats);
                $deckCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$deck->getId()]));
                $top = $deckCards[0] ?? null;
                if (!$top instanceof CardInstanceRecord) {
                    throw new CardInvalidException('Shared deck is empty', null, ['field' => 'deckZoneId']);
                }

                $this->moveCardToHand($table, $top, $target, $targetSeatId, array_slice($deckCards, 1), $expected);

                return [
                    'metaDraft' => ['visibility' => 'private', 'affectedCount' => 1, 'card' => null],
                    'tableValues' => [],
                    'keys' => [
                        ['type' => 'card', 'id' => $top->getId()],
                        ['type' => 'zone', 'id' => $deck->getId()],
                        ['type' => 'zone', 'id' => $target->getId()],
                        ['type' => 'seat', 'id' => $targetSeatId],
                    ],
                ];
            },
            $seatId,
        );
    }

    /**
     * Переводит маркер хода.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $targetSeatId Целевой стул.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setTurn(
        RequestActor $actor,
        int $tableId,
        int $targetSeatId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.setTurn',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ) use (
                $targetSeatId,
            ): array {
                $seat = $this->requireSeated($seat);
                if ($table->getTurnSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException('Only current turn player may change turn');
                }

                $target = $this->rules->getSeatById($seats, $targetSeatId);
                if (
                    !$target instanceof CardTableSeatRecord
                    || $target->getId() === $seat->getId()
                    || !$this->rules->isSeatOccupied($table, $target)
                ) {
                    throw new CardInvalidException('Target seat is invalid', null, ['field' => 'targetSeatId']);
                }

                $this->rules->assertVersion($table, $expected);
                $keys = [
                    ['type' => 'table', 'id' => $table->getId()],
                    ['type' => 'seat', 'id' => $targetSeatId],
                ];
                $oldTurnSeatId = $table->getTurnSeatId();
                if ($oldTurnSeatId !== null) {
                    $keys[] = ['type' => 'seat', 'id' => $oldTurnSeatId];
                }

                return [
                    'metaDraft' => [
                        'visibility' => 'public',
                        'affectedCount' => 1,
                        'card' => null,
                        'details' => ['position' => $target->getPosition()],
                    ],
                    'tableValues' => ['turn_seat_id' => $targetSeatId],
                    'keys' => $keys,
                ];
            },
            $seatId,
        );
    }

    /**
     * Передаёт ход следующему стулу по порядку; после последнего поднимает раунд.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function passTurn(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.passTurn',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $seats,
                int $expected,
            ): array {
                $seat = $this->requireSeated($seat);
                if ($table->getTurnSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException('Only current turn player may pass turn');
                }

                $occupied = array_values(array_filter(
                    $seats,
                    fn (CardTableSeatRecord $candidate): bool => $this->rules->isSeatOccupied($table, $candidate),
                ));
                usort($occupied, static function (CardTableSeatRecord $left, CardTableSeatRecord $right): int {
                    $order = ($left->getTurnOrder() ?? PHP_INT_MAX) <=> ($right->getTurnOrder() ?? PHP_INT_MAX);
                    if ($order !== 0) {
                        return $order;
                    }

                    $position = $left->getPosition() <=> $right->getPosition();

                    return $position !== 0 ? $position : $left->getId() <=> $right->getId();
                });
                if (count($occupied) < 2) {
                    throw new CardInvalidException('No next seat for turn', null, ['field' => 'turnSeatId']);
                }

                $currentIndex = null;
                foreach ($occupied as $index => $candidate) {
                    if ($candidate->getId() === $seat->getId()) {
                        $currentIndex = $index;
                        break;
                    }
                }

                if ($currentIndex === null) {
                    throw new CardTableDeniedException('Current turn seat is not occupied');
                }

                $wrapped = $currentIndex === count($occupied) - 1;
                $target = $occupied[$wrapped ? 0 : $currentIndex + 1] ?? null;
                if (!$target instanceof CardTableSeatRecord) {
                    throw new CardInvalidException('Next turn seat was not found', null, ['field' => 'turnSeatId']);
                }

                $round = $wrapped ? $table->getRound() + 1 : $table->getRound();
                $this->rules->assertVersion($table, $expected);

                return [
                    'metaDraft' => [
                        'visibility' => 'public',
                        'affectedCount' => 1,
                        'card' => null,
                        'details' => ['position' => $target->getPosition(), 'round' => $round, 'wrapped' => $wrapped],
                    ],
                    'tableValues' => ['turn_seat_id' => $target->getId(), 'round' => $round],
                    'keys' => [
                        ['type' => 'table', 'id' => $table->getId()],
                        ['type' => 'seat', 'id' => $target->getId()],
                        ['type' => 'seat', 'id' => $seat->getId()],
                    ],
                ];
            },
            $seatId,
        );
    }

    /**
     * Перемещение внутри той же зоны.
     *
     * @param CardTableRecord $table Стол.
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     * @param int $targetPosition Позиция.
     * @param int $expected Версия.
     *
     * @return void
     */
    private function applySameZoneMove(
        CardTableRecord $table,
        CardInstanceRecord $card,
        CardZoneRecord $zone,
        int $targetPosition,
        int $expected,
    ): void {
        $cards = $this->zoneOrder->sort($this->instances->findByZoneIds([$zone->getId()]));
        $without = $this->zoneOrder->withoutCard($cards, $card->getId());
        $this->assertPosition($targetPosition, count($without));
        $desired = $this->zoneOrder->insert($without, $card, $targetPosition);
        $this->rules->assertVersion($table, $expected);
        $this->applyPositions($desired);
    }

    /**
     * Перемещение между разными зонами.
     *
     * @param CardTableRecord $table Стол.
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $source Исходная.
     * @param CardZoneRecord $target Целевая.
     * @param ManifestZone $targetManifest Объявление цели.
     * @param int $targetPosition Позиция.
     * @param int $expected Версия.
     * @param bool|null $faceUp Лицом вверх после переноса.
     *
     * @return void
     */
    private function applyCrossZoneMove(
        CardTableRecord $table,
        CardInstanceRecord $card,
        CardZoneRecord $source,
        CardZoneRecord $target,
        ManifestZone $targetManifest,
        int $targetPosition,
        int $expected,
        ?bool $faceUp = null,
    ): void {
        $sourceCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$source->getId()]));
        $targetCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$target->getId()]));
        $remaining = $this->zoneOrder->withoutCard($sourceCards, $card->getId());
        $this->assertPosition($targetPosition, count($targetCards));
        $desired = $this->zoneOrder->insert($targetCards, $card, $targetPosition);
        $state = $this->normalizedState($card, $target, $targetManifest);
        if (
            $faceUp !== null
            && $targetManifest->getKind() !== ZoneKind::HAND
            && $targetManifest->getKind() !== ZoneKind::DECK
        ) {
            $state['face_up'] = $faceUp;
        }
        $this->rules->assertVersion($table, $expected);
        $this->applyPositions($remaining);
        $this->applyCardMove($desired, $card, $target->getId(), $state);
    }

    /**
     * Перемещает карту в чужую руку с конца исходной руки.
     *
     * @param CardTableRecord $table Стол.
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $source Своя рука.
     * @param CardZoneRecord $target Чужая рука.
     * @param int $targetSeatId Целевой стул.
     * @param int $expected Версия.
     *
     * @return void
     */
    private function moveToTargetHand(
        CardTableRecord $table,
        CardInstanceRecord $card,
        CardZoneRecord $source,
        CardZoneRecord $target,
        int $targetSeatId,
        int $expected,
    ): void {
        $sourceCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$source->getId()]));
        $remaining = $this->zoneOrder->withoutCard($sourceCards, $card->getId());
        $targetCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$target->getId()]));
        $this->rules->assertVersion($table, $expected);
        $this->applyPositions($remaining);
        $this->applyCardMove(
            $targetCards,
            $card,
            $target->getId(),
            ['controller_seat_id' => $targetSeatId, 'face_up' => false, 'rotated' => false],
        );
    }

    /**
     * Кладёт карту в конец руки с переиндексацией.
     *
     * @param CardTableRecord $table Стол.
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $target Рука.
     * @param int $targetSeatId Стул.
     * @param array<int, CardInstanceRecord> $remainingDeck Остаток колоды.
     * @param int $expected Версия.
     *
     * @return void
     */
    private function moveCardToHand(
        CardTableRecord $table,
        CardInstanceRecord $card,
        CardZoneRecord $target,
        int $targetSeatId,
        array $remainingDeck,
        int $expected,
    ): void {
        $targetCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$target->getId()]));
        $desired = $this->zoneOrder->insert($targetCards, $card, count($targetCards));
        $this->rules->assertVersion($table, $expected);
        $this->applyPositions($remainingDeck);
        $this->applyCardMove(
            $desired,
            $card,
            $target->getId(),
            ['controller_seat_id' => $targetSeatId, 'face_up' => false, 'rotated' => false],
        );
    }

    /**
     * Обновляет карту и позиции остальных карт целевой зоны.
     *
     * @param array<int, CardInstanceRecord> $desired Целевой порядок.
     * @param CardInstanceRecord $card Перемещаемая карта.
     * @param int $targetZoneId Целевая зона.
     * @param array<string, mixed> $state Новое состояние.
     *
     * @return void
     */
    private function applyCardMove(
        array $desired,
        CardInstanceRecord $card,
        int $targetZoneId,
        array $state,
    ): void {
        $desiredIds = array_map(static fn (CardInstanceRecord $item): int => $item->getId(), $desired);
        if (!in_array($card->getId(), $desiredIds, true)) {
            $desired[] = $card;
        }

        foreach (array_values($desired) as $position => $item) {
            if ($item->getId() === $card->getId()) {
                $this->instances->update($card->getId(), array_merge($state, [
                    'zone_id' => $targetZoneId,
                    'position' => $position,
                ]));
                continue;
            }

            $this->instances->update($item->getId(), ['position' => $position]);
        }
    }

    /**
     * Нормализует состояние карты при смене зоны.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $target Целевая зона.
     * @param ManifestZone $manifestZone Объявление цели.
     *
     * @return array<string, mixed> Поля состояния.
     */
    private function normalizedState(
        CardInstanceRecord $card,
        CardZoneRecord $target,
        ManifestZone $manifestZone,
    ): array {
        return $this->toolRules->normalizeMoveState($card, $target, $manifestZone);
    }

    /**
     * Проверяет права moveCard на исходную карту и целевую зону.
     *
     * @param CardInstanceRecord $card Карта.
     * @param ManifestZone $sourceManifest Исходное объявление.
     * @param CardZoneRecord $source Исходная зона.
     * @param ManifestZone $targetManifest Целевое объявление.
     * @param CardZoneRecord $target Целевая зона.
     * @param CardTableSeatRecord $seat Стул актора.
     *
     * @return void
     */
    private function assertMovePermissions(
        CardInstanceRecord $card,
        ManifestZone $sourceManifest,
        CardZoneRecord $source,
        ManifestZone $targetManifest,
        CardZoneRecord $target,
        CardTableSeatRecord $seat,
    ): void {
        if (!$this->rules->canActOnCard($card, $sourceManifest, $source, $seat)) {
            throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
        }

        if ($target->getSeatId() !== null && $target->getSeatId() !== $seat->getId()) {
            throw new CardTableDeniedException(
                'Target hand belongs to another seat',
                null,
                ['field' => 'targetZoneId'],
            );
        }

        if (!$this->rules->canUseZone($targetManifest, $target, $seat)) {
            throw new CardTableDeniedException('Target zone access is denied', null, ['field' => 'targetZoneId']);
        }
    }

    /**
     * Требует свою личную зону нужного вида.
     *
     * @param CardTableRecord $table Стол.
     * @param int $tableId Стол.
     * @param int $zoneId Зона.
     * @param CardTableSeatRecord $seat Стул.
     * @param ZoneKind $kind Вид.
     * @param string $field Поле ошибки.
     *
     * @return CardZoneRecord Зона.
     */
    private function requireOwnZone(
        CardTableRecord $table,
        int $tableId,
        int $zoneId,
        CardTableSeatRecord $seat,
        ZoneKind $kind,
        string $field,
    ): CardZoneRecord {
        $zone = $this->requireZone($tableId, $zoneId);
        $manifestZone = $this->requireManifestZone($table, $zone);
        if ($zone->getSeatId() !== $seat->getId() || $manifestZone->getScope() !== ZoneScope::SEAT) {
            throw new CardTableDeniedException('Zone belongs to another seat', null, ['field' => $field]);
        }

        if ($manifestZone->getKind() !== $kind) {
            throw new CardInvalidException('Zone kind is invalid', null, ['field' => $field]);
        }

        return $zone;
    }

    /**
     * Требует, что исходная зона — своя рука.
     *
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone $manifestZone Объявление.
     * @param CardTableSeatRecord $seat Стул.
     *
     * @return void
     */
    private function assertOwnHand(CardZoneRecord $zone, ManifestZone $manifestZone, CardTableSeatRecord $seat): void
    {
        if (
            $zone->getSeatId() !== $seat->getId()
            || $manifestZone->getScope() !== ZoneScope::SEAT
            || $manifestZone->getKind() !== ZoneKind::HAND
        ) {
            throw new CardTableDeniedException('Card is not in actor hand', null, ['field' => 'cardId']);
        }
    }

    /**
     * Проверяет целевую руку другого занятого стула.
     *
     * @param CardTableRecord $table Стол.
     * @param CardZoneRecord $target Зона.
     * @param ManifestZone $manifestZone Объявление.
     * @param CardTableSeatRecord $seat Стул актора.
     * @param array<int, CardTableSeatRecord> $seats Все стулья.
     *
     * @return int Id целевого стула.
     */
    private function assertTargetHand(
        CardTableRecord $table,
        CardZoneRecord $target,
        ManifestZone $manifestZone,
        CardTableSeatRecord $seat,
        array $seats,
    ): int {
        $targetSeatId = $target->getSeatId();
        if (
            $targetSeatId === null
            || $targetSeatId === $seat->getId()
            || $manifestZone->getScope() !== ZoneScope::SEAT
            || $manifestZone->getKind() !== ZoneKind::HAND
        ) {
            throw new CardInvalidException('Target hand is invalid', null, ['field' => 'targetZoneId']);
        }

        $targetSeat = $this->rules->getSeatById($seats, $targetSeatId);
        if (!$targetSeat instanceof CardTableSeatRecord || !$this->rules->isSeatOccupied($table, $targetSeat)) {
            throw new CardInvalidException('Target hand seat is not occupied', null, ['field' => 'targetZoneId']);
        }

        return $targetSeatId;
    }

    /**
     * Проверяет позицию вставки.
     *
     * @param int $position Позиция.
     * @param int $count Размер списка.
     *
     * @return void
     */
    private function assertPosition(int $position, int $count): void
    {
        if ($position < 0 || $position > $count) {
            throw new CardInvalidException('Card target position is invalid', null, ['field' => 'targetPosition']);
        }
    }

    /**
     * Обновляет позиции карт по порядку списка.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     *
     * @return void
     */
    private function applyPositions(array $cards): void
    {
        foreach ($this->zoneOrder->planReindex($cards) as $update) {
            $this->instances->update($update['id'], ['position' => $update['position']]);
        }
    }

    /**
     * Карта, её зона и объявление зоны.
     *
     * @param CardTableRecord $table Стол.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     *
     * @return array{0: CardInstanceRecord, 1: CardZoneRecord, 2: ManifestZone} Контекст.
     */
    private function cardContext(CardTableRecord $table, int $tableId, int $cardId): array
    {
        $card = $this->requireCard($cardId);
        $zone = $this->requireZone($tableId, $card->getZoneId());

        return [$card, $zone, $this->requireManifestZone($table, $zone)];
    }

    /**
     * Карта по id.
     *
     * @param int $cardId Карта.
     *
     * @return CardInstanceRecord Карта.
     */
    private function requireCard(int $cardId): CardInstanceRecord
    {
        try {
            return $this->instances->getById($cardId);
        } catch (CardNotFoundException $exception) {
            throw new CardNotFoundException('Card instance was not found', $exception);
        }
    }

    /**
     * Зона стола по id.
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
        } catch (CardNotFoundException $exception) {
            throw new CardNotFoundException('Card zone was not found', $exception);
        }

        if ($zone->getTableId() !== $tableId) {
            throw new CardNotFoundException('Card zone was not found');
        }

        return $zone;
    }

    /**
     * Объявление зоны по текущему манифесту.
     *
     * @param CardTableRecord $table Стол.
     * @param CardZoneRecord $zone Зона.
     *
     * @return ManifestZone Объявление.
     */
    private function requireManifestZone(CardTableRecord $table, CardZoneRecord $zone): ManifestZone
    {
        return $this->zoneResolver->requireManifestZone($table, $zone);
    }

    /**
     * Требует занятый стул.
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
