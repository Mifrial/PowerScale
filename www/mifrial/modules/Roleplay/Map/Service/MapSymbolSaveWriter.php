<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Roleplay\Map\Dto\MapSymbolRecord;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;

/**
 * Запись штампов снимка карты.
 */
final class MapSymbolSaveWriter
{
    /**
     * Создаёт писатель.
     *
     * @param MapSymbolStore $symbolStore Штампы.
     *
     * @return void
     */
    public function __construct(
        private readonly MapSymbolStore $symbolStore,
    ) {
    }

    /**
     * Пишет штампы карты.
     *
     * @param int $mapId Карта.
     * @param array<int, array<string, mixed>> $symbols Штампы снимка.
     *
     * @return void
     *
     * @throws MapInvalidException Если штамп неизвестен.
     */
    public function write(int $mapId, array $symbols): void
    {
        $existing = $this->symbolStore->findSymbols($mapId);
        $existingById = $this->index($existing);
        $kept = [];
        foreach ($symbols as $symbol) {
            $kept[$this->saveSymbol($mapId, $symbol, $existingById)] = true;
        }

        foreach ($existing as $symbolRecord) {
            if (!isset($kept[$symbolRecord->getId()])) {
                $this->symbolStore->deleteSymbol($symbolRecord->getId());
            }
        }
    }

    /**
     * Один штамп.
     *
     * @param int $mapId Карта.
     * @param array<string, mixed> $symbol Штамп.
     * @param array<int, true> $existingById Известные id.
     *
     * @return int Реальный id.
     *
     * @throws MapInvalidException Если штамп неизвестен.
     */
    private function saveSymbol(int $mapId, array $symbol, array $existingById): int
    {
        $fields = $this->fields($mapId, $symbol);
        if ($symbol['id'] > 0) {
            if (!isset($existingById[$symbol['id']])) {
                throw new MapInvalidException('Map symbol is unknown');
            }

            $this->symbolStore->updateSymbol($symbol['id'], $fields);

            return $symbol['id'];
        }

        return $this->symbolStore->addSymbol($fields);
    }

    /**
     * Поля штампа.
     *
     * @param int $mapId Карта.
     * @param array<string, mixed> $symbol Штамп.
     *
     * @return array<string, mixed> Поля.
     */
    private function fields(int $mapId, array $symbol): array
    {
        return [
            'map_id' => $mapId,
            'asset_id' => $symbol['assetId'],
            'x' => $symbol['x'],
            'y' => $symbol['y'],
            'scale' => $symbol['scale'],
            'rotation' => $symbol['rotation'],
            'mirror' => $symbol['mirror'],
            'sort_order' => $symbol['sortOrder'],
            'footprint' => $symbol['footprint'] ?? null,
        ];
    }

    /**
     * Существующие id.
     *
     * @param array<int, MapSymbolRecord> $records Штампы.
     *
     * @return array<int, true> Id → true.
     */
    private function index(array $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            $ids[$record->getId()] = true;
        }

        return $ids;
    }
}
