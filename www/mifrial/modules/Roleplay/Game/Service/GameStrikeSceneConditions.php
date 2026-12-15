<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Dto\GameStrikeSceneContext;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Дистанция удара по сцене боя.
 *
 * Бой со сценой: сервер не доверяет клиентской дистанции, а считает
 * край-край по фигурам. Ручная дистанция остаётся только без сцены или как
 * явный override ведущего.
 */
final class GameStrikeSceneConditions
{
    /**
     * Создаёт расчёт дистанции.
     *
     * @param GameBattleRepository $battles Бои.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameSceneElementRepository $elements Элементы полей.
     * @param GameSceneBoardRepository $boards Поля сцены.
     * @param GameSceneEnclosureRepository $enclosures Вложения полей.
     * @param GameSceneRosterEntry $roster Пары состава.
     * @param GameStrikeSceneGeometry $geometry Чистая математика.
     * @param GameScenePlacement $placement Преобразование полей в мир корня.
     * @param GameStrikeLineOfSight $lineOfSight Минимальная проверка линии.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBattleRepository $battles,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameSceneElementRepository $elements,
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneEnclosureRepository $enclosures,
        private readonly GameSceneRosterEntry $roster,
        private readonly GameStrikeSceneGeometry $geometry,
        private readonly GameScenePlacement $placement,
        private readonly GameStrikeLineOfSight $lineOfSight,
    ) {
    }

    /**
     * Читает бой, сцену, фигуры и элементы один раз на объявление.
     *
     * @param int $gameId Игра.
     * @param int $battleId Бой.
     *
     * @return GameStrikeSceneContext Контекст.
     */
    public function prepare(int $gameId, int $battleId): GameStrikeSceneContext
    {
        $sceneId = $this->battles->find($battleId)?->getSceneId();
        if ($sceneId === null) {
            return GameStrikeSceneContext::unavailable('no_scene');
        }

        $scene = $this->findScene($gameId, $sceneId);
        if ($scene === null) {
            return GameStrikeSceneContext::unavailable('scene_mismatch');
        }

        return $this->contextOf($scene);
    }

    /**
     * Дистанция пары участников.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param array{type: string, id: int} $defender Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    public function resolve(GameStrikeSceneContext $context, array $attacker, array $defender): array
    {
        $scene = $context->getScene();
        if ($context->getReason() !== null || $scene === null) {
            return ['distance' => null, 'reason' => $context->getReason() ?? 'scene_mismatch'];
        }

        return $this->resolvePieces($context, $scene, $attacker, $defender);
    }

    /**
     * Подставляет сценическую дистанцию во все строки удара.
     *
     * @param array<string, mixed> $parsed Разбор конверта.
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param bool $canOverride Ведущий может оставить ручную дистанцию.
     *
     * @return array<string, mixed> Разбор с исправленными условиями.
     *
     * @throws GameInvalidException Если сцена есть, а метрики нет и override не разрешён.
     */
    public function apply(array $parsed, GameStrikeSceneContext $context, bool $canOverride): array
    {
        $strikes = [];
        foreach ($parsed['context']['strikes'] as $strike) {
            $override = ($strike['distanceOverride'] ?? false) === true && $canOverride;
            unset($strike['distanceOverride']);
            $strikes[] = $context->getReason() === 'no_scene' || $override
                ? $strike
                : $this->withSceneDistance($strike, $parsed['actor'], $context);
        }

        $parsed['context']['strikes'] = $strikes;

        return $parsed;
    }

    /**
     * Строка удара с дистанцией со сцены.
     *
     * @param array<string, mixed> $strike Строка удара.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param GameStrikeSceneContext $context Контекст сцены.
     *
     * @return array<string, mixed> Строка удара.
     *
     * @throws GameInvalidException Если метрики нет.
     */
    private function withSceneDistance(array $strike, array $attacker, GameStrikeSceneContext $context): array
    {
        $resolution = $this->resolve($context, $attacker, $strike['target']);
        if ($resolution['distance'] === null) {
            throw new GameInvalidException('Game strike distance is unavailable: ' . $resolution['reason']);
        }

        $strike['conditions'] = (new GameStrikeConditions())
            ->withDistance($strike['conditions'], $resolution['distance']);

        return $strike;
    }

    /**
     * Сцена игры или null, если она чужая.
     *
     * @param int $gameId Игра.
     * @param int $sceneId Сцена боя.
     *
     * @return GameSceneRecord|null Сцена или null.
     */
    private function findScene(int $gameId, int $sceneId): ?GameSceneRecord
    {
        try {
            $scene = $this->scenes->getById($sceneId);
        } catch (GameNotFoundException) {
            return null;
        }

        return $scene->getGameId() === $gameId ? $scene : null;
    }

    /**
     * Контекст загруженной сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     *
     * @return GameStrikeSceneContext Контекст.
     */
    private function contextOf(GameSceneRecord $scene): GameStrikeSceneContext
    {
        $boards = $this->boards->findByScene($scene->getId());
        $boardIds = [];
        foreach ($boards as $board) {
            $boardIds[] = $board->getId();
        }

        return new GameStrikeSceneContext(
            $scene,
            $this->pieces->findByScene($scene->getId()),
            $boardIds === [] ? [] : $this->elements->findByBoardIds($boardIds),
            $boards,
            $this->enclosures->findByScene($scene->getId()),
            null,
        );
    }

    /**
     * Дистанция по фигурам пары.
     *
     * @param GameStrikeSceneContext $context Контекст.
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param array{type: string, id: int} $defender Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    private function resolvePieces(
        GameStrikeSceneContext $context,
        GameSceneRecord $scene,
        array $attacker,
        array $defender,
    ): array {
        $first = $this->pieceOf($context->getPieces(), $scene, $attacker);
        $second = $this->pieceOf($context->getPieces(), $scene, $defender);
        $reason = $this->reasonFor($first, $second);
        if ($reason !== null || $first === null || $second === null) {
            return ['distance' => null, 'reason' => $reason ?? 'piece_not_found'];
        }

        return $this->distanceOf($scene, $context, $first, $second);
    }

    /**
     * Фигура сцены по стороне боя.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $side Сторона боя.
     *
     * @return GamePieceRecord|null Фигура или null.
     */
    private function pieceOf(array $pieces, GameSceneRecord $scene, array $side): ?GamePieceRecord
    {
        $actorId = $this->roster->actorId($scene, $side['type'], $side['id']);
        if ($actorId === null) {
            return null;
        }

        foreach ($pieces as $piece) {
            if ($piece->getActorKind() === $side['type'] && $piece->getActorId() === $actorId) {
                return $piece;
            }
        }

        return null;
    }

    /**
     * Причина, по которой дистанция недоступна.
     *
     * @param GamePieceRecord|null $first Атакующий.
     * @param GamePieceRecord|null $second Цель.
     *
     * @return string|null Код причины или null.
     */
    private function reasonFor(?GamePieceRecord $first, ?GamePieceRecord $second): ?string
    {
        if ($first === null || $second === null) {
            return 'piece_not_found';
        }

        return $this->boardReason($first, $second);
    }

    /**
     * Причина по размещению.
     *
     * Поля больше не ограничивают дистанцию: разные поля считаются прямым
     * отрезком в общем корне или суммой через парный проём.
     *
     * @param GamePieceRecord $first Атакующий.
     * @param GamePieceRecord $second Цель.
     *
     * @return string|null Код причины или null.
     */
    private function boardReason(GamePieceRecord $first, GamePieceRecord $second): ?string
    {
        $firstBoard = $first->getBoardId();
        $secondBoard = $second->getBoardId();
        $placed =
            $first->isPlaced()
            && $second->isPlaced()
            && $firstBoard !== null
            && $secondBoard !== null
            && $first->getX() !== null
            && $first->getY() !== null
            && $second->getX() !== null
            && $second->getY() !== null;

        return $placed ? null : 'piece_not_placed';
    }

    /**
     * Дистанция между размещёнными фигурами.
     *
     * Общий корень — прямой 3D-отрезок в мире корня. Разные корни — сумма
     * «до входа + от выхода» через кратчайший парный проём.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GameStrikeSceneContext $context Контекст.
     * @param GamePieceRecord $first Атакующий.
     * @param GamePieceRecord $second Цель.
     *
     * @return array{distance: array<string, mixed>|null, reason: string|null} Дистанция или причина.
     */
    private function distanceOf(
        GameSceneRecord $scene,
        GameStrikeSceneContext $context,
        GamePieceRecord $first,
        GamePieceRecord $second,
    ): array {
        $boards = $context->getBoards();
        $enclosures = $context->getEnclosures();
        $elements = $context->getElements();
        $firstBoard = (int) $first->getBoardId();
        $secondBoard = (int) $second->getBoardId();
        if (
            $this->placement->boardRoot($boards, $enclosures, $firstBoard) === null
            || $this->placement->boardRoot($boards, $enclosures, $secondBoard) === null
        ) {
            return ['distance' => null, 'reason' => 'no_root'];
        }

        $firstPoint = $this->placement->boardPoint(
            $boards,
            $enclosures,
            $elements,
            $firstBoard,
            (int) $first->getX(),
            (int) $first->getY(),
            $first->getSurfaceLevel(),
            $scene->getResolution(),
        );
        $secondPoint = $this->placement->boardPoint(
            $boards,
            $enclosures,
            $elements,
            $secondBoard,
            (int) $second->getX(),
            (int) $second->getY(),
            $second->getSurfaceLevel(),
            $scene->getResolution(),
        );
        if ($firstPoint === null || $secondPoint === null) {
            return ['distance' => null, 'reason' => 'no_surface'];
        }

        if ($firstPoint['rootBoardId'] === $secondPoint['rootBoardId']) {
            if (
                !$this->lineOfSight->clear(
                    $boards,
                    $enclosures,
                    $elements,
                    $scene->getResolution(),
                    $firstPoint,
                    $first->getHeight(),
                    $secondPoint,
                    $second->getHeight(),
                )
            ) {
                return ['distance' => null, 'reason' => 'wall_blocked'];
            }

            $center = $this->geometry->length3d(
                $secondPoint['x'] - $firstPoint['x'],
                $secondPoint['y'] - $firstPoint['y'],
                $secondPoint['z'] - $firstPoint['z'],
            );
        } else {
            $path = $this->portalPath($context, $firstPoint, $secondPoint);
            if ($path === null) {
                return ['distance' => null, 'reason' => 'no_portal_path'];
            }

            if (
                !$this->lineOfSight->clear(
                    $boards,
                    $enclosures,
                    $elements,
                    $scene->getResolution(),
                    $firstPoint,
                    $first->getHeight(),
                    $path['from'],
                    1,
                )
                || !$this->lineOfSight->clear(
                    $boards,
                    $enclosures,
                    $elements,
                    $scene->getResolution(),
                    $path['to'],
                    1,
                    $secondPoint,
                    $second->getHeight(),
                )
            ) {
                return ['distance' => null, 'reason' => 'wall_blocked'];
            }

            $center = $path['length'];
        }

        $units = $this->geometry->strikeUnits(
            $this->geometry->edge($center, $first->getRadius(), $second->getRadius()),
            $scene->getResolution(),
        );

        return [
            'distance' => $this->geometry->distanceValue($units, $scene->getResolution()),
            'reason' => null,
        ];
    }

    /**
     * Кратчайший путь через парный проём между корнями.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $first Точка атакующего.
     * @param array{x: float, y: float, z: float, rootBoardId: int} $second Точка цели.
     *
     * @return array{
     *     length: float,
     *     from: array{x: float, y: float, z: float, rootBoardId: int},
     *     to: array{x: float, y: float, z: float, rootBoardId: int}
     * }|null Путь или null, если связки между корнями нет.
     */
    private function portalPath(GameStrikeSceneContext $context, array $first, array $second): ?array
    {
        $scene = $context->getScene();
        if ($scene === null) {
            return null;
        }

        $best = null;
        $pairs = $this->placement->portalPairs(
            $context->getBoards(),
            $context->getEnclosures(),
            $context->getElements(),
            $scene->getResolution(),
        );
        foreach ($pairs as $pair) {
            $length = null;
            $from = $pair['from'];
            $to = $pair['to'];
            if ($from['rootBoardId'] === $first['rootBoardId'] && $to['rootBoardId'] === $second['rootBoardId']) {
                $length =
                    $this->geometry->length3d(
                        $from['x'] - $first['x'],
                        $from['y'] - $first['y'],
                        $from['z'] - $first['z'],
                    )
                    + $this->geometry->length3d(
                        $second['x'] - $to['x'],
                        $second['y'] - $to['y'],
                        $second['z'] - $to['z'],
                    );
            } elseif ($to['rootBoardId'] === $first['rootBoardId'] && $from['rootBoardId'] === $second['rootBoardId']) {
                $length =
                    $this->geometry->length3d(
                        $to['x'] - $first['x'],
                        $to['y'] - $first['y'],
                        $to['z'] - $first['z'],
                    )
                    + $this->geometry->length3d(
                        $second['x'] - $from['x'],
                        $second['y'] - $from['y'],
                        $second['z'] - $from['z'],
                    );
                $from = $pair['to'];
                $to = $pair['from'];
            }

            if ($length !== null && ($best === null || $length < $best['length'])) {
                $best = ['length' => $length, 'from' => $from, 'to' => $to];
            }
        }

        return $best;
    }
}
