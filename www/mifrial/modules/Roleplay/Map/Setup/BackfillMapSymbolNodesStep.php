<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Setup;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Table\MapNodeTable;
use Mifrial\Roleplay\Map\Table\MapSymbolTable;
use Mifrial\Roleplay\Map\Table\MapVariantNodeTable;
use Mifrial\Roleplay\Map\Table\MapVariantTable;

/**
 * Связывает старые поселения-штампы с их узлами.
 *
 * До явной связи узел и штамп жили отдельно, а совпадение искали по близости.
 * Шаг закрепляет эту связь в `map_symbol.node_id`; повторный запуск ничего не
 * меняет, потому что уже связанные штампы пропускаются.
 */
final class BackfillMapSymbolNodesStep implements ISetupStep
{
    private const PAGE_SIZE = 1000;

    /**
     * Создаёт шаг.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз таблиц.
     * @param IAssetLookup $assetLookup Ассеты библиотеки.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
        private readonly IAssetLookup $assetLookup,
    ) {
    }

    /**
     * Возвращает id шага.
     *
     * @return string Ключ шага.
     */
    public function getId(): string
    {
        return 'Roleplay/Map:backfill-map-symbol-nodes';
    }

    /**
     * Связывает штампы поселений с ближайшими узлами.
     *
     * @return void
     *
     * @throws KernelException Если чтение или запись не удались.
     */
    public function run(): void
    {
        try {
            $symbols = $this->rows(MapSymbolTable::class, [
                'id',
                'map_id',
                'asset_id',
                'x',
                'y',
                'scale',
                'node_id',
            ]);
            $unlinked = array_values(array_filter(
                $symbols,
                static fn (array $symbol): bool => ($symbol['node_id'] ?? null) === null,
            ));
            if ($unlinked === []) {
                return;
            }

            $assets = $this->assets($unlinked);
            $placements = $this->placements();
            $nodes = $this->nodes();
            $updates = [];
            foreach ($unlinked as $symbol) {
                $nodeId = $this->nearestNode($symbol, $assets, $placements, $nodes);
                if ($nodeId !== null) {
                    $updates[] = ['id' => (int) $symbol['id'], 'node_id' => $nodeId];
                }
            }

            $records = $this->smartTableGateway->open(MapSymbolTable::class)->records();
            foreach ($updates as $update) {
                $records->update($update['id'], ['node_id' => $update['node_id']]);
            }
        } catch (
            FieldInvalidException
            | MapInvalidException
            | RowNotFoundException
            | RowWriteFailedException $exception
        ) {
            throw new KernelException('SETUP_FAILED', 'Map symbol node backfill failed', $exception);
        }
    }

    /**
     * Ассеты штампов.
     *
     * @param array<int, array<string, mixed>> $symbols Штампы.
     *
     * @return array<int, array<string, mixed>> Ассеты по id.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function assets(array $symbols): array
    {
        $assetIds = [];
        foreach ($symbols as $symbol) {
            $assetId = (int) ($symbol['asset_id'] ?? 0);
            if ($assetId > 0) {
                $assetIds[$assetId] = $assetId;
            }
        }

        return $assetIds === [] ? [] : $this->assetLookup->findByIds(array_values($assetIds));
    }

    /**
     * Узлы по картам.
     *
     * @return array<int, array<int, true>> Карта → id узлов.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function nodes(): array
    {
        $nodes = [];
        foreach ($this->rows(MapNodeTable::class, ['id', 'map_id']) as $node) {
            $mapId = (int) ($node['map_id'] ?? 0);
            $nodeId = (int) ($node['id'] ?? 0);
            if ($mapId > 0 && $nodeId > 0) {
                $nodes[$mapId][$nodeId] = true;
            }
        }

        return $nodes;
    }

    /**
     * Размещения узлов по картам.
     *
     * @return array<int, array<int, array{0: int, 1: int}>> Карта → узел → точка.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function placements(): array
    {
        $variants = [];
        foreach ($this->rows(MapVariantTable::class, ['id', 'map_id', 'is_default']) as $variant) {
            $variants[(int) ($variant['id'] ?? 0)] = [
                'mapId' => (int) ($variant['map_id'] ?? 0),
                'isDefault' => (bool) ($variant['is_default'] ?? false),
            ];
        }

        $placements = [];
        foreach ($this->rows(MapVariantNodeTable::class, ['variant_id', 'node_id', 'x', 'y', 'is_present']) as $row) {
            $variant = $variants[(int) ($row['variant_id'] ?? 0)] ?? null;
            if ($variant === null || !(bool) ($row['is_present'] ?? false)) {
                continue;
            }

            $mapId = $variant['mapId'];
            $nodeId = (int) ($row['node_id'] ?? 0);
            if ($mapId <= 0 || $nodeId <= 0) {
                continue;
            }

            if (isset($placements[$mapId][$nodeId]) && !$variant['isDefault']) {
                continue;
            }

            $placements[$mapId][$nodeId] = [(int) $row['x'], (int) $row['y']];
        }

        return $placements;
    }

    /**
     * Ближайший узел к штампу поселения.
     *
     * @param array<string, mixed> $symbol Штамп.
     * @param array<int, array<string, mixed>> $assets Ассеты.
     * @param array<int, array<int, array{0: int, 1: int}>> $placements Размещения.
     * @param array<int, array<int, true>> $nodes Узлы.
     *
     * @return int|null Id узла или null.
     */
    private function nearestNode(array $symbol, array $assets, array $placements, array $nodes): ?int
    {
        $asset = $assets[(int) ($symbol['asset_id'] ?? 0)] ?? null;
        $meta = is_array($asset['meta'] ?? null) ? $asset['meta'] : [];
        if (($meta['kind'] ?? '') !== 'settlement') {
            return null;
        }

        $mapId = (int) ($symbol['map_id'] ?? 0);
        $size = (float) ($meta['size'] ?? 80) * ((int) ($symbol['scale'] ?? 100) / 100);
        if ($mapId <= 0 || $size <= 0) {
            return null;
        }

        $best = null;
        $bestDistance = INF;
        foreach ($placements[$mapId] ?? [] as $nodeId => $point) {
            if (!isset($nodes[$mapId][$nodeId])) {
                continue;
            }

            $dx = abs($point[0] - (int) ($symbol['x'] ?? 0));
            $dy = abs($point[1] - (int) ($symbol['y'] ?? 0));
            if ($dx > $size * 0.7 || $dy > $size * 0.8) {
                continue;
            }

            $distance = hypot((float) $dx, (float) $dy);
            if ($distance < $bestDistance) {
                $best = $nodeId;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * Все строки таблицы постранично.
     *
     * @param class-string $tableClass Класс таблицы.
     * @param array<int, string> $fields Поля.
     *
     * @return array<int, array<string, mixed>> Строки.
     *
     * @throws FieldInvalidException Если выборка недопустима.
     * @throws MapInvalidException Если выборка недопустима.
     * @throws RowWriteFailedException Если выборка недопустима.
     */
    private function rows(string $tableClass, array $fields): array
    {
        $rows = [];
        $offset = 0;
        do {
            $page = $this->smartTableGateway->open($tableClass)->records()->getList(new ListQuery(
                null,
                ['id' => 'ASC'],
                self::PAGE_SIZE,
                $offset,
                false,
                $fields,
            ))->rows();
            foreach ($page as $row) {
                $rows[] = $row;
            }

            $offset += self::PAGE_SIZE;
        } while (count($page) === self::PAGE_SIZE);

        return $rows;
    }
}
