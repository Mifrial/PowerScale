<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneEnclosureRecord;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;

/**
 * Минимальная проверка линии удара.
 *
 * Не полный LOS: луч от глаз атакующего к телу цели не должен проходить сквозь
 * глухую стену, плиту этажа или закрытую дверь. Открытая дверь и стекло линию
 * пропускают, окно — только между подоконником и перемычкой, колодец лестницы
 * — вырез в плите.
 *
 * Луч идёт шагами: стена — полоса, а не точка. Плиты проверяются точкой
 * пересечения их плоскости; стены — высотой луча в локальных координатах поля.
 */
final class GameStrikeLineOfSight
{
    /**
     * Рост тела по умолчанию в ипари: как у клиента.
     */
    private const BODY_HEIGHT_IPARI = 1.2;

    /**
     * Глаза — 90% роста.
     */
    private const EYE_PERCENT = 90;

    /**
     * Подоконник по умолчанию, ипари.
     */
    private const WINDOW_SILL_IPARI = 0.55;

    /**
     * Перемычка окна по умолчанию, ипари.
     */
    private const WINDOW_LINTEL_IPARI = 1.35;

    /**
     * Доли роста цели: видна любая точка тела.
     */
    private const BODY_SHARES = [0.5, 0.75, 0.9];

    /**
     * Создаёт проверку.
     *
     * @param GameScenePlacement $placement Преобразования полей.
     * @param SceneGeometry $geometry Плоская геометрия.
     *
     * @return void
     */
    public function __construct(
        private readonly GameScenePlacement $placement,
        private readonly SceneGeometry $geometry,
    ) {
    }

    /**
     * Свободна ли линия между глазами атакующего и телом цели.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы сцены.
     * @param int $resolution Разрешение сцены.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $from Ноги атакующего.
     * @param int|null $fromHeight Рост атакующего; null — стандартный.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $to Ноги цели.
     * @param int|null $toHeight Рост цели; null — стандартный.
     *
     * @return bool true — линия свободна.
     */
    public function clear(
        array $boards,
        array $enclosures,
        array $elements,
        int $resolution,
        array $from,
        ?int $fromHeight,
        array $to,
        ?int $toHeight,
    ): bool {
        $fromBody = max(1, $fromHeight ?? (int) round($resolution * self::BODY_HEIGHT_IPARI));
        $toBody = max(1, $toHeight ?? (int) round($resolution * self::BODY_HEIGHT_IPARI));
        $eye = $from['z'] + (int) round(($fromBody * self::EYE_PERCENT) / 100);
        $boards = $this->rootBoards($boards, $enclosures, $from['rootBoardId']);
        if ($boards === []) {
            return true;
        }

        $elements = $this->boardElements($elements, $boards);
        foreach (self::BODY_SHARES as $share) {
            $target = $to['z'] + $toBody * $share;
            if ($this->rayClear($boards, $enclosures, $elements, $resolution, $from, $eye, $to, $target)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Один луч от глаз к точке тела.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля корня.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы полей корня.
     * @param int $resolution Разрешение.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $from Начало в мире.
     * @param float $eye Высота глаз.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $to Конец в мире.
     * @param float $target Высота точки тела.
     *
     * @return bool true — ни плита, ни стена не перекрыли луч.
     */
    private function rayClear(
        array $boards,
        array $enclosures,
        array $elements,
        int $resolution,
        array $from,
        float $eye,
        array $to,
        float $target,
    ): bool {
        if (!$this->clearSlabs($boards, $enclosures, $elements, $from, $to, $eye, $target)) {
            return false;
        }

        return $this->clearWalls($boards, $enclosures, $elements, $resolution, $from, $to, $eye, $target);
    }

    /**
     * Луч не пересекает плиту этажа вне колодца.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля корня.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $from Начало.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $to Конец.
     * @param float $eye Высота глаз.
     * @param float $target Высота цели.
     *
     * @return bool true — плиты не мешают.
     */
    private function clearSlabs(
        array $boards,
        array $enclosures,
        array $elements,
        array $from,
        array $to,
        float $eye,
        float $target,
    ): bool {
        $rise = $eye - $target;
        if (abs($rise) < 0.000001) {
            return true;
        }

        foreach ($boards as $board) {
            $elevation = (float) $this->placement->boardElevation($enclosures, $board->getId());
            if (($eye - $elevation) * ($target - $elevation) >= 0) {
                continue;
            }

            $t = ($eye - $elevation) / $rise;
            if ($t <= 0 || $t >= 1) {
                continue;
            }

            $worldX = $from['x'] + ($to['x'] - $from['x']) * $t;
            $worldY = $from['y'] + ($to['y'] - $from['y']) * $t;
            $local = $this->placement->toLocalPoint($boards, $enclosures, $board->getId(), $worldX, $worldY);
            $x = (int) round($local['x']);
            $y = (int) round($local['y']);

            $slab = false;
            $hole = false;
            foreach ($elements as $element) {
                if ($element->getBoardId() !== $board->getId()) {
                    continue;
                }

                if ($element->getKind() === 'terrain' && ($element->getProps()['kind'] ?? '') !== 'water') {
                    $slab = $slab || $this->geometry->containsCircle($element->getShape(), $x, $y, 0);
                }

                if (
                    $element->getKind() === 'opening'
                    && $element->getShape()['type'] === 'rect'
                    && ($element->getProps()['kind'] ?? '') === 'stairs'
                ) {
                    $hole = $hole || $this->geometry->containsCircle($element->getShape(), $x, $y, 0);
                }
            }

            if ($slab && !$hole) {
                return false;
            }
        }

        return true;
    }

    /**
     * Луч не проходит сквозь стены этажей.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля корня.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param int $resolution Разрешение.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $from Начало.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $to Конец.
     * @param float $eye Высота глаз.
     * @param float $target Высота цели.
     *
     * @return bool true — стены не перекрывают луч.
     */
    private function clearWalls(
        array $boards,
        array $enclosures,
        array $elements,
        int $resolution,
        array $from,
        array $to,
        float $eye,
        float $target,
    ): bool {
        $distance = sqrt(($to['x'] - $from['x']) ** 2 + ($to['y'] - $from['y']) ** 2);
        if ($distance < 0.000001) {
            return true;
        }

        $step = max(1.0, $resolution / 16);
        $steps = max(2, (int) ceil($distance / $step));
        for ($index = 1; $index < $steps; $index += 1) {
            $t = $index / $steps;
            $height = $eye + ($target - $eye) * $t;
            $worldX = $from['x'] + ($to['x'] - $from['x']) * $t;
            $worldY = $from['y'] + ($to['y'] - $from['y']) * $t;

            foreach ($boards as $board) {
                $elevation = (float) $this->placement->boardElevation($enclosures, $board->getId());
                if ($height < $elevation) {
                    continue;
                }

                if (
                    $this->wallBlocks($boards, $board, $enclosures, $elements, $resolution, $worldX, $worldY, $height)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Перекрывает ли стена поля точку луча.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля корня.
     * @param GameSceneBoardRecord $board Поле.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param int $resolution Разрешение.
     * @param float $x Точка луча в мире корня.
     * @param float $y Точка луча.
     * @param float $height Высота луча.
     *
     * @return bool true — стена стоит на пути.
     */
    private function wallBlocks(
        array $boards,
        GameSceneBoardRecord $board,
        array $enclosures,
        array $elements,
        int $resolution,
        float $x,
        float $y,
        float $height,
    ): bool {
        $local = $this->placement->toLocalPoint($boards, $enclosures, $board->getId(), $x, $y);
        $localX = (int) round($local['x']);
        $localY = (int) round($local['y']);
        $elevation = (float) $this->placement->boardElevation($enclosures, $board->getId());

        foreach ($elements as $element) {
            if ($element->getBoardId() !== $board->getId()) {
                continue;
            }

            $props = $element->getProps();
            $shape = $element->getShape();
            $wall =
                $element->getKind() === 'obstacle'
                && ($props['blocksVision'] ?? true) !== false
                && $this->geometry->circleTouches($shape, $localX, $localY, 0);
            if (!$wall) {
                continue;
            }

            $wallHeight = $props['height'] ?? null;
            $top = is_numeric($wallHeight) ? $elevation + max(0.0, (float) $wallHeight) : INF;
            if ($height >= $top) {
                continue;
            }

            if (!$this->openingPasses($board, $elements, $resolution, $localX, $localY, $height, $elevation)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Пропускает ли проём этой стены луч.
     *
     * @param GameSceneBoardRecord $board Поле.
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     * @param int $resolution Разрешение.
     * @param int $x Локальная точка.
     * @param int $y Локальная точка.
     * @param float $height Высота луча.
     * @param float $elevation Отметка поля.
     *
     * @return bool true — дверь открыта, стекло или окно между полосами.
     */
    private function openingPasses(
        GameSceneBoardRecord $board,
        array $elements,
        int $resolution,
        int $x,
        int $y,
        float $height,
        float $elevation,
    ): bool {
        foreach ($elements as $element) {
            if ($element->getBoardId() !== $board->getId() || $element->getKind() !== 'opening') {
                continue;
            }

            $shape = $element->getShape();
            if (($shape['type'] ?? null) !== 'wall') {
                continue;
            }

            $tolerance = max(1, (int) round(($shape['width'] ?? 0) / 2));
            if (!$this->geometry->circleTouches($shape, $x, $y, $tolerance)) {
                continue;
            }

            $props = $element->getProps();
            $kind = $props['kind'] ?? '';
            $window = $kind === 'window';
            $sill = $window
                ? max(0, (int) round($props['sill'] ?? self::WINDOW_SILL_IPARI * $resolution))
                : 0;
            $lintel = $window
                ? max(0, (int) round($props['lintel'] ?? self::WINDOW_LINTEL_IPARI * $resolution))
                : 0;
            $bottom = $elevation + $sill;
            $top = $lintel > 0 ? $elevation + $lintel : INF;
            $inBand = $height >= $bottom && $height < $top;
            if (!$inBand) {
                continue;
            }

            $blocking =
                !$window
                && ($props['state'] ?? 'open') === 'closed'
                && ($props['blocksVision'] ?? true) !== false;
            if (!$blocking) {
                return true;
            }
        }

        return false;
    }

    /**
     * Поля одного корня.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param int $rootBoardId Корень.
     *
     * @return list<GameSceneBoardRecord> Поля корня.
     */
    private function rootBoards(array $boards, array $enclosures, int $rootBoardId): array
    {
        $result = [];
        foreach ($boards as $board) {
            if ($this->placement->boardRoot($boards, $enclosures, $board->getId()) === $rootBoardId) {
                $result[] = $board;
            }
        }

        return $result;
    }

    /**
     * Элементы только этих полей.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы сцены.
     * @param array<int, GameSceneBoardRecord> $boards Поля корня.
     *
     * @return list<GameSceneElementRecord> Элементы корня.
     */
    private function boardElements(array $elements, array $boards): array
    {
        $boardIds = [];
        foreach ($boards as $board) {
            $boardIds[$board->getId()] = true;
        }

        $result = [];
        foreach ($elements as $element) {
            if (isset($boardIds[$element->getBoardId()])) {
                $result[] = $element;
            }
        }

        return $result;
    }
}
