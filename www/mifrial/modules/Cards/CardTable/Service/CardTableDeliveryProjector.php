<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableDeliveryRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;

/**
 * Проецирует сырые ключи outbox в приватно-безопасный список под актора.
 */
final class CardTableDeliveryProjector
{
    /**
     * Создаёт проектор.
     *
     * @param CardInstanceRepository $instances Экземпляры батчем.
     * @param CardZoneRepository $zones Зоны батчем.
     * @param CardTablePrivacy $privacy Правило приватности зон.
     * @param CardTableDeliveryKeys $keys Нормализация ключей.
     *
     * @return void
     */
    public function __construct(
        private readonly CardInstanceRepository $instances,
        private readonly CardZoneRepository $zones,
        private readonly CardTablePrivacy $privacy = new CardTablePrivacy(),
        private readonly CardTableDeliveryKeys $keys = new CardTableDeliveryKeys(),
    ) {
    }

    /**
     * Строит объединённые ключи хвоста без id скрытых карт.
     *
     * @param array<int, CardTableDeliveryRecord> $rows Строки хвоста.
     * @param ManifestMode|null $mode Режим стола.
     * @param int|null $mySeatId Стул актора.
     *
     * @return array<int, array{type: string, id: int}> Ключи кадра.
     */
    public function project(array $rows, ?ManifestMode $mode, ?int $mySeatId): array
    {
        $keys = [];
        $cardIds = [];
        foreach ($rows as $row) {
            foreach ($row->getKeys() as $key) {
                if ($key['type'] === 'card') {
                    $cardIds[$key['id']] = $key['id'];
                    continue;
                }

                $keys[] = $key;
            }
        }

        $instances = $cardIds === [] ? [] : $this->instances->findByIds(array_values($cardIds));
        $zones = $this->loadZones($instances);
        foreach (array_values($cardIds) as $cardId) {
            $this->appendCardKey($keys, $instances[$cardId] ?? null, $zones, $mode, $mySeatId);
        }

        return $this->keys->normalize($keys);
    }

    /**
     * Зоны экземпляров батчем по id.
     *
     * @param array<int, CardInstanceRecord> $instances Экземпляры.
     *
     * @return array<int, CardZoneRecord> Зоны по id.
     */
    private function loadZones(array $instances): array
    {
        $zoneIds = [];
        foreach ($instances as $instance) {
            $zoneIds[$instance->getZoneId()] = $instance->getZoneId();
        }

        return $zoneIds === [] ? [] : $this->zones->findByIds(array_values($zoneIds));
    }

    /**
     * Добавляет card или публичный seat-ключ скрытой карты.
     *
     * @param array<int, array{type: string, id: int}> $keys Накопитель.
     * @param CardInstanceRecord|null $instance Экземпляр.
     * @param array<int, CardZoneRecord> $zones Зоны.
     * @param ManifestMode|null $mode Режим.
     * @param int|null $mySeatId Стул актора.
     *
     * @return void
     */
    private function appendCardKey(
        array &$keys,
        ?CardInstanceRecord $instance,
        array $zones,
        ?ManifestMode $mode,
        ?int $mySeatId,
    ): void {
        if ($instance === null) {
            return;
        }

        $zone = $zones[$instance->getZoneId()] ?? null;
        if (!$zone instanceof CardZoneRecord) {
            return;
        }

        $manifestZone = $this->findManifestZone($mode, $zone);
        if (!$this->privacy->isPrivateZone($zone, $manifestZone, $mySeatId)) {
            $keys[] = ['type' => 'card', 'id' => $instance->getId()];
            return;
        }

        $seatId = $zone->getSeatId();
        if ($seatId !== null) {
            $keys[] = ['type' => 'seat', 'id' => $seatId];
        }
    }

    /**
     * Объявление зоны по коду в режиме.
     *
     * @param ManifestMode|null $mode Режим.
     * @param CardZoneRecord $zone Зона.
     *
     * @return ManifestZone|null Объявление.
     */
    private function findManifestZone(?ManifestMode $mode, CardZoneRecord $zone): ?ManifestZone
    {
        if ($mode === null) {
            return null;
        }

        foreach ($mode->getZones() as $manifestZone) {
            if ($manifestZone->getCode() === $zone->getCode()) {
                return $manifestZone;
            }
        }

        return null;
    }
}
