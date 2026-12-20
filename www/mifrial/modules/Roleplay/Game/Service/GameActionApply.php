<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ProcessStep;
use Throwable;

/**
 * Исполнение не-атакующего действия: долг, запись и итог.
 */
final class GameActionApply
{
    /**
     * Создаёт сценарий.
     *
     * @param GameActionPorts $ports Порты команды.
     * @param GameActionInput $input Разбор тела.
     * @param GameActionBattle $battle Бой.
     * @param GameActionValue $value Значения строк.
     * @param GameActionDebtStep $debt Шаг долга.
     * @param GameActionOutcome $outcome Исполнение и итог.
     * @param GameActionManeuver $maneuver Манёвр после удара.
     * @param GameSceneMovementAction $movement Движение по правилам.
     * @param GameConcomitantActions $concomitant Сопутствующие действия.
     * @param GameActionBatch $batch Состояние пачки движения.
     *
     * @return void
     */
    public function __construct(
        private readonly GameActionPorts $ports,
        private readonly GameActionInput $input,
        private readonly GameActionBattle $battle,
        private readonly GameActionValue $value,
        private readonly GameActionDebtStep $debt,
        private readonly GameActionOutcome $outcome,
        private readonly GameActionManeuver $maneuver,
        private readonly GameSceneMovementAction $movement,
        private readonly GameConcomitantActions $concomitant,
        private readonly GameActionBatch $batch,
    ) {
    }

    /**
     * Пишет лист, ожидание, подготовку и версию боя.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если команда отвергнута.
     */
    public function act(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        $input = $this->input->input($body);
        if (($input['movementBatch'] ?? null) !== null) {
            return $this->actBatch($game, $actorUserId, $editAll, $viewAll, $input);
        }

        return $this->applyParsed($game, $actorUserId, $editAll, $viewAll, $input);
    }

    /**
     * Исполняет действие после доплаты долга.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Сохранённое объявление.
     * @param int $expectedBattle Версия боя.
     * @param int $expectedSheet Версия листа.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если действие отвергнуто.
     */
    public function resume(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
        int $expectedBattle,
        int $expectedSheet,
    ): array {
        $input = $this->input->input($body);
        $input['expectedBattle'] = $expectedBattle;
        $input['expectedSheet'] = $expectedSheet;
        $process = $this->prepareProcess($game, $actorUserId, $editAll, $input);
        $followUp = $this->followUp($game, $input, $process);
        $battle = $this->battle->battleFor($game, $actorUserId, $editAll, $input, $followUp);
        $applied = $this->apply($game, $input, $battle, $actorUserId, $viewAll, $followUp, $process, true);
        $this->outcome->post($game, $actorUserId, $input, $applied, $battle);

        return array_merge(
            $this->outcome->result($battle, $input, $applied, $followUp),
            ['kind' => 'action', 'phase' => 'declare', 'battleId' => $battle->getId()],
        );
    }

    /**
     * Исполняет пачку шагов движения одной командой.
     *
     * Шаги идут последовательно: версия боя, версия листа и версия фигуры
     * каждого следующего шага берутся из результата предыдущего. Доменный
     * отказ шага после применённых останавливает пачку и возвращается как
     * частичный успех, как и в пошаговом режиме.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $input Разобранный вход.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если первый шаг отвергнут.
     */
    private function actBatch(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $input,
    ): array {
        try {
            return $this->runBatch($game, $actorUserId, $editAll, $viewAll, $input);
        } finally {
            $this->batch->end();
        }
    }

    /**
     * Исполняет шаги пачки.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $input Разобранный вход.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если первый шаг отвергнут.
     */
    private function runBatch(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $input,
    ): array {
        /**
 * @var list<array<string, mixed>> $steps
*/
        $steps = $input['movementBatch'];
        $total = count($steps);
        $closeProcess = ($input['closeProcess'] ?? false) === true;
        $battleId = (int) $input['battleId'];
        $expectedBattle = (int) $input['expectedBattle'];
        $expectedSheet = (int) $input['expectedSheet'];
        $this->batch->begin($expectedSheet);
        $this->movement->beginBatch();
        $appliedCount = 0;
        $last = null;
        $error = null;
        $interrupted = false;
        $open = null;
        try {
            foreach ($steps as $step) {
                $next = $this->processOf($step);
                if ($open !== null && !$this->continuesProcess($open, $next)) {
                    $closed = $this->closeOpenProcess(
                        $game,
                        $input['actor'],
                        $battleId,
                        $expectedBattle,
                        $expectedSheet,
                    );
                    $expectedBattle = $closed['version'];
                    $expectedSheet = $closed['sheetVersion'];
                    $open = null;
                }

                $stepInput = $this->stepInput($input, $step, $expectedBattle, $expectedSheet, $last);
                try {
                    $last = $this->applyParsed($game, $actorUserId, $editAll, $viewAll, $stepInput);
                } catch (GameInvalidException $exception) {
                    if ($last === null) {
                        throw $exception;
                    }

                    $error = ['code' => 'GAME_INVALID', 'message' => $exception->getMessage()];
                    break;
                }

                if (($last['debt'] ?? false) === true) {
                    throw new GameInvalidException('Game movement cannot open debt');
                }

                $appliedCount += 1;
                $expectedBattle = (int) $last['version'];
                $expectedSheet = is_int($last['sheetVersion'] ?? null) ? $last['sheetVersion'] : $expectedSheet;
                $open = $next;
                if (($last['movement']['status'] ?? null) === 'interrupted') {
                    $interrupted = true;
                    break;
                }
            }

            $expectedSheet = $this->ports->perform->flushBatchSpends(
                $game,
                (string) $input['actor']['type'],
                (int) $input['actor']['id'],
                $expectedSheet,
            );
            if ($last !== null) {
                $last['sheetVersion'] = $expectedSheet;
            }

            if ($closeProcess && $open !== null) {
                $closed = $this->closeOpenProcess($game, $input['actor'], $battleId, $expectedBattle, $expectedSheet);
                $last['version'] = $closed['version'];
                $last['sheetVersion'] = $closed['sheetVersion'];
                $last['pendingActionEffects'] = $closed['pending'];
                $open = null;
            }
        } catch (Throwable $exception) {
            $this->movement->cancelBatch();
            throw $exception;
        }

        $this->ports->chat->flushBatch($game, $actorUserId);
        $this->movement->flushBatch();
        if ($last === null) {
            throw new GameInvalidException('Game movement batch is empty');
        }

        return array_merge($last, [
            'movementBatch' => [
                'applied' => $appliedCount,
                'total' => $total,
                'status' => $error !== null ? 'blocked' : ($interrupted ? 'interrupted' : 'completed'),
                'error' => $error,
                'closed' => $open === null,
            ],
        ]);
    }

    /**
     * Конверт одного шага пачки с актуальными версиями.
     *
     * @param array<string, mixed> $input Разобранный вход пачки.
     * @param array<string, mixed> $step Шаг пачки.
     * @param int $expectedBattle Версия боя.
     * @param int $expectedSheet Версия листа.
     * @param array<string, mixed>|null $last Итог предыдущего шага.
     *
     * @return array<string, mixed> Вход шага.
     */
    private function stepInput(
        array $input,
        array $step,
        int $expectedBattle,
        int $expectedSheet,
        ?array $last,
    ): array {
        $stepInput = $input;
        $stepInput['actionRuleCode'] = $step['code'];
        $stepInput['processRuleCode'] = $step['processRuleCode'];
        $stepInput['processStepCode'] = $step['processStepCode'];
        $stepInput['movement'] = $step['movement'];
        $stepInput['turn'] = $step['turn'];
        $stepInput['movementBatch'] = null;
        $stepInput['closeProcess'] = false;
        $stepInput['expectedBattle'] = $expectedBattle;
        $stepInput['expectedSheet'] = $expectedSheet;
        if ($last === null) {
            return $stepInput;
        }

        $pieceVersion = (int) $last['movement']['piece']['version'];
        foreach (['movement', 'turn'] as $key) {
            if (!is_array($stepInput[$key])) {
                continue;
            }

            if (($stepInput[$key]['expectedPieceVersion'] ?? null) === null) {
                $stepInput[$key]['expectedPieceVersion'] = $pieceVersion;
            }
        }

        return $stepInput;
    }

    /**
     * Процесс шага пачки или null.
     *
     * @param array<string, mixed> $step Шаг пачки.
     *
     * @return array{ruleCode: string, stepCode: string, repeatable: bool}|null Процесс.
     */
    private function processOf(array $step): ?array
    {
        $ruleCode = $step['processRuleCode'] ?? null;
        if (!is_string($ruleCode) || $ruleCode === '') {
            return null;
        }

        return [
            'ruleCode' => $ruleCode,
            'stepCode' => is_string($step['processStepCode'] ?? null) ? $step['processStepCode'] : '',
            'repeatable' => ($step['processRepeatable'] ?? false) === true,
        ];
    }

    /**
     * Следующий шаг продолжает открытый процесс.
     *
     * @param array{ruleCode: string, stepCode: string, repeatable: bool} $open Процесс.
     * @param array{ruleCode: string, stepCode: string, repeatable: bool}|null $next Следующий.
     *
     * @return bool Флаг.
     */
    private function continuesProcess(array $open, ?array $next): bool
    {
        if ($next === null || $open['repeatable'] !== true) {
            return false;
        }

        return $open['ruleCode'] === $next['ruleCode'] && $open['stepCode'] === $next['stepCode'];
    }

    /**
     * Закрывает открытый процесс между шагами пачки.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $actor Актор.
     * @param int $battleId Бой.
     * @param int $expectedBattle Версия боя.
     * @param int $expectedSheet Версия листа.
     *
     * @return array{version: int, sheetVersion: int, pending: array<string, mixed>} Версии и ожидание.
     *
     * @throws GameInvalidException Если бой не найден.
     */
    private function closeOpenProcess(
        GameRecord $game,
        array $actor,
        int $battleId,
        int $expectedBattle,
        int $expectedSheet,
    ): array {
        $battle = $this->ports->battles->find($battleId);
        if ($battle === null) {
            throw new GameInvalidException('Game movement batch battle was not found');
        }

        if ($this->ports->processRows->findOpenForActor($battleId, $actor['type'], $actor['id']) === null) {
            return [
                'version' => $expectedBattle,
                'sheetVersion' => $expectedSheet,
                'pending' => $battle->getPendingActionEffects(),
            ];
        }

        $aborted = $this->ports->processes->abort(
            $game,
            $battle,
            $actor,
            'normal',
            $battle->getPendingActionEffects(),
        );
        $saved = $this->ports->battles->replaceTracked(
            $battleId,
            $battle->getStateVersion(),
            $aborted['pending'],
            null,
            null,
            null,
        );

        return [
            'version' => $saved->getStateVersion(),
            'sheetVersion' => is_int($aborted['sheetVersion'] ?? null) ? $aborted['sheetVersion'] : $expectedSheet,
            'pending' => $aborted['pending'],
        ];
    }

    /**
     * Исполняет один разобранный шаг действия.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $input Разобранный вход.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если действие отвергнуто.
     */
    private function applyParsed(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $input,
    ): array {
        $process = $this->prepareProcess($game, $actorUserId, $editAll, $input);
        $followUp = $this->followUp($game, $input, $process);
        $battle = $this->battle->battleFor($game, $actorUserId, $editAll, $input, $followUp);
        $applied = $this->apply($game, $input, $battle, $actorUserId, $viewAll, $followUp, $process);
        if ($applied['debt'] !== true) {
            $this->outcome->post($game, $actorUserId, $input, $applied, $battle);
        }

        return $this->outcome->result($battle, $input, $applied, $followUp);
    }

    /**
     * Готовит процесс шага действия.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $input Вход.
     *
     * @return array<string, mixed>|null Процесс или null.
     *
     * @throws GameInvalidException Если шаг чужой.
     */
    private function prepareProcess(GameRecord $game, int $actorUserId, bool $editAll, array &$input): ?array
    {
        if ($input['processRuleCode'] === null) {
            return null;
        }

        $battle = $this->battle->battleFor($game, $actorUserId, $editAll, $input, false);
        $process = $this->ports->processes->prepare(
            $game,
            $battle,
            $input['actor'],
            $input['processRuleCode'],
            $input['processStepCode'],
            'action',
        );
        if ($process === null) {
            throw new GameInvalidException('Game process step is invalid');
        }

        $input['actionRuleCode'] = $process['actionCode'];
        $input['processContext'] = $process;

        return $process;
    }

    /**
     * Нужна ли подготовка после прошлого удара.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param array<string, mixed>|null $process Процесс.
     *
     * @return bool Нужна подготовка.
     *
     * @throws GameInvalidException Если цель не указана.
     */
    private function followUp(GameRecord $game, array $input, ?array $process): bool
    {
        $followUp = $process === null && $this->ports->perform->requiresFollowUp($game, $input['actionRuleCode']);
        if ($followUp && $input['targetKey'] === null) {
            throw new GameInvalidException('Game action target is missing');
        }

        return $followUp;
    }

    /**
     * Выполняет действие и пишет подготовку.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param int $actorUserId Пользователь.
     * @param bool $viewAll Полный просмотр.
     * @param bool $followUp Нужна ли подготовка после прошлого удара.
     * @param array<string, mixed>|null $process Процесс.
     * @param bool $paid Долг уже оплачен.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если действие отвергнуто.
     */
    private function apply(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        int $actorUserId,
        bool $viewAll,
        bool $followUp,
        ?array $process,
        bool $paid = false,
    ): array {
        $slice = $this->ports->rules->data->ruleSlice($game->getSpaceId(), $game->getRulesRevision());
        $step = $this->outcome->stepOf($process);
        $descriptive = $step !== null && $step->getExecution()->isNone();
        $movement = $input['movement'] === null && $input['turn'] === null
            ? null
            : $this->movement->plan($game, $battle, $input, $process);
        if ($this->maneuver->isManeuver($game, $input['actionRuleCode'])) {
            if ($process !== null || $step !== null) {
                throw new GameInvalidException('Game strike maneuver cannot be a process step');
            }

            $this->maneuver->assert($game, $input, $battle->getPendingActionEffects());
        }

        $state = $this->quoteState($game, $battle, $input, $step, $descriptive);
        $actionCode = $input['actionRuleCode'] ?? '';
        if ($actionCode !== '' && $this->concomitant->isConcomitant($game, $actionCode)) {
            if ($process !== null || $step !== null) {
                throw new GameInvalidException('Game concomitant action cannot be a process step');
            }

            return $this->concomitantApply($game, $input, $battle);
        }

        if (($input['stateParameters'] ?? []) !== []) {
            throw new GameInvalidException('Game action state parameters are not supported');
        }

        if (!$paid) {
            $state = $this->debt->state($game, $slice, $battle, $input, $followUp, $step, $descriptive, $state);
            if ($state['debt'] !== null) {
                return $state['debt'];
            }
        }

        $applied = $descriptive
            ? $this->descriptiveApply($game, $input, $battle, $process, $step, $state, $paid)
            : $this->performedApply($game, $input, $battle, $actorUserId, $viewAll, $followUp, $process, $step, $paid);
        if ($movement !== null && $applied['debt'] !== true) {
            $spent = is_array($applied['performed'] ?? null)
                ? (int) ($applied['performed']['spent'] ?? 0)
                : 0;
            $applied['movement'] = $this->movement->apply($battle, $movement, $spent)->toArray();
        }

        if ($applied['debt'] !== true && is_array($applied['performed'] ?? null)) {
            $applied = $this->credit($game, $input, $battle, $applied);
        }

        return $applied;
    }

    /**
     * Объявление сопутствующего действия: без цены, без операций листа.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если объявление отвергнуто.
     */
    private function concomitantApply(GameRecord $game, array $input, GameBattleRecord $battle): array
    {
        $kind = (string) $input['actor']['type'];
        $id = (int) $input['actor']['id'];
        $spec = $this->ports->perform->assertAvailable($game, $kind, $id, $input['actionRuleCode']);
        $summary = $this->concomitant->declare(
            $game,
            $battle,
            $kind,
            $id,
            $spec,
            $input['actionRuleCode'],
            $input['stateParameters'],
        );

        return [
            'debt' => false,
            'pending' => $battle->getPendingActionEffects(),
            'performed' => [
                'pending' => $battle->getPendingActionEffects(),
                'sheetVersion' => $input['expectedSheet'],
                'spent' => 0,
                'amounts' => [],
                'rolls' => [],
            ],
            'version' => $battle->getStateVersion(),
            'reaction' => null,
            'concomitant' => ['declared' => $input['actionRuleCode'], 'riders' => [$summary]],
        ];
    }

    /**
     * Кредит потраченных ОД всем живым попутчикам актора.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $applied Итог действия.
     *
     * @return array<string, mixed> Итог с новой версией листа.
     *
     * @throws GameInvalidException Если прогресс или лист битые.
     */
    private function credit(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        array $applied,
    ): array {
        $spent = (int) ($applied['performed']['spent'] ?? 0);
        if ($spent < 1) {
            return $applied;
        }

        $credited = $this->concomitant->credit(
            $game,
            $battle,
            (string) $input['actor']['type'],
            (int) $input['actor']['id'],
            $spent,
            (int) $applied['performed']['sheetVersion'],
        );
        $applied['performed']['sheetVersion'] = $credited['sheetVersion'];
        if ($credited['summaries'] !== []) {
            $applied['concomitant'] = ['declared' => null, 'riders' => $credited['summaries']];
        }

        return $applied;
    }

    /**
     * Начальный расчёт шага.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $input Вход.
     * @param ProcessStep|null $step Шаг.
     * @param bool $descriptive Описательный шаг.
     *
     * @return array<string, mixed> Состояние.
     */
    private function quoteState(
        GameRecord $game,
        GameBattleRecord $battle,
        array $input,
        ?ProcessStep $step,
        bool $descriptive,
    ): array {
        $quoted = null;
        $priced = null;
        if ($descriptive) {
            $quoted = $this->ports->perform->quoteStep(
                $game,
                $input['actor']['type'],
                $input['actor']['id'],
                $step,
            );
            $priced = [
                'pending' => $battle->getPendingActionEffects(),
                'amounts' => $this->value->amountsOf($quoted['spends']),
            ];
        }

        return ['quoted' => $quoted, 'priced' => $priced, 'planned' => null, 'debt' => null];
    }

    /**
     * Описательный шаг процесса.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed>|null $process Процесс.
     * @param ProcessStep $step Шаг.
     * @param array<string, mixed> $state Состояние.
     * @param bool $paid Долг уже оплачен.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если шаг чужой.
     */
    private function descriptiveApply(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        ?array $process,
        ProcessStep $step,
        array $state,
        bool $paid,
    ): array {
        $spends = $paid ? $state['quoted']['spends'] : $state['planned']['spends'];
        $sheetVersion = $this->descriptiveSpend($game, $input, $state, $spends, $paid);
        $completion = $this->completeProcess(
            $game,
            $input,
            $battle,
            $process,
            $step,
            $battle->getPendingActionEffects(),
        );
        if ($completion['sheetVersion'] !== null) {
            $sheetVersion = $completion['sheetVersion'];
        }

        $stored = $this->outcome->store($input, $completion['pending'], null);

        return [
            'debt' => false,
            'pending' => $stored['pending'],
            'performed' => [
                'pending' => $stored['pending'],
                'sheetVersion' => $sheetVersion,
                'spent' => $this->value->spentOf($spends),
                'amounts' => $state['priced']['amounts'],
                'rolls' => [],
            ],
            'version' => $stored['version'],
            'reaction' => null,
        ];
    }

    /**
     * Списание описательного шага.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param array<string, mixed> $state Состояние.
     * @param array<int, mixed> $spends Траты.
     * @param bool $paid Долг уже оплачен.
     *
     * @return int Версия листа.
     *
     * @throws GameInvalidException Если списание чужое.
     */
    private function descriptiveSpend(
        GameRecord $game,
        array $input,
        array $state,
        array $spends,
        bool $paid,
    ): int {
        if ($paid) {
            return $input['expectedSheet'];
        }

        $this->ports->perform->assertSpends($game, $state['quoted']['document']['sheet'], $spends);

        return $this->ports->perform->spend(
            $game,
            $input['actor']['type'],
            $input['actor']['id'],
            $input['expectedSheet'],
            $spends,
        );
    }

    /**
     * Обычный шаг и подготовка.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param int $actorUserId Пользователь.
     * @param bool $viewAll Полный просмотр.
     * @param bool $followUp Нужна подготовка.
     * @param array<string, mixed>|null $process Процесс.
     * @param ProcessStep|null $step Шаг.
     * @param bool $paid Долг уже оплачен.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если действие отвергнуто.
     */
    private function performedApply(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        int $actorUserId,
        bool $viewAll,
        bool $followUp,
        ?array $process,
        ?ProcessStep $step,
        bool $paid,
    ): array {
        $reaction = $this->reaction($game, $input, $battle, $followUp);
        $before = $battle->getPendingActionEffects();
        $performed = $this->outcome->perform(
            $game,
            $input,
            $before,
            $actorUserId,
            $viewAll,
            false,
            $step,
            $paid,
        );
        if ($this->maneuver->isManeuver($game, $input['actionRuleCode'])) {
            $applied = $this->maneuver->apply($game, $input, $before);
            $performed['strikeManeuver'] = $applied;
            $performed['rolls'] = [...($performed['rolls'] ?? []), ...($applied['rolls'] ?? [])];
        }

        $performed = $this->completePerformed($game, $input, $battle, $process, $step, $performed);

        $result = $this->performedResult($input, $performed, $reaction);

        return $result;
    }

    /**
     * Завершает шаг процесса после исполнения.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed>|null $process Процесс.
     * @param ProcessStep|null $step Шаг.
     * @param array<string, mixed> $performed Итог сценария.
     *
     * @return array<string, mixed> Итог сценария.
     *
     * @throws GameInvalidException Если шаг чужой.
     */
    private function completePerformed(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        ?array $process,
        ?ProcessStep $step,
        array $performed,
    ): array {
        if (is_array($process) && $step !== null) {
            $completion = $this->completeProcess(
                $game,
                $input,
                $battle,
                $process,
                $step,
                $performed['pending'],
            );
            $performed['pending'] = $completion['pending'];
            if ($completion['sheetVersion'] !== null) {
                $performed['sheetVersion'] = $completion['sheetVersion'];
            }
        }

        return $performed;
    }

    /**
     * Итог исполненного действия.
     *
     * @param array<string, mixed> $input Вход.
     * @param array<string, mixed> $performed Итог сценария.
     * @param string|null $reaction Реакция.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws \Mifrial\Roleplay\Game\Exception\GameBattleConflictException Если версия другая.
     */
    private function performedResult(array $input, array $performed, ?string $reaction): array
    {
        $stored = $this->outcome->store($input, $performed['pending'], $reaction);

        return [
            'debt' => false,
            'pending' => $stored['pending'],
            'performed' => $performed,
            'version' => $stored['version'],
            'reaction' => $reaction,
        ];
    }

    /**
     * Реакция цели на подготовку.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param bool $followUp Нужна подготовка.
     *
     * @return string|null Реакция.
     */
    private function reaction(GameRecord $game, array $input, GameBattleRecord $battle, bool $followUp): ?string
    {
        if (!$followUp) {
            return null;
        }

        if (!$this->ports->perform->requiresPreviousAttack($game, $input['actionRuleCode'])) {
            return null;
        }

        return $this->ports->perform->followUpReaction(
            $game,
            $input['actionRuleCode'],
            $battle->getPendingActionEffects(),
            $input['actor']['type'],
            $input['actor']['id'],
            (string) $input['targetKey'],
        );
    }

    /**
     * Открывает и завершает шаг процесса.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $input Вход.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed>|null $process Процесс.
     * @param ProcessStep $step Шаг.
     * @param array<string, mixed> $pending Ожидание.
     *
     * @return array{pending: array<string, mixed>, sheetVersion: int|null} Ожидание и версия листа.
     *
     * @throws GameInvalidException Если шаг чужой.
     */
    private function completeProcess(
        GameRecord $game,
        array $input,
        GameBattleRecord $battle,
        ?array $process,
        ProcessStep $step,
        array $pending,
    ): array {
        $processId = $this->ports->processes->begin($battle, $input['actor'], $process);

        $completed = $this->ports->processes->complete(
            $game,
            $input['actor'],
            $processId,
            $step->getCode(),
            true,
            $pending,
        );

        return $completed;
    }
}
