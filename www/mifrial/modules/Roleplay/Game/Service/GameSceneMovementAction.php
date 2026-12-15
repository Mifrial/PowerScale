<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Движение: фигуры, сцена, правила, формулы, скорость и журнал.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBody;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterHeight;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameMovementResolution;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\ProcessOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\TurnOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ProcessStep;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

/**
 * Проверка и применение одного шага движения по правилам.
 *
 * Сервер проверяет только объявленный шаг: очередь, карточку, направление,
 * дистанцию, отрезок и версию фигуры. Маршрут целиком не ищется.
 */
final class GameSceneMovementAction
{
    /**
     * Создаёт сценарий.
     *
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameScenePlacement $placement Отрезок и точки.
     * @param GameStrikeRules $rules Срез правил.
     * @param GameActionCards $cards Карточки действий.
     * @param GameStrikeSheets $sheets Листы участников.
     * @param GameStrikeMovement $stepOf Шаг расы.
     * @param ICharacterFormulaContexts $contexts Контекст формул листа.
     * @param GameMovementBounds $bounds Вилки движения.
     * @param GameMovementSectors $sectors Сектора.
     * @param GameMovementSpeed $speed Скорость.
     * @param GameMovementState $movement Скорости боя.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameScenePieceOwners $owners Владельцы строк.
     * @param GameSceneRosterEntry $entries Пары состава.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameScenePlacement $placement,
        private readonly GameStrikeRules $rules,
        private readonly GameActionCards $cards,
        private readonly GameStrikeSheets $sheets,
        private readonly GameStrikeMovement $stepOf,
        private readonly ICharacterFormulaContexts $contexts,
        private readonly GameMovementBounds $bounds,
        private readonly GameMovementSectors $sectors,
        private readonly GameMovementSpeed $speed,
        private readonly GameMovementState $movement,
        private readonly GameSceneMutator $mutator,
        private readonly GameScenePieceOwners $owners,
        private readonly GameSceneRosterEntry $entries,
    ) {
    }

    // phpcs:enable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

    /**
     * Изменённые фигуры пачки: копим, чтобы объявить сцену одним событием.
     *
     * @var array<int, GamePieceRecord>|null
     */
    private ?array $batchPieces = null;

    /**
     * Сцена пачки.
     */
    private ?GameSceneRecord $batchScene = null;

    /**
     * Начинает пачку шагов: объявление сцены откладывается до конца.
     *
     * @return void
     */
    public function beginBatch(): void
    {
        $this->batchPieces = [];
        $this->batchScene = null;
        $this->placement->beginBatch();
    }

    /**
     * Отменяет пачку без объявления: транзакция откатит и позиции.
     *
     * @return void
     */
    public function cancelBatch(): void
    {
        $this->batchPieces = null;
        $this->batchScene = null;
        $this->placement->endBatch();
    }

    /**
     * Объявляет сцену один раз после применённых шагов пачки.
     *
     * @return void
     */
    public function flushBatch(): void
    {
        $pieces = $this->batchPieces;
        $scene = $this->batchScene;
        $this->cancelBatch();
        if ($pieces === null || $scene === null || $pieces === []) {
            return;
        }

        $this->mutator->announce(
            $scene->getGameId(),
            null,
            null,
            [
                'sceneId' => $scene->getId(),
                'pieces' => array_map(static fn (GamePieceRecord $piece): int => $piece->getId(), $pieces),
                'movement' => true,
            ],
            GameSceneChange::create(
                $scene,
                $pieces,
                ownerUserIds: $this->owners->map($scene->getGameId(), $pieces),
            ),
        );
    }

    /**
     * Проверяет шаг до списания ОД.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $input Вход действия.
     * @param array<string, mixed>|null $process Контекст процесса.
     *
     * @return array<string, mixed> План шага.
     *
     * @throws GameInvalidException Если шаг недопустим.
     */
    public function plan(GameRecord $game, GameBattleRecord $battle, array $input, ?array $process): array
    {
        $scene = $this->scene($game, $battle);
        $actor = $input['actor'];
        $this->assertQueue($battle, $actor);
        $piece = $this->piece($scene, $actor, $input);
        $this->assertPieceVersion($piece, $input);
        [$kind, $operation] = $this->operation($game, $input, $process);

        $plan = $kind === 'turn'
            ? $this->turnPlan($scene, $battle, $piece, $operation, $input)
            : $this->movementPlan($game, $scene, $battle, $piece, $operation, $input, $actor);
        $plan['actorKey'] = $actor['type'] . ':' . $actor['id'];

        return $plan;
    }

    /**
     * Применяет уже проверенный шаг после списания ОД.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $plan План.
     * @param int $spent Потраченные ОД.
     *
     * @return GameMovementResolution Результат.
     */
    public function apply(GameBattleRecord $battle, array $plan, int $spent): GameMovementResolution
    {
        $piece = $plan['piece'];
        $updated = $this->pieces->updateVersioned($piece->getId(), $plan['expectedPieceVersion'], [
            'board_id' => $plan['boardId'],
            'x' => $plan['x'],
            'y' => $plan['y'],
            'surface_level' => $plan['surfaceLevel'],
            'facing' => $plan['facing'],
            'is_placed' => true,
        ]);
        $this->placement->rememberPiece($updated);

        $speed = $plan['kind'] === 'movement' && $plan['traversedUnits'] > 0
            ? $this->speed->fromMovement(
                (new SceneUnits())->toIpari($plan['traversedUnits'], $plan['resolution']),
                $spent,
                $plan['direction'],
                $plan['step'],
            )
            : $this->speed->zero();
        $this->movement->record($battle->getId(), $plan['actorKey'], $speed);
        if ($this->batchPieces !== null) {
            $this->batchPieces[] = $updated;
            $this->batchScene = $plan['scene'];
        } else {
            $this->announce($plan['scene'], $updated);
        }

        return new GameMovementResolution(
            $plan['status'],
            (new SceneUnits())->toIpari($plan['traversedUnits'], $plan['resolution']),
            $this->pieceArray($updated),
            $speed,
            null,
        );
    }

    /**
     * План поворота.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GameBattleRecord $battle Бой.
     * @param GamePieceRecord $piece Фигура.
     * @param TurnOperation $operation Операция.
     * @param array<string, mixed> $input Вход.
     *
     * @return array<string, mixed> План.
     *
     * @throws GameInvalidException Если угол больше допустимого.
     */
    private function turnPlan(
        GameSceneRecord $scene,
        GameBattleRecord $battle,
        GamePieceRecord $piece,
        TurnOperation $operation,
        array $input,
    ): array {
        $facing = $input['turn']['facingAfter'];
        if ($this->angleDelta($piece->getFacing(), $facing) > $operation->getMaxDegrees()) {
            throw new GameInvalidException('Game movement turn is too large');
        }

        return $this->planOf(
            $scene,
            $battle,
            $piece,
            'turn',
            0,
            null,
            $facing,
            0,
            'completed',
            (int) $piece->getX(),
            (int) $piece->getY(),
        );
    }

    /**
     * План движения.
     *
     * @param GameRecord $game Игра.
     * @param GameSceneRecord $scene Сцена.
     * @param GameBattleRecord $battle Бой.
     * @param GamePieceRecord $piece Фигура.
     * @param MovementOperation $operation Операция.
     * @param array<string, mixed> $input Вход.
     * @param array{type: string, id: int} $actor Участник боя.
     *
     * @return array<string, mixed> План.
     *
     * @throws GameInvalidException Если движение недопустимо.
     */
    private function movementPlan(
        GameRecord $game,
        GameSceneRecord $scene,
        GameBattleRecord $battle,
        GamePieceRecord $piece,
        MovementOperation $operation,
        array $input,
        array $actor,
    ): array {
        $to = $input['movement']['to'];
        if ($operation->getVertical() !== [] || $operation->findVerticalDistance() !== null) {
            throw new GameInvalidException('Game movement with a vertical component is not supported');
        }

        $distance = $operation->findHorizontalDistance();
        if ($distance === null) {
            throw new GameInvalidException('Game movement distance is missing');
        }

        $fromX = $piece->getX();
        $fromY = $piece->getY();
        if ($fromX === null || $fromY === null) {
            throw new GameInvalidException('Game movement piece is not placed');
        }

        $fromX = (int) $fromX;
        $fromY = (int) $fromY;
        $fromLevel = $piece->getSurfaceLevel();
        $boardId = $piece->getBoardId();

        [$step, $context, $height] = $this->formula($game, $actor);
        $stepHeight = $this->bounds->stepHeight($operation, $context)
            ?? $height->withSize($height->getSize() - 2);
        $clearanceRadius = CharacterBody::shiftRadius(
            $piece->getClearanceRadius(),
            $operation->getClearanceShift(),
        );

        $rawPath = $input['movement']['path'] ?? [];
        if (!is_array($rawPath) || !array_is_list($rawPath) || count($rawPath) > 256) {
            throw new GameInvalidException('Game movement path is invalid');
        }

        $path = [];
        foreach ($rawPath as $rawPoint) {
            if (
                !is_array($rawPoint)
                || !is_int($rawPoint['x'] ?? null)
                || !is_int($rawPoint['y'] ?? null)
                || !is_int($rawPoint['surfaceLevel'] ?? null)
                || !is_int($rawPoint['facing'] ?? null)
            ) {
                throw new GameInvalidException('Game movement path is invalid');
            }

            $path[] = [
                'x' => $rawPoint['x'],
                'y' => $rawPoint['y'],
                'surfaceLevel' => $rawPoint['surfaceLevel'],
                'facing' => $this->normalizeFacing($rawPoint['facing']),
            ];
        }

        $targetX = (int) $to['x'];
        $targetY = (int) $to['y'];
        $targetLevel = (int) $to['surfaceLevel'];
        $boardChanged = (int) $to['boardId'] !== $boardId;
        $exitX = $targetX;
        $exitY = $targetY;
        if ($boardChanged) {
            // Смена поля — только через парную площадку: шаг заканчивается на
            // её точке стыка, а не едет по осям нового поля.
            $exit = $this->placement->portalExit(
                $scene,
                $boardId,
                (int) $to['boardId'],
                $targetX,
                $targetY,
            );
            if ($exit === null) {
                throw new GameInvalidException('Game movement portal is not paired');
            }

            $exitX = $exit['x'];
            $exitY = $exit['y'];
        }

        $turnBudget = max(0, $operation->getMaxDegrees() ?? 0);
        $duringLimit = intdiv($turnBudget, 2);
        $during = 0;
        $segmentFacing = $piece->getFacing();

        $segments = [];
        $cursorX = $fromX;
        $cursorY = $fromY;
        $cursorLevel = $fromLevel;
        foreach ($path as $point) {
            $segments[] = [
                'fromX' => $cursorX,
                'fromY' => $cursorY,
                'fromLevel' => $cursorLevel,
                'toX' => $point['x'],
                'toY' => $point['y'],
                'toLevel' => $point['surfaceLevel'],
                'facing' => $segmentFacing,
                'boardChange' => false,
            ];
            $during += $this->angleDelta($segmentFacing, $point['facing']);
            if ($during > $duringLimit) {
                throw new GameInvalidException('Game movement free turn is too large');
            }

            $segmentFacing = $point['facing'];
            $cursorX = $point['x'];
            $cursorY = $point['y'];
            $cursorLevel = $point['surfaceLevel'];
        }

        $segments[] = [
            'fromX' => $cursorX,
            'fromY' => $cursorY,
            'fromLevel' => $cursorLevel,
            'toX' => $boardChanged ? $exitX : $targetX,
            'toY' => $boardChanged ? $exitY : $targetY,
            'toLevel' => $boardChanged ? $cursorLevel : $targetLevel,
            'facing' => $segmentFacing,
            'boardChange' => $boardChanged,
        ];

        $facingAfter = $input['movement']['facingAfter'] ?? null;
        $finalFacing = $facingAfter === null ? $segmentFacing : (int) $facingAfter;
        if ($during + $this->angleDelta($segmentFacing, $finalFacing) > $turnBudget) {
            throw new GameInvalidException('Game movement free turn is too large');
        }

        $finalFacing = $this->normalizeFacing($finalFacing);

        $forwardOnly = $this->allowsOnlyForward($operation->getHorizontal());
        $totalLength = 0.0;
        $firstAngle = null;
        $previousAngle = null;
        $bend = 0.0;
        $lastIndex = count($segments) - 1;
        foreach ($segments as $index => &$segment) {
            $dx = $segment['toX'] - $segment['fromX'];
            $dy = $segment['toY'] - $segment['fromY'];
            $length = hypot($dx, $dy);
            if ($length < 1e-6) {
                throw new GameInvalidException('Game movement distance is zero');
            }

            $angle = $this->angle($dx, $dy);
            $referenceFacing = $forwardOnly ? (float) $piece->getFacing() : (float) $segment['facing'];
            if (!$this->sectors->allows($angle, $referenceFacing, $operation->getHorizontal())) {
                throw new GameInvalidException('Game movement direction is not allowed');
            }

            if ($forwardOnly && $previousAngle !== null) {
                $bend += $this->angleDelta($previousAngle, $angle);
                if ($bend > $duringLimit + 1e-9) {
                    throw new GameInvalidException('Game movement free turn is too large');
                }
            }

            $previousAngle = $angle;
            if ($firstAngle === null) {
                $firstAngle = $angle;
            }

            $segment['angle'] = $angle;
            $segment['length'] = $length;
            $segment['last'] = $index === $lastIndex;
            $totalLength += $length;
        }

        unset($segment);

        $effectiveEndX = $boardChanged ? $exitX : $targetX;
        $effectiveEndY = $boardChanged ? $exitY : $targetY;
        $netDx = $effectiveEndX - $fromX;
        $netDy = $effectiveEndY - $fromY;
        if (hypot($netDx, $netDy) >= 1e-6) {
            $netAngle = $this->angle($netDx, $netDy);
            if (!$this->sectors->allows($netAngle, $piece->getFacing(), $operation->getHorizontal())) {
                throw new GameInvalidException('Game movement direction is not allowed');
            }
        } else {
            $netAngle = $firstAngle;
        }

        $units = (int) round($totalLength);
        if ($units < 1) {
            throw new GameInvalidException('Game movement distance is zero');
        }

        $resolution = $scene->getResolution();
        $distanceIpari = (new SceneUnits())->toIpari($units, $resolution);
        if (!$this->bounds->allows($distance, $distanceIpari, $context)) {
            throw new GameInvalidException('Game movement distance is out of range');
        }

        $curX = $fromX;
        $curY = $fromY;
        $curLevel = $fromLevel;
        $curBoard = $boardId;
        $traversedLength = 0.0;
        $blocked = false;
        $finalX = $curX;
        $finalY = $curY;
        $finalLevel = $curLevel;
        $finalBoard = $curBoard;
        foreach ($segments as $segment) {
            $isBoardChange = (bool) $segment['boardChange'];
            if (!$isBoardChange) {
                $this->assertSegmentLevelChange(
                    $scene,
                    $piece,
                    $curBoard,
                    $curX,
                    $curY,
                    $curLevel,
                    $segment['toX'],
                    $segment['toY'],
                    $segment['toLevel'],
                    $stepHeight,
                    (bool) $segment['last'],
                    $clearanceRadius,
                );
            }

            $reach = $this->placement->lastReachable(
                $scene,
                $piece,
                $curBoard,
                $curX,
                $curY,
                $curLevel,
                $segment['toX'],
                $segment['toY'],
                $isBoardChange ? null : $segment['toLevel'],
                $clearanceRadius,
            );
            $reachableLength = hypot($reach['x'] - $curX, $reach['y'] - $curY);
            if ($reach['blocked']) {
                $traversedLength += $reachableLength;
                $finalX = $reach['x'];
                $finalY = $reach['y'];
                $finalLevel = $curLevel;
                $finalBoard = $curBoard;
                $blocked = true;
                break;
            }

            $traversedLength += $segment['length'];
            if ($isBoardChange) {
                $curX = $targetX;
                $curY = $targetY;
                $curBoard = (int) $to['boardId'];
                $curLevel = $targetLevel;
                $this->placement->assertLevelTarget(
                    $scene,
                    $piece,
                    $curBoard,
                    $curX,
                    $curY,
                    $curLevel,
                    $clearanceRadius,
                );
            } else {
                $curX = $segment['toX'];
                $curY = $segment['toY'];
                $curLevel = $segment['toLevel'];
            }

            $finalX = $curX;
            $finalY = $curY;
            $finalLevel = $curLevel;
            $finalBoard = $curBoard;
        }

        $traversed = (int) round($traversedLength);
        if ($traversed < 1) {
            throw new GameInvalidException('Game movement path is blocked');
        }

        $status = $blocked ? 'interrupted' : 'completed';
        $direction = $this->sectors->classify($netAngle, $piece->getFacing());

        $plan = $this->planOf(
            $scene,
            $battle,
            $piece,
            'movement',
            $traversed,
            $direction,
            $finalFacing,
            $units,
            $status,
            $finalX,
            $finalY,
        );
        $plan['boardId'] = $finalBoard;
        $plan['surfaceLevel'] = $finalLevel;
        $plan['x'] = $finalX;
        $plan['y'] = $finalY;

        return $plan + ['step' => $step, 'resolution' => $resolution];
    }

    /**
     * Проверяет смену уровня поверхности в конце шага.
     *
     * Мост, настил вровень и лестница-пандус — обычный шаг: высоты совпадают
     * или расходятся в пределах, которые объявила карточка шага. Осторожное
     * передвижение объявляет больший предел, чем ходьба; карточка без предела
     * живёт по старой полосе `H/4`.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param int $boardId Поле.
     * @param int $fromX Начало.
     * @param int $fromY Начало.
     * @param int $fromLevel Уровень начала.
     * @param int $toX Конец.
     * @param int $toY Конец.
     * @param int $toLevel Уровень конца.
     * @param DimensionalNumber $stepHeight Предел перепада карточки шага в ипари.
     * @param bool $assertTarget Проверять ли занятость конечной точки.
     *
     * @return void
     *
     * @throws GameInvalidException Если уровень недоступен или слишком высок.
     */
    private function assertSegmentLevelChange(
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        int $boardId,
        int $fromX,
        int $fromY,
        int $fromLevel,
        int $toX,
        int $toY,
        int $toLevel,
        DimensionalNumber $stepHeight,
        bool $assertTarget,
        ?int $clearanceRadius = null,
    ): void {
        if ($toLevel === $fromLevel) {
            return;
        }

        // Спуск с марша ровно у нижней кромки — продолжение ходьбы: шаг с
        // нижней ступени на пол не считается перепадом высоты.
        if (
            $toLevel < $fromLevel
            && $this->placement->nearRampLow(
                $scene,
                $boardId,
                $fromX,
                $fromY,
                $fromLevel,
                $toX,
                $toY,
                $toLevel,
            )
        ) {
            return;
        }

        $fromElevation = $this->placement->elevationAtLevel($scene, $boardId, $fromX, $fromY, $fromLevel);
        $toElevation = $this->placement->elevationAtLevel($scene, $boardId, $toX, $toY, $toLevel);
        if ($fromElevation === null || $toElevation === null) {
            throw new GameInvalidException('Game movement level is not supported');
        }

        $max = max(1, (new SceneUnits())->fromIpari($stepHeight, $scene->getResolution()));
        if (abs($toElevation - $fromElevation) > $max) {
            throw new GameInvalidException('Game movement level change is too high');
        }

        if ($assertTarget) {
            $this->placement->assertLevelTarget(
                $scene,
                $piece,
                $boardId,
                $toX,
                $toY,
                $toLevel,
                $clearanceRadius,
            );
        }
    }

    /**
     * Общая часть плана.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GameBattleRecord $battle Бой.
     * @param GamePieceRecord $piece Фигура.
     * @param string $kind movement или turn.
     * @param int $traversedUnits Пройденные единицы.
     * @param string|null $direction Сектор.
     * @param int $facing Новый взгляд.
     * @param int $distanceUnits Заявленная дистанция.
     * @param string $status completed или interrupted.
     * @param int $x Конечная координата.
     * @param int $y Конечная координата.
     *
     * @return array<string, mixed> План.
     */
    private function planOf(
        GameSceneRecord $scene,
        GameBattleRecord $battle,
        GamePieceRecord $piece,
        string $kind,
        int $traversedUnits,
        ?string $direction,
        int $facing,
        int $distanceUnits,
        string $status,
        int $x,
        int $y,
    ): array {
        return [
            'scene' => $scene,
            'battle' => $battle,
            'piece' => $piece,
            'kind' => $kind,
            'traversedUnits' => $traversedUnits,
            'distanceUnits' => $distanceUnits,
            'direction' => $direction,
            'facing' => $this->normalizeFacing($facing),
            'status' => $status,
            'boardId' => $piece->getBoardId(),
            'surfaceLevel' => $piece->getSurfaceLevel(),
            'x' => $x,
            'y' => $y,
            'expectedPieceVersion' => $piece->getVersion(),
            'actorKey' => $piece->getActorKind() . ':' . $piece->getActorId(),
            'step' => new DimensionalNumber(1, 0),
            'resolution' => $scene->getResolution(),
        ];
    }

    /**
     * Операция движения или поворота из карточки либо шага процесса.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param array<string, mixed>|null $process Процесс.
     *
     * @return array{0: string, 1: MovementOperation|TurnOperation} Вид и операция.
     *
     * @throws GameInvalidException Если операция не одна или не та.
     */
    private function operation(GameRecord $game, array $input, ?array $process): array
    {
        $operations = $process !== null && ($process['step'] ?? null) instanceof ProcessStep
            ? $process['step']->getOperations()
            : $this->actionOperations($game, $input['actionRuleCode']);

        $found = [];
        foreach ($operations as $operation) {
            if ($operation instanceof MovementOperation || $operation instanceof TurnOperation) {
                $found[] = $operation;
            }
        }

        if (count($found) !== 1) {
            throw new GameInvalidException('Game movement operation is missing or ambiguous');
        }

        $operation = $found[0];
        $expected = array_key_exists('turn', $input) && $input['turn'] !== null ? 'turn' : 'movement';
        $actual = $operation instanceof TurnOperation ? 'turn' : 'movement';
        if ($actual !== $expected) {
            throw new GameInvalidException('Game movement context does not match the card');
        }

        return [$actual, $operation];
    }

    /**
     * Операции карточки действия.
     *
     * @param GameRecord $game Игра.
     * @param string $code Карточка.
     *
     * @return array<int, ProcessOperation> Операции.
     *
     * @throws GameInvalidException Если карточка не действие.
     */
    private function actionOperations(GameRecord $game, string $code): array
    {
        $slice = $this->rules->data->ruleSlice($game->getSpaceId(), $game->getRulesRevision());
        $spec = $this->cards->assertNonAttackAction($slice, $code);

        return $spec->getOperations();
    }

    /**
     * Шаг и контекст формул актора.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $actor Участник боя.
     *
     * @return array{0: DimensionalNumber, 1: \Mifrial\Roleplay\Rule\Dto\FormulaContext, 2: DimensionalNumber}
     *         Шаг, контекст и рост.
     *
     * @throws GameInvalidException Если лист не читается.
     */
    private function formula(GameRecord $game, array $actor): array
    {
        $snapshot = $this->sheets->snapshot($game, $actor['type'], $actor['id']);
        $sheet = $snapshot['sheet']['sheet'] ?? [];
        $choices = $snapshot['sheet']['choices'] ?? [];
        $slice = $this->sheets->ownerSlice($game, $snapshot);
        $step = $this->stepOf->step($slice, is_array($sheet) ? $sheet : [], is_array($choices) ? $choices : []);
        $height = (new CharacterHeight())->resolve(
            $slice,
            is_array($choices) && is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : null,
            is_array($sheet) ? ($sheet['height'] ?? null) : null,
        );

        return [
            $step,
            $this->contexts->build(is_array($sheet) ? $sheet : [])
                ->withCurrentMovementStep($step)
                ->withHeight($height),
            $height,
        ];
    }

    /**
     * Сцена боя.
     *
     * Если бой открыт без сцены, ход идёт по текущей сцене игры: панель
     * играет именно её, а фигура участника уже лежит на её поле.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     *
     * @return GameSceneRecord Сцена.
     *
     * @throws GameInvalidException Если сцена не проверяемая.
     */
    private function scene(GameRecord $game, GameBattleRecord $battle): GameSceneRecord
    {
        $sceneId = $battle->getSceneId();
        $scene = $sceneId === null
            ? $this->scenes->findCurrent($game->getId())
            : $this->scenes->getById($sceneId);
        if ($scene === null || $scene->getGameId() !== $game->getId()) {
            throw new GameInvalidException('Game movement scene is missing');
        }

        if ($scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED || $scene->getStatus() !== 'active') {
            throw new GameInvalidException('Game movement requires assisted active scene');
        }

        return $scene;
    }

    /**
     * Текущий участник по инициативе.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array{type: string, id: int} $actor Актор.
     *
     * @return void
     *
     * @throws GameInvalidException Если ход не начат или чужой.
     */
    private function assertQueue(GameBattleRecord $battle, array $actor): void
    {
        $order = $battle->getTurnOrder();
        if ($battle->getRound() < 1 || !is_array($order) || $order === []) {
            throw new GameInvalidException('Game movement turn is not started');
        }

        $current = $order[$battle->getActiveIndex()] ?? null;
        if (
            !is_array($current)
            || ($current['type'] ?? null) !== $actor['type']
            || ($current['id'] ?? null) !== $actor['id']
        ) {
            throw new GameInvalidException('Game movement actor is not active');
        }
    }

    /**
     * Фигура актора в сцене.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array{type: string, id: int} $actor Актор.
     * @param array<string, mixed> $input Вход.
     *
     * @return GamePieceRecord Фигура.
     *
     * @throws GameInvalidException Если фигура чужая.
     */
    private function piece(GameSceneRecord $scene, array $actor, array $input): GamePieceRecord
    {
        $pieceId = $input['movement']['pieceId'] ?? $input['turn']['pieceId'];
        $piece = $this->pieces->getById($pieceId);
        $expectedActorId = $this->entries->actorId($scene, $actor['type'], $actor['id']);
        if (
            $piece->getSceneId() !== $scene->getId()
            || $piece->getActorKind() !== $actor['type']
            || $piece->getActorId() !== $expectedActorId
            || !$piece->isPlaced()
        ) {
            throw new GameInvalidException('Game movement piece is not the actor');
        }

        return $piece;
    }

    /**
     * Версия фигуры у клиента.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<string, mixed> $input Вход.
     *
     * @return void
     *
     * @throws GameInvalidException Если версия устарела.
     */
    private function assertPieceVersion(GamePieceRecord $piece, array $input): void
    {
        $expected = $input['movement']['expectedPieceVersion'] ?? $input['turn']['expectedPieceVersion'] ?? null;
        if ($expected !== $piece->getVersion()) {
            throw new GameSceneConflictException(
                null,
                null,
                $piece->getVersion(),
            );
        }
    }

    /**
     * Фигура в JSON результата.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed> Поля.
     */
    private function pieceArray(GamePieceRecord $piece): array
    {
        return [
            'id' => $piece->getId(),
            'version' => $piece->getVersion(),
            'label' => $piece->getLabel(),
            'boardId' => $piece->getBoardId(),
            'x' => $piece->getX(),
            'y' => $piece->getY(),
            'surfaceLevel' => $piece->getSurfaceLevel(),
            'facing' => $piece->getFacing(),
            'isPlaced' => $piece->isPlaced(),
        ];
    }

    /**
     * Пишет изменение фигуры в журнал сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return void
     */
    private function announce(GameSceneRecord $scene, GamePieceRecord $piece): void
    {
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            null,
            ['sceneId' => $scene->getId(), 'pieces' => [$piece->getId()], 'movement' => true],
            GameSceneChange::create(
                $scene,
                [$piece],
                ownerUserIds: $this->owners->map($scene->getGameId(), [$piece]),
            ),
        );
    }

    /**
     * Движение разрешено только вперёд: других горизонтальных секторов нет.
     *
     * Выбираем поведение по объявленным направлениям операции, а не по коду
     * карточки: вперёд-только срез не расширяет сектор доворотом тела.
     *
     * @param array<int, string> $horizontal Разрешённые сектора.
     *
     * @return bool true, если разрешён только передний сектор.
     */
    private function allowsOnlyForward(array $horizontal): bool
    {
        return count($horizontal) === 1 && $horizontal[0] === GameMovementSectors::FRONT;
    }

    /**
     * Абсолютное направление отрезка в градусах.
     *
     * @param int $dx Смещение.
     * @param int $dy Смещение.
     *
     * @return float Угол 0..360.
     */
    private function angle(int $dx, int $dy): float
    {
        $angle = rad2deg(atan2($dy, $dx));

        return $angle < 0 ? $angle + 360.0 : $angle;
    }

    /**
     * Кратчайшая разница углов.
     *
     * @param float $from Исходный угол.
     * @param float $to Новый угол.
     *
     * @return float Разница 0..180.
     */
    private function angleDelta(float $from, float $to): float
    {
        $delta = fmod((float) ($to - $from), 360.0);
        if ($delta > 180.0) {
            $delta -= 360.0;
        } elseif ($delta < -180.0) {
            $delta += 360.0;
        }

        return abs($delta);
    }

    /**
     * Взгляд в диапазоне 0..359.
     *
     * @param int $facing Взгляд.
     *
     * @return int Нормализованный взгляд.
     */
    private function normalizeFacing(int $facing): int
    {
        $normalized = $facing % 360;

        return $normalized < 0 ? $normalized + 360 : $normalized;
    }
}
