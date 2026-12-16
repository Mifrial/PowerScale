<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneDetail;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneEnclosureRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Scene\Interface\Service\ISceneViews;

/**
 * JSON-представление игровой сцены: скаляры и общая геометрия.
 */
final class GameSceneViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param ISceneViews $sceneViews Представление общих частей сцены.
     *
     * @return void
     */
    public function __construct(
        private readonly ISceneViews $sceneViews,
    ) {
    }

    /**
     * Сцена без геометрии.
     *
     * @param GameSceneRecord $sceneRecord Сцена.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleScene(GameSceneRecord $sceneRecord): array
    {
        return [
            'id' => $sceneRecord->getId(),
            'gameId' => $sceneRecord->getGameId(),
            'sourceLocationId' => $sceneRecord->getSourceLocationId(),
            'sourceVersion' => $sceneRecord->getSourceVersion(),
            'name' => $sceneRecord->getName(),
            'folderCode' => $sceneRecord->getFolderCode(),
            'description' => $sceneRecord->getDescription(),
            'resolution' => $sceneRecord->getResolution(),
            'schemaVersion' => $sceneRecord->getSchemaVersion(),
            'lighting' => $sceneRecord->getLighting(),
            'weather' => $sceneRecord->getWeather(),
            'allowBlockedPlacement' => $sceneRecord->isAllowBlockedPlacement(),
            'status' => $sceneRecord->getStatus(),
            'battlegroundPolicy' => $sceneRecord->getBattlegroundPolicy(),
            'isCurrent' => $sceneRecord->isCurrent(),
            'isEnabled' => $sceneRecord->isEnabled(),
            'showGrid' => $sceneRecord->isShowGrid(),
            'snapToGrid' => $sceneRecord->isSnapToGrid(),
            'fogEnabled' => $sceneRecord->isFogEnabled(),
            'fogUnknownZone' => $sceneRecord->isFogUnknownZone(),
            'geometryVersion' => $sceneRecord->getGeometryVersion(),
            'stateVersion' => $sceneRecord->getStateVersion(),
            'createdAt' => $sceneRecord->getCreatedAt()->toUnix(),
            'updatedAt' => $sceneRecord->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Сцена с полями, элементами и вложениями.
     *
     * @param GameSceneDetail $detail Снимок.
     *
     * @return array<string, mixed> JSON.
     */
    public function assembleGeometry(GameSceneDetail $detail): array
    {
        $files = $this->sceneViews->filesForRecords($detail->getBoards(), $detail->getElements());

        return $this->assembleScene($detail->getScene()) + [
            'canEdit' => $detail->canEdit(),
            'boards' => $this->boardViews($detail->getBoards(), $files),
            'elements' => $this->elementViews($detail->getElements(), $files),
            'enclosures' => $this->enclosureViews($detail->getEnclosures()),
        ];
    }

    /**
     * Фигура сцены в JSON.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param bool $canMove Может ли актор её двигать.
     * @param array<string, mixed>|null $appearance Внешность листа или null.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemblePiece(GamePieceRecord $piece, bool $canMove, ?array $appearance = null): array
    {
        return [
            'id' => $piece->getId(),
            'pieceKind' => $piece->getPieceKind(),
            'actorKind' => $piece->getActorKind(),
            'actorId' => $piece->getActorId(),
            'objectTemplateId' => $piece->getObjectTemplateId(),
            'label' => $piece->getLabel(),
            'boardId' => $piece->getBoardId(),
            'x' => $piece->getX(),
            'y' => $piece->getY(),
            'surfaceLevel' => $piece->getSurfaceLevel(),
            'facing' => $piece->getFacing(),
            'radius' => $piece->getRadius(),
            'clearanceRadius' => $piece->getClearanceRadius(),
            'height' => $piece->getHeight(),
            'base' => $piece->getBase(),
            'tint' => $piece->getTint(),
            'appearance' => $appearance,
            'isPlaced' => $piece->isPlaced(),
            'isHidden' => $piece->isHidden(),
            'controlMode' => $piece->getControlMode(),
            'version' => $piece->getVersion(),
            'canMove' => $canMove,
        ];
    }

    /**
     * Поля в JSON.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     * @param array<int, FileRecord> $files Id файла → запись.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function boardViews(array $boards, array $files): array
    {
        $views = [];
        foreach ($boards as $boardRecord) {
            $fileId = $boardRecord->getBaseFileId();

            $views[] = $this->sceneViews->assembleBoard(
                $boardRecord,
                $fileId === null ? null : ($files[$fileId] ?? null),
            );
        }

        return $views;
    }

    /**
     * Элементы в JSON.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param array<int, FileRecord> $files Id файла → запись.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function elementViews(array $elements, array $files): array
    {
        $views = [];
        foreach ($elements as $elementRecord) {
            $fileId = $elementRecord->getAssetFileId();

            $views[] = $this->sceneViews->assembleElement(
                $elementRecord,
                $fileId === null ? null : ($files[$fileId] ?? null),
            );
        }

        return $views;
    }

    /**
     * Вложения в JSON.
     *
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function enclosureViews(array $enclosures): array
    {
        $views = [];
        foreach ($enclosures as $enclosureRecord) {
            $views[] = $this->sceneViews->assembleEnclosure($enclosureRecord);
        }

        return $views;
    }
}
