<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Сценарии LIFO-стека: push, pop и перенос стека в кладбище.
 */
final class CardTableStack implements ICardTableStack
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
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
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableZoneOrder $zoneOrder,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
    ) {
    }

    /**
     * Кладёт карту на верх стека.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $stackZoneId Зона стека.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function pushToStack(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $stackZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.pushToStack',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $cardId,
                $stackZoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $stack = $this->requireZone($table->getId(), $stackZoneId);
                $stackManifest = $this->zoneResolver->requireManifestZone($table, $stack);
                if ($stackManifest->getKind() !== ZoneKind::STACK) {
                    throw new CardInvalidException('Zone is not a stack', null, ['field' => 'stackZoneId']);
                }

                if (!$this->rules->canUseZone($stackManifest, $stack, $seat)) {
                    throw new CardTableDeniedException('Stack access is denied', null, ['field' => 'stackZoneId']);
                }

                $card = $this->requireCard($table->getId(), $cardId);
                $source = $this->requireZone($table->getId(), $card->getZoneId());
                $sourceManifest = $this->zoneResolver->requireManifestZone($table, $source);
                if (!$this->rules->canActOnCard($card, $sourceManifest, $source, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                if ($source->getId() === $stack->getId()) {
                    throw new CardInvalidException('Card is already in this stack', null, ['field' => 'stackZoneId']);
                }

                $sourceCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$source->getId()]));
                if ($sourceManifest->getKind() === ZoneKind::STACK) {
                    $top = $this->zoneOrder->stackTop($sourceCards);
                    if (!$top instanceof CardInstanceRecord || $top->getId() !== $card->getId()) {
                        throw new CardInvalidException('Only stack top may be moved', null, ['field' => 'cardId']);
                    }
                }

                $stackCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$stack->getId()]));
                $position = $this->toolRules->appendPosition($stackCards, 'stackZoneId');
                $state = $this->toolRules->normalizeMoveState($card, $stack, $stackManifest);
                $remaining = $this->zoneOrder->withoutCard($sourceCards, $card->getId());
                $this->rules->assertVersion($table, $expected);
                $this->applyPositions($remaining);
                $this->applyPositions($stackCards);
                $this->instances->update($card->getId(), array_merge($state, [
                    'zone_id' => $stack->getId(),
                    'position' => count($stackCards),
                ]));
                $meta = $this->metaDraft($card, $source, $sourceManifest, $stack, $stackManifest, $state['face_up']);

                return [
                    'metaDraft' => $meta,
                    'tableValues' => [],
                    'keys' => $this->moveKeys($card->getId(), $source, $stack),
                ];
            },
            $seatId,
        );
    }

    /**
     * Снимает верхнюю карту стека.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $stackZoneId Зона стека.
     * @param int $targetZoneId Целевая зона.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function popFromStack(
        RequestActor $actor,
        int $tableId,
        int $stackZoneId,
        int $targetZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.popFromStack',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $stackZoneId,
                $targetZoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $stack = $this->requireZone($table->getId(), $stackZoneId);
                $stackManifest = $this->zoneResolver->requireManifestZone($table, $stack);
                if ($stackManifest->getKind() !== ZoneKind::STACK) {
                    throw new CardInvalidException('Zone is not a stack', null, ['field' => 'stackZoneId']);
                }

                if (!$this->rules->canUseZone($stackManifest, $stack, $seat)) {
                    throw new CardTableDeniedException('Stack access is denied', null, ['field' => 'stackZoneId']);
                }

                $target = $this->requireZone($table->getId(), $targetZoneId);
                $targetManifest = $this->zoneResolver->requireManifestZone($table, $target);
                if ($target->getId() === $stack->getId()) {
                    throw new CardInvalidException('Target zone is the same stack', null, ['field' => 'targetZoneId']);
                }

                if ($target->getSeatId() !== null && $target->getSeatId() !== $seat->getId()) {
                    throw new CardTableDeniedException(
                        'Target zone access is denied',
                        null,
                        ['field' => 'targetZoneId'],
                    );
                }

                if (!$this->rules->canUseZone($targetManifest, $target, $seat)) {
                    throw new CardTableDeniedException(
                        'Target zone access is denied',
                        null,
                        ['field' => 'targetZoneId'],
                    );
                }

                $stackCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$stack->getId()]));
                $top = $this->zoneOrder->stackTop($stackCards);
                if (!$top instanceof CardInstanceRecord) {
                    throw new CardInvalidException('Stack is empty', null, ['field' => 'stackZoneId']);
                }

                if (!$this->rules->canActOnCard($top, $stackManifest, $stack, $seat)) {
                    throw new CardTableDeniedException('Stack top access is denied', null, ['field' => 'stackZoneId']);
                }

                $targetCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$target->getId()]));
                $this->toolRules->appendPosition($targetCards, 'targetZoneId');
                $state = $this->toolRules->normalizeMoveState($top, $target, $targetManifest);
                $remaining = $this->zoneOrder->withoutCard($stackCards, $top->getId());
                $this->rules->assertVersion($table, $expected);
                $this->applyPositions($remaining);
                $this->applyPositions($targetCards);
                $this->instances->update($top->getId(), array_merge($state, [
                    'zone_id' => $target->getId(),
                    'position' => count($targetCards),
                ]));
                $meta = $this->metaDraft($top, $stack, $stackManifest, $target, $targetManifest, $state['face_up']);

                return [
                    'metaDraft' => $meta,
                    'tableValues' => [],
                    'keys' => $this->moveKeys($top->getId(), $stack, $target),
                ];
            },
            $seatId,
        );
    }

    /**
     * Переносит все карты стека в кладбище.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $stackZoneId Зона стека.
     * @param int $graveyardZoneId Кладбище.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function stackToGraveyard(
        RequestActor $actor,
        int $tableId,
        int $stackZoneId,
        int $graveyardZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.stackToGraveyard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $actor,
                $stackZoneId,
                $graveyardZoneId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                if (
                    $table->getHostId() !== $actor->getUserId()
                    && $table->getTurnSeatId() !== $seat->getId()
                ) {
                    throw new CardTableDeniedException('Only host or turn player may clear stack');
                }

                $stack = $this->requireZone($table->getId(), $stackZoneId);
                $stackManifest = $this->zoneResolver->requireManifestZone($table, $stack);
                if ($stackManifest->getKind() !== ZoneKind::STACK) {
                    throw new CardInvalidException('Zone is not a stack', null, ['field' => 'stackZoneId']);
                }

                if (!$this->rules->canUseZone($stackManifest, $stack, $seat)) {
                    throw new CardTableDeniedException('Stack access is denied', null, ['field' => 'stackZoneId']);
                }

                $graveyard = $this->requireZone($table->getId(), $graveyardZoneId);
                $graveyardManifest = $this->zoneResolver->requireManifestZone($table, $graveyard);
                if ($graveyardManifest->getKind() !== ZoneKind::GRAVEYARD) {
                    throw new CardInvalidException(
                        'Zone is not a graveyard',
                        null,
                        ['field' => 'graveyardZoneId'],
                    );
                }

                if (!$this->rules->canUseZone($graveyardManifest, $graveyard, $seat)) {
                    throw new CardTableDeniedException(
                        'Graveyard access is denied',
                        null,
                        ['field' => 'graveyardZoneId'],
                    );
                }

                $stackCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$stack->getId()]));
                foreach ($stackCards as $card) {
                    if (!$this->rules->canActOnCard($card, $stackManifest, $stack, $seat)) {
                        throw new CardTableDeniedException(
                            'Stack card access is denied',
                            null,
                            ['field' => 'stackZoneId'],
                        );
                    }
                }

                if ($stackCards === []) {
                    $this->rules->assertVersion($table, $expected);

                    return [
                        'metaDraft' => ['visibility' => 'public', 'affectedCount' => 0, 'card' => null],
                        'tableValues' => [],
                        'keys' => $this->graveyardKeys([], $stack, $graveyard),
                    ];
                }

                $graveyardCards = $this->zoneOrder->sort($this->instances->findByZoneIds([$graveyard->getId()]));
                $this->assertGraveyardCapacity($graveyardCards, count($stackCards));
                $this->rules->assertVersion($table, $expected);
                $base = count($graveyardCards);
                foreach ($graveyardCards as $index => $existing) {
                    $this->instances->update($existing->getId(), ['position' => $index]);
                }

                $targetSeatId = $graveyard->getSeatId();
                $allPublic = true;
                foreach ($stackCards as $offset => $card) {
                    if (!$this->toolRules->isPublicCardFace($card, $stack, $stackManifest)) {
                        $allPublic = false;
                    }

                    $values = [
                        'zone_id' => $graveyard->getId(),
                        'position' => $base + $offset,
                    ];
                    if ($targetSeatId !== null) {
                        $values['controller_seat_id'] = $targetSeatId;
                    }

                    $this->instances->update($card->getId(), $values);
                }

                $isPrivate = !$allPublic || $this->toolRules->isPrivateZone($graveyardManifest, $graveyard);
                $singleCard = count($stackCards) === 1 ? $stackCards[0] : null;
                $draftCard = null;
                if (!$isPrivate && $singleCard instanceof CardInstanceRecord) {
                    $draftCard = [
                        'id' => $singleCard->getId(),
                        'definitionId' => $singleCard->getDefinitionId(),
                        'publicFace' => true,
                    ];
                }

                return [
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => count($stackCards),
                        'card' => $draftCard,
                    ],
                    'tableValues' => [],
                    'keys' => $this->graveyardKeys($stackCards, $stack, $graveyard),
                ];
            },
            $seatId,
        );
    }

    /**
     * Ключи outbox перемещения одной карты между зонами.
     *
     * @param int $cardId Карта.
     * @param CardZoneRecord $source Исходная зона.
     * @param CardZoneRecord $target Целевая зона.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function moveKeys(int $cardId, CardZoneRecord $source, CardZoneRecord $target): array
    {
        $keys = [
            ['type' => 'card', 'id' => $cardId],
            ['type' => 'zone', 'id' => $source->getId()],
            ['type' => 'zone', 'id' => $target->getId()],
        ];
        if ($source->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $source->getSeatId()];
        }

        if ($target->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $target->getSeatId()];
        }

        return $keys;
    }

    /**
     * Ключи outbox переноса стека в кладбище.
     *
     * @param array<int, CardInstanceRecord> $cards Перенесённые карты.
     * @param CardZoneRecord $stack Стек.
     * @param CardZoneRecord $graveyard Кладбище.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function graveyardKeys(array $cards, CardZoneRecord $stack, CardZoneRecord $graveyard): array
    {
        $keys = [
            ['type' => 'zone', 'id' => $stack->getId()],
            ['type' => 'zone', 'id' => $graveyard->getId()],
        ];
        if ($stack->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $stack->getSeatId()];
        }

        if ($graveyard->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $graveyard->getSeatId()];
        }

        foreach ($cards as $card) {
            $keys[] = ['type' => 'card', 'id' => $card->getId()];
        }

        return $keys;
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
     * Экземпляр стола.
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
     * Черновик метаданных переноса карты.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $source Исходная зона.
     * @param ManifestZone $sourceManifest Исходное объявление.
     * @param CardZoneRecord $target Целевая зона.
     * @param ManifestZone $targetManifest Целевое объявление.
     * @param bool $faceUp Лицом вверх после переноса.
     *
     * @return array<string, mixed> Черновик.
     */
    private function metaDraft(
        CardInstanceRecord $card,
        CardZoneRecord $source,
        ManifestZone $sourceManifest,
        CardZoneRecord $target,
        ManifestZone $targetManifest,
        bool $faceUp,
    ): array {
        $isPrivate = $this->toolRules->isPrivateZone($sourceManifest, $source)
            || $this->toolRules->isPrivateZone($targetManifest, $target)
            || !$faceUp;
        $publicFace = !$isPrivate && $this->toolRules->isPublicCardFace($card, $target, $targetManifest, $faceUp);

        return [
            'visibility' => $publicFace ? 'public' : 'private',
            'affectedCount' => 1,
            'card' => [
                'id' => $card->getId(),
                'definitionId' => $card->getDefinitionId(),
                'publicFace' => $publicFace,
            ],
        ];
    }

    /**
     * Обновляет позиции карт по порядку.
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
}
