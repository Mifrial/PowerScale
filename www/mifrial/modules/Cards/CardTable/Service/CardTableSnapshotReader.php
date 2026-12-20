<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardLinkRepository;
use Mifrial\Cards\CardTable\Repository\CardOverrideRepository;
use Mifrial\Cards\CardTable\Repository\CardTableOfferRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSetupRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Читает доменный снимок стола и проверяет доступ под актора.
 */
final class CardTableSnapshotReader
{
    /**
     * Создаёт читатель.
     *
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param CardTableSetupRepository $setup Сетап.
     * @param CardZoneRepository $zones Зоны.
     * @param CardInstanceRepository $instances Экземпляры.
     * @param CardCounterRepository $counters Счётчики.
     * @param CardOverrideRepository $overrides Оверрайды.
     * @param CardLinkRepository $links Связи.
     * @param CardTableOfferRepository $offers Показы карт.
     * @param CardTableRules $rules Правила.
     * @param IRuleSetManifests $manifests Манифесты.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly CardTableSetupRepository $setup,
        private readonly CardZoneRepository $zones,
        private readonly CardInstanceRepository $instances,
        private readonly CardCounterRepository $counters,
        private readonly CardOverrideRepository $overrides,
        private readonly CardLinkRepository $links,
        private readonly CardTableOfferRepository $offers,
        private readonly CardTableRules $rules,
        private readonly IRuleSetManifests $manifests,
    ) {
    }

    /**
     * Собирает снимок под актора.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableSnapshot Снимок.
     */
    public function read(RequestActor $actor, int $tableId, ?int $seatId = null): CardTableSnapshot
    {
        $table = $this->tables->getById($tableId);
        $seats = $this->seats->findByTableId($tableId);
        $resolution = $this->rules->resolveActiveSeat($table, $seats, $actor, $seatId);
        $relation = $resolution->getRelation();
        $activeSeatId = $resolution->getSeatId();
        $manifest = $this->manifests->getByCode($table->getRuleset());
        if ($table->getStatus() === TableStatus::PREPARING && $relation !== 'open') {
            $choices = $this->setup->findByTableId($tableId);

            return new CardTableSnapshot(
                $table,
                $seats,
                $choices,
                [],
                [],
                $manifest,
                $relation,
                [],
                [],
                [],
                $activeSeatId,
            );
        }

        if ($table->getStatus() !== TableStatus::PREPARING) {
            return $this->readRunning($table, $seats, $manifest, $relation, $activeSeatId);
        }

        return new CardTableSnapshot($table, $seats, [], [], [], $manifest, $relation, [], [], [], $activeSeatId);
    }

    /**
     * Снимок идущего/завершённого стола с зонами и картами.
     *
     * @param \Mifrial\Cards\CardTable\Dto\CardTableRecord $table Стол.
     * @param array<int, \Mifrial\Cards\CardTable\Dto\CardTableSeatRecord> $seats Стулья.
     * @param \Mifrial\Cards\Card\Dto\RuleSetRecord $manifest Манифест.
     * @param string $relation Роль.
     * @param int|null $activeSeatId Активный стул.
     *
     * @return CardTableSnapshot Снимок.
     */
    private function readRunning(
        CardTableRecord $table,
        array $seats,
        RuleSetRecord $manifest,
        string $relation,
        ?int $activeSeatId,
    ): CardTableSnapshot {
        $zones = $this->zones->findByTableId($table->getId());
        $zoneIds = array_map(static fn ($zone): int => $zone->getId(), $zones);
        $instances = $zoneIds === [] ? [] : $this->instances->findByZoneIds($zoneIds);
        $instanceIds = array_map(static fn ($instance): int => $instance->getId(), $instances);
        $overrides = $instanceIds === [] ? [] : $this->overrides->findByInstanceIds($instanceIds);

        return new CardTableSnapshot(
            $table,
            $seats,
            [],
            $zones,
            $instances,
            $manifest,
            $relation,
            $this->counters->findByTableId($table->getId()),
            $overrides,
            $this->links->findByTableId($table->getId()),
            $activeSeatId,
            $this->offers->findByTableId($table->getId()),
        );
    }
}
