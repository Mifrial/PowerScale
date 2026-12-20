<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong
// Каст, выбор насыщения и отложенное состояние — одна причина изменения.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameActiveEffectRecord;
use Mifrial\Roleplay\Game\Dto\GameActiveSpellRecord;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Dto\GameSpellCastSaturationPlan;
use Mifrial\Roleplay\Game\Dto\GameSpellCastSaturationResult;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Серверная команда сотворения заклинания.
 */
final class GameSpellCast
{
    private readonly GameStrikeBattleLookup $lookup;

    /**
     * Создаёт команду каста.
     *
     * @param GameStrikeReady $ready Повтор, права и сессия.
     * @param GameReplayTransaction $replay Граница replay.
     * @param GameCommandRepository $commands Журнал команд.
     * @param GameStrikeAnnounce $announce Сигнал доставки.
     * @param GameStrikeRepositories $repos Репозитории боя.
     * @param GameStrikeAccess $access Права и состав боя.
     * @param GameActionPerform $perform Траты.
     * @param GameSpellCastFacts $facts Подготовка.
     * @param GameSpellSceneDistance $sceneDistance Дистанция по сцене.
     * @param GameSpellSceneBurst $sceneBurst Взрыв отклонения по сцене.
     * @param GameSpellSceneArea $sceneArea Площадь по сцене.
     * @param GameSpellTouchFacts $touchFacts Подготовка касания.
     * @param GameSpellCastCheck $check Сложность и бросок.
     * @param GameSpellCastDamage $damage Урон.
     * @param GameSpellCastWrite $write Запись.
     * @param GameSpellCastChat $chat Чат.
     * @param GameSpellCastView $view Ответ.
     * @param GameSpellCastSaturation $saturation Насыщение.
     * @param GameSpellCastNextCast $nextCast Хвост Сложности.
     * @param GameSpellCastPending $pending Отложенный каст.
     * @param GameStrikeSheetWrites $sheets Запись листа касания.
     * @param GameSpellDeviation $deviation Отклонение.
     * @param GameSpellDeviationBurst $burst Взрыв отклонения.
     * @param GameActiveSpellGuard $activeGuard Защита активного заклинания.
     * @param GameActiveSpellCreate $activeCreate Создание активного заклинания.
     * @param GameActiveSpellChat $activeChat Чат активного заклинания.
     * @param GameActiveSpellCharge $activeCharge Заряд поддержания.
     * @param GameActiveEffectCreate $activeEffectCreate Создание длительного эффекта.
     * @param GameActiveEffectChat $activeEffectChat Чат длительного эффекта.
     * @param GameSpellChainPending $chainPending Состояние цепи.
     * @param GameSpellChainDamage $chainDamage Урон прыжка цепи.
     * @param GameSpellChainHop $chainHop Правила прыжка.
     * @param GameConcomitantActions $concomitant Сопутствующие действия.
     * @param GameSpellMana $mana Мана.
     * @param GameSpellStability $stability Стабильность.
     * @param GameSpellDurationRules $durations Правила длительности.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeReady $ready,
        private readonly GameReplayTransaction $replay,
        private readonly GameCommandRepository $commands,
        private readonly GameStrikeAnnounce $announce,
        private readonly GameStrikeRepositories $repos,
        private readonly GameStrikeAccess $access,
        private readonly GameActionPerform $perform,
        private readonly GameSpellCastFacts $facts,
        private readonly GameSpellSceneDistance $sceneDistance,
        private readonly GameSpellSceneBurst $sceneBurst,
        private readonly GameSpellSceneArea $sceneArea,
        private readonly GameSpellTouchFacts $touchFacts,
        private readonly GameSpellCastCheck $check,
        private readonly GameSpellCastDamage $damage,
        private readonly GameSpellCastWrite $write,
        private readonly GameSpellCastChat $chat,
        private readonly GameSpellCastView $view,
        private readonly GameSpellCastSaturation $saturation,
        private readonly GameSpellCastNextCast $nextCast,
        private readonly GameSpellCastPending $pending,
        private readonly GameStrikeSheetWrites $sheets,
        private readonly GameSpellDeviation $deviation,
        private readonly GameSpellDeviationBurst $burst,
        private readonly GameActiveSpellGuard $activeGuard,
        private readonly GameActiveSpellCreate $activeCreate,
        private readonly GameActiveSpellChat $activeChat,
        private readonly GameActiveSpellCharge $activeCharge,
        private readonly GameActiveEffectCreate $activeEffectCreate,
        private readonly GameActiveEffectChat $activeEffectChat,
        private readonly GameSpellChainPending $chainPending,
        private readonly GameSpellChainDamage $chainDamage,
        private readonly GameSpellChainHop $chainHop,
        private readonly GameConcomitantActions $concomitant,
        private readonly GameSpellMana $mana = new GameSpellMana(),
        private readonly GameSpellStability $stability = new GameSpellStability(),
        private readonly GameSpellDurationRules $durations = new GameSpellDurationRules(),
    ) {
        $this->lookup = new GameStrikeBattleLookup($repos->battles);
    }

    /**
     * Выполняет однофазный каст без паузы.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Нормализованное тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    public function cast(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runCast($gameId, $actorUserId, $editAll, $viewAll, $body, false);
    }

    /**
     * Проверка сотворения с возможной паузой на выбор насыщения.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Нормализованное тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    public function check(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runCast($gameId, $actorUserId, $editAll, $viewAll, $body, true);
    }

    /**
     * Применяет выбранные шаги к отложенному касту.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело resolve.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    public function resolve(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runPhase($gameId, $actorUserId, $editAll, $viewAll, $body, false);
    }

    /**
     * Прерывает отложенный каст без трат.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело abort.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    public function abort(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runPhase($gameId, $actorUserId, $editAll, $viewAll, $body, true);
    }

    /**
     * Завершает оплаченный долгом каст по сохранённому объявлению.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param GameBattleRecord $battle Бой после доплаты.
     * @param int $sheetVersion Версия листа кастера после доплаты.
     * @param int $actorUserId Пользователь.
     * @param array<string, mixed> $payload Слот долга.
     *
     * @return array<string, mixed> Итог каста.
     *
     * @throws GameInvalidException Если объявление битое или каст отвергнут.
     * @throws GameNotFoundException Если заклинания или цели нет.
     * @throws GameBattleConflictException Если версия цели чужая.
     */
    public function resumePaid(
        GameRecord $game,
        int $sessionId,
        GameBattleRecord $battle,
        int $sheetVersion,
        int $actorUserId,
        array $payload,
    ): array {
        $body = is_array($payload['body'] ?? null) ? $payload['body'] : [];
        if ($body === []) {
            throw new GameInvalidException('Game spell cast debt is invalid');
        }

        $body['gameId'] = $game->getId();
        $body['battleId'] = $battle->getId();
        $body['expectedVersion'] = $battle->getStateVersion();
        $body['expectedSheetVersion'] = $sheetVersion;

        return $this->work($game, $sessionId, $actorUserId, $body, false, true, true);
    }

    /**
     * Прыжок цепи к следующей цели.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело прыжка.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    public function chain(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runChain($gameId, $actorUserId, $editAll, $viewAll, $body, false);
    }

    /**
     * Останавливает цепь без следующей цели.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело остановки.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя нет.
     * @throws GameBattleConflictException Если версия или ключ чужие.
     */
    public function chainStop(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
    ): array {
        return $this->runChain($gameId, $actorUserId, $editAll, $viewAll, $body, true);
    }

    /**
     * Однофазный каст или проверка с паузой.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Нормализованное тело.
     * @param bool $allowPause Разрешить паузу.
     *
     * @return array<string, mixed> Итог.
     */
    private function runCast(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
        bool $allowPause,
    ): array {
        return $this->execute(
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $body,
            is_array($body['actor'] ?? null) ? $body['actor'] : null,
            'Game spell cast is invalid',
            fn (GameRecord $game, int $sessionId): array => $this->work(
                $game,
                $sessionId,
                $actorUserId,
                $body,
                $editAll,
                $allowPause,
            ),
        );
    }

    /**
     * Фаза resolve или abort отложенного каста.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело.
     * @param bool $abort Прервать.
     *
     * @return array<string, mixed> Итог.
     */
    private function runPhase(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
        bool $abort,
    ): array {
        return $this->execute(
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $body,
            null,
            $abort ? 'Game spell abort is invalid' : 'Game spell resolve is invalid',
            fn (GameRecord $game, int $sessionId): array => $abort
                ? $this->abortWork($game, $sessionId, $actorUserId, $editAll, $body)
                : $this->resolveWork($game, $sessionId, $actorUserId, $editAll, $body),
        );
    }

    /**
     * Фаза прыжка или остановки цепи.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело.
     * @param bool $stop Остановить цепь.
     *
     * @return array<string, mixed> Итог.
     */
    private function runChain(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
        bool $stop,
    ): array {
        return $this->execute(
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $body,
            null,
            $stop ? 'Game spell chain stop is invalid' : 'Game spell chain is invalid',
            fn (GameRecord $game, int $sessionId): array => $stop
                ? $this->chainStopWork($game, $sessionId, $actorUserId, $editAll, $body)
                : $this->chainWork($game, $sessionId, $actorUserId, $editAll, $body),
        );
    }

    /**
     * Готовит повтор, права и транзакцию фазы каста.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param bool $viewAll Право видеть карточку.
     * @param array<string, mixed> $body Тело.
     * @param array<string, mixed>|null $actingEntity Кастер или null.
     * @param string $invalid Текст ошибки невалидного запроса.
     * @param callable(GameRecord, int): array<string, mixed> $work Работа фазы.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия, ключ или лист чужие.
     */
    private function execute(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        array $body,
        ?array $actingEntity,
        string $invalid,
        callable $work,
    ): array {
        $key = is_string($body['idempotencyKey'] ?? null) ? $body['idempotencyKey'] : '';
        $ready = $this->ready->check(
            $gameId,
            $actorUserId,
            $editAll,
            $viewAll,
            $key,
            $body,
            $actingEntity,
            'spell',
            $invalid,
        );
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $game = $ready['game'];
        $sessionId = $ready['sessionId'];
        $execution = $this->replay->execute(
            fn (): ?array => $this->commands->findByKey($gameId, 'spell', $key),
            fn (): int => $this->commands->reserve($gameId, $sessionId, 'spell', $key, $body),
            function (int $reservationId, array $result): void {
                $this->commands->complete($reservationId, $result);
            },
            fn (): array => $work($game, $sessionId),
            $body,
        );
        if (!$execution['replay']) {
            $this->announce->recorded($gameId, $key, 'spell');
        }

        return $execution['result'];
    }

    /**
     * Проверяет бой и решает, нужна ли пауза.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param array<string, mixed> $body Тело.
     * @param bool $editAll Право править чужое.
     * @param bool $allowPause Разрешить паузу.
     * @param bool $prepaid Каст уже оплачен долгом.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function work(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        array $body,
        bool $editAll,
        bool $allowPause,
        bool $prepaid = false,
    ): array {
        $battleId = is_int($body['battleId'] ?? null) ? $body['battleId'] : 0;
        $expected = is_int($body['expectedVersion'] ?? null) ? $body['expectedVersion'] : -1;
        $battle = $this->lookup->of($sessionId, $battleId, $expected);
        if ($this->repos->actions->findOpenAny($battleId) !== null) {
            throw new GameInvalidException('Game spell cast is blocked by an open action');
        }

        $actor = $this->sideOf($body['actor'] ?? null);
        $target = is_array($body['target'] ?? null) ? $this->sideOf($body['target']) : null;
        $roster = $target === null ? [] : [$target];
        if (is_array($body['targets'] ?? null)) {
            foreach ($body['targets'] as $row) {
                if (is_array($row)) {
                    $roster[] = $this->sideOf($row);
                }
            }
        }

        $this->access->assertRoster($battleId, $actor, $roster);

        if (!$prepaid) {
            $body = $this->sceneDistance->apply($game, $battle, $body);
        }

        $prepared = $this->facts->prepare($game, $body);
        if (!$prepaid) {
            $this->sceneArea->assertTargets(
                $game,
                $battle,
                $prepared,
                $this->access->isWriter($game, $actorUserId, $editAll),
            );
        }

        if ($prepared->chargeSpellId === null) {
            $this->activeGuard->assertSourceFree(
                $battle->getId(),
                $prepared->casterKind,
                $prepared->casterId,
                $prepared->sourceKey,
            );
        }

        if ($this->durations->isSustained($prepared->spell->getSpell()->getDuration())) {
            $this->activeGuard->assertCasterLimit(
                $battle->getId(),
                $prepared->casterKind,
                $prepared->casterId,
                $prepared->path->getActiveSpellLimit(),
            );
        }

        $actorKey = $prepared->casterKind . ':' . $prepared->casterId;
        if ($prepaid) {
            if ($prepared->target !== null) {
                $body['expectedTargetVersion'] = $prepared->target['version'];
            }
        } else {
            $opened = $this->castDebt($game, $actorUserId, $battle, $expected, $body, $prepared, $actorKey);
            if ($opened !== null) {
                return $opened;
            }

            $this->perform->assertSpends($game, $prepared->casterSheet, $prepared->spends);
        }

        $trainingDelta = $this->nextCast->peek($battle->getPendingActionEffects(), $actorKey, $prepared->spent);
        $check = $this->check->check($game, $prepared, $trainingDelta);
        $plan = $this->saturation->plan($prepared->saturationSource, $check);
        $deviation = $this->deviation->afterCheck($prepared, $check);
        $castId = is_string($body['idempotencyKey'] ?? null) ? $body['idempotencyKey'] : '';
        // В assisted-сцене цели взрыва считает сервер: пауза на выбор не нужна.
        $autoBurst = $deviation !== null
            && $this->deviation->needsPause($deviation)
            && $this->sceneBurst->isVerified($game, $battle);

        if ($allowPause && ($plan->hasChoice() || ($this->deviation->needsPause($deviation) && !$autoBurst))) {
            return $this->openPending(
                $actorUserId,
                $body,
                $castId,
                $prepared,
                $check,
                $trainingDelta,
                $battle,
                $plan,
                $deviation,
                $autoBurst,
                $prepaid,
            );
        }

        return $this->finish(
            $game,
            $actorUserId,
            $body,
            $castId,
            $prepared,
            $check,
            $battle,
            $plan,
            0,
            null,
            $deviation,
            $autoBurst,
            $prepaid,
        );
    }

    /**
     * Открывает долг ОД, если ресурса хода не хватает.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param GameBattleRecord $battle Бой.
     * @param int $expected Версия боя из запроса.
     * @param array<string, mixed> $body Тело.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param string $actorKey Ключ кастера.
     *
     * @return array<string, mixed>|null Итог долга или null, если хватает.
     *
     * @throws GameInvalidException Если долг открыт или траты не покрыты.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function castDebt(
        GameRecord $game,
        int $actorUserId,
        GameBattleRecord $battle,
        int $expected,
        array $body,
        GameSpellCastPrepared $prepared,
        string $actorKey,
    ): ?array {
        $debt = new GameActionDebt();
        $debt->assertFree($battle->getActionDebt(), $actorKey);
        $castId = is_string($body['idempotencyKey'] ?? null) ? $body['idempotencyKey'] : '';
        $planned = $debt->plan(
            $prepared->slice,
            $prepared->casterSheet,
            $prepared->spends,
            $debt->refillCode($prepared->slice),
            'spell',
            [
                'actionRuleCode' => $prepared->spellCode,
                'spellCode' => $prepared->spellCode,
                'castId' => $castId,
                'body' => $body,
            ],
        );
        if ($planned['open']) {
            return null;
        }

        $this->perform->assertSpends($game, $prepared->casterSheet, $planned['spends']);
        $sheetVersion = $this->perform->spend(
            $game,
            $prepared->casterKind,
            $prepared->casterId,
            $prepared->casterVersion,
            $planned['spends'],
        );
        $sheetVersion = $this->concomitant->credit(
            $game,
            $battle,
            $prepared->casterKind,
            $prepared->casterId,
            (new GameActionValue())->spentOf($planned['spends']),
            $sheetVersion,
        )['sheetVersion'];
        $debtMap = $battle->getActionDebt();
        $debtMap[$actorKey] = $planned['slot'];
        $saved = $this->repos->battles->replaceTracked($battle->getId(), $expected, null, $debtMap, null, null);
        $total = is_int($planned['slot']['total'] ?? null) ? $planned['slot']['total'] : 0;
        $remaining = is_int($planned['slot']['remaining'] ?? null) ? $planned['slot']['remaining'] : 0;
        $this->chat->pending($game, $actorUserId, $prepared, $battle, $total - $remaining, $remaining, $total);

        return [
            'kind' => 'spell',
            'debt' => true,
            'battleId' => $battle->getId(),
            'castId' => $castId,
            'spellCode' => $prepared->spellCode,
            'version' => $saved->getStateVersion(),
            'sheetVersion' => $sheetVersion,
            'total' => $total,
            'spent' => $total - $remaining,
            'remaining' => $remaining,
            'caster' => [
                'type' => $prepared->casterKind,
                'id' => $prepared->casterId,
                'sheetVersion' => $sheetVersion,
            ],
        ];
    }

    /**
     * Открывает действие и пишет отложенный каст.
     *
     * @param int $actorUserId Пользователь.
     * @param array<string, mixed> $body Тело.
     * @param string $castId Ключ каста.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $check Итог проверки.
     * @param int $trainingDelta Сдвиг Сложности.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastSaturationPlan $plan Выбор.
     * @param array<string, mixed>|null $deviation Отклонение.
     * @param bool $autoBurst Цели взрыва считает сцена.
     * @param bool $prepaid Каст уже оплачен долгом.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если действие или строка боя битые.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function openPending(
        int $actorUserId,
        array $body,
        string $castId,
        GameSpellCastPrepared $prepared,
        array $check,
        int $trainingDelta,
        GameBattleRecord $battle,
        GameSpellCastSaturationPlan $plan,
        ?array $deviation,
        bool $autoBurst = false,
        bool $prepaid = false,
    ): array {
        $actionId = $this->repos->actions->add([
            'kind' => 'spell',
            'battle_id' => $battle->getId(),
            'session_id' => $battle->getSessionId(),
            'attacker_kind' => $prepared->casterKind,
            'attacker_id' => $prepared->casterId,
            'action_rule_code' => $prepared->spellCode,
            'open' => true,
        ]);
        $pending = $this->pending->build(
            $castId,
            $actionId,
            $actorUserId,
            $prepared,
            $body,
            $check,
            $trainingDelta,
            null,
            false,
            null,
            GameCombatThread::buildSpellCast($battle, $castId),
            $plan,
            $deviation,
            $prepaid,
        );
        $saved = $this->repos->battles->beginSpellCast($battle->getId(), $battle->getStateVersion(), $pending);

        return $this->view->build(
            $prepared,
            $check,
            $this->emptyDamage(),
            [
                'casterVersion' => $prepared->casterVersion,
                'targetVersion' => $prepared->target === null ? null : $prepared->target['version'],
                'targetVersions' => $this->targetVersionsOf($prepared),
            ],
            'check',
            $castId,
            $plan,
            null,
            [],
            $this->deviationView($prepared, $deviation, $autoBurst),
        ) + [
            'kind' => 'spell',
            'battleId' => $battle->getId(),
            'version' => $saved->getStateVersion(),
        ];
    }

    /**
     * Применяет каст и пишет листы, хвосты и чат.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param array<string, mixed> $body Тело.
     * @param string $castId Ключ каста.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $check Итог проверки.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastSaturationPlan $plan Выбор.
     * @param int $steps Выбранные шаги.
     * @param array<string, mixed>|null $pendingCast Отложенный каст или null.
     * @param array<string, mixed>|null $deviation Отклонение или null.
     * @param bool $autoBurst Цели взрыва считает сцена.
     * @param bool $prepaid Каст уже оплачен долгом.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если шаги или лист битые.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function finish(
        GameRecord $game,
        int $actorUserId,
        array $body,
        string $castId,
        GameSpellCastPrepared $prepared,
        array $check,
        GameBattleRecord $battle,
        GameSpellCastSaturationPlan $plan,
        int $steps,
        ?array $pendingCast,
        ?array $deviation,
        bool $autoBurst = false,
        bool $prepaid = false,
    ): array {
        $saturation = $this->saturation->apply($plan, $steps);
        $areaDamages = $this->areaDamages($game, $prepared, $check['castOk'], null, $saturation->getPowerDelta());
        $damageForPower = $areaDamages[0] ?? $this->damage->apply(
            $game,
            $prepared,
            $check['castOk'],
            null,
            $saturation->getPowerDelta(),
        );
        $casterOperations = [
            ...$this->casterOperations($prepared, $deviation),
            ...$this->activeCharge->spendOperations($prepared),
            ...$this->mana->spendOperations($prepared),
        ];

        $versions = $this->write->write(
            $game,
            $prepared,
            $body,
            $damageForPower,
            $pendingCast === null ? null : (int) $pendingCast['casterVersion'],
            $casterOperations,
            $prepaid ? [] : null,
            $areaDamages,
        );
        if (!$prepaid) {
            $versions['casterVersion'] = $this->concomitant->credit(
                $game,
                $battle,
                $prepared->casterKind,
                $prepared->casterId,
                (new GameActionValue())->spentOf($prepared->spends),
                $versions['casterVersion'],
            )['sheetVersion'];
        }

        $activeSpell = $this->activeCreate->fromCast(
            $game,
            $prepared,
            $battle,
            $check['castOk'] === true,
            false,
            $versions['casterVersion'],
        );
        $activeEffect = null;
        $activeEffects = [];
        if ($prepared->targets !== []) {
            foreach ($prepared->targets as $areaTarget) {
                $row = $this->activeEffectCreate->fromCast(
                    $game,
                    $prepared,
                    $battle,
                    $check['castOk'] === true,
                    false,
                    ['type' => $areaTarget['type'], 'id' => $areaTarget['id']],
                );
                if ($row instanceof GameActiveEffectRecord) {
                    $activeEffects[] = $row;
                }
            }
        } else {
            $activeEffect = $this->activeEffectCreate->fromCast(
                $game,
                $prepared,
                $battle,
                $check['castOk'] === true,
                false,
                $prepared->damageTarget === null
                    ? null
                    : ['type' => $prepared->damageTarget['type'], 'id' => $prepared->damageTarget['id']],
            );
        }

        $burst = $this->applyBurst($game, $battle, $prepared, $deviation, $body, $castId, $autoBurst);

        [$pending, $rows] = $this->queueNext($prepared, $battle, $saturation);
        $chain = $this->chainOf(
            $castId,
            $prepared,
            $damageForPower,
            $this->threadOf($battle, $castId, $pendingCast),
            $saturation->getRemainingRating(),
        );
        $saved = $this->saveBattle($battle, $pending, $pendingCast, $chain);

        return $this->respond(
            $game,
            $actorUserId,
            $prepared,
            $battle,
            $check,
            $damageForPower,
            $versions,
            $castId,
            $saturation,
            $rows,
            $pendingCast === null,
            $pendingCast,
            $saved,
            $deviation,
            $burst['rows'],
            $autoBurst,
            $burst['sceneFx'],
            $plan,
            $activeSpell,
            $activeEffect,
            $chain,
            $areaDamages,
            $activeEffects,
        );
    }

    /**
     * Пишет чат и собирает ответ фазы.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Пользователь.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $check Проверка.
     * @param array<string, mixed> $damage Урон.
     * @param array{casterVersion: int, targetVersion: int|null, targetVersions?: array<string, int>} $versions Версии.
     * @param string $castId Ключ каста.
     * @param GameSpellCastSaturationResult $saturation Насыщение.
     * @param array<int, array<string, mixed>> $rows Хвосты.
     * @param bool $announce Писать ли объявление.
     * @param array<string, mixed>|null $pendingCast Отложенный каст.
     * @param GameBattleRecord $saved Бой после записи.
     * @param array<string, mixed>|null $deviation Отклонение.
     * @param list<array<string, mixed>> $burst Цели взрыва.
     * @param bool $autoBurst Цели взрыва считает сцена.
     * @param array<string, mixed>|null $burstFx Заказ сцене на взрыв.
     * @param GameSpellCastSaturationPlan|null $plan Выбор насыщения.
     * @param GameActiveSpellRecord|null $activeSpell Созданное волшебство.
     * @param GameActiveEffectRecord|null $activeEffect Созданный длительный эффект.
     * @param array<string, mixed>|null $chain Продолжение цепи.
     *
     * @return array<string, mixed> Итог.
     */
    private function respond(
        GameRecord $game,
        int $actorUserId,
        GameSpellCastPrepared $prepared,
        GameBattleRecord $battle,
        array $check,
        array $damage,
        array $versions,
        string $castId,
        GameSpellCastSaturationResult $saturation,
        array $rows,
        bool $announce,
        ?array $pendingCast,
        GameBattleRecord $saved,
        ?array $deviation = null,
        array $burst = [],
        bool $autoBurst = false,
        ?array $burstFx = null,
        ?GameSpellCastSaturationPlan $plan = null,
        ?GameActiveSpellRecord $activeSpell = null,
        ?GameActiveEffectRecord $activeEffect = null,
        ?array $chain = null,
        array $areaDamages = [],
        array $activeEffects = [],
    ): array {
        $this->chat->post(
            $game,
            $actorUserId,
            $prepared,
            $battle,
            $check,
            $damage,
            $announce,
            $this->threadOf($battle, $castId, $pendingCast),
            $saturation,
            $rows,
            $deviation,
            $areaDamages,
            $castId,
            $this->hitSceneFxOf($prepared, $check, $damage, $pendingCast, $castId),
        );
        if ($burst !== []) {
            $this->chat->postBurst(
                $game,
                $actorUserId,
                $prepared,
                $battle,
                $this->threadOf($battle, $castId, $pendingCast),
                $burst,
                $burstFx,
            );
        }

        if ($activeSpell instanceof GameActiveSpellRecord) {
            $thread = GameCombatThread::buildTurn($battle->getId(), $battle->getRound(), $battle->getActiveIndex());
            $defense = (new GameSpellEffect())->defenseValue($prepared->slice, $activeSpell, $prepared->casterSheet);
            $this->activeChat->createdAt($game, $actorUserId, $activeSpell, $thread, $defense);
            $versions['casterVersion'] = $this->activeCharge->grantOnCreate(
                $game,
                $actorUserId,
                $activeSpell,
                $prepared,
                $versions['casterVersion'],
                $thread,
            );
        }

        if ($activeEffect instanceof GameActiveEffectRecord) {
            $activeEffects[] = $activeEffect;
        }

        $thread = null;
        foreach ($activeEffects as $effectRow) {
            $thread ??= GameCombatThread::buildTurn($battle->getId(), $battle->getRound(), $battle->getActiveIndex());
            $this->activeEffectChat->appliedAt($game, $actorUserId, $effectRow, $thread);
        }

        $result = $this->view->build(
            $prepared,
            $check,
            $damage,
            $versions,
            'resolve',
            $castId,
            $plan,
            $saturation,
            $rows,
            $this->deviationView($prepared, $deviation, $autoBurst),
            $versions['targetVersions'] ?? [],
            $activeEffects,
        ) + [
            'kind' => 'spell',
            'battleId' => $battle->getId(),
            'version' => $saved->getStateVersion(),
            'burst' => $this->burstView($burst),
            'activeSpell' => $activeSpell === null ? null : (new GameActiveSpellView())->build(
                $activeSpell,
                $this->stability->value($prepared->spell, $activeSpell->getParameterValues(), $prepared->usedPower),
            ),
            'activeEffect' => $activeEffect === null ? null : (new GameActiveEffectView())->build($activeEffect),
            'chain' => $chain === null ? null : $this->chainPending->view($chain),
        ];
        // Взрыв отклонения — отдельное событие: на провале каста сцена играет
        // его вместо эффекта сотворения.
        if ($burstFx !== null) {
            $result['sceneEffect'] = $burstFx;
        }

        return $result;
    }

    /**
     * Эффект сцены на попадание касания.
     *
     * Касание объявляется до броска атаки, поэтому `on: hit` собирается только
     * после успешного попадания: при промахе сцена молчит.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $check Итог проверки.
     * @param array<string, mixed> $damage Урон.
     * @param array<string, mixed>|null $pendingCast Отложенный каст.
     * @param string $castKey Ключ каста.
     *
     * @return array<string, mixed>|null Заказ или null.
     */
    private function hitSceneFxOf(
        GameSpellCastPrepared $prepared,
        array $check,
        array $damage,
        ?array $pendingCast,
        string $castKey,
    ): ?array {
        if (($check['castOk'] ?? false) !== true || ($damage['milk'] ?? false) === true) {
            return null;
        }

        if (($pendingCast['touch'] ?? false) !== true) {
            return null;
        }

        $target = is_array($pendingCast['target'] ?? null) ? $pendingCast['target'] : null;
        if (
            $target === null
            || !is_string($target['type'] ?? null)
            || !is_int($target['id'] ?? null)
        ) {
            return null;
        }

        return GameSceneFx::hitPayload(
            $prepared,
            $castKey . ':hit',
            $target['type'] . ':' . $target['id'],
        );
    }

    /**
     * Текущие версии целей площади.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     *
     * @return array<string, int> type:id → версия.
     */
    private function targetVersionsOf(GameSpellCastPrepared $prepared): array
    {
        $versions = [];
        foreach ($prepared->targets as $target) {
            $versions[$target['type'] . ':' . $target['id']] = $target['version'];
        }

        return $versions;
    }

    /**
     * Урон по всем целям площади в порядке подготовки.
     *
     * @param GameRecord $game Игра.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param bool $castOk Проверка сотворения пройдена.
     * @param int|null $deliverySr Успех доставки касания.
     * @param int $powerDelta Прирост мощи насыщения.
     *
     * @return list<array<string, mixed>> Урон по целям; пусто у одиночного каста.
     *
     * @throws GameInvalidException Если лист или тип битые.
     */
    private function areaDamages(
        GameRecord $game,
        GameSpellCastPrepared $prepared,
        bool $castOk,
        ?int $deliverySr = null,
        int $powerDelta = 0,
    ): array {
        $rows = [];
        foreach ($prepared->targets as $target) {
            $rows[] = $this->damage->applyTo($game, $prepared, $target, $castOk, $deliverySr, $powerDelta);
        }

        return $rows;
    }

    /**
     * Операции листа кастера от отклонения.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed>|null $deviation Исход отклонения.
     *
     * @return list<array<string, mixed>> Операции.
     *
     * @throws GameInvalidException Если карточка отклонения битая.
     */
    private function casterOperations(GameSpellCastPrepared $prepared, ?array $deviation): array
    {
        if ($deviation === null) {
            return [];
        }

        $spec = $this->deviation->spec($prepared->slice, $prepared->path->getCastCheckCode());
        if ($spec === null) {
            return [];
        }

        return $this->deviation->operations(
            $spec,
            $prepared->casterSheet,
            $prepared->sourceKey,
            is_int($deviation['strength'] ?? null) ? $deviation['strength'] : 0,
        );
    }

    /**
     * Блок отклонения для ответа.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed>|null $deviation Исход отклонения.
     *
     * @return array<string, mixed>|null Блок или null.
     *
     * @throws GameInvalidException Если карточка отклонения битая.
     */
    private function deviationView(GameSpellCastPrepared $prepared, ?array $deviation, bool $autoBurst = false): ?array
    {
        return $this->deviation->view($prepared, $deviation, $autoBurst);
    }

    /**
     * Взрыв по целям сцены или запроса и записи листов.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed>|null $deviation Отклонение.
     * @param array<string, mixed> $body Тело.
     * @param string $castId Ключ каста.
     * @param bool $autoBurst Цели взрыва считает сцена.
     *
     * @return array{rows: list<array<string, mixed>>, sceneFx: array<string, mixed>|null} Строки и заказ сцене.
     *
     * @throws GameInvalidException Если цели или карточка битые.
     * @throws GameBattleConflictException Если лист цели уже другой.
     */
    private function applyBurst(
        GameRecord $game,
        GameBattleRecord $battle,
        GameSpellCastPrepared $prepared,
        ?array $deviation,
        array $body,
        string $castId,
        bool $autoBurst,
    ): array {
        if ($deviation === null || ($deviation['isDoubles'] ?? false) !== true) {
            return ['rows' => [], 'sceneFx' => null];
        }

        $spec = $this->deviation->spec($prepared->slice, $prepared->path->getCastCheckCode());
        $burst = $spec?->getBurst();
        if ($burst === null) {
            return ['rows' => [], 'sceneFx' => null];
        }

        $auto = $autoBurst ? $this->sceneBurst->resolve($game, $battle, $prepared) : null;
        if ($auto !== null) {
            $targets = $auto['targets'];
            $radius = $auto['radius'];
        } else {
            $body = $this->sceneDistance->applyBurst($game, $battle, $prepared, $body);
            $targets = $this->burstTargetsOf($body, $prepared, $battle);
            $radius = $this->sceneBurst->radiusUnits($game, $battle, $prepared);
        }

        $rows = $this->burst->plan($game, $prepared, $deviation, $burst, $targets);
        foreach ($rows as $index => $row) {
            if ($row['operations'] === []) {
                continue;
            }

            $target = $row['target'];
            $rows[$index]['version'] = $this->sheets->write(
                $game,
                $target['type'],
                $target['id'],
                $row['version'],
                $row['operations'],
            );
        }

        $sceneFx = $rows === []
            ? null
            : GameSceneFx::burstPayload(
                $burst->getVfx(),
                $prepared->casterKind . ':' . $prepared->casterId,
                $castId,
                $radius,
                $this->keysOfBurst($targets),
            );

        return ['rows' => $rows, 'sceneFx' => $sceneFx];
    }

    /**
     * Ключи целей взрыва.
     *
     * @param list<array{type: string, id: int, distanceIpari: int, distance: DimensionalNumber}> $targets Цели.
     *
     * @return list<string> Ключи `type:id`.
     */
    private function keysOfBurst(array $targets): array
    {
        $keys = [];
        foreach ($targets as $target) {
            $keys[] = $target['type'] . ':' . $target['id'];
        }

        return array_values(array_unique($keys));
    }

    /**
     * Цели взрыва: список из запроса плюс кастер с дистанцией 0.
     *
     * @param array<string, mixed> $body Тело.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param GameBattleRecord $battle Бой.
     *
     * @return list<array{type: string, id: int, distanceIpari: int, distance: DimensionalNumber}> Цели.
     *
     * @throws GameInvalidException Если цель или дистанция битые.
     * @throws GameNotFoundException Если цели нет в бою.
     */
    private function burstTargetsOf(array $body, GameSpellCastPrepared $prepared, GameBattleRecord $battle): array
    {
        $radius = new DimensionalNumber(
            $prepared->usedPower->getBase(),
            $prepared->usedPower->getSize(),
        );
        $raw = $body['burstTargets'] ?? null;
        if ($raw === null) {
            $raw = [];
        }

        if (!is_array($raw) || !array_is_list($raw)) {
            throw new GameInvalidException('Game spell burst targets are invalid');
        }

        $targets = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                throw new GameInvalidException('Game spell burst targets are invalid');
            }

            $type = $row['type'] ?? null;
            $id = $row['id'] ?? null;
            $distance = $row['distanceIpari'] ?? null;
            if (
                !in_array($type, ['character', 'npc'], true)
                || !is_int($id)
                || $id < 1
                || !is_int($distance)
                || $distance < 0
            ) {
                throw new GameInvalidException('Game spell burst targets are invalid');
            }

            $exact = $row['distance'] ?? null;
            $distanceValue = $exact instanceof DimensionalNumber
                ? $exact
                : new DimensionalNumber($distance, 0);
            if ($distanceValue->compare($radius) > 0) {
                throw new GameInvalidException('Game spell burst targets are invalid');
            }

            $targets[$type . ':' . $id] = [
                'type' => $type,
                'id' => $id,
                'distanceIpari' => $distance,
                'distance' => $distanceValue,
            ];
        }

        $casterKey = $prepared->casterKind . ':' . $prepared->casterId;
        $targets[$casterKey] = [
            'type' => $prepared->casterKind,
            'id' => $prepared->casterId,
            'distanceIpari' => 0,
            'distance' => new DimensionalNumber(0, 0),
        ];

        $others = [];
        foreach ($targets as $key => $target) {
            if ($key !== $casterKey) {
                $others[] = ['type' => $target['type'], 'id' => $target['id']];
            }
        }

        $this->access->assertRoster(
            $battle->getId(),
            ['type' => $prepared->casterKind, 'id' => $prepared->casterId],
            $others,
        );

        return array_values($targets);
    }

    /**
     * Цели взрыва для ответа.
     *
     * @param list<array<string, mixed>> $rows Строки.
     *
     * @return list<array<string, mixed>> Блок ответа.
     */
    private function burstView(array $rows): array
    {
        $view = [];
        foreach ($rows as $row) {
            $view[] = [
                'target' => $row['target'],
                'damage' => $this->pair($row['damage']),
                'injury' => $this->pair($row['injury']),
                'sheetVersion' => $row['version'],
            ];
        }

        return $view;
    }

    /**
     * Пара размерного числа для ответа.
     *
     * @param mixed $value Значение.
     *
     * @return array{base: int, size: int}|null Пара или null.
     */
    private function pair(mixed $value): ?array
    {
        if (!$value instanceof DimensionalNumber) {
            return null;
        }

        return ['base' => $value->getBase(), 'size' => $value->getSize()];
    }

    /**
     * Применяет отложенный каст.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $body Тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function resolveWork(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        bool $editAll,
        array $body,
    ): array {
        $battleId = is_int($body['battleId'] ?? null) ? $body['battleId'] : 0;
        $expected = is_int($body['expectedVersion'] ?? null) ? $body['expectedVersion'] : -1;
        [$battle, $pendingCast, $castId] = $this->loadPending($sessionId, $battleId, $expected, $body);

        $this->access->assertAttacker($game, $actorUserId, $editAll, $pendingCast['actor']);
        $prepared = $this->preparedOf($game, $battle, $pendingCast);
        $this->assertVersions($pendingCast, $prepared, $battle);
        $plan = $this->saturation->plan($prepared->saturationSource, $pendingCast['check']);
        $maxSteps = is_array($pendingCast['saturation'] ?? null)
            ? (int) ($pendingCast['saturation']['maxSteps'] ?? 0)
            : 0;
        if ($plan->getMaxSteps() !== $maxSteps) {
            throw new GameBattleConflictException($battle->getStateVersion());
        }

        $steps = is_int($body['saturationSteps'] ?? null) ? $body['saturationSteps'] : -1;
        $saturation = $this->saturation->apply($plan, $steps);
        $check = $pendingCast['check'];
        $check['castOk'] = (bool) ($check['castOk'] ?? false);
        $check['needsCheck'] = (bool) ($check['needsCheck'] ?? false);
        $deliverySr = is_int($pendingCast['deliverySr'] ?? null) ? $pendingCast['deliverySr'] : null;
        $areaDamages = $this->areaDamages($game, $prepared, $check['castOk'], $deliverySr, $saturation->getPowerDelta());
        $damage = $areaDamages[0] ?? $this->damage->apply(
            $game,
            $prepared,
            $check['castOk'],
            $deliverySr,
            $saturation->getPowerDelta(),
        );
        $castBody = $this->pending->bodyOf($pendingCast, $game->getId(), $battleId);
        $deviation = is_array($pendingCast['deviation'] ?? null) ? $pendingCast['deviation'] : null;
        $versions = $this->resolveWrite(
            $game,
            $prepared,
            $castBody,
            $damage,
            $pendingCast,
            $deviation,
            ($pendingCast['prepaid'] ?? false) === true,
            $areaDamages,
        );
        $deliverySr = is_int($pendingCast['deliverySr'] ?? null) ? $pendingCast['deliverySr'] : null;
        $activeSpell = $this->activeCreate->fromCast(
            $game,
            $prepared,
            $battle,
            $check['castOk'],
            $deliverySr !== null && $deliverySr <= 0,
            $versions['casterVersion'],
        );
        $effectTarget = $prepared->target === null
            ? null
            : ['type' => $prepared->target['type'], 'id' => $prepared->target['id']];
        if ($effectTarget === null && $prepared->damageTarget !== null) {
            $effectTarget = ['type' => $prepared->damageTarget['type'], 'id' => $prepared->damageTarget['id']];
        }
        // У касания эффект идёт на цель удара, даже если у заклинания есть своя цель.
        if (($pendingCast['touch'] ?? false) === true && is_array($pendingCast['target'] ?? null)) {
            $effectTarget = [
                'type' => (string) $pendingCast['target']['type'],
                'id' => (int) $pendingCast['target']['id'],
            ];
        }

        $activeEffect = null;
        $activeEffects = [];
        if ($prepared->targets !== []) {
            foreach ($prepared->targets as $areaTarget) {
                $row = $this->activeEffectCreate->fromCast(
                    $game,
                    $prepared,
                    $battle,
                    $check['castOk'],
                    $deliverySr !== null && $deliverySr <= 0,
                    ['type' => $areaTarget['type'], 'id' => $areaTarget['id']],
                );
                if ($row instanceof GameActiveEffectRecord) {
                    $activeEffects[] = $row;
                }
            }
        } else {
            $activeEffect = $this->activeEffectCreate->fromCast(
                $game,
                $prepared,
                $battle,
                $check['castOk'],
                $deliverySr !== null && $deliverySr <= 0,
                $effectTarget,
            );
        }

        // Сцена сама считает цели взрыва, если она проверяемая; клиент в этом
        // случае список не присылает.
        $autoBurst = $deviation !== null
            && $this->deviation->needsPause($deviation)
            && $this->sceneBurst->isVerified($game, $battle);
        $burst = $this->applyBurst($game, $battle, $prepared, $deviation, $body, $castId, $autoBurst);
        [$pending, $rows] = $this->queueNext($prepared, $battle, $saturation);
        $chain = $this->chainOf(
            $castId,
            $prepared,
            $damage,
            $this->threadOf($battle, $castId, $pendingCast),
            $saturation->getRemainingRating(),
        );
        $saved = $chain === null
            ? $this->repos->battles->finishSpellCast($battleId, $expected, $pending)
            : $this->repos->battles->replacePending($battleId, $expected, $pending, null, $chain);
        $this->repos->actions->close($pendingCast['actionId']);
        return $this->respond(
            $game,
            $actorUserId,
            $prepared,
            $battle,
            $check,
            $damage,
            $versions,
            $castId,
            $saturation,
            $rows,
            true,
            $pendingCast,
            $saved,
            $deviation,
            $burst['rows'],
            $autoBurst,
            $burst['sceneFx'],
            $plan,
            $activeSpell,
            $activeEffect,
            $chain,
            $areaDamages,
            $activeEffects,
        );
    }

    /**
     * Прерывает отложенный каст.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $body Тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если запрос или домен отвергнуты.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function abortWork(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        bool $editAll,
        array $body,
    ): array {
        $battleId = is_int($body['battleId'] ?? null) ? $body['battleId'] : 0;
        $expected = is_int($body['expectedVersion'] ?? null) ? $body['expectedVersion'] : -1;
        $battle = $this->repos->battles->find($battleId);
        if ($battle === null || $battle->getSessionId() !== $sessionId) {
            throw new GameNotFoundException('Game spell battle was not found');
        }

        $pendingCast = $this->pending->from($battle->getPendingSpellCast());
        $castId = is_string($body['castId'] ?? null) ? $body['castId'] : '';
        if ($castId === '' || $pendingCast['castId'] !== $castId) {
            throw new GameInvalidException('Game spell pending cast is unknown');
        }

        $current = $battle->getStateVersion();
        if (!$this->access->isWriter($game, $actorUserId, $editAll)) {
            $this->access->assertAttacker($game, $actorUserId, $editAll, $pendingCast['actor']);
            if ($current === $expected && !$this->hasStaleSheet($game, $pendingCast)) {
                throw new GameInvalidException('Game spell cast is not stale');
            }
        }

        $saved = $this->repos->battles->clearSpellCast($battleId, $current);
        $this->repos->actions->close($pendingCast['actionId']);

        return [
            'kind' => 'spell',
            'phase' => 'abort',
            'battleId' => $battleId,
            'castId' => $castId,
            'version' => $saved->getStateVersion(),
        ];
    }

    /**
     * Применяет прыжок цепи и обновляет её состояние.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $body Тело прыжка.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если цель или состояние цепи битые.
     * @throws GameNotFoundException Если боя или цели нет.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function chainWork(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        bool $editAll,
        array $body,
    ): array {
        $battleId = is_int($body['battleId'] ?? null) ? $body['battleId'] : 0;
        $expected = is_int($body['expectedVersion'] ?? null) ? $body['expectedVersion'] : -1;
        $battle = $this->lookup->of($sessionId, $battleId, $expected);
        $chain = $this->chainPending->from($battle->getPendingSpellCast());
        $castId = is_string($body['castId'] ?? null) ? $body['castId'] : '';
        if ($castId === '' || $chain['castId'] !== $castId) {
            throw new GameInvalidException('Game spell chain is unknown');
        }

        $actor = $this->chainActor($chain);
        $this->access->assertAttacker($game, $actorUserId, $editAll, $actor);
        $target = is_array($body['chainTarget'] ?? null) ? $body['chainTarget'] : null;
        if ($target === null) {
            throw new GameInvalidException('Game spell chain target is missing');
        }

        $this->access->assertRoster(
            $battleId,
            $actor,
            [['type' => $target['type'], 'id' => $target['id']]],
        );
        $key = $target['type'] . ':' . $target['id'];
        if (!$this->chainHop->canHit($this->chainPending->chainSpec($chain), $key, (string) $chain['lastKey'])) {
            throw new GameInvalidException('Game spell chain target is invalid');
        }

        $target = $this->sceneDistance->applyChain($game, $battle, $chain, $target);
        // Источник дуги и номер прыжка фиксируем до записи: advance сдвигает
        // lastKey на новую цель.
        $fromKey = (string) $chain['lastKey'];
        $hopNumber = (int) ($chain['hops'] ?? 0) + 1;
        $hop = $this->chainDamage->hop($game, $chain, $target);
        $row = $hop['row'];
        $broken = $row === null || $this->chainBroke($row);
        if (!$broken) {
            $row = $this->writeHop($game, $target, $row);
            $chain = $this->chainPending->advance($chain, $row['damage'], $key, $hop['rating']);
        }

        // Попадание есть — играем дугу; избежавшая сопротивлением цель листа не
        // получает, поэтому и эффекта у неё нет.
        $sceneFx = $row === null
            ? null
            : GameSceneFx::hopPayload($chain, $key, $fromKey, $castId . ':hop:' . $hopNumber);

        $next = $broken ? null : $this->chainNext($chain);
        $this->chat->postChain(
            $game,
            $actorUserId,
            $battle,
            $chain,
            $row,
            $broken,
            $hop['avoided'],
            $hop['spend'],
            $hop['rating'],
            ['type' => $target['type'], 'id' => $target['id']],
            $sceneFx,
        );
        $saved = $next === null
            ? $this->repos->battles->finishSpellCast($battleId, $expected, $battle->getPendingActionEffects())
            : $this->repos->battles->replacePending(
                $battleId,
                $expected,
                $battle->getPendingActionEffects(),
                null,
                $next,
            );

        return [
            'kind' => 'spell',
            'phase' => 'chain',
            'battleId' => $battleId,
            'castId' => $castId,
            'version' => $saved->getStateVersion(),
            'broke' => $broken,
            'avoided' => $hop['avoided'],
            'rating' => $hop['rating'],
            'spentRating' => $hop['spend'],
            'hop' => $row === null ? null : $this->hopView($row),
            'chain' => $next === null ? null : $this->chainPending->view($next),
            'sceneEffect' => $sceneFx,
        ];
    }

    /**
     * Снимает продолжение цепи.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $body Тело остановки.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если состояние цепи битое.
     * @throws GameNotFoundException Если боя нет.
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function chainStopWork(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        bool $editAll,
        array $body,
    ): array {
        $battleId = is_int($body['battleId'] ?? null) ? $body['battleId'] : 0;
        $expected = is_int($body['expectedVersion'] ?? null) ? $body['expectedVersion'] : -1;
        $battle = $this->lookup->of($sessionId, $battleId, $expected);
        $chain = $this->chainPending->from($battle->getPendingSpellCast());
        $castId = is_string($body['castId'] ?? null) ? $body['castId'] : '';
        if ($castId === '' || $chain['castId'] !== $castId) {
            throw new GameInvalidException('Game spell chain is unknown');
        }

        $this->access->assertAttacker($game, $actorUserId, $editAll, $this->chainActor($chain));
        $saved = $this->repos->battles->clearSpellCast($battleId, $expected);

        return [
            'kind' => 'spell',
            'phase' => 'chainStop',
            'battleId' => $battleId,
            'castId' => $castId,
            'version' => $saved->getStateVersion(),
        ];
    }

    /**
     * Продолжение цепи после попадания.
     *
     * @param string $castId Ключ каста.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $damage Итог урона.
     * @param array<string, mixed> $thread Нить чата.
     * @param int $rating Остаток успеха каста после насыщения.
     *
     * @return array<string, mixed>|null Продолжение или null.
     */
    private function chainOf(
        string $castId,
        GameSpellCastPrepared $prepared,
        array $damage,
        array $thread,
        int $rating,
    ): ?array {
        $ruleCode = $prepared->upgrades->getChainRuleCode();

        return $ruleCode === null
            ? null
            : $this->chainPending->build($castId, $prepared, $damage, $ruleCode, $thread, $rating);
    }

    /**
     * Кастер цепи в форме состава.
     *
     * @param array<string, mixed> $chain Состояние цепи.
     *
     * @return array{type: string, id: int} Кастер.
     *
     * @throws GameInvalidException Если кастер битый.
     */
    private function chainActor(array $chain): array
    {
        $actor = is_array($chain['actor'] ?? null) ? $chain['actor'] : [];
        $type = $actor['type'] ?? null;
        $id = $actor['id'] ?? null;
        if (!is_string($type) || $type === '' || !is_int($id)) {
            throw new GameInvalidException('Game spell chain actor is invalid');
        }

        return ['type' => $type, 'id' => $id];
    }

    /**
     * Попадание прыжка не нанесло повреждений.
     *
     * @param array<string, mixed> $row Строка прыжка.
     *
     * @return bool true, если цепь обрывается.
     */
    private function chainBroke(array $row): bool
    {
        $injury = $row['injury'] ?? null;

        return !$injury instanceof DimensionalNumber || $injury->toInteger() <= 0;
    }

    /**
     * Цепь может продолжиться со следующей целью.
     *
     * @param array<string, mixed> $chain Состояние цепи.
     *
     * @return array<string, mixed>|null Продолжение или null.
     */
    private function chainNext(array $chain): ?array
    {
        $amount = $this->chainHop->nextAmount(
            $this->chainPending->chainSpec($chain),
            $this->chainPending->damageSpec($chain),
            $this->chainPending->amount($chain),
            new DimensionalNumber(0, 0),
        );

        return $amount === null ? null : $chain;
    }

    /**
     * Пишет операции листа поражённой цели.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int, distanceIpari: int} $target Цель.
     * @param array<string, mixed> $row Строка прыжка.
     *
     * @return array<string, mixed> Строка с версией листа.
     */
    private function writeHop(GameRecord $game, array $target, array $row): array
    {
        if ($row['operations'] === []) {
            return $row;
        }

        $row['version'] = $this->sheets->write(
            $game,
            $target['type'],
            $target['id'],
            $row['version'],
            $row['operations'],
        );

        return $row;
    }

    /**
     * Блок прыжка для ответа.
     *
     * @param array<string, mixed> $row Строка прыжка.
     *
     * @return array<string, mixed> Блок.
     */
    private function hopView(array $row): array
    {
        return [
            'target' => $row['target'],
            'damage' => $this->pair($row['damage']),
            'injury' => $this->pair($row['injury']),
            'sheetVersion' => $row['version'],
        ];
    }

    /**
     * Лист кастера или цели изменился с момента проверки.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $pendingCast Отложенный каст.
     *
     * @return bool true, если лист устарел.
     */
    private function hasStaleSheet(GameRecord $game, array $pendingCast): bool
    {
        $actor = $pendingCast['actor'];
        if ($this->facts->actualVersion($game, $actor['type'], $actor['id']) !== (int) $pendingCast['casterVersion']) {
            return true;
        }

        $target = is_array($pendingCast['target'] ?? null) ? $pendingCast['target'] : null;
        if ($target === null) {
            return false;
        }

        return $this->facts->actualVersion($game, $target['type'], $target['id'])
            !== (int) ($target['version'] ?? -1);
    }

    /**
     * Бой и отложенный каст по телу фазы.
     *
     * @param int $sessionId Сессия.
     * @param int $battleId Бой.
     * @param int $expected Ожидаемая версия.
     * @param array<string, mixed> $body Тело.
     *
     * @return array{0: GameBattleRecord, 1: array<string, mixed>, 2: string} Бой, каст и ключ.
     *
     * @throws GameInvalidException Если каст не совпал.
     * @throws GameNotFoundException Если боя нет.
     * @throws GameBattleConflictException Если версия чужая.
     */
    private function loadPending(
        int $sessionId,
        int $battleId,
        int $expected,
        array $body,
    ): array {
        $battle = $this->lookup->of($sessionId, $battleId, $expected);
        $pendingCast = $this->pending->from($battle->getPendingSpellCast());
        $castId = is_string($body['castId'] ?? null) ? $body['castId'] : '';
        if ($castId === '' || $pendingCast['castId'] !== $castId) {
            throw new GameInvalidException('Game spell pending cast is unknown');
        }

        return [$battle, $pendingCast, $castId];
    }

    /**
     * Подготовка отложенного каста.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $pendingCast Отложенный каст.
     *
     * @return GameSpellCastPrepared Подготовка.
     *
     * @throws GameInvalidException Если заклинание или цель битые.
     */
    private function preparedOf(GameRecord $game, GameBattleRecord $battle, array $pendingCast): GameSpellCastPrepared
    {
        if (($pendingCast['touch'] ?? false) === true) {
            $target = is_array($pendingCast['target'] ?? null) ? $pendingCast['target'] : null;
            $defender = $target === null
                ? []
                : ['type' => $target['type'] ?? '', 'id' => $target['id'] ?? 0];
            if ($defender === []) {
                throw new GameInvalidException('Game spell touch target is missing');
            }

            return $this->touchFacts->prepared(
                $game,
                ['attacker' => $pendingCast['actor'], 'defender' => $defender],
                $pendingCast['body'],
                $battle,
            );
        }

        return $this->facts->prepare(
            $game,
            $this->pending->bodyOf($pendingCast, $game->getId(), $battle->getId()),
        );
    }

    /**
     * Сверяет сохранённые версии с текущими.
     *
     * @param array<string, mixed> $pendingCast Отложенный каст.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param GameBattleRecord $battle Бой.
     *
     * @return void
     *
     * @throws GameBattleConflictException Если версия изменилась.
     */
    private function assertVersions(
        array $pendingCast,
        GameSpellCastPrepared $prepared,
        GameBattleRecord $battle,
    ): void {
        if ($prepared->casterVersion !== (int) ($pendingCast['casterVersion'] ?? -1)) {
            throw new GameBattleConflictException($battle->getStateVersion());
        }

        $target = is_array($pendingCast['target'] ?? null) ? $pendingCast['target'] : null;
        $current = $prepared->damageTarget ?? $prepared->target;
        if ($target === null) {
            return;
        }

        if ($current === null || (int) ($target['version'] ?? -1) !== $current['version']) {
            throw new GameBattleConflictException($battle->getStateVersion());
        }
    }

    /**
     * Пишет листы для resolve.
     *
     * @param GameRecord $game Игра.
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param array<string, mixed> $body Тело.
     * @param array<string, mixed> $damage Урон.
     * @param array<string, mixed> $pendingCast Отложенный каст.
     * @param array<string, mixed>|null $deviation Отклонение.
     * @param list<array<string, mixed>> $areaDamages Урон по целям площади.
     *
     * @return array{casterVersion: int, targetVersion: int|null, targetVersions: array<string, int>} Версии.
     *
     * @throws GameInvalidException Если лист битый.
     */
    private function resolveWrite(
        GameRecord $game,
        GameSpellCastPrepared $prepared,
        array $body,
        array $damage,
        array $pendingCast,
        ?array $deviation = null,
        bool $prepaid = false,
        array $areaDamages = [],
    ): array {
        $casterOperations = [
            ...$this->casterOperations($prepared, $deviation),
            ...$this->activeCharge->spendOperations($prepared),
            ...$this->mana->spendOperations($prepared),
        ];

        if (($pendingCast['touch'] ?? false) !== true) {
            $body['expectedTargetVersion'] = is_array($pendingCast['target'] ?? null)
                ? (int) ($pendingCast['target']['version'] ?? 0)
                : null;

            return $this->write->write(
                $game,
                $prepared,
                $body,
                $damage,
                (int) $pendingCast['casterVersion'],
                $casterOperations,
                $prepaid ? [] : null,
                $areaDamages,
            );
        }

        $casterVersion = (int) $pendingCast['casterVersion'];
        if ($casterOperations !== []) {
            $casterVersion = $this->sheets->write(
                $game,
                $prepared->casterKind,
                $prepared->casterId,
                $casterVersion,
                $casterOperations,
            );
        }

        $target = $prepared->damageTarget;
        if ($target === null) {
            return ['casterVersion' => $casterVersion, 'targetVersion' => null, 'targetVersions' => []];
        }

        $expected = (int) ($pendingCast['target']['version'] ?? 0);
        $version = $damage['operations'] === []
            ? $expected
            : $this->sheets->write(
                $game,
                $target['type'],
                $target['id'],
                $expected,
                $damage['operations'],
                $target,
            );

        return ['casterVersion' => $casterVersion, 'targetVersion' => $version, 'targetVersions' => []];
    }

    /**
     * Снимает старый хвост и ставит новый.
     *
     * @param GameSpellCastPrepared $prepared Подготовка.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastSaturationResult $saturation Итог насыщения.
     *
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} Ожидание и строки.
     */
    private function queueNext(
        GameSpellCastPrepared $prepared,
        GameBattleRecord $battle,
        GameSpellCastSaturationResult $saturation,
    ): array {
        $actorKey = $prepared->casterKind . ':' . $prepared->casterId;
        $pending = $this->nextCast->consume($battle->getPendingActionEffects(), $actorKey);
        $pending = $this->nextCast->queue(
            $pending,
            $actorKey,
            $prepared->nextCastSources,
            $prepared->spent,
            $saturation->getRemainingRating(),
        );

        return [$pending, $this->nextCast->rows($pending, $actorKey)];
    }

    /**
     * Пишет ожидание и отложенный каст.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $pending Ожидание.
     * @param array<string, mixed>|null $pendingCast Отложенный каст.
     * @param array<string, mixed>|null $chain Продолжение цепи.
     *
     * @return GameBattleRecord Бой после записи.
     *
     * @throws GameBattleConflictException Если версия боя чужая.
     */
    private function saveBattle(
        GameBattleRecord $battle,
        array $pending,
        ?array $pendingCast,
        ?array $chain = null,
    ): GameBattleRecord {
        if ($chain !== null) {
            return $this->repos->battles->replacePending(
                $battle->getId(),
                $battle->getStateVersion(),
                $pending,
                null,
                $chain,
            );
        }

        if ($pendingCast !== null) {
            return $this->repos->battles->finishSpellCast(
                $battle->getId(),
                $battle->getStateVersion(),
                $pending,
            );
        }

        if ($pending === $battle->getPendingActionEffects()) {
            return $battle;
        }

        return $this->repos->battles->replacePending(
            $battle->getId(),
            $battle->getStateVersion(),
            $pending,
        );
    }

    /**
     * Нить чата каста.
     *
     * @param GameBattleRecord $battle Бой.
     * @param string $castId Ключ каста.
     * @param array<string, mixed>|null $pendingCast Отложенный каст.
     *
     * @return array{id: string, parentId: string, kind: string} Нить.
     */
    private function threadOf(GameBattleRecord $battle, string $castId, ?array $pendingCast): array
    {
        $thread = is_array($pendingCast['thread'] ?? null) ? $pendingCast['thread'] : null;

        return $thread ?? GameCombatThread::buildSpellCast($battle, $castId);
    }

    /**
     * Пустой урон для фазы check.
     *
     * @return array{
     *     spellSr: int|null,
     *     spellDamage: null,
     *     injury: null,
     *     operations: list<array<string, mixed>>,
     *     consequence: array<string, mixed>
     * } Пустой урон.
     */
    private function emptyDamage(): array
    {
        return [
            'spellSr' => null,
            'spellDamage' => null,
            'injury' => null,
            'operations' => [],
            'consequence' => [],
        ];
    }

    /**
     * Сторона тела команды.
     *
     * @param mixed $value Значение.
     *
     * @return array{type: string, id: int} Сторона.
     *
     * @throws GameInvalidException Если сторона битая.
     */
    private function sideOf(mixed $value): array
    {
        $type = is_array($value) ? ($value['type'] ?? null) : null;
        $id = is_array($value) ? ($value['id'] ?? null) : null;
        if (($type !== 'character' && $type !== 'npc') || !is_int($id)) {
            throw new GameInvalidException('Game spell side is invalid');
        }

        return ['type' => $type, 'id' => $id];
    }
}
