<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardOverrideNew;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardLinkRepository;
use Mifrial\Cards\CardTable\Repository\CardOverrideRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\JsonObject;

/**
 * Сценарии фишек и копий экземпляров с отличиями только в оверрайдах.
 */
final class CardTableTokens implements ICardTableTokens
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardTableOverrideRules $overrideRules Правила оверрайдов.
     * @param CardTableZoneOrder $zoneOrder Порядок карт.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardOverrideRepository $overrides Оверрайды.
     * @param CardCounterRepository $counters Счётчики.
     * @param CardLinkRepository $links Связи.
     * @param ICardDefinitions $definitions Определения.
     * @param ICardSets $sets Наборы.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableOverrideRules $overrideRules,
        private readonly CardTableZoneOrder $zoneOrder,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardOverrideRepository $overrides,
        private readonly CardCounterRepository $counters,
        private readonly CardLinkRepository $links,
        private readonly ICardDefinitions $definitions,
        private readonly ICardSets $sets,
    ) {
    }

    /**
     * Создаёт фишку или копию.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $definitionId Определение.
     * @param int|null $sourceInstanceId Исходный экземпляр.
     * @param int $targetZoneId Целевая зона.
     * @param mixed $overrides Сырой список оверрайдов.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function createToken(
        RequestActor $actor,
        int $tableId,
        ?int $definitionId,
        ?int $sourceInstanceId,
        int $targetZoneId,
        mixed $overrides,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.createToken',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $definitionId,
                $sourceInstanceId,
                $targetZoneId,
                $overrides,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $this->assertTokenInput($definitionId, $sourceInstanceId);
                $source = null;
                if ($definitionId !== null) {
                    $resolvedDefinitionId = $this->resolveDefinition($table, $definitionId);
                    $ownerSeatId = $seat->getId();
                } else {
                    $source = $this->requireCard($table->getId(), (int) $sourceInstanceId);
                    $sourceZone = $this->requireZone($table->getId(), $source->getZoneId());
                    $sourceManifest = $this->zoneResolver->requireManifestZone($table, $sourceZone);
                    if (!$this->rules->canActOnCard($source, $sourceManifest, $sourceZone, $seat)) {
                        throw new CardTableDeniedException(
                            'Card source access is denied',
                            null,
                            ['field' => 'sourceInstanceId'],
                        );
                    }

                    $this->toolRules->assertTokenSource($source);
                    $resolvedDefinitionId = (int) $source->getDefinitionId();
                    $ownerSeatId = $source->getOwnerSeatId();
                }

                $targetZone = $this->requireZone($table->getId(), $targetZoneId);
                $targetManifest = $this->zoneResolver->requireManifestZone($table, $targetZone);
                if (!$this->rules->canUseZone($targetManifest, $targetZone, $seat)) {
                    throw new CardTableDeniedException(
                        'Target zone access is denied',
                        null,
                        ['field' => 'targetZoneId'],
                    );
                }

                if ($targetManifest->getKind() === ZoneKind::DECK) {
                    throw new CardInvalidException(
                        'Token cannot be created in deck',
                        null,
                        ['field' => 'targetZoneId'],
                    );
                }

                $manifestRecord = $this->rules->getManifestRecord($table->getRuleset());
                $normalizedOverrides = $this->parseOverrides($manifestRecord, $resolvedDefinitionId, $overrides);
                $targetCards = $this->instances->findByZoneIds([$targetZone->getId()]);
                $position = $this->toolRules->appendPosition($targetCards, 'targetZoneId');
                $controllerSeatId = $targetZone->getSeatId() ?? $seat->getId();
                $faceUp = $targetManifest->getKind() !== ZoneKind::HAND;
                $this->rules->assertVersion($table, $expected);
                $ids = $this->instances->addMany([[
                    'zone_id' => $targetZone->getId(),
                    'definition_id' => $resolvedDefinitionId,
                    'source_instance_id' => $source instanceof CardInstanceRecord ? $source->getId() : null,
                    'owner_seat_id' => $ownerSeatId,
                    'controller_seat_id' => $controllerSeatId,
                    'face_up' => $faceUp,
                    'rotated' => false,
                    'is_token' => true,
                    'position' => $position,
                ],
                ]);
                $newId = $ids[0];
                foreach ($normalizedOverrides as $override) {
                    $this->overrides->add(CardOverrideNew::fromNormalized([
                        'instanceId' => $newId,
                        'field' => $override['field'],
                        'value' => $override['value'],
                        'until' => $override['until'],
                    ]));
                }

                $isPrivate = $this->toolRules->isPrivateZone($targetManifest, $targetZone);
                $publicFace = $faceUp && !$isPrivate;

                return [
                    'metaDraft' => [
                        'visibility' => $publicFace ? 'public' : 'private',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $newId,
                            'definitionId' => $resolvedDefinitionId,
                            'publicFace' => $publicFace,
                        ],
                        'details' => [
                            'copy' => $sourceInstanceId !== null,
                            'targetZoneKind' => $targetManifest->getKind()->value,
                            'inHand' => $targetManifest->getKind() === ZoneKind::HAND,
                        ],
                    ],
                    'tableValues' => [],
                    'keys' => $this->deliveryKeys($newId, $targetZone),
                ];
            },
            $seatId,
        );
    }

    /**
     * Удаляет фишку.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Фишка.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function deleteToken(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.deleteToken',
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
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $card = $this->requireCard($table->getId(), $cardId);
                $zone = $this->requireZone($table->getId(), $card->getZoneId());
                $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                if (!$card->isToken()) {
                    throw new CardInvalidException('Only token may be deleted', null, ['field' => 'cardId']);
                }

                $cards = $this->zoneOrder->sort($this->instances->findByZoneIds([$zone->getId()]));
                $remaining = $this->zoneOrder->withoutCard($cards, $card->getId());
                $this->rules->assertVersion($table, $expected);
                $this->links->deleteByInstanceIds([$card->getId()]);
                $this->overrides->deleteByInstanceIds([$card->getId()]);
                $this->counters->deleteByTarget($table->getId(), CounterTargetType::CARD, [$card->getId()]);
                $this->instances->delete($card->getId());
                $this->applyPositions($remaining);
                $meta = $this->metaDraft($card, $zone, $manifestZone, 1);

                return [
                    'metaDraft' => $meta,
                    'tableValues' => [],
                    'keys' => $this->deliveryKeys($card->getId(), $zone),
                ];
            },
            $seatId,
        );
    }

    /**
     * Превращает фишку в обычную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Фишка.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function convertToken(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.convertToken',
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
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $card = $this->requireCard($table->getId(), $cardId);
                $zone = $this->requireZone($table->getId(), $card->getZoneId());
                $manifestZone = $this->zoneResolver->requireManifestZone($table, $zone);
                if (!$this->rules->canActOnCard($card, $manifestZone, $zone, $seat)) {
                    throw new CardTableDeniedException('Card access is denied', null, ['field' => 'cardId']);
                }

                if (!$card->isToken()) {
                    throw new CardInvalidException('Only token may be converted', null, ['field' => 'cardId']);
                }

                if ($card->getDefinitionId() === null) {
                    throw new CardInvalidException('Token has no definition', null, ['field' => 'cardId']);
                }

                $this->rules->assertVersion($table, $expected);
                $this->instances->update($card->getId(), ['is_token' => false, 'source_instance_id' => null]);
                $this->overrides->deleteByInstanceAndField($card->getId(), CardTableLimits::DESTROY_AT_TURN_END);
                $meta = $this->metaDraft($card, $zone, $manifestZone, 1);

                return [
                    'metaDraft' => $meta,
                    'tableValues' => [],
                    'keys' => $this->deliveryKeys($card->getId(), $zone),
                ];
            },
            $seatId,
        );
    }

    /**
     * Проверяет XOR определения и исходного экземпляра.
     *
     * @param int|null $definitionId Определение.
     * @param int|null $sourceInstanceId Исходник.
     *
     * @return void
     */
    private function assertTokenInput(?int $definitionId, ?int $sourceInstanceId): void
    {
        if ($definitionId === null && $sourceInstanceId === null) {
            throw new CardInvalidException('Token definition is required', null, ['field' => 'definitionId']);
        }

        if ($definitionId !== null && $sourceInstanceId !== null) {
            throw new CardInvalidException('Token source is ambiguous', null, ['field' => 'sourceInstanceId']);
        }
    }

    /**
     * Проверяет активное определение/набор/типы для фишки.
     *
     * @param CardTableRecord $table Стол.
     * @param int $definitionId Определение.
     *
     * @return int Id определения.
     */
    private function resolveDefinition(CardTableRecord $table, int $definitionId): int
    {
        try {
            $definition = $this->definitions->getDefinition($definitionId, true);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card definition was not found');
        }

        try {
            $set = $this->sets->getSet($definition->getSetId(), true);
        } catch (CardNotFoundException) {
            throw new CardNotFoundException('Card set was not found');
        }

        $manifestRecord = $this->rules->getManifestRecord($table->getRuleset());
        $this->toolRules->assertTokenDefinition($table, $manifestRecord, $definition, $set);

        return $definition->getId();
    }

    /**
     * Строгий разбор списка стартовых оверрайдов.
     *
     * @param RuleSetRecord $manifestRecord Система правил.
     * @param int $definitionId Определение фишки.
     * @param mixed $raw Сырой список.
     *
     * @return array<int, array{field: string, value: mixed, until: string}> Нормализованные оверрайды.
     */
    private function parseOverrides(RuleSetRecord $manifestRecord, int $definitionId, mixed $raw): array
    {
        if ($raw instanceof JsonObject || !is_array($raw) || !array_is_list($raw)) {
            throw new CardInvalidException('Card token overrides must be a list', null, ['field' => 'overrides']);
        }

        $result = [];
        $seen = [];
        foreach ($raw as $index => $element) {
            $members = $this->overrideMembers($element, $index);
            $code = $this->overrideRules->normalizeFieldCode($members['field'], 'overrides.' . $index . '.field');
            if (isset($seen[$code])) {
                throw new CardInvalidException(
                    'Card token override field is duplicated',
                    null,
                    ['field' => 'overrides.' . $index . '.field'],
                );
            }

            $seen[$code] = true;
            $result[] = $this->overrideRules->normalizeOverride(
                $manifestRecord,
                $definitionId,
                true,
                $code,
                $members['value'],
                $members['until'],
                'overrides.' . $index . '.field',
                'overrides.' . $index . '.value',
                'overrides.' . $index . '.until',
            );
        }

        return $result;
    }

    /**
     * Проверяет строгий объект оверрайда.
     *
     * @param mixed $element Элемент списка.
     * @param int $index Индекс.
     *
     * @return array{field: mixed, value: mixed, until: mixed} Поля.
     */
    private function overrideMembers(mixed $element, int $index): array
    {
        if ($element instanceof JsonObject) {
            $map = $element->getMembers();
        } elseif (is_array($element) && $element !== [] && !array_is_list($element)) {
            $map = $element;
        } else {
            throw new CardInvalidException(
                'Card token override must be an object',
                null,
                ['field' => 'overrides.' . $index],
            );
        }

        if (
            count($map) !== 3
            || !array_key_exists('field', $map)
            || !array_key_exists('value', $map)
            || !array_key_exists('until', $map)
        ) {
            throw new CardInvalidException(
                'Card token override has invalid keys',
                null,
                ['field' => 'overrides.' . $index],
            );
        }

        return ['field' => $map['field'], 'value' => $map['value'], 'until' => $map['until']];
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
     * Ключи outbox карты, её зоны и стула зоны.
     *
     * @param int $cardId Экземпляр.
     * @param CardZoneRecord $zone Зона.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function deliveryKeys(int $cardId, CardZoneRecord $zone): array
    {
        $keys = [
            ['type' => 'card', 'id' => $cardId],
            ['type' => 'zone', 'id' => $zone->getId()],
        ];
        if ($zone->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $zone->getSeatId()];
        }

        return $keys;
    }

    /**
     * Черновик метаданных команды над картой.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone $manifestZone Объявление.
     * @param int $affectedCount Число затронутых.
     *
     * @return array<string, mixed> Черновик.
     */
    private function metaDraft(
        CardInstanceRecord $card,
        CardZoneRecord $zone,
        ManifestZone $manifestZone,
        int $affectedCount,
    ): array {
        $isPrivate = $this->toolRules->isPrivateZone($manifestZone, $zone);
        $publicFace = !$isPrivate && $this->toolRules->isPublicCardFace($card, $zone, $manifestZone);

        return [
            'visibility' => $isPrivate ? 'private' : 'public',
            'affectedCount' => $affectedCount,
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
