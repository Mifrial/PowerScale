<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneVisibility;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Собирает приватные JSON-проекции стола под актора.
 */
final class CardTableViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param ICardDefinitionViews $definitionViews Виды определений.
     * @param CardTableRules $rules Правила.
     * @param CardTableToolsProjection $toolsProjection Проекция инструментов.
     * @param CardTablePrivacy $privacy Правило приватности зон.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardDefinitionViews $definitionViews,
        private readonly CardTableRules $rules,
        private readonly CardTableToolsProjection $toolsProjection = new CardTableToolsProjection(),
        private readonly CardTablePrivacy $privacy = new CardTablePrivacy(),
    ) {
    }

    /**
     * Собирает JSON-вид стола под актора.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param RequestActor $actor Актор.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(CardTableSnapshot $snapshot, RequestActor $actor): array
    {
        unset($actor);
        $table = $snapshot->getTable();
        $mySeatId = $snapshot->getActiveSeatId();
        $preparing = $table->getStatus() === TableStatus::PREPARING;
        $open = $snapshot->getAccess() === 'open';
        $manifest = $snapshot->getManifest();
        $mode = $this->rules->findMode($manifest->getManifest(), $table->getMode());
        $counterGroups = $preparing ? [] : $this->toolsProjection->groupCounters($snapshot->getCounterRecords());
        $zones = [];
        $visibleCardIds = [];
        if (!$preparing) {
            [$zones, $visibleCardIds] = $this->assembleZones($snapshot, $mode, $mySeatId, $counterGroups);
        }

        $links = $preparing ? [] : $this->toolsProjection->visibleLinks($snapshot, $visibleCardIds);
        $offers = $preparing ? [] : $this->assembleOffers($snapshot, $mode, $mySeatId, $counterGroups);
        $canSeeChat = in_array($snapshot->getAccess(), ['host', 'seat'], true);

        return [
            'table' => $this->assembleTable($table, $counterGroups, $canSeeChat),
            'manifest' => $manifest->getManifest()->toArray(),
            'seats' => $this->assembleSeats($snapshot, $counterGroups, $preparing),
            'setup' => $preparing && !$open
                ? $this->assembleSetup($snapshot, $mode, $mySeatId)
                : null,
            'mySeatId' => $mySeatId,
            'access' => $snapshot->getAccess(),
            'zones' => $zones,
            'links' => $links,
            'offers' => $offers,
        ];
    }

    /**
     * JSON таблицы.
     *
     * @param CardTableRecord $table Стол.
     * @param array<string, array<int, array{type: string, count: int}>> $counterGroups Счётчики.
     * @param bool $canSeeChat Отдавать ли chatId участнику чата.
     *
     * @return array<string, mixed> JSON.
     */
    private function assembleTable(CardTableRecord $table, array $counterGroups, bool $canSeeChat): array
    {
        return [
            'id' => $table->getId(),
            'hostId' => $table->getHostId(),
            'ruleset' => $table->getRuleset(),
            'mode' => $table->getMode(),
            'hotSeat' => $table->isHotSeat(),
            'name' => $table->getName(),
            'status' => $table->getStatus()->value,
            'version' => $table->getVersion(),
            'chatId' => $canSeeChat ? $table->getChatId() : null,
            'turnSeatId' => $table->getTurnSeatId(),
            'round' => $table->getRound(),
            'phase' => $table->getPhase(),
            'createdAt' => $table->getCreatedAt()->toUnix(),
            'updatedAt' => $table->getUpdatedAt()->toUnix(),
            'counters' => $this->toolsProjection->countersFor(
                $counterGroups,
                CounterTargetType::TABLE,
                $table->getId(),
            ),
        ];
    }

    /**
     * JSON стульев со счётчиками рук и целей.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param array<string, array<int, array{type: string, count: int}>> $counterGroups Счётчики.
     * @param bool $preparing Подготовка.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function assembleSeats(CardTableSnapshot $snapshot, array $counterGroups, bool $preparing): array
    {
        $table = $snapshot->getTable();
        $zoneById = [];
        foreach ($snapshot->getZones() as $zone) {
            $zoneById[$zone->getId()] = $zone;
        }

        $handCounts = [];
        foreach ($snapshot->getInstances() as $instance) {
            $zone = $zoneById[$instance->getZoneId()] ?? null;
            if ($zone === null || $zone->getSeatId() === null) {
                continue;
            }

            $handZone = $this->zoneIsHand($snapshot, $zone);
            if ($handZone) {
                $handCounts[$zone->getSeatId()] = ($handCounts[$zone->getSeatId()] ?? 0) + 1;
            }
        }

        $seats = [];
        $hotSeat = $table->isHotSeat();
        foreach ($snapshot->getSeats() as $seat) {
            $seats[] = [
                'id' => $seat->getId(),
                'position' => $seat->getPosition(),
                'turnOrder' => $seat->getTurnOrder(),
                'userId' => $hotSeat ? $table->getHostId() : $seat->getUserId(),
                'reservedUserId' => $hotSeat ? null : $seat->getReservedUserId(),
                'deckId' => $seat->getDeckId(),
                'isHost' => $hotSeat
                    ? $seat->getPosition() === 1
                    : $seat->getUserId() === $table->getHostId(),
                'handCount' => $handCounts[$seat->getId()] ?? 0,
                'counters' => $preparing
                    ? []
                    : $this->toolsProjection->countersFor($counterGroups, CounterTargetType::SEAT, $seat->getId()),
            ];
        }

        return $seats;
    }

    /**
     * JSON сетапа подготовки.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param ManifestMode|null $mode Режим.
     * @param int|null $mySeatId Стул актора.
     *
     * @return array<string, mixed>|null JSON.
     */
    private function assembleSetup(CardTableSnapshot $snapshot, ?ManifestMode $mode, ?int $mySeatId): ?array
    {
        if ($mode === null) {
            return null;
        }

        $choices = $snapshot->getSetupChoices();
        $seatSetups = [];
        foreach ($snapshot->getSeats() as $seat) {
            $seatChoices = array_values(array_filter(
                $choices,
                static fn (TableSetupChoiceRecord $row): bool => $row->getSeatId() === $seat->getId(),
            ));
            $seatSetups[] = [
                'seatId' => $seat->getId(),
                'deckId' => $seat->getDeckId(),
                'zones' => $this->groupChoiceZones($seatChoices, $mode, $seat->getId(), $mySeatId),
            ];
        }

        $tableChoices = array_values(array_filter(
            $choices,
            static fn (TableSetupChoiceRecord $row): bool => $row->getSeatId() === null,
        ));

        return [
            'seats' => $seatSetups,
            'tableZones' => $this->groupChoiceZones($tableChoices, $mode, null, $mySeatId),
        ];
    }

    /**
     * Группирует выборы manual-зоны по коду в порядке манифеста.
     *
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     * @param ManifestMode $mode Режим.
     * @param int|null $seatId Стул (или таблица).
     * @param int|null $mySeatId Стул актора.
     *
     * @return array<int, array{zoneCode: string, definitionIds: array<int, int>}> JSON.
     */
    private function groupChoiceZones(
        array $choices,
        ManifestMode $mode,
        ?int $seatId,
        ?int $mySeatId,
    ): array {
        $grouped = [];
        foreach ($choices as $choice) {
            $zone = $this->rules->findZone($mode, $choice->getZoneCode());
            if (!$this->isShownChoiceZone($zone, $seatId)) {
                continue;
            }

            if ($seatId !== null && $seatId !== $mySeatId && $zone->getVisibility() === ZoneVisibility::PRIVATE) {
                continue;
            }

            $grouped[$choice->getZoneCode()][] = $choice;
        }

        $result = [];
        foreach ($mode->getZones() as $zone) {
            $rows = $grouped[$zone->getCode()] ?? [];
            if ($rows === []) {
                continue;
            }

            usort(
                $rows,
                static fn (TableSetupChoiceRecord $a, TableSetupChoiceRecord $b): int => $a->getPosition()
                    <=> $b->getPosition(),
            );
            $result[] = [
                'zoneCode' => $zone->getCode(),
                'definitionIds' => array_map(
                    static fn (TableSetupChoiceRecord $row): int => $row->getDefinitionId(),
                    $rows,
                ),
            ];
        }

        return $result;
    }

    /**
     * Показывается ли сохранённая зона в активном сетапе.
     *
     * @param ManifestZone|null $zone Зона.
     * @param int|null $seatId Стул.
     *
     * @return bool Признак.
     */
    private function isShownChoiceZone(?ManifestZone $zone, ?int $seatId): bool
    {
        if ($zone === null || !$zone->isActive() || $zone->getStarting()->getSource() !== StartingSource::MANUAL) {
            return false;
        }

        $scopeMatches = $seatId === null
            ? $zone->getScope()->value === 'table'
            : $zone->getScope()->value === 'seat';

        return $scopeMatches;
    }

    /**
     * JSON материализованных зон с приватной проекцией карт.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param ManifestMode|null $mode Режим.
     * @param int|null $mySeatId Стул актора.
     * @param array<string, array<int, array{type: string, count: int}>> $counterGroups Счётчики.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, true>} JSON и видимые карты.
     */
    private function assembleZones(
        CardTableSnapshot $snapshot,
        ?ManifestMode $mode,
        ?int $mySeatId,
        array $counterGroups,
    ): array {
        $zoneOrder = $this->zoneOrderMap($mode);
        $sortedZones = $snapshot->getZones();
        usort($sortedZones, static function (CardZoneRecord $a, CardZoneRecord $b) use ($zoneOrder): int {
            $orderA = $zoneOrder[$a->getCode()] ?? PHP_INT_MAX;
            $orderB = $zoneOrder[$b->getCode()] ?? PHP_INT_MAX;
            return [$orderA, $a->getCode(), $a->getSeatId() ?? 0, $a->getId()]
                <=> [$orderB, $b->getCode(), $b->getSeatId() ?? 0, $b->getId()];
        });

        $cardsByZone = [];
        foreach ($snapshot->getInstances() as $instance) {
            $cardsByZone[$instance->getZoneId()][] = $instance;
        }

        $prepared = $this->maskZones($sortedZones, $cardsByZone, $mode, $mySeatId);
        $visibleCardIds = $this->visibleCardIds($prepared);
        $overrides = $this->toolsProjection->groupOverrides($snapshot->getOverrideRecords(), $visibleCardIds);
        $definitions = $this->loadDefinitionViews($prepared);
        $result = [];
        foreach ($prepared as $item) {
            $result[] = $this->assembleZoneItem($item, $definitions, $counterGroups, $overrides);
        }

        return [$result, $visibleCardIds];
    }

    /**
     * Id карт, видимых лицом в проекции.
     *
     * @param array<int, array<string, mixed>> $prepared Подготовленные зоны.
     *
     * @return array<int, true> Видимые id.
     */
    private function visibleCardIds(array $prepared): array
    {
        $ids = [];
        foreach ($prepared as $item) {
            foreach ($item['cards'] as $card) {
                if ($card['hidden'] === false) {
                    $ids[$card['id']] = true;
                }
            }
        }

        return $ids;
    }

    /**
     * Маскирует зоны/карты до запроса определений.
     *
     * @param array<int, CardZoneRecord> $zones Зоны.
     * @param array<int, array<int, CardInstanceRecord>> $cardsByZone Карты.
     * @param ManifestMode|null $mode Режим.
     * @param int|null $mySeatId Стул актора.
     *
     * @return array<int, array<string, mixed>> Подготовленные зоны.
     */
    private function maskZones(array $zones, array $cardsByZone, ?ManifestMode $mode, ?int $mySeatId): array
    {
        $prepared = [];
        foreach ($zones as $zone) {
            $manifestZone = $mode === null ? null : $this->rules->findZone($mode, $zone->getCode());
            $meta = $this->zoneMeta($zone, $manifestZone);
            $cards = $this->sortedCards($cardsByZone[$zone->getId()] ?? []);
            $privateZone = $this->privacy->isPrivateZone($zone, $manifestZone, $mySeatId);
            $items = [];
            if (!$privateZone) {
                foreach ($cards as $card) {
                    $items[] = $this->maskCard($card, $mySeatId, $manifestZone?->hasPublicFace() ?? false);
                }
            }

            $prepared[] = [
                'meta' => $meta,
                'zone' => $zone,
                'hiddenZone' => $privateZone,
                'count' => count($cards),
                'cards' => $items,
            ];
        }

        return $prepared;
    }

    /**
     * Метаданные зоны для JSON.
     *
     * @param CardZoneRecord $zone Зона.
     * @param ManifestZone|null $manifestZone Объявление.
     *
     * @return array<string, mixed> Метаданные.
     */
    private function zoneMeta(CardZoneRecord $zone, ?ManifestZone $manifestZone): array
    {
        $scope = $manifestZone?->getScope()->value ?? ($zone->getSeatId() === null ? 'table' : 'seat');
        $kind = $manifestZone?->getKind()->value ?? 'storage';
        $visibility = $manifestZone?->getVisibility()->value ?? 'private';

        return [
            'id' => $zone->getId(),
            'seatId' => $zone->getSeatId(),
            'code' => $zone->getCode(),
            'title' => $manifestZone?->getTitle() ?? $zone->getCode(),
            'scope' => $scope,
            'kind' => $kind,
            'visibility' => $visibility,
            'ownerOnly' => $manifestZone?->isOwnerOnly() ?? true,
            'active' => $manifestZone?->isActive() ?? false,
            'publicFace' => $manifestZone?->hasPublicFace() ?? false,
            'position' => $zone->getPosition(),
        ];
    }

    /**
     * Маскирует одну карту.
     *
     * @param CardInstanceRecord $card Карта.
     * @param int|null $mySeatId Стул актора.
     * @param bool $publicFace Карты зоны видны всем.
     *
     * @return array<string, mixed> Карта.
     */
    private function maskCard(CardInstanceRecord $card, ?int $mySeatId, bool $publicFace): array
    {
        $hidden = !$card->isFaceUp() && ($mySeatId === null || $card->getControllerSeatId() !== $mySeatId);
        if ($publicFace) {
            $hidden = false;
        }

        return [
            'id' => $card->getId(),
            'zoneId' => $card->getZoneId(),
            'position' => $card->getPosition(),
            'faceUp' => $card->isFaceUp(),
            'rotated' => $card->isRotated(),
            'isToken' => $card->isToken(),
            'ownerSeatId' => $card->getOwnerSeatId(),
            'controllerSeatId' => $card->getControllerSeatId(),
            'hidden' => $hidden,
            'sourceInstanceId' => $hidden ? null : $card->getSourceInstanceId(),
            'definitionId' => $hidden ? null : $card->getDefinitionId(),
            'definition' => null,
        ];
    }

    /**
     * Собирает id видимых определений.
     *
     * @param array<int, array<string, mixed>> $prepared Зоны.
     *
     * @return array<int, array<string, mixed>> Виды по id.
     */
    private function loadDefinitionViews(array $prepared): array
    {
        $ids = [];
        foreach ($prepared as $item) {
            foreach ($item['cards'] as $card) {
                if ($card['hidden'] === false && is_int($card['definitionId'])) {
                    $ids[$card['definitionId']] = $card['definitionId'];
                }
            }
        }

        return $ids === [] ? [] : $this->definitionViews->findViews(array_values($ids), true);
    }

    /**
     * Собирает JSON зоны с прикреплёнными определениями.
     *
     * @param array<string, mixed> $item Подготовленная зона.
     * @param array<int, array<string, mixed>> $definitions Виды по id.
     * @param array<string, array<int, array{type: string, count: int}>> $counterGroups Счётчики.
     * @param array<int, array<int, array{field: string, value: mixed, until: string}>> $overrides Оверрайды.
     *
     * @return array<string, mixed> JSON.
     */
    private function assembleZoneItem(
        array $item,
        array $definitions,
        array $counterGroups,
        array $overrides,
    ): array {
        $cards = [];
        foreach ($item['cards'] as $card) {
            $definitionId = $card['definitionId'];
            $definition = null;
            if ($card['hidden'] === false && is_int($definitionId)) {
                $view = $definitions[$definitionId] ?? null;
                if (!is_array($view)) {
                    throw new CardInvalidException('Card definition view is missing');
                }

                $definition = $view;
            }

            $card['definition'] = $definition;
            $card['counters'] = $card['hidden']
                ? []
                : $this->toolsProjection->countersFor($counterGroups, CounterTargetType::CARD, $card['id']);
            $card['overrides'] = $card['hidden'] ? [] : ($overrides[$card['id']] ?? []);
            $cards[] = $card;
        }

        return array_merge($item['meta'], [
            'count' => $item['count'],
            'hidden' => $item['hiddenZone'],
            'counters' => $item['hiddenZone']
                ? []
                : $this->toolsProjection->countersFor(
                    $counterGroups,
                    CounterTargetType::ZONE,
                    $item['zone']->getId(),
                ),
            'cards' => $cards,
        ]);
    }

    /**
     * Карты зоны в порядке position, id.
     *
     * @param array<int, CardInstanceRecord> $cards Карты.
     *
     * @return array<int, CardInstanceRecord> Упорядоченные.
     */
    private function sortedCards(array $cards): array
    {
        usort($cards, static fn (CardInstanceRecord $a, CardInstanceRecord $b): int => [$a->getPosition(), $a->getId()]
            <=> [$b->getPosition(), $b->getId()]);

        return $cards;
    }

    /**
     * Карта порядковых индексов зон режима.
     *
     * @param ManifestMode|null $mode Режим.
     *
     * @return array<string, int> Индексы по коду.
     */
    private function zoneOrderMap(?ManifestMode $mode): array
    {
        $map = [];
        if ($mode === null) {
            return $map;
        }

        foreach ($mode->getZones() as $index => $zone) {
            $map[$zone->getCode()] = $index;
        }

        return $map;
    }

    /**
     * JSON показанных карт и заявок под актора.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param ManifestMode|null $mode Режим.
     * @param int|null $mySeatId Стул актора.
     * @param array<string, array<int, array{type: string, count: int}>> $counterGroups Счётчики.
     *
     * @return array<int, array<string, mixed>> Показы.
     */
    private function assembleOffers(
        CardTableSnapshot $snapshot,
        ?ManifestMode $mode,
        ?int $mySeatId,
        array $counterGroups,
    ): array {
        if ($mySeatId === null) {
            return [];
        }

        $instances = [];
        foreach ($snapshot->getInstances() as $instance) {
            $instances[$instance->getId()] = $instance;
        }

        $zones = [];
        foreach ($snapshot->getZones() as $zone) {
            $zones[$zone->getId()] = $zone;
        }

        $rows = [];
        $definitionIds = [];
        $visibleIds = [];
        foreach ($snapshot->getOfferRecords() as $offer) {
            $instance = $instances[$offer->getInstanceId()] ?? null;
            if (!$instance instanceof CardInstanceRecord) {
                continue;
            }

            $zone = $zones[$instance->getZoneId()] ?? null;
            if (!$zone instanceof CardZoneRecord || $zone->getSeatId() !== $offer->getFromSeatId()) {
                continue;
            }

            $manifestZone = $mode === null ? null : $this->rules->findZone($mode, $zone->getCode());
            if ($manifestZone?->getKind() !== ZoneKind::HAND) {
                continue;
            }

            $isOwner = $offer->getFromSeatId() === $mySeatId;
            $isTarget = $offer->getTargetSeatId() === null
                ? !$isOwner
                : $offer->getTargetSeatId() === $mySeatId;
            if (!$isOwner && !$isTarget) {
                continue;
            }

            $showFace = $isOwner || $offer->isFaceUp();
            $row = [
                'id' => $offer->getId(),
                'fromSeatId' => $offer->getFromSeatId(),
                'targetSeatId' => $offer->getTargetSeatId(),
                'faceUp' => $offer->isFaceUp(),
                'mine' => $isOwner,
                'card' => null,
                'claim' => null,
                'claimPending' => false,
            ];
            if ($showFace) {
                $definitionId = $instance->getDefinitionId();
                if ($definitionId !== null) {
                    $definitionIds[$definitionId] = $definitionId;
                }

                $visibleIds[$instance->getId()] = true;
                $row['card'] = $this->maskCard($instance, $mySeatId, true);
            }

            if ($offer->hasClaim()) {
                $row['claimPending'] = true;
                if ($isOwner || $offer->getClaimSeatId() === $mySeatId) {
                    $row['claim'] = [
                        'seatId' => $offer->getClaimSeatId(),
                        'kind' => $offer->getClaimKind(),
                    ];
                }
            }

            $rows[] = $row;
        }

        $definitions = $definitionIds === []
            ? []
            : $this->definitionViews->findViews(array_values($definitionIds), true);
        $overrides = $this->toolsProjection->groupOverrides($snapshot->getOverrideRecords(), $visibleIds);
        foreach ($rows as &$row) {
            $card = $row['card'];
            if (!is_array($card)) {
                continue;
            }

            $definitionId = $card['definitionId'];
            $card['definition'] = is_int($definitionId) ? ($definitions[$definitionId] ?? null) : null;
            $card['counters'] = $this->toolsProjection->countersFor(
                $counterGroups,
                CounterTargetType::CARD,
                $card['id'],
            );
            $card['overrides'] = $overrides[$card['id']] ?? [];
            $row['card'] = $card;
        }

        unset($row);

        return $rows;
    }

    /**
     * Зона является рукой.
     *
     * @param CardTableSnapshot $snapshot Снимок.
     * @param CardZoneRecord $zone Зона.
     *
     * @return bool Признак.
     */
    private function zoneIsHand(CardTableSnapshot $snapshot, CardZoneRecord $zone): bool
    {
        $table = $snapshot->getTable();
        $mode = $this->rules->findMode($snapshot->getManifest()->getManifest(), $table->getMode());
        if ($mode === null) {
            return false;
        }

        return $this->rules->findZone($mode, $zone->getCode())?->getKind() === ZoneKind::HAND;
    }
}
