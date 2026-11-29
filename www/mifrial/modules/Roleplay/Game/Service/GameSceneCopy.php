<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Копия пишет строку и три раздела геометрии разными репозиториями.

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Dto\GameSceneDetail;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Scene\Dto\SceneBoardRecord;
use Mifrial\Roleplay\Scene\Dto\SceneDetail;
use Mifrial\Roleplay\Scene\Dto\SceneElementRecord;
use Mifrial\Roleplay\Scene\Dto\SceneEnclosureRecord;
use Mifrial\Roleplay\Scene\Interface\Service\ISceneDetails;

/**
 * Копия авторской локации в независимую игровую сцену в фазе `draft`.
 */
final class GameSceneCopy
{
    /**
     * Создаёт копирование.
     *
     * @param GameSceneAccess $access Права игры.
     * @param ISceneDetails $sceneDetails Исходные локации.
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneBoardRepository $boards Поля.
     * @param GameSceneElementRepository $elements Элементы.
     * @param GameSceneEnclosureRepository $enclosures Вложения.
     * @param GameSceneDetailService $details Снимок после записи.
     * @param ITransactionRunner $transactionRunner Единица работы.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly ISceneDetails $sceneDetails,
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneElementRepository $elements,
        private readonly GameSceneEnclosureRepository $enclosures,
        private readonly GameSceneDetailService $details,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Копирует локацию в игру.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     * @param int $locationId Локация.
     * @param string|null $name Имя копии или null.
     *
     * @return GameSceneDetail Созданная сцена.
     */
    public function copy(RequestActor $actor, int $gameId, int $locationId, ?string $name = null): GameSceneDetail
    {
        $this->access->requireGameForWrite($actor, $gameId);
        $source = $this->sceneDetails->load($actor, $locationId);
        $sceneId = $this->transactionRunner->run(
            fn (): int => $this->copyRows($gameId, $source, $name),
        );

        return $this->details->load($actor, $sceneId);
    }

    /**
     * Пишет строку сцены и её геометрию.
     *
     * @param int $gameId Игра.
     * @param SceneDetail $source Исходная локация.
     * @param string|null $name Имя копии или null.
     *
     * @return int Id сцены.
     */
    private function copyRows(int $gameId, SceneDetail $source, ?string $name): int
    {
        $sceneId = $this->scenes->add($gameId, $this->sceneFields($source, $name));
        $boardMap = $this->writeBoards($sceneId, $source->getBoards());
        $this->writeElements($source->getElements(), $boardMap);
        $this->writeEnclosures($sceneId, $source->getEnclosures(), $boardMap);

        return $sceneId;
    }

    /**
     * Поля новой сцены.
     *
     * @param SceneDetail $source Исходная локация.
     * @param string|null $name Имя копии или null.
     *
     * @return array<string, mixed> Поля.
     */
    private function sceneFields(SceneDetail $source, ?string $name): array
    {
        $scene = $source->getScene();
        $now = DateTime::now();

        return [
            'source_location_id' => $scene->getId(),
            'source_version' => $scene->getVersion(),
            'name' => $this->displayName($name, $scene->getName()),
            'description' => $scene->getDescription(),
            'resolution' => $scene->getResolution(),
            'schema_version' => $scene->getSchemaVersion(),
            'lighting' => $scene->getLighting(),
            'weather' => $scene->getWeather(),
            'allow_blocked_placement' => false,
            'status' => 'draft',
            'battleground_policy' => 'freeform',
            'is_current' => false,
            'is_enabled' => true,
            'show_grid' => true,
            'snap_to_grid' => true,
            'geometry_version' => 1,
            'state_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Имя копии.
     *
     * @param string|null $name Запрошенное имя.
     * @param string $fallback Имя локации.
     *
     * @return string Имя.
     */
    private function displayName(?string $name, string $fallback): string
    {
        $trimmed = trim($name ?? '');

        return $trimmed === '' ? $fallback : $trimmed;
    }

    /**
     * Пишет поля и возвращает карту исходных id.
     *
     * @param int $sceneId Сцена.
     * @param array<int, SceneBoardRecord> $boards Исходные поля.
     *
     * @return array<int, int> Id источника → id копии.
     */
    private function writeBoards(int $sceneId, array $boards): array
    {
        $boardMap = [];
        foreach ($boards as $boardRecord) {
            $boardMap[$boardRecord->getId()] = $this->boards->add(
                $sceneId,
                $this->boardFields($boardRecord),
            );
        }

        return $boardMap;
    }

    /**
     * Поля копии поля.
     *
     * @param SceneBoardRecord $boardRecord Исходное поле.
     *
     * @return array<string, mixed> Поля.
     */
    private function boardFields(SceneBoardRecord $boardRecord): array
    {
        return [
            'source_board_id' => $boardRecord->getId(),
            'name' => $boardRecord->getName(),
            'sort_order' => $boardRecord->getSortOrder(),
            'base_file_id' => $boardRecord->getBaseFileId(),
            'base_file_width' => $boardRecord->getBaseFileWidth(),
            'base_file_height' => $boardRecord->getBaseFileHeight(),
            'bound_width' => $boardRecord->getBoundWidth(),
            'bound_height' => $boardRecord->getBoundHeight(),
            'occupancy_cell' => $boardRecord->getOccupancyCell(),
            'z_quantum' => $boardRecord->getZQuantum(),
            'grid_step' => $boardRecord->getGridStep(),
        ];
    }

    /**
     * Пишет элементы.
     *
     * @param array<int, SceneElementRecord> $elements Исходные элементы.
     * @param array<int, int> $boardMap Id источника → id копии.
     *
     * @return void
     */
    private function writeElements(array $elements, array $boardMap): void
    {
        foreach ($elements as $elementRecord) {
            $boardId = $boardMap[$elementRecord->getBoardId()];
            $this->elements->add($boardId, $this->elementFields($elementRecord, $boardMap));
        }
    }

    /**
     * Поля копии элемента.
     *
     * @param SceneElementRecord $elementRecord Исходный элемент.
     * @param array<int, int> $boardMap Id источника → id копии.
     *
     * @return array<string, mixed> Поля.
     */
    private function elementFields(SceneElementRecord $elementRecord, array $boardMap): array
    {
        $targetBoardId = $elementRecord->getTargetBoardId();

        return [
            'source_element_id' => $elementRecord->getId(),
            'kind' => $elementRecord->getKind(),
            'shape' => $elementRecord->getShape(),
            'props' => $elementRecord->getProps(),
            'sort_order' => $elementRecord->getSortOrder(),
            'target_board_id' => $targetBoardId === null ? null : $boardMap[$targetBoardId],
            'asset_file_id' => $elementRecord->getAssetFileId(),
        ];
    }

    /**
     * Пишет вложения.
     *
     * @param int $sceneId Сцена.
     * @param array<int, SceneEnclosureRecord> $enclosures Исходные вложения.
     * @param array<int, int> $boardMap Id источника → id копии.
     *
     * @return void
     */
    private function writeEnclosures(int $sceneId, array $enclosures, array $boardMap): void
    {
        foreach ($enclosures as $enclosureRecord) {
            $this->enclosures->add($sceneId, $this->enclosureFields($enclosureRecord, $boardMap));
        }
    }

    /**
     * Поля копии вложения.
     *
     * @param SceneEnclosureRecord $enclosureRecord Исходное вложение.
     * @param array<int, int> $boardMap Id источника → id копии.
     *
     * @return array<string, mixed> Поля.
     */
    private function enclosureFields(SceneEnclosureRecord $enclosureRecord, array $boardMap): array
    {
        return [
            'parent_board_id' => $boardMap[$enclosureRecord->getParentBoardId()],
            'child_board_id' => $boardMap[$enclosureRecord->getChildBoardId()],
            'footprint' => $enclosureRecord->getFootprint(),
            'elevation' => $enclosureRecord->getElevation(),
            'label' => $enclosureRecord->getLabel(),
            'sort_order' => $enclosureRecord->getSortOrder(),
        ];
    }
}
