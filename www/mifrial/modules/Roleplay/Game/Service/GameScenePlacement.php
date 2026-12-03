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
        $conflict = $this->conflict($scene, $piece, $boardId, $x, $y, $surfaceLevel, $isMaster);
        if ($conflict !== null) {
            throw new GameInvalidException($this->conflictMessage($conflict));
        }
    }

    /**
     * Проверяет только поле и границы круга фигуры.
     *
     * Нужен намеренному переносу ведущего: поверхность, препятствия и другие
     * фигуры не проверяются, но точка обязана лежать на существующем поле.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     *
     * @return void
     *
     * @throws GameInvalidException Если поля нет или круг выходит за границы.
     */
    public function assertOnBoard(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $x,
        int $y,
    ): void {
        $board = $this->findBoard($scene, $boardId);
        if ($board === null) {
            throw new GameInvalidException('Game piece board is not in scene');
        }

        if ($this->outsideBoard($board, $x, $y, max(0, $piece->getRadius()))) {
            throw new GameInvalidException('Game piece is outside board');
        }
    }

    /**
     * Последняя допустимая точка на прямом отрезке.
     *
     * Стартовая точка тоже проверяется: фигура, застрявшая в препятствии,
     * не может начать движение. Проверка идёт с шагом не больше радиуса.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $fromX Начало.
     * @param int $fromY Начало.
     * @param int $surfaceLevel Уровень поверхности.
     * @param int $toX Цель.
     * @param int $toY Цель.
     *
     * @return array{x: int, y: int, blocked: bool} Точка и признак остановки.
     *
     * @throws GameInvalidException Если старт уже недопустим.
     */
    public function lastReachable(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $fromX,
        int $fromY,
        int $surfaceLevel,
        int $toX,
        int $toY,
    ): array {
        $start = $this->conflict($scene, $piece, $boardId, $fromX, $fromY, $surfaceLevel, true, true);
        if ($start !== null) {
            throw new GameInvalidException($this->conflictMessage($start));
        }

        $distance = hypot($toX - $fromX, $toY - $fromY);
        $step = max(1, max(0, $piece->getRadius()));
        $count = max(1, (int) ceil($distance / $step));
        $lastX = $fromX;
        $lastY = $fromY;
        for ($index = 1; $index <= $count; $index++) {
            $x = $index === $count ? $toX : (int) round($fromX + ($toX - $fromX) * $index / $count);
            $y = $index === $count ? $toY : (int) round($fromY + ($toY - $fromY) * $index / $count);
            if ($x === $lastX && $y === $lastY) {
                continue;
            }

            $conflict = $this->conflict($scene, $piece, $boardId, $x, $y, $surfaceLevel, true, true);
            if ($conflict !== null) {
                return ['x' => $lastX, 'y' => $lastY, 'blocked' => true];
            }

            $lastX = $x;
            $lastY = $y;
        }

        return ['x' => $lastX, 'y' => $lastY, 'blocked' => false];
    }

    /**
     * Отметка поверхности указанного уровня в точке.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень поверхности.
     *
     * @return int|null Отметка или null, если уровня в точке нет.
     */
    public function elevationAtLevel(
        GameSceneRecord $scene,
        int $boardId,
        int $x,
        int $y,
        int $surfaceLevel,
    ): ?int {
        $elements = $this->elements->findByBoardIds([$boardId]);

        return $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $scene->getResolution());
    }

    /**
     * Проверяет, что фигура может стоять на целевом уровне.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень поверхности.
     *
     * @return void
     *
     * @throws GameInvalidException Если точка на уровне недоступна.
     */
    public function assertLevelTarget(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $x,
        int $y,
        int $surfaceLevel,
    ): void {
        $conflict = $this->conflict($scene, $piece, $boardId, $x, $y, $surfaceLevel, true, true);
        if ($conflict !== null) {
            throw new GameInvalidException($this->conflictMessage($conflict));
        }
    }

    /**
     * Код конфликта точки или null, если фигура может здесь стоять.
     *
     * `forMovement` включает проверку препятствий независимо от
     * `allowBlockedPlacement`: этот флаг задаёт только авторскую расстановку.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $surfaceLevel Уровень поверхности.
     * @param bool $isMaster Двигает ли ведущий.
     * @param bool $forMovement Проверка для движения.
     *
     * @return string|null Код конфликта или null.
     */
    public function conflict(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $x,
        int $y,
        int $surfaceLevel,
        bool $isMaster,
        bool $forMovement = false,
    ): ?string {
        $board = $this->findBoard($scene, $boardId);
        if ($board === null) {
            return 'out_of_board';
        }

        $radius = max(0, $piece->getRadius());
        if ($this->outsideBoard($board, $x, $y, $radius)) {
            return 'out_of_board';
        }

        $elements = $this->elements->findByBoardIds([$boardId]);
        $resolution = $scene->getResolution();
        $elevation = $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $resolution);
        if ($elevation === null) {
            return 'no_surface';
        }

        $bodyHeight = $piece->getHeight() ?? $scene->getResolution();
        if (
            ($forMovement || !$scene->isAllowBlockedPlacement())
            && $this->overlapsObstacle($elements, $x, $y, $radius, $elevation, $bodyHeight, $resolution)
        ) {
            return 'obstacle';
        }

        if ($this->overlapsPiece($scene, $piece, $boardId, $surfaceLevel, $x, $y, $radius)) {
            return 'piece_overlap';
        }

        if (
            !$forMovement
            && !$isMaster
            && $scene->getStatus() === 'preparing'
            && !$this->insideDeployZone($elements, $x, $y, $radius)
        ) {
            return 'deploy_zone';
        }

        return null;
    }

    /**
     * Сообщение исключения по коду конфликта.
     *
     * @param string $code Код.
     *
     * @return string Сообщение.
     */
    private function conflictMessage(string $code): string
    {
        return match ($code) {
            'out_of_board' => 'Game piece is outside board',
            'no_surface' => 'Game piece surface level is missing',
            'obstacle' => 'Game piece overlaps an obstacle',
            'piece_overlap' => 'Game piece overlaps another piece',
            'deploy_zone' => 'Game piece is outside deploy zone',
            default => 'Game piece is not placeable',
        };
    }

    /**
     * Круг фигуры выходит за поле.
     *
     * @param GameSceneBoardRecord $board Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool true, если выходит за поле.
     */
    private function outsideBoard(GameSceneBoardRecord $board, int $x, int $y, int $radius): bool
    {
        return $x - $radius < 0
            || $y - $radius < 0
            || $x + $radius > $board->getBoundWidth()
            || $y + $radius > $board->getBoundHeight();
    }

    /**
     * Точка пересекает препятствия.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     * @param int $elevation Отметка поверхности фигуры.
     * @param int $bodyHeight Высота фигуры.
     * @param int $resolution Разрешение сцены, единицы в ипари.
     *
     * @return bool true, если точка занята препятствием.
     */
    private function overlapsObstacle(
        array $elements,
        int $x,
        int $y,
        int $radius,
        int $elevation,
        int $bodyHeight,
        int $resolution,
    ): bool {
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
                return true;
            }
        }

        return false;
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
     * Точка пересекает другую размещённую фигуру.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Двигаемая фигура.
     * @param int $boardId Поле.
     * @param int $surfaceLevel Уровень поверхности.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool true, если точка занята фигурой.
     */
    private function overlapsPiece(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $surfaceLevel,
        int $x,
        int $y,
        int $radius,
    ): bool {
        foreach ($this->pieces->findByScene($scene->getId()) as $other) {
            if ($this->overlaps($piece, $other, $boardId, $surfaceLevel, $x, $y, $radius)) {
                return true;
            }
        }

        return false;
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
     * @return bool true, если точка внутри зоны.
     */
    private function insideDeployZone(array $elements, int $x, int $y, int $radius): bool
    {
        $zones = $this->deployZones($elements);
        if ($zones === []) {
            return false;
        }

        foreach ($zones as $zone) {
            if ($this->geometry->containsCircle($zone->getShape(), $x, $y, $radius)) {
                return true;
            }
        }

        return false;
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
     * Поле сцены или null.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $boardId Поле.
     *
     * @return GameSceneBoardRecord|null Поле или null.
     */
    private function findBoard(GameSceneRecord $scene, int $boardId): ?GameSceneBoardRecord
    {
        foreach ($this->boards->findByScene($scene->getId()) as $board) {
            if ($board->getId() === $boardId) {
                return $board;
            }
        }

        return null;
    }
}
