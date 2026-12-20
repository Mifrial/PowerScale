<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Dto\RuleSetRecord;

/**
 * Доменные данные стола для проекции под актора.
 */
final class CardTableSnapshot
{
    /**
     * Создаёт снимок.
     *
     * @param CardTableRecord $table Стол.
     * @param array<int, CardTableSeatRecord> $seats Стулья.
     * @param array<int, TableSetupChoiceRecord> $setupChoices Стартовые выборы.
     * @param array<int, CardZoneRecord> $zones Зоны.
     * @param array<int, CardInstanceRecord> $instances Экземпляры.
     * @param RuleSetRecord $manifest Система правил.
     * @param string $access Роль доступа.
     * @param array<int, CardCounterRecord> $counterRecords Счётчики.
     * @param array<int, CardOverrideRecord> $overrideRecords Оверрайды.
     * @param array<int, CardLinkRecord> $linkRecords Связи.
     * @param int|null $activeSeatId Активный стул актора.
     * @param array<int, CardTableOfferRecord> $offerRecords Показы карт.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRecord $table,
        private readonly array $seats,
        private readonly array $setupChoices,
        private readonly array $zones,
        private readonly array $instances,
        private readonly RuleSetRecord $manifest,
        private readonly string $access,
        private readonly array $counterRecords = [],
        private readonly array $overrideRecords = [],
        private readonly array $linkRecords = [],
        private readonly ?int $activeSeatId = null,
        private readonly array $offerRecords = [],
    ) {
    }

    /**
     * Стол.
     *
     * @return CardTableRecord Запись.
     */
    public function getTable(): CardTableRecord
    {
        return $this->table;
    }

    /**
     * Стулья.
     *
     * @return array<int, CardTableSeatRecord> Стулья.
     */
    public function getSeats(): array
    {
        return $this->seats;
    }

    /**
     * Стартовые выборы.
     *
     * @return array<int, TableSetupChoiceRecord> Выборы.
     */
    public function getSetupChoices(): array
    {
        return $this->setupChoices;
    }

    /**
     * Зоны.
     *
     * @return array<int, CardZoneRecord> Зоны.
     */
    public function getZones(): array
    {
        return $this->zones;
    }

    /**
     * Экземпляры.
     *
     * @return array<int, CardInstanceRecord> Экземпляры.
     */
    public function getInstances(): array
    {
        return $this->instances;
    }

    /**
     * Система правил.
     *
     * @return RuleSetRecord Запись.
     */
    public function getManifest(): RuleSetRecord
    {
        return $this->manifest;
    }

    /**
     * Роль доступа.
     *
     * @return string host|seat|reserved|open.
     */
    public function getAccess(): string
    {
        return $this->access;
    }

    /**
     * Счётчики стола.
     *
     * @return array<int, CardCounterRecord> Счётчики.
     */
    public function getCounterRecords(): array
    {
        return $this->counterRecords;
    }

    /**
     * Оверрайды экземпляров.
     *
     * @return array<int, CardOverrideRecord> Оверрайды.
     */
    public function getOverrideRecords(): array
    {
        return $this->overrideRecords;
    }

    /**
     * Связи карт.
     *
     * @return array<int, CardLinkRecord> Связи.
     */
    public function getLinkRecords(): array
    {
        return $this->linkRecords;
    }

    /**
     * Активный стул актора.
     *
     * @return int|null Id стула.
     */
    public function getActiveSeatId(): ?int
    {
        return $this->activeSeatId;
    }

    /**
     * Показы карт из руки.
     *
     * @return array<int, CardTableOfferRecord> Показы.
     */
    public function getOfferRecords(): array
    {
        return $this->offerRecords;
    }
}
