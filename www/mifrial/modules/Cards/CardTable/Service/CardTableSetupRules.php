<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Enum\StartingSource;
use Mifrial\Cards\Card\Enum\ZoneKind;
use Mifrial\Cards\Card\Enum\ZoneScope;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupZoneInput;

/**
 * Правила деки, TableSetup и стартовой материализации по манифесту.
 */
final class CardTableSetupRules
{
    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $manifests Манифесты.
     * @param ICardDecks $decks Деки.
     * @param ICardDefinitions $definitions Определения.
     * @param ICardSets $sets Наборы.
     * @param CardTableSeatResolver $seatResolver Резолвер стульев.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $manifests,
        private readonly ICardDecks $decks,
        private readonly ICardDefinitions $definitions,
        private readonly ICardSets $sets,
        private readonly CardTableSeatResolver $seatResolver = new CardTableSeatResolver(),
    ) {
    }

    /**
     * Проверяет выбор деки стола.
     *
     * @param CardTableRecord $table Стол.
     * @param int $deckId Дека.
     * @param bool $missingAsInvalid Отсутствие деки как CARD_INVALID.
     *
     * @return CardDeckRecord Запись.
     */
    public function validateDeck(
        CardTableRecord $table,
        int $deckId,
        bool $missingAsInvalid = false,
    ): CardDeckRecord {
        try {
            $deck = $this->decks->getDeck($deckId, true);
        } catch (CardNotFoundException $exception) {
            if ($missingAsInvalid) {
                throw new CardInvalidException('Card deck was not found', $exception, ['field' => 'deckId']);
            }

            throw $exception;
        }

        if (!$deck->isActive()) {
            throw new CardInvalidException('Card deck is inactive', null, ['field' => 'deckId']);
        }

        $kindMatches = $deck->getRuleset() === $table->getRuleset() && $deck->getMode() === $table->getMode();
        if (!$kindMatches) {
            throw new CardInvalidException('Card deck kind mismatches table', null, ['field' => 'deckId']);
        }

        $this->assertDeckComplete($table, $deck);

        return $deck;
    }

    /**
     * Проверяет полноту черновика колоды по секциям режима.
     *
     * @param CardTableRecord $table Стол.
     * @param CardDeckRecord $deck Колода.
     *
     * @return void
     */
    private function assertDeckComplete(CardTableRecord $table, CardDeckRecord $deck): void
    {
        $record = $this->manifests->getByCode($table->getRuleset());
        $mode = $this->findMode($record, $table->getMode());
        $deckConfig = $mode?->getDeck();
        if ($deckConfig === null) {
            return;
        }

        $entries = $this->decks->findDeckEntries($deck->getId());
        $totals = [];
        $definitionIds = [];
        foreach ($entries as $entry) {
            $sectionCode = $entry->getSectionCode();
            if ($sectionCode === null) {
                throw new CardInvalidException('Card deck is incomplete', null, ['field' => 'deckId']);
            }

            $totals[$sectionCode] = ($totals[$sectionCode] ?? 0) + $entry->getCount();
            $definitionIds[] = $entry->getDefinitionId();
        }

        foreach ($deckConfig->getSections() as $section) {
            $total = $totals[$section->getCode()] ?? 0;
            if ($total < $section->getMin() || $total > $section->getMax()) {
                throw new CardInvalidException('Card deck is incomplete', null, ['field' => 'deckId']);
            }
        }

        if ($definitionIds !== []) {
            $definitions = $this->definitions->findByIds($definitionIds, false);
            foreach ($definitionIds as $definitionId) {
                $definition = $definitions[$definitionId] ?? null;
                if (!$definition instanceof CardDefinitionRecord || !$definition->isDeckable()) {
                    throw new CardInvalidException('Card deck contains unavailable card', null, ['field' => 'deckId']);
                }
            }
        }
    }

    /**
     * Проверяет активность системы/режима и возвращает манифест стола.
     *
     * @param CardTableRecord $table Стол.
     *
     * @return array{record: RuleSetRecord, mode: ManifestMode} Манифест и режим.
     */
    public function requireActiveTableManifest(CardTableRecord $table): array
    {
        $record = $this->manifests->getByCode($table->getRuleset());
        if (!$record->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive', null, ['field' => 'ruleset']);
        }

        $mode = $this->findMode($record, $table->getMode());
        if ($mode === null || !$mode->isActive()) {
            throw new CardInvalidException('Card table mode is inactive or missing', null, ['field' => 'mode']);
        }

        return ['record' => $record, 'mode' => $mode];
    }

    /**
     * Проверяет ручные выборы зон одного scope и полноту.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param ZoneScope $scope Область.
     * @param array<int, TableSetupZoneInput> $zones Выборы.
     *
     * @return void
     */
    public function validateZoneChoices(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        ZoneScope $scope,
        array $zones,
    ): void {
        $provided = [];
        foreach ($zones as $index => $choice) {
            $zone = $this->findZone($mode, $choice->zoneCode);
            if (!$this->isManualZone($zone, $scope)) {
                throw $this->zoneError('zones.' . $index . '.zoneCode', 'Card zone is not manual for scope');
            }

            $provided[$choice->zoneCode] = true;
            $this->validateZoneCount($zone, $choice->definitionIds, 'zones.' . $index . '.definitionIds');
            $this->validateDefinitions(
                $table,
                $manifestRecord,
                $choice->definitionIds,
                'zones.' . $index . '.definitionIds',
            );
        }

        $this->assertZoneCompleteness($mode, $scope, $provided);
    }

    /**
     * Проверяет сохранённые строки сетапа и лимиты ручных зон.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param array<int, TableSetupChoiceRecord> $choices Сохранённые выборы.
     *
     * @return void
     */
    public function validateStoredSetup(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        array $seats,
        array $choices,
    ): void {
        $seatMap = [];
        foreach ($seats as $seat) {
            $seatMap[$seat->getId()] = $seat;
        }

        $grouped = [];
        foreach ($choices as $choice) {
            $scope = $this->choiceScope($choice);
            $this->assertChoiceValid($table, $mode, $choice, $scope, $seatMap);
            $key = $this->choiceGroupKey($scope, $choice);
            $grouped[$key][] = $choice;
        }

        $this->assertStoredCompleteness($table, $manifestRecord, $mode, $seats, $grouped);
    }

    /**
     * Информация о deck-зонах режима и необходимости деки.
     *
     * @param ManifestMode $mode Режим.
     *
     * @return array{hasSource: bool, deckZone: ManifestZone|null, drawZones: array<int, ManifestZone>} Данные.
     */
    public function getDeckPlan(ManifestMode $mode): array
    {
        $sourceZones = [];
        $drawZones = [];
        foreach ($mode->getZones() as $zone) {
            if (!$zone->isActive() || $zone->getScope() !== ZoneScope::SEAT) {
                continue;
            }

            $source = $zone->getStarting()->getSource();
            if ($source === StartingSource::SEAT_DECK) {
                $sourceZones[] = $zone;
            }

            if ($source === StartingSource::DRAW_FROM_DECK) {
                $drawZones[] = $zone;
            }
        }

        $hasSource = $sourceZones !== [] || $drawZones !== [];
        $deckZone = null;
        $validSourceZones = array_values(array_filter(
            $sourceZones,
            static fn (ManifestZone $zone): bool => $zone->getKind() === ZoneKind::DECK,
        ));
        if (count($validSourceZones) === 1) {
            $deckZone = $validSourceZones[0];
        }

        return ['hasSource' => $hasSource, 'deckZone' => $deckZone, 'drawZones' => $drawZones];
    }

    /**
     * Проверяет готовность стола к старту и лимиты ручных зон.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param array<int, TableSetupChoiceRecord> $choices Выборы.
     *
     * @return void
     */
    public function validateStart(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        array $seats,
        array $choices,
    ): void {
        $this->assertSeatInvariants($table, $seats);
        $plan = $this->getDeckPlan($mode);
        if ($plan['hasSource'] && $plan['deckZone'] === null) {
            throw new CardInvalidException('Card table mode has no unique deck source zone', null, ['field' => 'mode']);
        }

        if ($plan['hasSource'] || $mode->getDeck() !== null) {
            $this->assertOccupiedSeatsHaveDecks($table, $seats);
        }

        $this->validateStoredSetup($table, $manifestRecord, $mode, $seats, $choices);
    }

    /**
     * Проверяет достаточность карт в деках для drawFromDeck.
     *
     * @param ManifestMode $mode Режим.
     * @param array<int, array<int, int>> $deckDefinitionIds Определения по seatId.
     *
     * @return void
     */
    public function validateDrawCounts(ManifestMode $mode, array $deckDefinitionIds): void
    {
        $plan = $this->getDeckPlan($mode);
        $drawTotal = 0;
        foreach ($plan['drawZones'] as $zone) {
            $drawTotal += $zone->getStarting()->getCount() ?? 0;
        }

        if ($drawTotal === 0) {
            return;
        }

        foreach ($deckDefinitionIds as $definitionIds) {
            if (count($definitionIds) < $drawTotal) {
                throw new CardInvalidException('Card deck has not enough cards', null, ['field' => 'deck']);
            }
        }
    }

    /**
     * Проверяет инварианты стульев стола.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return void
     */
    private function assertSeatInvariants(CardTableRecord $table, array $seats): void
    {
        $count = count($seats);
        if ($count < CardTableLimits::MIN_SEATS || $count > CardTableLimits::MAX_SEATS) {
            throw new CardInvalidException('Card table seats count is invalid', null, ['field' => 'seats']);
        }

        $hostSeat = null;
        $occupied = 0;
        foreach ($seats as $seat) {
            if ($seat->getPosition() === 1) {
                $hostSeat = $seat;
            }

            if ($this->seatResolver->isSeatOccupied($table, $seat)) {
                $occupied++;
            }

            $reserved = $seat->getReservedUserId();
            if ($table->isHotSeat()) {
                if ($reserved !== null) {
                    throw new CardInvalidException(
                        'Hot-seat table does not support reservations',
                        null,
                        ['field' => 'reserved'],
                    );
                }

                if ($seat->getPosition() !== 1 && $seat->getUserId() !== null) {
                    throw new CardInvalidException('Hot-seat seat is invalid', null, ['field' => 'seats']);
                }

                continue;
            }

            if ($reserved !== null && $seat->getUserId() !== $reserved) {
                throw new CardInvalidException('Reserved seat is not occupied', null, ['field' => 'reserved']);
            }
        }

        if ($hostSeat === null || $hostSeat->getUserId() !== $table->getHostId()) {
            throw new CardInvalidException('Host seat is invalid', null, ['field' => 'seats']);
        }

        if ($occupied < 2) {
            throw new CardInvalidException(
                'Card table requires at least two occupied seats',
                null,
                ['field' => 'seats'],
            );
        }
    }

    /**
     * Проверяет деки занятых стульев при старте.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     *
     * @return void
     */
    private function assertOccupiedSeatsHaveDecks(CardTableRecord $table, array $seats): void
    {
        foreach ($seats as $seat) {
            if (!$this->seatResolver->isSeatOccupied($table, $seat)) {
                continue;
            }

            $deckId = $seat->getDeckId();
            if ($deckId === null) {
                throw new CardInvalidException('Card seat deck is required', null, ['field' => 'deckId']);
            }

            $this->validateDeck($table, $deckId, true);
        }
    }

    /**
     * Проверяет выборы зоны по min/max.
     *
     * @param ManifestZone $zone Зона.
     * @param array<int, int> $definitionIds Определения.
     * @param string $field Поле ошибки.
     *
     * @return void
     */
    private function validateZoneCount(ManifestZone $zone, array $definitionIds, string $field): void
    {
        $starting = $zone->getStarting();
        $count = count($definitionIds);
        $min = $starting->getMin() ?? 0;
        $max = $starting->getMax() ?? 0;
        if ($count < $min || $count > $max) {
            throw $this->zoneError($field, 'Card zone choice count is invalid');
        }
    }

    /**
     * Проверяет активность определений, наборов и типов.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param array<int, int> $definitionIds Определения.
     * @param string $field Поле ошибки.
     *
     * @return void
     */
    private function validateDefinitions(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        array $definitionIds,
        string $field,
    ): void {
        if ($definitionIds === []) {
            return;
        }

        $definitions = $this->definitions->findByIds($definitionIds, false);
        $setIds = [];
        foreach ($definitions as $definition) {
            $setIds[$definition->getSetId()] = $definition->getSetId();
        }

        $sets = $setIds === [] ? [] : $this->sets->findByIds(array_values($setIds), false);
        foreach ($definitionIds as $definitionId) {
            $definition = $definitions[$definitionId] ?? null;
            if (!$definition instanceof CardDefinitionRecord) {
                throw $this->zoneError($field, 'Card definition is inactive or missing');
            }

            $this->assertDefinitionUsable($table, $manifestRecord, $definition, $sets, $field);
        }
    }

    /**
     * Проверяет одно определение, набор и типы.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param CardDefinitionRecord $definition Определение.
     * @param array<int, CardSetRecord> $sets Наборы.
     * @param string $field Поле ошибки.
     *
     * @return void
     */
    private function assertDefinitionUsable(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        CardDefinitionRecord $definition,
        array $sets,
        string $field,
    ): void {
        $set = $sets[$definition->getSetId()] ?? null;
        if (!$set instanceof CardSetRecord || $set->getRuleset() !== $table->getRuleset()) {
            throw $this->zoneError($field, 'Card set is inactive or wrong ruleset');
        }

        if ($definition->getForm() !== CardForm::TYPED) {
            return;
        }

        $types = [];
        foreach ($manifestRecord->getManifest()->getTypes() as $type) {
            $types[$type->getCode()] = $type;
        }

        foreach ($definition->getTypes() as $typeCode) {
            if (!isset($types[$typeCode]) || !$types[$typeCode]->isActive()) {
                throw $this->zoneError($field, 'Card type is inactive or missing');
            }
        }
    }

    /**
     * Проверяет наличие всех активных ручных зон scope.
     *
     * @param ManifestMode $mode Режим.
     * @param ZoneScope $scope Область.
     * @param array<string, true> $provided Предоставленные коды.
     *
     * @return void
     */
    private function assertZoneCompleteness(ManifestMode $mode, ZoneScope $scope, array $provided): void
    {
        foreach ($mode->getZones() as $zone) {
            if (!$this->isManualZone($zone, $scope) || isset($provided[$zone->getCode()])) {
                continue;
            }

            if (($zone->getStarting()->getMin() ?? 0) > 0) {
                $field = 'zones.' . $scope->value . '.' . $zone->getCode();
                throw $this->zoneError($field, 'Required manual zone is missing');
            }
        }
    }

    /**
     * Проверяет сохранённую строку выбора.
     *
     * @param CardTableRecord $table Стол.
     * @param ManifestMode $mode Режим.
     * @param TableSetupChoiceRecord $choice Выбор.
     * @param string $scope Область.
     * @param array<int, CardTableSeatRecord> $seatMap Стулья по id.
     *
     * @return void
     */
    private function assertChoiceValid(
        CardTableRecord $table,
        ManifestMode $mode,
        TableSetupChoiceRecord $choice,
        string $scope,
        array $seatMap,
    ): void {
        $field = 'zones.' . $scope . '.' . $choice->getZoneCode();
        $zone = $this->findZone($mode, $choice->getZoneCode());
        $expectedScope = $scope === 'table' ? ZoneScope::TABLE : ZoneScope::SEAT;
        if (!$this->isManualZone($zone, $expectedScope)) {
            throw $this->zoneError($field, 'Stored setup row references invalid zone');
        }

        if ($scope === 'table' && $choice->getTableId() !== $table->getId()) {
            throw $this->zoneError($field, 'Stored setup row belongs to another table');
        }

        $seatId = $choice->getSeatId();
        if ($scope === 'seat') {
            if ($seatId === null || $choice->getScopeKey() !== 'seat:' . $seatId) {
                throw $this->zoneError($field, 'Stored setup row scope is invalid');
            }

            $seat = $seatMap[$seatId] ?? null;
            if (!$seat instanceof CardTableSeatRecord || !$this->seatResolver->isSeatOccupied($table, $seat)) {
                throw $this->zoneError($field, 'Stored setup row belongs to inactive seat');
            }
        } elseif ($choice->getScopeKey() !== 'table' || $seatId !== null) {
            throw $this->zoneError($field, 'Stored table setup row scope is invalid');
        }
    }

    /**
     * Проверяет полноту сохранённых выборов manual-зон.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param array<string, array<int, TableSetupChoiceRecord>> $grouped Группы.
     *
     * @return void
     */
    private function assertStoredCompleteness(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        array $seats,
        array $grouped,
    ): void {
        $this->validateTableStored($table, $manifestRecord, $mode, $grouped);
        foreach ($seats as $seat) {
            if (!$this->seatResolver->isSeatOccupied($table, $seat)) {
                continue;
            }

            $this->validateSeatStored($table, $manifestRecord, $mode, $seat->getId(), $grouped);
        }
    }

    /**
     * Проверяет табличные manual-зоны.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param array<string, array<int, TableSetupChoiceRecord>> $grouped Группы.
     *
     * @return void
     */
    private function validateTableStored(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        array $grouped,
    ): void {
        foreach ($mode->getZones() as $zone) {
            if (!$this->isManualZone($zone, ZoneScope::TABLE)) {
                continue;
            }

            $rows = $grouped['table|' . $zone->getCode()] ?? [];
            $ids = array_map(static fn (TableSetupChoiceRecord $row): int => $row->getDefinitionId(), $rows);
            $field = 'zones.table.' . $zone->getCode();
            $this->assertStoredZone($table, $manifestRecord, $zone, $ids, $field);
        }
    }

    /**
     * Проверяет manual-зоны одного стула.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestMode $mode Режим.
     * @param int $seatId Стул.
     * @param array<string, array<int, TableSetupChoiceRecord>> $grouped Группы.
     *
     * @return void
     */
    private function validateSeatStored(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestMode $mode,
        int $seatId,
        array $grouped,
    ): void {
        foreach ($mode->getZones() as $zone) {
            if (!$this->isManualZone($zone, ZoneScope::SEAT)) {
                continue;
            }

            $rows = $grouped['seat:' . $seatId . '|' . $zone->getCode()] ?? [];
            $ids = array_map(static fn (TableSetupChoiceRecord $row): int => $row->getDefinitionId(), $rows);
            $field = 'zones.seat.' . $zone->getCode();
            $this->assertStoredZone($table, $manifestRecord, $zone, $ids, $field);
        }
    }

    /**
     * Проверяет сохранённую зону по лимитам и определениям.
     *
     * @param CardTableRecord $table Стол.
     * @param RuleSetRecord $manifestRecord Манифест.
     * @param ManifestZone $zone Зона.
     * @param array<int, int> $ids Определения.
     * @param string $field Поле ошибки.
     *
     * @return void
     */
    private function assertStoredZone(
        CardTableRecord $table,
        RuleSetRecord $manifestRecord,
        ManifestZone $zone,
        array $ids,
        string $field,
    ): void {
        $starting = $zone->getStarting();
        $count = count($ids);
        if ($count < ($starting->getMin() ?? 0) || $count > ($starting->getMax() ?? 0)) {
            throw $this->zoneError($field, 'Stored manual zone choice count is invalid');
        }

        $this->validateDefinitions($table, $manifestRecord, $ids, $field);
    }

    /**
     * Является ли зона активной manual нужного scope.
     *
     * @param ManifestZone|null $zone Зона.
     * @param ZoneScope $scope Область.
     *
     * @return bool Признак.
     */
    private function isManualZone(?ManifestZone $zone, ZoneScope $scope): bool
    {
        return $zone !== null && $zone->isActive() && $zone->getScope() === $scope
            && $zone->getStarting()->getSource() === StartingSource::MANUAL;
    }

    /**
     * Область строки сетапа.
     *
     * @param TableSetupChoiceRecord $choice Выбор.
     *
     * @return string table|seat.
     */
    private function choiceScope(TableSetupChoiceRecord $choice): string
    {
        return str_starts_with($choice->getScopeKey(), 'seat:') ? 'seat' : 'table';
    }

    /**
     * Ключ группы сохранённых выборов.
     *
     * @param string $scope Область.
     * @param TableSetupChoiceRecord $choice Выбор.
     *
     * @return string Ключ.
     */
    private function choiceGroupKey(string $scope, TableSetupChoiceRecord $choice): string
    {
        if ($scope === 'table') {
            return 'table|' . $choice->getZoneCode();
        }

        return $choice->getScopeKey() . '|' . $choice->getZoneCode();
    }

    /**
     * Находит режим по коду.
     *
     * @param RuleSetRecord $record Запись.
     * @param string $modeCode Код.
     *
     * @return ManifestMode|null Режим.
     */
    private function findMode(RuleSetRecord $record, string $modeCode): ?ManifestMode
    {
        foreach ($record->getManifest()->getModes() as $mode) {
            if ($mode->getCode() === $modeCode) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Находит зону режима по коду.
     *
     * @param ManifestMode $mode Режим.
     * @param string $code Код.
     *
     * @return ManifestZone|null Зона.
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

    /**
     * Ошибка поля зон.
     *
     * @param string $field Поле.
     * @param string $message Сообщение.
     *
     * @return CardInvalidException Ошибка.
     */
    private function zoneError(string $field, string $message): CardInvalidException
    {
        return new CardInvalidException($message, null, ['field' => $field]);
    }
}
