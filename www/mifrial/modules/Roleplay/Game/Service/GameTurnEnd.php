<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Ход, поддержание и чат — одна причина изменения конца хода.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;

/**
 * Конец хода: Ожидание, тики, метки и передача хода.
 */
final class GameTurnEnd
{
    /**
     * Создаёт сценарий.
     *
     * @param GameTurnWait $wait Ожидание.
     * @param GameTurnEndSheet $sheet Тики и лист.
     * @param GameBattleRepository $battles Строки боя.
     * @param GameBattleMarks $marks Метки боя.
     * @param GameTurnCursor $cursor Курсор хода.
     * @param GameTurnAnnounce $announce Сообщения.
     * @param GameActiveSpellTurnStart $activeSpells Вопрос поддержания.
     * @param GameActiveEffectTick $activeEffects Тик длительных эффектов.
     * @param GameConcomitantActions $concomitant Сопутствующие действия.
     *
     * @return void
     */
    public function __construct(
        private readonly GameTurnWait $wait,
        private readonly GameTurnEndSheet $sheet,
        private readonly GameBattleRepository $battles,
        private readonly GameBattleMarks $marks,
        private readonly GameTurnCursor $cursor,
        private readonly GameTurnAnnounce $announce,
        private readonly GameActiveSpellTurnStart $activeSpells,
        private readonly GameActiveEffectTick $activeEffects,
        private readonly GameConcomitantActions $concomitant,
    ) {
    }

    /**
     * Закрывает ход текущего участника.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param int $expectedBattle Версия боя.
     * @param int $expectedSheet Версия листа текущего.
     * @param array{type: string, id: int} $current Текущий.
     * @param int $actorUserId Пользователь.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameBattleConflictException Если версия боя или листа другая.
     * @throws GameInvalidException Если удар открыт или карточки Ожидания нет.
     * @throws GameNotFoundException Если листа или боя нет.
     */
    public function end(
        GameRecord $game,
        GameBattleRecord $battle,
        int $expectedBattle,
        int $expectedSheet,
        array $current,
        int $actorUserId,
    ): array {
        $performed = $this->wait->perform($game, $battle, $current, $expectedSheet);
        $ticked = $this->sheet->apply(
            $game,
            $current,
            $battle->getConcentrationCycle(),
        );
        if ($performed['performed'] === true && $performed['spent'] > 0) {
            $credited = $this->concomitant->credit(
                $game,
                $battle,
                $current['type'],
                $current['id'],
                $performed['spent'],
                $ticked['sheetVersion'],
            );
            $ticked['sheetVersion'] = $credited['sheetVersion'];
            $refreshed = $this->battles->find($battle->getId());
            if ($refreshed !== null) {
                $battle = $refreshed;
            }
        }

        $recheck = $this->concomitant->recheck($game, $battle);
        $thread = GameCombatThread::buildTurn($battle->getId(), $battle->getRound(), $battle->getActiveIndex());
        $this->activeEffects->tick($game, $battle, $current, $actorUserId, $thread);
        $cursor = $this->cursor->advanced($battle);
        $saved = $this->persist($battle, $expectedBattle, $performed['pending'], $cursor, $ticked['cycle'], $current);
        $sustain = $this->activeSpells->prompts($game, $saved, $this->cursor->current($saved), $actorUserId);
        $result = [
            'battleId' => $battle->getId(),
            'version' => $saved->getStateVersion(),
            'sheetVersion' => $recheck['versions'][$current['type'] . ':' . $current['id']] ?? $ticked['sheetVersion'],
            'activeIndex' => $cursor['index'],
            'round' => $cursor['round'],
            'pendingActionEffects' => $performed['pending'],
            'sustain' => $sustain,
            'debt' => $this->debtOf($saved, $this->cursor->current($saved)),
        ];
        if ($performed['performed'] === true) {
            $this->announce->wait($game, $actorUserId, $current, $battle, $performed['waitCode'], $performed);
        }

        $this->announce->rolls($game, $ticked['rolls'], $thread);
        $this->announce->damage($game, $actorUserId, $current, $ticked['damage'], $thread);
        if ($ticked['died'] === true) {
            $this->announce->death($game, $current, $thread);
        }

        $this->announce->passed($game, $actorUserId, $battle, $result);

        return $result;
    }

    /**
     * Долг нового текущего или null.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array{type: string, id: int} $current Новый текущий.
     *
     * @return array{kind: string, actionRuleCode: string, remaining: int, total: int}|null Слот.
     */
    private function debtOf(GameBattleRecord $battle, array $current): ?array
    {
        $slot = $battle->getActionDebt()[$current['type'] . ':' . $current['id']] ?? null;
        if (!is_array($slot)) {
            return null;
        }

        return [
            'kind' => (new GameActionDebt())->kindOf($slot),
            'actionRuleCode' => is_string($slot['actionRuleCode'] ?? null) ? $slot['actionRuleCode'] : '',
            'remaining' => is_int($slot['remaining'] ?? null) ? $slot['remaining'] : 0,
            'total' => is_int($slot['total'] ?? null) ? $slot['total'] : 0,
        ];
    }

    /**
     * Пишет ожидание, курсор, цикл и метки одним CAS.
     *
     * @param GameBattleRecord $battle Бой.
     * @param int $expectedBattle Версия боя.
     * @param array<string, mixed> $pending Карта ожидания.
     * @param array{index: int, round: int} $cursor Курсор.
     * @param array<string, mixed> $cycle Цикл концентрации.
     * @param array{type: string, id: int} $current Текущий.
     *
     * @return GameBattleRecord Строка после записи.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameNotFoundException Если боя нет.
     * @throws GameInvalidException Если поле.
     */
    private function persist(
        GameBattleRecord $battle,
        int $expectedBattle,
        array $pending,
        array $cursor,
        array $cycle,
        array $current,
    ): GameBattleRecord {
        return $this->battles->replaceTracked(
            $battle->getId(),
            $expectedBattle,
            $pending,
            null,
            $cursor['index'],
            $cursor['round'],
            $cycle,
            $this->expiredMarks($battle, $current),
        );
    }

    /**
     * Метки после истечения хода или null, если их число не изменилось.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array{type: string, id: int} $current Текущий.
     *
     * @return array<int, array<string, mixed>>|null Метки или null.
     */
    private function expiredMarks(GameBattleRecord $battle, array $current): ?array
    {
        $before = $battle->getMarks();
        $after = $this->marks->expireTurn($before, $current);

        return count($after) === count($before) ? null : $after;
    }
}
