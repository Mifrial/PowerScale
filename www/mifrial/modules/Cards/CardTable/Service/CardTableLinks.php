<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardLinkNew;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardLinkRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Сценарии создания и удаления связей карт attach/embed.
 */
final class CardTableLinks implements ICardTableLinks
{
    /**
     * Создаёт сценарий.
     *
     * @param CardTableMutationRunner $runner Каркас мутаций.
     * @param CardTableRules $rules Правила.
     * @param CardTableZoneResolver $zoneResolver Резолвер зон.
     * @param CardTableToolRules $toolRules Правила инструментов.
     * @param CardTableLinkRules $linkRules Правила связей.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardLinkRepository $links Связи.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableMutationRunner $runner,
        private readonly CardTableRules $rules,
        private readonly CardTableZoneResolver $zoneResolver,
        private readonly CardTableToolRules $toolRules,
        private readonly CardTableLinkRules $linkRules,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardLinkRepository $links,
    ) {
    }

    /**
     * Создаёт связь.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $parentInstanceId Родитель.
     * @param int $childInstanceId Потомок.
     * @param string $kind Вид.
     * @param int|null $position Позиция.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function linkCard(
        RequestActor $actor,
        int $tableId,
        int $parentInstanceId,
        int $childInstanceId,
        string $kind,
        ?int $position,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.linkCard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $parentInstanceId,
                $childInstanceId,
                $kind,
                $position,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                $parsedKind = $this->linkRules->normalizeKind($kind);
                $parent = $this->requireCard($table->getId(), $parentInstanceId);
                $parentZone = $this->requireZone($table->getId(), $parent->getZoneId());
                $parentManifest = $this->zoneResolver->requireManifestZone($table, $parentZone);
                $child = $this->requireCard($table->getId(), $childInstanceId);
                $childZone = $this->requireZone($table->getId(), $child->getZoneId());
                $childManifest = $this->zoneResolver->requireManifestZone($table, $childZone);
                if (!$this->rules->canActOnCard($parent, $parentManifest, $parentZone, $seat)) {
                    throw new CardTableDeniedException(
                        'Parent card access is denied',
                        null,
                        ['field' => 'parentInstanceId'],
                    );
                }

                if (!$this->rules->canActOnCard($child, $childManifest, $childZone, $seat)) {
                    throw new CardTableDeniedException(
                        'Child card access is denied',
                        null,
                        ['field' => 'childInstanceId'],
                    );
                }

                $this->linkRules->assertNotSelf($parent->getId(), $child->getId());
                $existingLinks = $this->links->findByTableId($table->getId());
                $this->linkRules->assertUnique($existingLinks, $parent->getId(), $child->getId(), $parsedKind);
                $this->linkRules->assertNoCycle($existingLinks, $parent->getId(), $child->getId());
                $normalizedPosition = $this->linkRules->normalizePosition(
                    $existingLinks,
                    $parent->getId(),
                    $parsedKind,
                    $position,
                );
                $this->rules->assertVersion($table, $expected);
                $this->links->add(CardLinkNew::fromNormalized([
                    'tableId' => $table->getId(),
                    'parentInstanceId' => $parent->getId(),
                    'childInstanceId' => $child->getId(),
                    'kind' => $parsedKind,
                    'position' => $normalizedPosition,
                ]));
                $parentPublic = $this->isPublicCard($parent, $parentZone, $parentManifest);
                $childPublic = $this->isPublicCard($child, $childZone, $childManifest);
                $isPrivate = !$parentPublic || !$childPublic;
                $publicFace = !$isPrivate;

                return [
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $parent->getId(),
                            'definitionId' => $parent->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'relatedCard' => [
                            'id' => $child->getId(),
                            'definitionId' => $child->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'details' => ['kind' => $parsedKind->value],
                    ],
                    'tableValues' => [],
                    'keys' => array_merge(
                        $this->deliveryKeys($parent, $parentZone),
                        $this->deliveryKeys($child, $childZone),
                    ),
                ];
            },
            $seatId,
        );
    }

    /**
     * Удаляет связь.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $linkId Связь.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function unlinkCard(
        RequestActor $actor,
        int $tableId,
        int $linkId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta {
        return $this->runner->run(
            $actor,
            'cardTable.unlinkCard',
            $tableId,
            $expectedVersion,
            CardTableMutationPolicy::runningSeated(),
            function (
                CardTableRecord $table,
                ?CardTableSeatRecord $seat,
                array $_seats,
                int $expected,
            ) use (
                $linkId,
            ): array {
                unset($_seats);
                $seat = $this->requireSeat($seat);
                try {
                    $link = $this->links->getById($linkId);
                } catch (CardNotFoundException) {
                    throw new CardNotFoundException('Card link was not found');
                }

                if ($link->getTableId() !== $table->getId()) {
                    throw new CardNotFoundException('Card link was not found');
                }

                $parent = $this->requireCard($table->getId(), $link->getParentInstanceId());
                $parentZone = $this->requireZone($table->getId(), $parent->getZoneId());
                $parentManifest = $this->zoneResolver->requireManifestZone($table, $parentZone);
                $child = $this->requireCard($table->getId(), $link->getChildInstanceId());
                $childZone = $this->requireZone($table->getId(), $child->getZoneId());
                $childManifest = $this->zoneResolver->requireManifestZone($table, $childZone);
                if (
                    !$this->rules->canActOnCard($parent, $parentManifest, $parentZone, $seat)
                    || !$this->rules->canActOnCard($child, $childManifest, $childZone, $seat)
                ) {
                    throw new CardTableDeniedException('Card link access is denied', null, ['field' => 'linkId']);
                }

                $this->rules->assertVersion($table, $expected);
                $this->links->delete($link->getId());
                $parentPublic = $this->isPublicCard($parent, $parentZone, $parentManifest);
                $childPublic = $this->isPublicCard($child, $childZone, $childManifest);
                $isPrivate = !$parentPublic || !$childPublic;
                $publicFace = !$isPrivate;

                return [
                    'metaDraft' => [
                        'visibility' => $isPrivate ? 'private' : 'public',
                        'affectedCount' => 1,
                        'card' => [
                            'id' => $parent->getId(),
                            'definitionId' => $parent->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'relatedCard' => [
                            'id' => $child->getId(),
                            'definitionId' => $child->getDefinitionId(),
                            'publicFace' => $publicFace,
                        ],
                        'details' => ['kind' => $link->getKind()->value],
                    ],
                    'tableValues' => [],
                    'keys' => array_merge(
                        $this->deliveryKeys($parent, $parentZone),
                        $this->deliveryKeys($child, $childZone),
                    ),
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
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     *
     * @return array<int, array{type: string, id: int}> Ключи.
     */
    private function deliveryKeys(CardInstanceRecord $card, CardZoneRecord $zone): array
    {
        $keys = [
            ['type' => 'card', 'id' => $card->getId()],
            ['type' => 'zone', 'id' => $zone->getId()],
        ];
        if ($zone->getSeatId() !== null) {
            $keys[] = ['type' => 'seat', 'id' => $zone->getSeatId()];
        }

        return $keys;
    }

    /**
     * Публично ли видна карта лицом.
     *
     * @param CardInstanceRecord $card Карта.
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone $manifestZone Объявление.
     *
     * @return bool Признак.
     */
    private function isPublicCard(CardInstanceRecord $card, CardZoneRecord $zone, ManifestZone $manifestZone): bool
    {
        return !$this->toolRules->isPrivateZone($manifestZone, $zone)
            && $this->toolRules->isPublicCardFace($card, $zone, $manifestZone);
    }
}
