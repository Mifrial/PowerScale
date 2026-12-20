<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Dto\MapAreaRecord;
use Mifrial\Roleplay\Map\Dto\MapAreaShapeRecord;
use Mifrial\Roleplay\Map\Dto\MapDetail;
use Mifrial\Roleplay\Map\Dto\MapFolderRecord;
use Mifrial\Roleplay\Map\Dto\MapLibraryCatalogItem;
use Mifrial\Roleplay\Map\Dto\MapLibraryRecord;
use Mifrial\Roleplay\Map\Dto\MapLineRecord;
use Mifrial\Roleplay\Map\Dto\MapNodeRecord;
use Mifrial\Roleplay\Map\Dto\MapPlacementRecord;
use Mifrial\Roleplay\Map\Dto\MapRecord;
use Mifrial\Roleplay\Map\Dto\MapRoute;
use Mifrial\Roleplay\Map\Dto\MapVariantRecord;
use Mifrial\Roleplay\Map\Value\MapAssetCollections;

/**
 * JSON-представление карт, мест, областей, лент и маршрута.
 */
final class MapViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param IFiles $files Файлы подложек.
     * @param IAssetLookup $assetLookup Ассеты символов.
     *
     * @return void
     */
    public function __construct(
        private readonly IFiles $files,
        private readonly IAssetLookup $assetLookup,
    ) {
    }

    /**
     * Краткая карта для списка.
     *
     * @param MapRecord $mapRecord Карта.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleSummary(MapRecord $mapRecord): array
    {
        return [
            'id' => $mapRecord->getId(),
            'ownerId' => $mapRecord->getOwnerId(),
            'name' => $mapRecord->getName(),
            'description' => $mapRecord->getDescription(),
            'visibility' => $mapRecord->getVisibility(),
            'kind' => $mapRecord->getKind(),
            'folderCode' => $mapRecord->getFolderCode(),
            'fillOpacity' => $mapRecord->getFillOpacity(),
            'isArchived' => $mapRecord->isArchived(),
            'version' => $mapRecord->getVersion(),
            'updatedBy' => $mapRecord->getUpdatedBy(),
            'createdAt' => $mapRecord->getCreatedAt()->toUnix(),
            'updatedAt' => $mapRecord->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Полная карта.
     *
     * @param MapDetail $detail Снимок.
     * @param array<int, MapRecord> $linkedMaps Видимые цели ссылок: id → запись.
     * @param bool $includePublicInfo Показать публичное описание без правки.
     * @param bool $includeSpriteAssets Отдать спрайты засева для чужой отрисовки.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleDetail(
        MapDetail $detail,
        array $linkedMaps = [],
        bool $includePublicInfo = false,
        bool $includeSpriteAssets = false,
    ): array {
        $view = $this->assembleSummary($detail->getMap()) + [
            'canEdit' => $detail->canEdit(),
            'variants' => $this->variantViews($detail),
            'nodes' => $this->nodeViews($detail, $linkedMaps, $includePublicInfo),
            'areas' => $this->areaViews($detail),
            'groups' => $this->groupViews($detail),
            'lines' => $this->lineViews($detail),
            'symbols' => $this->symbolViews($detail),
        ];
        if ($includeSpriteAssets) {
            $view['spriteAssets'] = $this->spriteAssetViews($detail);
        }

        return $view;
    }

    /**
     * Библиотека карт.
     *
     * @param MapLibraryRecord $library Библиотека.
     * @param int $actorId Актор.
     * @param bool $canEdit Можно ли менять.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleLibrary(MapLibraryRecord $library, int $actorId, bool $canEdit): array
    {
        return [
            'ownerId' => $library->getOwnerId(),
            'name' => $library->getName(),
            'description' => $library->getDescription(),
            'visibility' => $library->getVisibility(),
            'isOwner' => $library->getOwnerId() === $actorId,
            'canEdit' => $canEdit,
            'createdAt' => $library->getCreatedAt()->toUnix(),
            'updatedAt' => $library->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Папка библиотеки.
     *
     * @param MapFolderRecord $folder Папка.
     * @param int $count Прямых карт.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleFolder(MapFolderRecord $folder, int $count): array
    {
        return [
            'code' => $folder->getCode(),
            'name' => $folder->getName(),
            'description' => $folder->getDescription(),
            'parentCode' => $folder->getParentCode(),
            'sortOrder' => $folder->getSortOrder(),
            'icon' => $folder->getIcon(),
            'visibility' => $folder->getVisibility(),
            'count' => $count,
        ];
    }

    /**
     * Публичная библиотека в каталоге.
     *
     * @param MapLibraryCatalogItem $item Элемент.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleLibraryCatalogItem(MapLibraryCatalogItem $item): array
    {
        $library = $item->getLibrary();

        return [
            'ownerId' => $library->getOwnerId(),
            'name' => $library->getName(),
            'description' => $library->getDescription(),
            'ownerName' => $item->getOwnerName(),
            'mapCount' => $item->getMapCount(),
            'updatedAt' => $library->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Вариант.
     *
     * @param MapVariantRecord $variantRecord Вариант.
     * @param string|null $publicId Внешний id подложки.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleVariant(MapVariantRecord $variantRecord, ?string $publicId): array
    {
        $baseFile = null;
        if ($publicId !== null) {
            $baseFile = [
                'publicId' => $publicId,
                'width' => $variantRecord->getWidth(),
                'height' => $variantRecord->getHeight(),
            ];
        }

        return [
            'id' => $variantRecord->getId(),
            'label' => $variantRecord->getLabel(),
            'fromMinutes' => $variantRecord->getFromMinutes(),
            'sortOrder' => $variantRecord->getSortOrder(),
            'baseFile' => $baseFile,
            'millimetersPerPixel' => $variantRecord->getMillimetersPerPixel(),
            'isDefault' => $variantRecord->isDefault(),
        ];
    }

    /**
     * Узел.
     *
     * @param MapNodeRecord $nodeRecord Узел.
     * @param array<int, MapPlacementRecord> $placements Размещения.
     * @param bool $canEdit Можно ли видеть секреты.
     * @param MapRecord|null $linkedMap Видимая цель ссылки или null.
     * @param bool $includePublicInfo Показать публичное описание без правки.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleNode(
        MapNodeRecord $nodeRecord,
        array $placements,
        bool $canEdit,
        ?MapRecord $linkedMap = null,
        bool $includePublicInfo = false,
    ): array {
        $view = [
            'id' => $nodeRecord->getId(),
            'name' => $nodeRecord->getName(),
            'shortInfo' => $nodeRecord->getShortInfo(),
            'linkedMapId' => $nodeRecord->getLinkedMapId(),
            'linkedMap' => $linkedMap === null ? null : [
                'id' => $linkedMap->getId(),
                'name' => $linkedMap->getName(),
                'isArchived' => $linkedMap->isArchived(),
            ],
            'icon' => $nodeRecord->getIcon(),
            'placements' => $this->placementViews($placements),
        ];
        if ($canEdit || $includePublicInfo) {
            $view['publicInfo'] = $nodeRecord->getPublicInfo();
        }

        if ($canEdit) {
            $view['gmInfo'] = $nodeRecord->getGmInfo();
        }

        return $view;
    }

    /**
     * Область.
     *
     * @param MapAreaRecord $areaRecord Область.
     * @param array<int, MapAreaShapeRecord> $shapes Полигоны.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleArea(MapAreaRecord $areaRecord, array $shapes): array
    {
        $shapeViews = [];
        foreach ($shapes as $shapeRecord) {
            $shapeViews[] = [
                'variantId' => $shapeRecord->getVariantId(),
                'path' => $shapeRecord->getPath(),
                'handles' => $shapeRecord->getHandles(),
                'isPresent' => $shapeRecord->isPresent(),
            ];
        }

        return [
            'id' => $areaRecord->getId(),
            'layer' => $areaRecord->getLayer(),
            'color' => $areaRecord->getColor(),
            'stroke' => $areaRecord->getStroke(),
            'strokeWidth' => $areaRecord->getStrokeWidth(),
            'decor' => $areaRecord->getDecor() === [] ? (object) [] : $areaRecord->getDecor(),
            'speed' => $areaRecord->getSpeed(),
            'label' => $areaRecord->getLabel(),
            'nodeId' => $areaRecord->getNodeId(),
            'groupId' => $areaRecord->getGroupId(),
            'sortOrder' => $areaRecord->getSortOrder(),
            'shapes' => $shapeViews,
        ];
    }

    /**
     * Лента.
     *
     * @param MapLineRecord $lineRecord Лента.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleLine(MapLineRecord $lineRecord): array
    {
        return [
            'id' => $lineRecord->getId(),
            'variantId' => $lineRecord->getVariantId(),
            'color' => $lineRecord->getColor(),
            'speed' => $lineRecord->getSpeed(),
            'points' => $lineRecord->getPoints(),
            'widths' => $lineRecord->getWidths(),
            'handles' => $lineRecord->getHandles(),
            'segments' => $lineRecord->getSegments(),
            'colorBlend' => $lineRecord->getColorBlend(),
            'decor' => $lineRecord->getDecor() === [] ? (object) [] : $lineRecord->getDecor(),
            'label' => $lineRecord->getLabel(),
            'isPresent' => $lineRecord->isPresent(),
            'sortOrder' => $lineRecord->getSortOrder(),
        ];
    }

    /**
     * Маршрут.
     *
     * @param MapRoute $route Маршрут.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleRoute(MapRoute $route): array
    {
        return [
            'points' => $route->getPoints(),
            'distancePixels' => $route->getDistancePixels(),
            'costPixels' => $route->getCostPixels(),
            'distanceMeters' => $route->getDistanceMeters(),
            'costMeters' => $route->getCostMeters(),
        ];
    }

    /**
     * Варианты в JSON.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function variantViews(MapDetail $detail): array
    {
        $publicIds = $this->publicIds($detail->getVariants());
        $views = [];
        foreach ($detail->getVariants() as $variantRecord) {
            $views[] = $this->assembleVariant(
                $variantRecord,
                $publicIds[$variantRecord->getBaseFileId() ?? 0] ?? null,
            );
        }

        return $views;
    }

    /**
     * Узлы в JSON.
     *
     * @param MapDetail $detail Снимок.
     * @param array<int, MapRecord> $linkedMaps Видимые цели ссылок.
     * @param bool $includePublicInfo Показать публичное описание без правки.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function nodeViews(MapDetail $detail, array $linkedMaps, bool $includePublicInfo = false): array
    {
        $placements = $this->groupPlacements($detail->getPlacements());
        $views = [];
        foreach ($detail->getNodes() as $nodeRecord) {
            $linkedMapId = $nodeRecord->getLinkedMapId();
            $views[] = $this->assembleNode(
                $nodeRecord,
                $placements[$nodeRecord->getId()] ?? [],
                $detail->canEdit(),
                $linkedMapId === null ? null : ($linkedMaps[$linkedMapId] ?? null),
                $includePublicInfo,
            );
        }

        return $views;
    }

    /**
     * Области в JSON.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function areaViews(MapDetail $detail): array
    {
        $shapes = $this->groupShapes($detail->getShapes());
        $views = [];
        foreach ($detail->getAreas() as $areaRecord) {
            $views[] = $this->assembleArea($areaRecord, $shapes[$areaRecord->getId()] ?? []);
        }

        return $views;
    }

    /**
     * Группы областей в JSON.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function groupViews(MapDetail $detail): array
    {
        $views = [];
        foreach ($detail->getGroups() as $groupRecord) {
            $views[] = [
                'id' => $groupRecord->getId(),
                'label' => $groupRecord->getLabel(),
            ];
        }

        return $views;
    }

    /**
     * Спрайты, нужные для засева областей карты.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function spriteAssetViews(MapDetail $detail): array
    {
        $codes = [];
        foreach ($detail->getAreas() as $area) {
            $seeding = $area->getDecor()['seeding'] ?? null;
            if (!is_array($seeding)) {
                continue;
            }

            $sprites = $seeding['sprites'] ?? null;
            if (!is_array($sprites)) {
                continue;
            }

            foreach ($sprites as $sprite) {
                $code = is_array($sprite) ? ($sprite['code'] ?? null) : null;
                if (is_string($code) && $code !== '') {
                    $codes[$code] = true;
                }
            }
        }

        if ($codes === []) {
            return [];
        }

        $assets = $this->assetLookup->findByCodes(
            MapAssetCollections::MODULE,
            MapAssetCollections::SYMBOLS,
            array_keys($codes),
            $detail->getMap()->getOwnerId(),
        );
        $views = [];
        foreach ($assets as $asset) {
            if (!is_string($asset['filePublicId'] ?? null)) {
                continue;
            }

            $views[] = [
                'code' => $asset['code'],
                'name' => $asset['name'],
                'publicId' => $asset['filePublicId'],
                'meta' => $asset['meta'],
            ];
        }

        return $views;
    }

    /**
     * Штампы карты в JSON.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function symbolViews(MapDetail $detail): array
    {
        $records = $detail->getSymbols();
        $assetIds = [];
        foreach ($records as $record) {
            $assetIds[] = $record->getAssetId();
        }

        $assets = $assetIds === [] ? [] : $this->assetLookup->findByIds($assetIds);
        $views = [];
        foreach ($records as $record) {
            $asset = $assets[$record->getAssetId()] ?? null;
            $meta = $asset['meta'] ?? [];
            // Контуры-шаблоны живут в ассете: у штампа действуют собственные
            // поля, а копия шаблона в каждом штампе только раздувает снимок.
            unset(
                $meta['footprint'],
                $meta['footprintHandles'],
                $meta['front'],
                $meta['frontHandles'],
                $meta['trampledFootprint'],
                $meta['trampledHandles'],
                $meta['shadowFootprint'],
                $meta['shadowHandles'],
            );
            $views[] = [
                'id' => $record->getId(),
                'assetId' => $record->getAssetId(),
                'assetPublicId' => $asset['filePublicId'] ?? null,
                'assetMeta' => $meta,
                'x' => $record->getX(),
                'y' => $record->getY(),
                'scale' => $record->getScale(),
                'rotation' => $record->getRotation(),
                'mirror' => $record->getMirror(),
                'sortOrder' => $record->getSortOrder(),
                'footprint' => $record->getFootprint(),
                'footprintHandles' => $record->getFootprintHandles(),
                'front' => $record->getFront(),
                'frontHandles' => $record->getFrontHandles(),
                'trampledFootprint' => $record->getTrampledFootprint(),
                'trampledHandles' => $record->getTrampledHandles(),
                'shadowFootprint' => $record->getShadowFootprint(),
                'shadowHandles' => $record->getShadowHandles(),
                'trampled' => $record->getTrampled(),
                'nodeId' => $record->getNodeId(),
            ];
        }

        return $views;
    }

    /**
     * Ленты в JSON.
     *
     * @param MapDetail $detail Снимок.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function lineViews(MapDetail $detail): array
    {
        $views = [];
        foreach ($detail->getLines() as $lineRecord) {
            $views[] = $this->assembleLine($lineRecord);
        }

        return $views;
    }

    /**
     * Группирует размещения.
     *
     * @param array<int, MapPlacementRecord> $placements Размещения.
     *
     * @return array<int, array<int, MapPlacementRecord>> Узел → размещения.
     */
    private function groupPlacements(array $placements): array
    {
        $grouped = [];
        foreach ($placements as $placementRecord) {
            $grouped[$placementRecord->getNodeId()][] = $placementRecord;
        }

        return $grouped;
    }

    /**
     * Группирует полигоны.
     *
     * @param array<int, MapAreaShapeRecord> $shapes Полигоны.
     *
     * @return array<int, array<int, MapAreaShapeRecord>> Область → полигоны.
     */
    private function groupShapes(array $shapes): array
    {
        $grouped = [];
        foreach ($shapes as $shapeRecord) {
            $grouped[$shapeRecord->getAreaId()][] = $shapeRecord;
        }

        return $grouped;
    }

    /**
     * Внешние id подложек.
     *
     * @param array<int, MapVariantRecord> $variants Варианты.
     *
     * @return array<int, string> File id → public_id.
     */
    private function publicIds(array $variants): array
    {
        $fileIds = [];
        foreach ($variants as $variantRecord) {
            $fileId = $variantRecord->getBaseFileId();
            if ($fileId !== null) {
                $fileIds[] = $fileId;
            }
        }

        return $fileIds === [] ? [] : $this->files->activePublicIds($fileIds);
    }

    /**
     * Размещения в JSON.
     *
     * @param array<int, MapPlacementRecord> $placements Размещения.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function placementViews(array $placements): array
    {
        $views = [];
        foreach ($placements as $placementRecord) {
            $views[] = [
                'variantId' => $placementRecord->getVariantId(),
                'x' => $placementRecord->getX(),
                'y' => $placementRecord->getY(),
                'isPresent' => $placementRecord->isPresent(),
                'labelOverride' => $placementRecord->getLabelOverride(),
            ];
        }

        return $views;
    }
}
