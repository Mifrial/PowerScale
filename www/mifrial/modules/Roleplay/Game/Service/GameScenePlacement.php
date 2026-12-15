<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneEnclosureRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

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

    private bool $batch = false;

    /**
     * @var array<int, list<GameSceneBoardRecord>>
     */
    private array $boardCache = [];

    /**
     * @var array<int, list<GameSceneElementRecord>>
     */
    private array $elementCache = [];

    /**
     * @var array<int, list<GamePieceRecord>>
     */
    private array $pieceCache = [];

    /**
     * Создаёт проверку.
     *
     * @param GameSceneBoardRepository $boards Поля сцены.
     * @param GameSceneElementRepository $elements Элементы сцены.
     * @param GamePieceRepository $pieces Фигуры сцены.
     * @param GameSceneEnclosureRepository $enclosures Вложения полей.
     * @param SceneGeometry $geometry Плоская геометрия.
     * @param GameSceneSurfaceResolver $surfaces Уровни поверхностей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneElementRepository $elements,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneEnclosureRepository $enclosures,
        private readonly SceneGeometry $geometry,
        private readonly GameSceneSurfaceResolver $surfaces,
    ) {
    }

    /**
     * Включает кэш геометрии на время пачки.
     *
     * @return void
     */
    public function beginBatch(): void
    {
        $this->batch = true;
        $this->boardCache = [];
        $this->elementCache = [];
        $this->pieceCache = [];
    }

    /**
     * Выключает кэш геометрии.
     *
     * @return void
     */
    public function endBatch(): void
    {
        $this->batch = false;
        $this->boardCache = [];
        $this->elementCache = [];
        $this->pieceCache = [];
    }

    /**
     * Обновляет фигуру в кэше после шага.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return void
     */
    public function rememberPiece(GamePieceRecord $piece): void
    {
        if (!$this->batch) {
            return;
        }

        foreach ($this->pieceCache as $sceneId => $pieces) {
            foreach ($pieces as $index => $other) {
                if ($other->getId() === $piece->getId()) {
                    $this->pieceCache[$sceneId][$index] = $piece;
                }
            }
        }
    }

    /**
     * Поля сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return list<GameSceneBoardRecord> Поля.
     */
    private function boardsOf(int $sceneId): array
    {
        if (!$this->batch) {
            return $this->boards->findByScene($sceneId);
        }

        return $this->boardCache[$sceneId] ??= $this->boards->findByScene($sceneId);
    }

    /**
     * Элементы поля.
     *
     * @param int $boardId Поле.
     *
     * @return list<GameSceneElementRecord> Элементы.
     */
    private function elementsOf(int $boardId): array
    {
        if (!$this->batch) {
            return $this->elements->findByBoardIds([$boardId]);
        }

        return $this->elementCache[$boardId] ??= $this->elements->findByBoardIds([$boardId]);
    }

    /**
     * Фигуры сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return list<GamePieceRecord> Фигуры.
     */
    private function piecesOf(int $sceneId): array
    {
        if (!$this->batch) {
            return $this->pieces->findByScene($sceneId);
        }

        return $this->pieceCache[$sceneId] ??= $this->pieces->findByScene($sceneId);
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
     * Смена уровня проверяется по той поверхности, на которой фигура в этот
     * момент находится: при подъёме — по целевой там, где она уже есть, при
     * спуске — по исходной, пока она не кончилась. Иначе верхушка мебели для
     * стартового уровня выглядит телом препятствия, а пол под ней для
     * верхнего — отсутствующей поверхностью.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $fromX Начало.
     * @param int $fromY Начало.
     * @param int $surfaceLevel Уровень поверхности в начале.
     * @param int $toX Цель.
     * @param int $toY Цель.
     * @param int|null $targetSurfaceLevel Уровень в конце или null — тот же.
     * @param int|null $clearanceRadius Габарит движения; null — производный от базы.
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
        ?int $targetSurfaceLevel = null,
        ?int $clearanceRadius = null,
    ): array {
        $bodyRadius = max(0, $clearanceRadius ?? $piece->getClearanceRadius());
        $start = $this->conflict(
            $scene,
            $piece,
            $boardId,
            $fromX,
            $fromY,
            $surfaceLevel,
            true,
            true,
            null,
            $bodyRadius,
        );
        if ($start !== null) {
            throw new GameInvalidException($this->conflictMessage($start));
        }

        $targetLevel = $targetSurfaceLevel ?? $surfaceLevel;
        $elements = $targetLevel === $surfaceLevel ? [] : $this->elementsOf($boardId);
        $resolution = $scene->getResolution();
        $ignoreObstacleId = null;
        if ($targetLevel > $surfaceLevel) {
            $ignoreObstacleId = $this->surfaces
                ->surfaceElementAt($elements, $toX, $toY, $targetLevel, $resolution)?->getId();
        } elseif ($targetLevel < $surfaceLevel) {
            $ignoreObstacleId = $this->surfaces
                ->surfaceElementAt($elements, $fromX, $fromY, $surfaceLevel, $resolution)?->getId();
        }

        $distance = hypot($toX - $fromX, $toY - $fromY);
        $step = max(1, $bodyRadius);
        $count = max(1, (int) ceil($distance / $step));
        $lastX = $fromX;
        $lastY = $fromY;
        for ($index = 1; $index <= $count; $index++) {
            $x = $index === $count ? $toX : (int) round($fromX + ($toX - $fromX) * $index / $count);
            $y = $index === $count ? $toY : (int) round($fromY + ($toY - $fromY) * $index / $count);
            if ($x === $lastX && $y === $lastY) {
                continue;
            }

            $level = $surfaceLevel;
            if ($targetLevel > $surfaceLevel) {
                $onTarget = $this->surfaces->elevationAt($elements, $x, $y, $targetLevel, $resolution) !== null;
                if ($onTarget) {
                    $level = $targetLevel;
                }
            } elseif ($targetLevel < $surfaceLevel) {
                $onStart = $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $resolution) !== null;
                if (!$onStart) {
                    $level = $targetLevel;
                }
            }

            $conflict = $this->conflict(
                $scene,
                $piece,
                $boardId,
                $x,
                $y,
                $level,
                true,
                true,
                $ignoreObstacleId,
                $bodyRadius,
            );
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
        $elements = $this->elementsOf($boardId);

        return $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $scene->getResolution());
    }

    /**
     * Спуск с марша у его нижней кромки: смена уровня без перепада.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $boardId Поле.
     * @param int $fromX Начало на марше.
     * @param int $fromY Начало.
     * @param int $fromLevel Уровень марша.
     * @param int $toX Цель.
     * @param int $toY Цель.
     * @param int $toLevel Уровень цели.
     *
     * @return bool Флаг.
     */
    public function nearRampLow(
        GameSceneRecord $scene,
        int $boardId,
        int $fromX,
        int $fromY,
        int $fromLevel,
        int $toX,
        int $toY,
        int $toLevel,
    ): bool {
        $elements = $this->elementsOf($boardId);

        return $this->surfaces->nearRampLow(
            $elements,
            $fromX,
            $fromY,
            $fromLevel,
            $toX,
            $toY,
            $toLevel,
            $scene->getResolution(),
        );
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
     * @param int|null $clearanceRadius Габарит движения; null — производный от базы.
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
        ?int $clearanceRadius = null,
    ): void {
        $conflict = $this->conflict(
            $scene,
            $piece,
            $boardId,
            $x,
            $y,
            $surfaceLevel,
            true,
            true,
            null,
            $clearanceRadius,
        );
        if ($conflict !== null) {
            throw new GameInvalidException($this->conflictMessage($conflict));
        }
    }

    /**
     * Точка выхода на исходном поле для перехода через парную площадку.
     *
     * Пара — площадки соседних полей с обратными `target_board_id`: точка
     * стыка лежит на обеих. Клиент присылает её в осях целевого поля; на
     * исходном поле она получается через преобразования этажей.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $fromBoardId Исходное поле.
     * @param int $toBoardId Целевое поле.
     * @param int $toX Цель в осях целевого поля.
     * @param int $toY Цель в осях целевого поля.
     *
     * @return array{x: int, y: int}|null Точка стыка на исходном поле или null.
     */
    public function portalExit(
        GameSceneRecord $scene,
        int $fromBoardId,
        int $toBoardId,
        int $toX,
        int $toY,
    ): ?array {
        if ($fromBoardId === $toBoardId) {
            return null;
        }

        $tolerance = max(2, intdiv($scene->getResolution(), 32));
        $target = $this->landingAt(
            $this->elementsOf($toBoardId),
            $fromBoardId,
            $toX,
            $toY,
            $tolerance,
        );
        if ($target === null) {
            return null;
        }

        $boards = $this->boardsOf($scene->getId());
        $enclosures = $this->enclosures->findByScene($scene->getId());
        $world = $this->toRoot(
            $this->floorTransform($boards, $enclosures, $toBoardId),
            (float) $toX,
            (float) $toY,
        );
        $exit = $this->toLocal(
            $this->floorTransform($boards, $enclosures, $fromBoardId),
            $world[0],
            $world[1],
        );
        $exitX = (int) round($exit[0]);
        $exitY = (int) round($exit[1]);

        $source = $this->landingAt(
            $this->elementsOf($fromBoardId),
            $toBoardId,
            $exitX,
            $exitY,
            $tolerance,
        );
        if ($source === null) {
            return null;
        }

        return ['x' => $exitX, 'y' => $exitY];
    }

    /**
     * Корень поля по цепочке вложений.
     *
     * Не зависит от активного поля и точки: нужен, чтобы понять, лежат ли две
     * фигуры в одном мире координат.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param int $boardId Поле.
     *
     * @return int|null Id корня или null, если поля нет.
     */
    public function boardRoot(array $boards, array $enclosures, int $boardId): ?int
    {
        if ($this->boardOf($boards, $boardId) === null) {
            return null;
        }

        $parents = [];
        foreach ($enclosures as $enclosure) {
            $parents[$enclosure->getChildBoardId()] = $enclosure->getParentBoardId();
        }

        $current = $boardId;
        $seen = [];
        while (!in_array($current, $seen, true)) {
            $seen[] = $current;
            if (!isset($parents[$current])) {
                return $current;
            }

            $current = $parents[$current];
        }

        return $current;
    }

    /**
     * Абсолютная отметка поля: сумма `elevation` по цепочке вложений.
     *
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param int $boardId Поле.
     *
     * @return int Отметка в единицах сцены.
     */
    public function boardElevation(array $enclosures, int $boardId): int
    {
        $byChild = [];
        foreach ($enclosures as $enclosure) {
            $byChild[$enclosure->getChildBoardId()] = $enclosure;
        }

        $elevation = 0;
        $current = $boardId;
        $seen = [];
        while (!in_array($current, $seen, true)) {
            $seen[] = $current;
            if (!isset($byChild[$current])) {
                break;
            }

            $elevation += $byChild[$current]->getElevation();
            $current = $byChild[$current]->getParentBoardId();
        }

        return $elevation;
    }

    /**
     * Точка поля в мире корня.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы сцены.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int|null $surfaceLevel Уровень поверхности; null — только отметка поля.
     * @param int $resolution Разрешение сцены.
     *
     * @return array{x: float, y: float, z: float, rootBoardId: int}|null Точка или null.
     */
    public function boardPoint(
        array $boards,
        array $enclosures,
        array $elements,
        int $boardId,
        int $x,
        int $y,
        ?int $surfaceLevel,
        int $resolution,
    ): ?array {
        $root = $this->boardRoot($boards, $enclosures, $boardId);
        if ($root === null) {
            return null;
        }

        $elevation = $this->boardElevation($enclosures, $boardId);
        if ($surfaceLevel !== null) {
            $boardElements = [];
            foreach ($elements as $element) {
                if ($element->getBoardId() === $boardId) {
                    $boardElements[] = $element;
                }
            }

            $surface = $this->surfaces->elevationAt($boardElements, $x, $y, $surfaceLevel, $resolution);
            if ($surface === null) {
                return null;
            }

            $elevation += $surface;
        }

        $world = $this->toRoot($this->floorTransform($boards, $enclosures, $boardId), (float) $x, (float) $y);

        return ['x' => $world[0], 'y' => $world[1], 'z' => (float) $elevation, 'rootBoardId' => $root];
    }

    /**
     * Точка мира корня в координатах поля.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param int $boardId Поле.
     * @param float $x Координата мира корня.
     * @param float $y Координата мира корня.
     *
     * @return array{x: float, y: float} Локальная точка.
     */
    public function toLocalPoint(array $boards, array $enclosures, int $boardId, float $x, float $y): array
    {
        $local = $this->toLocal($this->floorTransform($boards, $enclosures, $boardId), $x, $y);

        return ['x' => $local[0], 'y' => $local[1]];
    }

    /**
     * Парные проёмы между разными корнями.
     *
     * Внутри одного корня пара — соседние этажи и для дистанции не нужна:
     * там работает прямой отрезок. Пары между корнями связывают два мира
     * координат, поэтому дистанция считается суммой «до входа + от выхода».
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param array<int, GameSceneElementRecord> $elements Элементы сцены.
     * @param int $resolution Разрешение сцены.
     *
     * @return list<array{
     *     fromBoardId: int,
     *     toBoardId: int,
     *     kind: string,
     *     from: array{x: float, y: float, z: float, rootBoardId: int},
     *     to: array{x: float, y: float, z: float, rootBoardId: int}
     * }> Переходы.
     */
    public function portalPairs(array $boards, array $enclosures, array $elements, int $resolution): array
    {
        $openings = [];
        foreach ($elements as $element) {
            if ($element->getKind() === 'opening' && $element->getTargetBoardId() !== null) {
                $openings[] = $element;
            }
        }

        $pairs = [];
        $paired = [];
        foreach ($openings as $opening) {
            if (isset($paired[$opening->getId()])) {
                continue;
            }

            $partner = $this->portalPartner($opening, $openings, $paired);
            if ($partner === null) {
                continue;
            }

            $fromRoot = $this->boardRoot($boards, $enclosures, $opening->getBoardId());
            $toRoot = $this->boardRoot($boards, $enclosures, $partner->getBoardId());
            if ($fromRoot === null || $toRoot === null || $fromRoot === $toRoot) {
                continue;
            }

            $fromCenter = $this->elementCenter($opening);
            $toCenter = $this->elementCenter($partner);
            $from = $this->boardPoint(
                $boards,
                $enclosures,
                $elements,
                $opening->getBoardId(),
                $fromCenter['x'],
                $fromCenter['y'],
                null,
                $resolution,
            );
            $to = $this->boardPoint(
                $boards,
                $enclosures,
                $elements,
                $partner->getBoardId(),
                $toCenter['x'],
                $toCenter['y'],
                null,
                $resolution,
            );
            if ($from === null || $to === null) {
                continue;
            }

            $paired[$opening->getId()] = true;
            $paired[$partner->getId()] = true;
            $pairs[] = [
                'fromBoardId' => $opening->getBoardId(),
                'toBoardId' => $partner->getBoardId(),
                'kind' => $this->portalKind($opening),
                'from' => $from,
                'to' => $to,
            ];
        }

        return $pairs;
    }

    /**
     * Парный проём на целевом поле.
     *
     * Сгенерированные лестницей площадки связаны общим `generatedByStairs`;
     * иначе берётся первый по id — детерминированный выбор, когда координаты
     * двух миров не сравнимы.
     *
     * @param GameSceneElementRecord $opening Проём.
     * @param array<int, GameSceneElementRecord> $openings Все проёмы.
     * @param array<int, bool> $paired Уже связанные проёмы.
     *
     * @return GameSceneElementRecord|null Парный проём или null.
     */
    private function portalPartner(
        GameSceneElementRecord $opening,
        array $openings,
        array $paired,
    ): ?GameSceneElementRecord {
        $candidates = [];
        foreach ($openings as $candidate) {
            if ($candidate->getId() === $opening->getId() || isset($paired[$candidate->getId()])) {
                continue;
            }

            if (
                $candidate->getBoardId() === $opening->getTargetBoardId()
                && $candidate->getTargetBoardId() === $opening->getBoardId()
            ) {
                $candidates[] = $candidate;
            }
        }

        if ($candidates === []) {
            return null;
        }

        $stairsId = $opening->getProps()['generatedByStairs'] ?? null;
        if (is_int($stairsId)) {
            foreach ($candidates as $candidate) {
                if (($candidate->getProps()['generatedByStairs'] ?? null) === $stairsId) {
                    return $candidate;
                }
            }
        }

        usort(
            $candidates,
            static function (GameSceneElementRecord $left, GameSceneElementRecord $right): int {
                return $left->getId() <=> $right->getId();
            },
        );

        return $candidates[0];
    }

    /**
     * Вид проёма для подписи в интерфейсе.
     *
     * @param GameSceneElementRecord $element Проём.
     *
     * @return string Телепорт, дверь, ворота, лестница или прочее.
     */
    private function portalKind(GameSceneElementRecord $element): string
    {
        $kind = $element->getProps()['kind'] ?? null;

        return in_array($kind, ['teleport', 'door', 'gate', 'stairs'], true) ? $kind : 'other';
    }

    /**
     * Центр проёма: середина его габарита.
     *
     * @param GameSceneElementRecord $element Проём.
     *
     * @return array{x: int, y: int} Центр.
     */
    private function elementCenter(GameSceneElementRecord $element): array
    {
        $shape = $element->getShape();
        $type = $shape['type'] ?? null;
        if ($type === 'rect') {
            return [
                'x' => (int) round($this->number($shape['x'] ?? null) + $this->number($shape['w'] ?? null) / 2),
                'y' => (int) round($this->number($shape['y'] ?? null) + $this->number($shape['h'] ?? null) / 2),
            ];
        }

        if ($type === 'circle') {
            return [
                'x' => (int) round($this->number($shape['cx'] ?? null)),
                'y' => (int) round($this->number($shape['cy'] ?? null)),
            ];
        }

        if ($type === 'point') {
            return [
                'x' => (int) round($this->number($shape['x'] ?? null)),
                'y' => (int) round($this->number($shape['y'] ?? null)),
            ];
        }

        $points = $shape['points'] ?? null;
        $minX = null;
        $minY = null;
        $maxX = null;
        $maxY = null;
        if (is_array($points)) {
            foreach ($points as $point) {
                if (!is_array($point) || count($point) < 2) {
                    continue;
                }

                $x = $this->number($point[0] ?? null);
                $y = $this->number($point[1] ?? null);
                $minX = $minX === null ? $x : min($minX, $x);
                $minY = $minY === null ? $y : min($minY, $y);
                $maxX = $maxX === null ? $x : max($maxX, $x);
                $maxY = $maxY === null ? $y : max($maxY, $y);
            }
        }

        return [
            'x' => (int) round((($minX ?? 0.0) + ($maxX ?? 0.0)) / 2),
            'y' => (int) round((($minY ?? 0.0) + ($maxY ?? 0.0)) / 2),
        ];
    }

    /**
     * Поле сцены по id в уже загруженном списке.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param int $boardId Поле.
     *
     * @return GameSceneBoardRecord|null Поле или null.
     */
    private function boardOf(array $boards, int $boardId): ?GameSceneBoardRecord
    {
        foreach ($boards as $board) {
            if ($board->getId() === $boardId) {
                return $board;
            }
        }

        return null;
    }

    /**
     * Площадка перехода на поле, ведущая на заданное поле и накрывающая точку.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $targetBoardId Куда ведёт площадка.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $tolerance Допуск касания, единицы сцены.
     *
     * @return GameSceneElementRecord|null Площадка или null.
     */
    private function landingAt(
        array $elements,
        int $targetBoardId,
        int $x,
        int $y,
        int $tolerance,
    ): ?GameSceneElementRecord {
        foreach ($elements as $element) {
            if ($element->getKind() !== 'opening' || $element->getTargetBoardId() !== $targetBoardId) {
                continue;
            }

            if ($this->geometry->circleTouches($element->getShape(), $x, $y, $tolerance)) {
                return $element;
            }
        }

        return null;
    }

    /**
     * Преобразование поля в мир корня по цепочке вложений.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля сцены.
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     * @param int $boardId Поле.
     * @param array<int, int> $seen Уже пройденные поля.
     *
     * @return array{x: float, y: float, scaleX: float, scaleY: float} Преобразование.
     */
    private function floorTransform(array $boards, array $enclosures, int $boardId, array $seen = []): array
    {
        $identity = ['x' => 0.0, 'y' => 0.0, 'scaleX' => 1.0, 'scaleY' => 1.0];
        if (in_array($boardId, $seen, true)) {
            return $identity;
        }

        $seen[] = $boardId;
        $enclosure = null;
        foreach ($enclosures as $item) {
            if ($item->getChildBoardId() === $boardId) {
                $enclosure = $item;
                break;
            }
        }

        if ($enclosure === null) {
            return $identity;
        }

        $parent = null;
        $board = null;
        foreach ($boards as $item) {
            if ($item->getId() === $enclosure->getParentBoardId()) {
                $parent = $item;
            }

            if ($item->getId() === $boardId) {
                $board = $item;
            }
        }

        if ($parent === null || $board === null) {
            return $identity;
        }

        $footprint = $this->footprintRect($enclosure->getFootprint());
        if ($footprint === null || $footprint['width'] <= 0 || $footprint['height'] <= 0) {
            return $identity;
        }

        $parentTransform = $this->floorTransform($boards, $enclosures, $parent->getId(), $seen);
        $scaleX = ($footprint['width'] / max(1, $board->getBoundWidth())) * $parentTransform['scaleX'];
        $scaleY = ($footprint['height'] / max(1, $board->getBoundHeight())) * $parentTransform['scaleY'];

        return [
            'x' => $parentTransform['x'] + $footprint['x'] * $parentTransform['scaleX'],
            'y' => $parentTransform['y'] + $footprint['y'] * $parentTransform['scaleY'],
            'scaleX' => $scaleX,
            'scaleY' => $scaleY,
        ];
    }

    /**
     * Габарит пятна вложения.
     *
     * @param array<string|int, mixed> $shape Контур вложения.
     *
     * @return array{x: float, y: float, width: float, height: float}|null Габарит.
     */
    private function footprintRect(array $shape): ?array
    {
        $type = $shape['type'] ?? null;
        if ($type === 'rect') {
            return [
                'x' => $this->number($shape['x'] ?? null),
                'y' => $this->number($shape['y'] ?? null),
                'width' => $this->number($shape['w'] ?? null),
                'height' => $this->number($shape['h'] ?? null),
            ];
        }

        if ($type !== 'polygon' && $type !== 'wall') {
            return null;
        }

        $points = $shape['points'] ?? null;
        if (!is_array($points) || $points === []) {
            return null;
        }

        $minX = null;
        $minY = null;
        $maxX = null;
        $maxY = null;
        foreach ($points as $point) {
            if (!is_array($point) || count($point) < 2) {
                continue;
            }

            $x = $this->number($point[0] ?? null);
            $y = $this->number($point[1] ?? null);
            $minX = $minX === null ? $x : min($minX, $x);
            $minY = $minY === null ? $y : min($minY, $y);
            $maxX = $maxX === null ? $x : max($maxX, $x);
            $maxY = $maxY === null ? $y : max($maxY, $y);
        }

        if ($minX === null || $minY === null || $maxX === null || $maxY === null) {
            return null;
        }

        return ['x' => $minX, 'y' => $minY, 'width' => $maxX - $minX, 'height' => $maxY - $minY];
    }

    /**
     * Точка поля в мире корня.
     *
     * @param array{x: float, y: float, scaleX: float, scaleY: float} $transform Преобразование.
     * @param float $x Координата поля.
     * @param float $y Координата поля.
     *
     * @return array{0: float, 1: float} Точка мира.
     */
    private function toRoot(array $transform, float $x, float $y): array
    {
        return [
            $transform['x'] + $x * $transform['scaleX'],
            $transform['y'] + $y * $transform['scaleY'],
        ];
    }

    /**
     * Точка мира корня в координатах поля.
     *
     * @param array{x: float, y: float, scaleX: float, scaleY: float} $transform Преобразование.
     * @param float $x Координата мира.
     * @param float $y Координата мира.
     *
     * @return array{0: float, 1: float} Точка поля.
     */
    private function toLocal(array $transform, float $x, float $y): array
    {
        $scaleX = abs($transform['scaleX']) < 1e-9 ? 1.0 : $transform['scaleX'];
        $scaleY = abs($transform['scaleY']) < 1e-9 ? 1.0 : $transform['scaleY'];

        return [($x - $transform['x']) / $scaleX, ($y - $transform['y']) / $scaleY];
    }

    /**
     * Число из нормализованной геометрии.
     *
     * @param mixed $value Значение.
     *
     * @return float Число.
     */
    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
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
     * @param int|null $ignoreObstacleId Препятствие, которое не считается (верх, на который встают).
     * @param int|null $clearanceRadius Габарит движения; null — производный от базы.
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
        ?int $ignoreObstacleId = null,
        ?int $clearanceRadius = null,
    ): ?string {
        $board = $this->findBoard($scene, $boardId);
        if ($board === null) {
            return 'out_of_board';
        }

        $baseRadius = max(0, $piece->getRadius());
        $radius = $forMovement
            ? max(0, $clearanceRadius ?? $piece->getClearanceRadius())
            : $baseRadius;
        if ($this->outsideBoard($board, $x, $y, $radius)) {
            return 'out_of_board';
        }

        $elements = $this->elementsOf($boardId);
        $resolution = $scene->getResolution();
        $elevation = $this->surfaces->elevationAt($elements, $x, $y, $surfaceLevel, $resolution);
        if ($elevation === null) {
            return 'no_surface';
        }

        $bodyHeight = $piece->getHeight() ?? (new SceneUnits())->bodyHeight($scene->getResolution());
        $blocked = ($forMovement || !$scene->isAllowBlockedPlacement())
            && $this->overlapsObstacle(
                $elements,
                $x,
                $y,
                $radius,
                $elevation,
                $bodyHeight,
                $resolution,
                $ignoreObstacleId,
            );
        if ($blocked) {
            return 'obstacle';
        }

        $pieceOverlap = $this->overlapsPiece($scene, $piece, $boardId, $surfaceLevel, $x, $y, $baseRadius);
        if ($pieceOverlap) {
            return 'piece_overlap';
        }

        if (
            !$forMovement
            && !$isMaster
            && $scene->getStatus() === 'preparing'
            && !$this->insideDeployZone($elements, $x, $y, $baseRadius)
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
     * @param int|null $ignoreObstacleId Препятствие, которое не считается.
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
        ?int $ignoreObstacleId = null,
    ): bool {
        // Навмеш вырезает открытые проёмы из препятствий: стена с открытой
        // дверью проходима. Сервер обязан видеть то же, иначе маршрут,
        // построенный через дверь, отвергается как удар в стену.
        if ($this->insideOpenPassage($elements, $x, $y, $radius)) {
            return false;
        }

        foreach ($elements as $element) {
            if ($element->getId() === $ignoreObstacleId || !$this->blocksMovement($element)) {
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
     * Круг стоит в открытом проёме и проходит сквозь стену.
     *
     * Проём вырезается из препятствий с запасом на радиус тела — так же, как
     * это делает навмеш. Окно проходом не считается даже открытым.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы поля.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     */
    private function insideOpenPassage(array $elements, int $x, int $y, int $radius): bool
    {
        foreach ($elements as $element) {
            if ($element->getKind() !== 'opening') {
                continue;
            }

            $props = $element->getProps();
            if (($props['state'] ?? 'closed') !== 'open' || ($props['kind'] ?? 'door') === 'window') {
                continue;
            }

            if ($this->passageContains($element->getShape(), $x, $y, $radius)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Круг помещается в контур проёма с запасом на тело.
     *
     * @param array<string|int, mixed> $shape Контур проёма.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     */
    private function passageContains(array $shape, int $x, int $y, int $radius): bool
    {
        $type = $shape['type'] ?? null;
        if ($type === 'rect') {
            return $x >= $this->number($shape['x'] ?? null) - $radius
                && $y >= $this->number($shape['y'] ?? null) - $radius
                && $x <= $this->number($shape['x'] ?? null) + $this->number($shape['w'] ?? null) + $radius
                && $y <= $this->number($shape['y'] ?? null) + $this->number($shape['h'] ?? null) + $radius;
        }

        if ($type === 'wall') {
            return $this->wallPassageContains($shape, $x, $y, $radius);
        }

        if ($type === 'circle') {
            $dx = $x - $this->number($shape['cx'] ?? null);
            $dy = $y - $this->number($shape['cy'] ?? null);

            return hypot($dx, $dy) <= $this->number($shape['r'] ?? null) + $radius;
        }

        // Контур с кривыми и произвольный полигон: запас радиуса по краю
        // не строим, но точка внутри проёма уже проходима.
        return $type === 'polygon' && $this->geometry->containsCircle($shape, $x, $y, 0);
    }

    /**
     * Круг в полосе стенного проёма, продолженной на радиус за торцы.
     *
     * @param array<string|int, mixed> $shape Контур проёма.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int $radius Радиус.
     *
     * @return bool Флаг.
     */
    private function wallPassageContains(array $shape, int $x, int $y, int $radius): bool
    {
        $points = $shape['points'] ?? null;
        if (!is_array($points) || count($points) < 2) {
            return false;
        }

        $half = $this->number($shape['width'] ?? null) / 2 + $radius;
        for ($index = 1; $index < count($points); $index += 1) {
            $start = $points[$index - 1] ?? null;
            $end = $points[$index] ?? null;
            if (!is_array($start) || !is_array($end) || count($start) < 2 || count($end) < 2) {
                continue;
            }

            $ax = $this->number($start[0] ?? null);
            $ay = $this->number($start[1] ?? null);
            $dx = $this->number($end[0] ?? null) - $ax;
            $dy = $this->number($end[1] ?? null) - $ay;
            $length = hypot($dx, $dy);
            if ($length <= 1e-9) {
                continue;
            }

            $along = (($x - $ax) * $dx + ($y - $ay) * $dy) / $length;
            if ($along < -$radius || $along > $length + $radius) {
                continue;
            }

            if (abs(($x - $ax) * $dy - ($y - $ay) * $dx) / $length <= $half) {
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
        foreach ($this->piecesOf($scene->getId()) as $other) {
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
        foreach ($this->boardsOf($scene->getId()) as $board) {
            if ($board->getId() === $boardId) {
                return $board;
            }
        }

        return null;
    }
}
