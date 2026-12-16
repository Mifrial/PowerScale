<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies -- сетка, фигуры, чувства и память тумана.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneFogRepository;

/**
 * Видимость сцены для получателя: маски полей, фигуры и воспоминания.
 *
 * Текущая видимость выводится из позиций и чувств, разведанное и последние
 * увиденные фигуры хранятся в `game_scene_fog` отдельно для каждого игрока.
 */
final class GameSceneFogViewer
{
    /**
     * Создаёт чтение тумана.
     *
     * @param GameSceneFogRepository $fog Хранилище разведанного.
     * @param GameSceneBoardRepository $boards Поля.
     * @param GameSceneElementRepository $elements Элементы полей.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneSenseResolver $senses Чувства фигур.
     * @param GameScenePieceAccess $pieceAccess Владение и скрытость.
     * @param GameSceneFogGeometry $geometry Геометрия масок.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneFogRepository $fog,
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneElementRepository $elements,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneSenseResolver $senses,
        private readonly GameScenePieceAccess $pieceAccess,
        private readonly GameSceneFogGeometry $geometry,
    ) {
    }

    /**
     * Состояние тумана для актора: маски, воспоминания и признак ведущего.
     *
     * Ведущему маска считается тоже: она показывает сцену глазами его
     * НПС и пригодится, когда он выключит личную настройку «Видеть всё».
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     * @param int|null $observerPieceId Фигура-наблюдатель ведущего или null.
     *
     * @return array<string, mixed> JSON.
     */
    public function state(RequestActor $actor, GameSceneRecord $scene, ?int $observerPieceId = null): array
    {
        $isMaster = $this->pieceAccess->isMaster($actor, $scene);
        $base = [
            'sceneId' => $scene->getId(),
            'enabled' => $scene->isFogEnabled(),
            'unknownZone' => $scene->isFogUnknownZone(),
            'geometryVersion' => $scene->getGeometryVersion(),
            'isMaster' => $isMaster,
        ];
        if (!$scene->isFogEnabled()) {
            return $base + ['boards' => [], 'memories' => [], 'visiblePieceIds' => []];
        }

        $computed = $this->compute($scene, $actor->getUserId(), true, $isMaster, $observerPieceId);

        return $base + [
            'boards' => $computed['boards'],
            'memories' => $computed['memories'],
            'visiblePieceIds' => array_keys($computed['visiblePieceIds']),
        ];
    }

    /**
     * Видимые фигуры при включённом тумане; null — фильтр не нужен.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     *
     * @return array<int, true>|null Id видимых фигур → true или null.
     */
    public function visiblePieceIds(RequestActor $actor, GameSceneRecord $scene): ?array
    {
        if (!$scene->isFogEnabled() || $this->pieceAccess->isMaster($actor, $scene)) {
            return null;
        }

        return $this->compute($scene, $actor->getUserId(), false)['visiblePieceIds'];
    }

    /**
     * Считает видимость, разведанное и воспоминания получателя.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $userId Получатель.
     * @param bool $persist Сохранять ли изменения разведанного.
     * @param bool $masterObserver Считать ли ведущего наблюдателем своих НПС.
     * @param int|null $observerPieceId Фигура-наблюдатель ведущего или null.
     *
     * @return array<string, mixed> Маски, фигуры и воспоминания.
     */
    private function compute(
        GameSceneRecord $scene,
        int $userId,
        bool $persist,
        bool $masterObserver = false,
        ?int $observerPieceId = null,
    ): array {
        $pieces = $this->pieces->findByScene($scene->getId());
        $boards = $this->boards->findByScene($scene->getId());
        $elementsByBoard = $this->elementsByBoard($boards);
        $owned = $this->pieceAccess->ownedCharacterIds($scene->getGameId(), $userId);
        $record = $this->fog->find($scene->getId(), $userId);
        $oldExplored = $record?->getExplored() ?? [];
        $oldMemories = $this->memoriesByPiece($record?->getMemories() ?? []);
        $observers = $this->observerPieces($pieces, $owned, $userId, $masterObserver, $observerPieceId);
        $sources = $this->sourcesByBoard($scene, $observers);
        [$boardViews, $visibleMasks, $explored] = $this->boardMasks(
            $scene,
            $boards,
            $sources,
            $oldExplored,
            $elementsByBoard,
        );
        $visible = $this->visiblePieces(
            $pieces,
            $sources,
            $owned,
            $userId,
            $masterObserver,
            $elementsByBoard,
            $scene->getResolution(),
        );
        $memories = $this->updateMemories($pieces, $visible, $oldMemories, $boardViews);
        if ($persist && ($oldExplored !== $explored || $record?->getMemories() !== array_values($memories))) {
            $this->fog->save($scene->getId(), $userId, $explored, array_values($memories));
        }

        $shown = [];
        foreach ($memories as $pieceId => $memory) {
            if (!isset($visible[$pieceId])) {
                $shown[] = $memory;
            }
        }

        return [
            'boards' => $boardViews,
            'visiblePieceIds' => $visible,
            'memories' => $shown,
        ];
    }

    /**
     * Элементы полей для перекрытия луча.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     *
     * @return array<int, array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}>> Поле → элементы.
     */
    private function elementsByBoard(array $boards): array
    {
        $boardIds = [];
        foreach ($boards as $board) {
            $boardIds[] = $board->getId();
        }

        $byBoard = [];
        foreach ($this->elements->findByBoardIds($boardIds) as $element) {
            $byBoard[$element->getBoardId()][] = [
                'kind' => $element->getKind(),
                'shape' => $element->getShape(),
                'props' => $element->getProps(),
            ];
        }

        return $byBoard;
    }

    /**
     * Фигуры, от которых считается видимость.
     *
     * Ведущему выбран один наблюдатель: переданный НПС или первый его НПС,
     * чтобы сектор зрения не складывался из нескольких фигур в круг.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     * @param array<int, true> $owned Строки персонажей игрока.
     * @param int $userId Получатель.
     * @param bool $masterObserver Считать ли ведущего наблюдателем своих НПС.
     * @param int|null $observerPieceId Фигура-наблюдатель ведущего или null.
     *
     * @return array<int, GamePieceRecord> Наблюдатели.
     */
    private function observerPieces(
        array $pieces,
        array $owned,
        int $userId,
        bool $masterObserver,
        ?int $observerPieceId,
    ): array {
        if (!$masterObserver) {
            $result = [];
            foreach ($pieces as $piece) {
                if ($this->pieceAccess->isOwner($piece, $userId, $owned)) {
                    $result[] = $piece;
                }
            }

            return $result;
        }

        $candidates = [];
        foreach ($pieces as $piece) {
            if ($this->isObserver($piece, $userId, $owned, true)) {
                $candidates[] = $piece;
            }
        }

        if ($observerPieceId !== null) {
            foreach ($candidates as $candidate) {
                if ($candidate->getId() === $observerPieceId) {
                    return [$candidate];
                }
            }
        }

        foreach ($candidates as $candidate) {
            if ($candidate->isPlaced()) {
                return [$candidate];
            }
        }

        return $candidates === [] ? [] : [$candidates[0]];
    }

    /**
     * Источники чувств по полям для управляемых фигур.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, GamePieceRecord> $observers Наблюдатели.
     *
     * @return array<int, array<int, array<string, mixed>>> Поле → источники.
     */
    private function sourcesByBoard(GameSceneRecord $scene, array $observers): array
    {
        $sources = [];
        foreach ($observers as $piece) {
            foreach ($this->pieceSources($piece, $scene) as $source) {
                $sources[$source['boardId']][] = $source;
            }
        }

        return $sources;
    }

    /**
     * Источники чувств одной фигуры.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param GameSceneRecord $scene Сцена.
     *
     * @return array<int, array<string, mixed>> Источники фигуры.
     */
    private function pieceSources(GamePieceRecord $piece, GameSceneRecord $scene): array
    {
        if (
            !$piece->isPlaced()
            || $piece->getBoardId() === null
            || $piece->getX() === null
            || $piece->getY() === null
        ) {
            return [];
        }

        $sources = [];
        $resolution = $scene->getResolution();
        $height = $piece->getHeight() ?? max(1, (int) round($resolution * 1.2));
        $eyeHeight = max(1.0, $height * 0.9);
        foreach ($this->senses->resolve($scene->getGameId(), $piece) as $sense) {
            $sources[] = [
                'boardId' => $piece->getBoardId(),
                'x' => $piece->getX(),
                'y' => $piece->getY(),
                'facing' => $piece->getFacing(),
                'radiusUnits' => $sense['radius'] * $resolution,
                'shape' => $sense['shape'],
                'angle' => $sense['angle'],
                'reveals' => $sense['reveals'],
                'eyeHeight' => $eyeHeight,
            ];
        }

        return $sources;
    }

    /**
     * Маски полей: видимое сейчас и разведанное.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     * @param array<int, array<int, array<string, mixed>>> $sourcesByBoard Источники.
     * @param array<int|string, mixed> $oldExplored Сохранённое разведанное.
     * @param array<int, array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}>> $elementsByBoard Элементы полей.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>, 2: array<int|string, mixed>} Представления, байты, разведанное.
     */
    private function boardMasks(
        GameSceneRecord $scene,
        array $boards,
        array $sourcesByBoard,
        array $oldExplored,
        array $elementsByBoard,
    ): array {
        $views = [];
        $visibleMasks = [];
        $explored = [];
        $resolution = $scene->getResolution();
        foreach ($boards as $board) {
            $grid = $this->geometry->grid($board);
            $visible = $this->geometry->terrainMask(
                $grid['width'],
                $grid['height'],
                $grid['cell'],
                $sourcesByBoard[$board->getId()] ?? [],
                $elementsByBoard[$board->getId()] ?? [],
                $resolution,
            );
            $bytes = (int) ceil(($grid['width'] * $grid['height']) / 8);
            $key = 'board-' . $board->getId();
            $shape = ['width' => $grid['width'], 'height' => $grid['height'], 'cell' => $grid['cell']];
            $old = $this->oldExploredFor($oldExplored, $key, $shape);
            $oldBytes = $old === null ? str_repeat("\0", $bytes) : $this->geometry->decodeMask($old, $bytes);
            $known = $scene->isFogUnknownZone()
                ? $this->geometry->mergeMasks($oldBytes, $visible)
                : $this->geometry->fullMask($grid['width'], $grid['height']);
            $explored[$key] = $this->geometry->encodeMask($known);
            $explored['__grid'][$key] = $shape;
            $visibleMasks[$board->getId()] = $visible;
            $views[] = [
                'boardId' => $board->getId(),
                'width' => $grid['width'],
                'height' => $grid['height'],
                'cell' => $grid['cell'],
                'visible' => $this->geometry->encodeMask($visible),
                'explored' => $this->geometry->encodeMask($known),
            ];
        }

        return [$views, $visibleMasks, $explored];
    }

    /**
     * Сохранённая маска поля, если её сетка совпадает с текущей.
     *
     * Размер клетки задаётся настройкой поля и может меняться; старую маску
     * другой формы нельзя декодировать в новую — её разведанное сбрасывается.
     *
     * @param array<int|string, mixed> $explored Сохранённое разведанное.
     * @param string $key Ключ поля.
     * @param array{width: int, height: int, cell: int} $shape Форма сетки.
     *
     * @return mixed Маска или null.
     */
    private function oldExploredFor(array $explored, string $key, array $shape): mixed
    {
        $grids = $explored['__grid'] ?? null;
        if (!is_array($grids)) {
            return null;
        }

        $saved = $grids[$key] ?? null;
        if (!is_array($saved)) {
            return null;
        }

        return ($saved['width'] ?? null) === $shape['width']
            && ($saved['height'] ?? null) === $shape['height']
            && ($saved['cell'] ?? null) === $shape['cell']
                ? ($explored[$key] ?? null)
                : null;
    }

    /**
     * Видимые фигуры получателя.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     * @param array<int, array<int, array<string, mixed>>> $sourcesByBoard Источники.
     * @param array<int, true> $owned Строки персонажей игрока.
     * @param int $userId Получатель.
     * @param bool $masterObserver Считать ли ведущего наблюдателем своих НПС.
     * @param array<int, array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}>> $elementsByBoard Элементы полей.
     * @param int $resolution Разрешение сцены.
     *
     * @return array<int, true> Id видимых фигур.
     */
    private function visiblePieces(
        array $pieces,
        array $sourcesByBoard,
        array $owned,
        int $userId,
        bool $masterObserver,
        array $elementsByBoard,
        int $resolution,
    ): array {
        $visible = [];
        foreach ($pieces as $piece) {
            $entry = $this->isPieceVisible(
                $piece,
                $sourcesByBoard,
                $owned,
                $userId,
                $masterObserver,
                $elementsByBoard,
                $resolution,
            );
            if ($entry) {
                $visible[$piece->getId()] = true;
            }
        }

        return $visible;
    }

    /**
     * Видит ли получатель фигуру.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, array<int, array<string, mixed>>> $sourcesByBoard Источники.
     * @param array<int, true> $owned Строки персонажей игрока.
     * @param int $userId Получатель.
     * @param bool $masterObserver Считать ли ведущего наблюдателем своих НПС.
     * @param array<int, array<int, array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>}>> $elementsByBoard Элементы полей.
     * @param int $resolution Разрешение сцены.
     *
     * @return bool Флаг.
     */
    private function isPieceVisible(
        GamePieceRecord $piece,
        array $sourcesByBoard,
        array $owned,
        int $userId,
        bool $masterObserver,
        array $elementsByBoard,
        int $resolution,
    ): bool {
        $isOwner = $this->isObserver($piece, $userId, $owned, $masterObserver);
        if ($piece->isHidden() && !$isOwner) {
            return false;
        }

        if ($isOwner || !$piece->isPlaced() || $piece->getBoardId() === null) {
            return true;
        }

        $x = $piece->getX();
        $y = $piece->getY();
        if ($x === null || $y === null) {
            return false;
        }

        $category = in_array($piece->getPieceKind(), ['character', 'npc'], true) ? 'creatures' : 'objects';

        return $this->geometry->isPointVisible(
            $sourcesByBoard[$piece->getBoardId()] ?? [],
            $category,
            $x,
            $y,
            $elementsByBoard[$piece->getBoardId()] ?? [],
            $resolution,
        );
    }

    /**
     * Своя ли фигура для наблюдателя: у ведущего это его НПС.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param int $userId Получатель.
     * @param array<int, true> $owned Строки персонажей игрока.
     * @param bool $masterObserver Считать ли ведущего наблюдателем своих НПС.
     *
     * @return bool Флаг.
     */
    private function isObserver(GamePieceRecord $piece, int $userId, array $owned, bool $masterObserver): bool
    {
        if ($this->pieceAccess->isOwner($piece, $userId, $owned)) {
            return true;
        }

        return $masterObserver && $piece->getPieceKind() === 'npc';
    }

    /**
     * Обновляет воспоминания и убирает устаревшие.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     * @param array<int, true> $visible Видимые фигуры.
     * @param array<int, array<string, mixed>> $memories Старые воспоминания.
     * @param array<int, array<string, mixed>> $boardViews Представления полей.
     *
     * @return array<int, array<string, mixed>> Воспоминания по id фигуры.
     */
    private function updateMemories(
        array $pieces,
        array $visible,
        array $memories,
        array $boardViews,
    ): array {
        foreach ($pieces as $piece) {
            if ($piece->isHidden()) {
                unset($memories[$piece->getId()]);
                continue;
            }

            if (isset($visible[$piece->getId()])) {
                if ($piece->isPlaced() && $piece->getBoardId() !== null) {
                    $memories[$piece->getId()] = $this->snapshot($piece);
                }

                continue;
            }

            if (!isset($memories[$piece->getId()])) {
                continue;
            }

            if ($this->memorySeen($memories[$piece->getId()], $boardViews)) {
                unset($memories[$piece->getId()]);
            }
        }

        foreach ($memories as $pieceId => $memory) {
            if (!isset($visible[$pieceId]) && $this->memorySeen($memory, $boardViews)) {
                unset($memories[$pieceId]);
            }
        }

        return $memories;
    }

    /**
     * Стало ли место воспоминания видимым.
     *
     * @param array<string, mixed> $memory Воспоминание.
     * @param array<int, array<string, mixed>> $boards Представления полей.
     *
     * @return bool Флаг.
     */
    private function memorySeen(array $memory, array $boards): bool
    {
        $boardId = $memory['boardId'] ?? null;
        $x = $memory['x'] ?? null;
        $y = $memory['y'] ?? null;
        if (!is_int($boardId) || !is_int($x) || !is_int($y)) {
            return true;
        }

        foreach ($boards as $board) {
            if ($board['boardId'] !== $boardId) {
                continue;
            }

            return $this->geometry->isCellVisible(
                $this->geometry->decodeMask($board['visible'], (int) ceil(($board['width'] * $board['height']) / 8)),
                (int) $board['width'],
                (int) $board['height'],
                (int) $board['cell'],
                $x,
                $y,
            );
        }

        return true;
    }

    /**
     * Снимок фигуры для памяти.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed> Снимок.
     */
    private function snapshot(GamePieceRecord $piece): array
    {
        return [
            'pieceId' => $piece->getId(),
            'label' => $piece->getLabel(),
            'pieceKind' => $piece->getPieceKind(),
            'actorKind' => $piece->getActorKind(),
            'boardId' => $piece->getBoardId(),
            'x' => $piece->getX(),
            'y' => $piece->getY(),
            'radius' => $piece->getRadius(),
        ];
    }

    /**
     * Индексирует воспоминания по id фигуры.
     *
     * @param array<int, array<string, mixed>> $memories Список.
     *
     * @return array<int, array<string, mixed>> Индекс.
     */
    private function memoriesByPiece(array $memories): array
    {
        $indexed = [];
        foreach ($memories as $memory) {
            if (is_int($memory['pieceId'] ?? null)) {
                $indexed[$memory['pieceId']] = $memory;
            }
        }

        return $indexed;
    }
}
