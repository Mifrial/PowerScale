<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;

/**
 * Проверка точки фигуры: поле, препятствия, другие фигуры и зона развёртывания.
 *
 * В `freeform` маршрут, ОД и LOS не считаются: сервер проверяет только
 * конечную точку. Зона развёртывания ограничивает игрока в `preparing`;
 * ведущий ставит фигуры свободно, границы поля обязательны для всех.
 */
final class GameScenePlacement
{
    /**
     * Закрытые проёмы этих видов блокируют ход; лестница и телепорт — нет.
     */
    private const BLOCKING_OPENINGS = ['door', 'window', 'gate'];

    /**
     * Создаёт проверку.
     *
     * @param GameSceneBoardRepository $boards Поля сцены.
     * @param GameSceneElementRepository $elements Элементы сцены.
     * @param GamePieceRepository $pieces Фигуры сцены.
     * @param SceneGeometry $geometry Плоская геометрия.
     * @param GameSceneSurfaceResolver $surfaces Уровни поверхностей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneElementRepository $elements,
        private readonly GamePieceRepository $pieces,
        private readonly SceneGeometry $geometry,
        private readonly GameSceneSurfaceResolver $surfaces,
    ) {
    }

    /**
     * Проверяет, что фигура может встать в точку.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень поверхности.
     * @param bool $isMaster Двигает ли ведущий.
     *
     * @return void
     *
     * @throws GameInvalidException Если точка недопустима.
     */
    public function assertPlaceable(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $x,
        int $y,
        int $surfaceLevel,
        bool $isMaster,
    ): void {
        $board = $this->board($scene, $boardId);
        $radius = max(0, $piece->getRadius());
        $this->assertInsideBoard($board, $x, $y, $radius);

        $elements = $this->elements->findByBoardIds([$boardId]);
        $resolution = $scene->getResolution();
        $elevation = $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $resolution);
        if ($elevation === null) {
            throw new GameInvalidException('Game piece surface level is missing');
        }
        $bodyHeight = $piece->getHeight() ?? $scene->getResolution();
        if (!$scene->isAllowBlockedPlacement()) {
            $this->assertFreeOfObstacles($elements, $x, $y, $radius, $elevation, $bodyHeight, $resolution);
        }

        $this->assertFreeOfPieces($scene, $piece, $boardId, $surfaceLevel, $x, $y, $radius);
        if (!$isMaster && $scene->getStatus() === 'preparing') {
            $this->assertInsideDeployZone($elements, $x, $y, $radius);
        }
    }

    /**
     * Круг фигуры не выходит за поле.
     *
     * @param GameSceneBoardRecord $board Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return void
     *
     * @throws GameInvalidException Если круг выходит за поле.
     */
    private function assertInsideBoard(GameSceneBoardRecord $board, int $x, int $y, int $radius): void
    {
        if (
            $x - $radius < 0
            || $y - $radius < 0
            || $x + $radius > $board->getBoundWidth()
            || $y + $radius > $board->getBoundHeight()
        ) {
            throw new GameInvalidException('Game piece is outside board');
        }
    }

    /**
     * Точка не пересекает препятствия.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     * @param int $elevation Отметка поверхности фигуры.
     * @param int $bodyHeight Высота фигуры.
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return void
     *
     * @throws GameInvalidException Если точка занята препятствием.
     */
    private function assertFreeOfObstacles(
        array $elements,
        int $x,
        int $y,
        int $radius,
        int $elevation,
        int $bodyHeight,
        int $resolution,
    ): void {
        foreach ($elements as $element) {
            if (!$this->blocksMovement($element)) {
                continue;
            }

            if (!$this->geometry->circleTouches($element->getShape(), $x, $y, $radius)) {
                continue;
            }

            // Стоя на верхушке предмета, фигура не задевает его тело.
            $top = $this->surfaces->walkableTop($element, $resolution);
            if ($top !== null && $elevation >= $top) {
                continue;
            }

            $props = $element->getProps();
            $bottom = $this->intProp($props, 'elevation', 0);
            $top = $bottom + max($bodyHeight, $this->intProp($props, 'height', 0));
            if ($top > $elevation && $bottom < $elevation + $bodyHeight) {
                throw new GameInvalidException('Game piece overlaps an obstacle');
            }
        }
    }

    /**
     * Целое число в свойствах элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $name Ключ.
     * @param int $default Значение по умолчанию.
     *
     * @return int Значение.
     */
    private function intProp(array $props, string $name, int $default): int
    {
        $value = $props[$name] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * Блокирует ли элемент ход.
     *
     * @param GameSceneElementRecord $element Элемент.
     *
     * @return bool Флаг.
     */
    private function blocksMovement(GameSceneElementRecord $element): bool
    {
        $props = $element->getProps();

        return match ($element->getKind()) {
            'obstacle' => ($props['blocksMovement'] ?? true) !== false,
            'opening' => $this->blocksOpening($props),
            default => false,
        };
    }

    /**
     * Закрытый проём блокирует ход, кроме лестницы и телепорта.
     *
     * @param array<string|int, mixed> $props Свойства проёма.
     *
     * @return bool Флаг.
     */
    private function blocksOpening(array $props): bool
    {
        if (($props['state'] ?? 'closed') !== 'closed') {
            return false;
        }

        return in_array($props['kind'] ?? 'door', self::BLOCKING_OPENINGS, true);
    }

    /**
     * Точка не пересекает другие размещённые фигуры.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Двигаемая фигура.
     * @param int $boardId Поле.
     * @param int $surfaceLevel Уровень поверхности.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return void
     *
     * @throws GameInvalidException Если точка занята фигурой.
     */
    private function assertFreeOfPieces(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $surfaceLevel,
        int $x,
        int $y,
        int $radius,
    ): void {
        foreach ($this->pieces->findByScene($scene->getId()) as $other) {
            if ($this->overlaps($piece, $other, $boardId, $surfaceLevel, $x, $y, $radius)) {
                throw new GameInvalidException('Game piece overlaps another piece');
            }
        }
    }

    /**
     * Пересекает ли точка другую размещённую фигуру.
     *
     * @param GamePieceRecord $piece Двигаемая фигура.
     * @param GamePieceRecord $other Другая фигура.
     * @param int $boardId Поле.
     * @param int $surfaceLevel Уровень поверхности.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     */
    private function overlaps(
        GamePieceRecord $piece,
        GamePieceRecord $other,
        int $boardId,
        int $surfaceLevel,
        int $x,
        int $y,
        int $radius,
    ): bool {
        $position = $this->position($other);
        if (
            $other->getId() === $piece->getId()
            || $other->getBoardId() !== $boardId
            || $other->getSurfaceLevel() !== $surfaceLevel
            || $position === null
        ) {
            return false;
        }

        $limit = $radius + max(0, $other->getRadius());

        return $limit > 0 && hypot($x - $position[0], $y - $position[1]) < $limit;
    }

    /**
     * Размещённая точка фигуры.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array{0: int, 1: int}|null Координаты или null.
     */
    private function position(GamePieceRecord $piece): ?array
    {
        $x = $piece->getX();
        $y = $piece->getY();
        if (!$piece->isPlaced() || $x === null || $y === null) {
            return null;
        }

        return [$x, $y];
    }

    /**
     * В `preparing` игрок ставит фигуру только внутрь зоны развёртывания.
     *
     * Если зон на поле нет, расстановка закрыта: ведущий сначала рисует зону.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return void
     *
     * @throws GameInvalidException Если зоны нет или фигура не помещается.
     */
    private function assertInsideDeployZone(array $elements, int $x, int $y, int $radius): void
    {
        $zones = $this->deployZones($elements);
        if ($zones === []) {
            throw new GameInvalidException('Game piece deploy zone is missing');
        }

        foreach ($zones as $zone) {
            if ($this->geometry->containsCircle($zone->getShape(), $x, $y, $radius)) {
                return;
            }
        }

        throw new GameInvalidException('Game piece is outside deploy zone');
    }

    /**
     * Зоны развёртывания поля.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     *
     * @return array<int, GameSceneElementRecord> Зоны.
     */
    private function deployZones(array $elements): array
    {
        $zones = [];
        foreach ($elements as $element) {
            if ($element->getKind() === 'deploy_zone') {
                $zones[] = $element;
            }
        }

        return $zones;
    }

    /**
     * Поле сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $boardId Поле.
     *
     * @return GameSceneBoardRecord Поле.
     *
     * @throws GameInvalidException Если поле чужое.
     */
    private function board(GameSceneRecord $scene, int $boardId): GameSceneBoardRecord
    {
        foreach ($this->boards->findByScene($scene->getId()) as $board) {
            if ($board->getId() === $boardId) {
                return $board;
            }
        }

        throw new GameInvalidException('Game piece board is not in scene');
    }
}
