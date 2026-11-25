<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong -- три команды делят CAS, ключ и транзакцию.
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh -- та же причина.

namespace Mifrial\Roleplay\Game\Service;

use JsonException;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\ResourceSpend;
use Mifrial\Roleplay\Character\Dto\ScalarResourceValue;
use Mifrial\Roleplay\Character\Exception\CharacterConflictException;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterActualMutations;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameCheckThrowOverride;
use Mifrial\Roleplay\Game\Dto\GameProcessRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGameChecks;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameCheckRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;

/**
 * Соло и pairwise. Бросок считает порт, лист — только непустой список операций.
 */
final class GameChecks implements IGameChecks
{
    private const VIEW_KEYS = [
        'label',
        'actorKey',
        'faces',
        'adjustedRolls',
        'successes',
        'droppedRolls',
        'dieFaces',
        'advantages',
        'min_success_size',
        'masteryAdjustments',
        'efficiencyAdjustments',
        'efficiency',
        'poolSize',
        'process_bonus',
    ];

    private readonly ISmartTableGateway $smartTableGateway;

    private readonly IGames $games;

    private readonly GameCardAccess $cardAccess;

    private readonly IGameProcesses $processes;

    private readonly ICharacterActualMutations $mutations;

    private readonly GameCheckChat $chat;

    private readonly GameConcentration $concentration;

    private readonly GameConcentrationCycle $concentrationCycle;

    private readonly GameDeliverySignal $delivery;

    private readonly GameSessionRepository $sessions;

    private readonly GameCommandRepository $commands;

    private readonly GameCheckRepository $checks;

    private readonly GameNpcRepository $npcs;

    private readonly GameMemberRepository $members;

    private readonly GameBattleRepository $battles;

    private readonly GameSessionRoster $roster;

    private readonly GameProcessRepository $processRows;

    private readonly GameStrikeAccess $access;

    private readonly GameStrikeSheetWrites $sheetWrites;

    /**
     * Создаёт сценарий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     * @param GameCheckScope $scope Игра и процессы.
     * @param GameCheckRoll $roll Расчёт.
     * @param GameCheckWrite $write Запись, чат и доставка.
     * @param GameNpcSheetRefresh $refresh Свежий лист NPC.
     *
     * @return void
     */
    public function __construct(
        ISmartTableGateway $smartTableGateway,
        GameCheckScope $scope,
        private readonly GameCheckRoll $roll,
        GameCheckWrite $write,
        private readonly GameNpcSheetRefresh $refresh,
    ) {
        $this->smartTableGateway = $smartTableGateway;
        $this->games = $scope->games;
        $this->cardAccess = $scope->cardAccess;
        $this->processes = $scope->processes;
        $this->mutations = $write->mutations;
        $this->chat = $write->chat;
        $this->concentration = $write->concentration;
        $this->concentrationCycle = $write->concentrationCycle;
        $this->delivery = $write->delivery;
        $this->sessions = new GameSessionRepository($smartTableGateway);
        $this->commands = new GameCommandRepository($smartTableGateway);
        $this->checks = new GameCheckRepository($smartTableGateway);
        $this->npcs = new GameNpcRepository($smartTableGateway);
        $this->members = new GameMemberRepository($smartTableGateway);
        $this->battles = new GameBattleRepository($smartTableGateway);
        $this->roster = new GameSessionRoster($this->sessions, $this->battles);
        $this->processRows = new GameProcessRepository($smartTableGateway);
        $this->access = $this->buildAccess($smartTableGateway);
        $this->sheetWrites = new GameStrikeSheetWrites($this->mutations, $this->npcs);
    }

    /**
     * Считает соло и закрывает process.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param bool $viewAll Ключ.
     * @param int|null $battleId Бой или null.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param array $check Решение.
     *
     * @return array<string, mixed> Итог.
     */
    public function declareCheck(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $check,
    ): array {
        $choice = $this->choice($check, false);
        $ready = $this->ready($gameId, $actorUserId, $viewAll, $idempotencyKey, [
            'battleId' => $battleId,
            'check' => $choice,
            'expectedSheetVersion' => $expectedSheetVersion,
        ]);
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $this->assertSide($ready['game'], $actorUserId, $editAll, $choice['participant']);
        $this->roll->specs->assertRule(
            $ready['game']->getSpaceId(),
            $ready['game']->getRulesRevision(),
            $choice['ruleCode'],
            'solo',
            $choice['asked'],
        );
        $sheet = $this->sheet(
            $ready['game']->getId(),
            $choice['participant']['type'],
            $choice['participant']['id'],
            $expectedSheetVersion,
        );
        $result = $this->commitSolo(
            $ready['game'],
            $battleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $sheet,
            $actorUserId,
        );
        $this->announce($ready['game']->getId(), $idempotencyKey);

        return $result;
    }

    /**
     * Открывает предложение без броска.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param bool $viewAll Ключ.
     * @param int|null $battleId Бой или null.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param array $proposal Решение.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если игры или цели нет.
     * @throws GameInvalidException Если карточка или окно чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    public function proposeCheck(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $proposal,
    ): array {
        $choice = $this->choice($proposal, true);
        $ready = $this->proposalReady(
            $gameId,
            $actorUserId,
            $viewAll,
            $battleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
        );
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $checkBattleId = $this->prepareProposal(
            $ready['game'],
            $battleId,
            $choice,
            $expectedSheetVersion,
            $actorUserId,
            $editAll,
        );

        return $this->proposeCommit(
            $ready['game'],
            $battleId,
            $checkBattleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $actorUserId,
        );
    }

    /**
     * Принимает или отклоняет предложение.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param bool $viewAll Ключ.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param array $answer Решение.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или сторона чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    public function answerCheck(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $answer,
    ): array {
        $decision = $this->decision($answer);
        $ready = $this->ready($gameId, $actorUserId, $viewAll, $idempotencyKey, [
            'processId' => $processId, 'answer' => $decision, 'proposal' => $answer['proposal'] ?? null,
            'expectedSheetVersion' => $expectedSheetVersion,
        ]);
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $result = $this->answer(
            $ready['game'],
            $processId,
            $idempotencyKey,
            $expectedSheetVersion,
            $decision,
            $answer,
            $actorUserId,
            $editAll,
        );
        $this->announce($ready['game']->getId(), $idempotencyKey);

        return $result;
    }

    /**
     * Правит блок своей стороны в предложении.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param bool $viewAll Ключ.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param array $proposal Предложение.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или жетоны чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    public function reviseCheck(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $proposal,
    ): array {
        $ready = $this->ready($gameId, $actorUserId, $viewAll, $idempotencyKey, [
            'processId' => $processId,
            'proposal' => $proposal,
            'expectedSheetVersion' => $expectedSheetVersion,
        ]);
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $context = $this->reviseContext(
            $ready['game'],
            $processId,
            $proposal,
            $expectedSheetVersion,
            $actorUserId,
            $editAll,
        );

        return $this->reviseResult(
            $ready['game'],
            $context,
            $processId,
            $idempotencyKey,
            $expectedSheetVersion,
            $proposal,
        );
    }

    /**
     * Отменяет предложение.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param bool $viewAll Ключ.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param array $proposal Тело.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или сторона чужие.
     */
    public function cancelCheck(
        int $gameId,
        int $actorUserId,
        bool $editAll,
        bool $viewAll,
        int $processId,
        string $idempotencyKey,
        array $proposal,
    ): array {
        $ready = $this->ready($gameId, $actorUserId, $viewAll, $idempotencyKey, [
            'processId' => $processId,
            'cancel' => true,
        ]);
        if ($ready['replay'] !== null) {
            return $ready['replay'];
        }

        $context = $this->cancelContext($ready['game'], $processId, $proposal, $actorUserId, $editAll);

        return $this->cancelResult(
            $ready['game'],
            $context['open'],
            $processId,
            $idempotencyKey,
            $context['actor'],
            $actorUserId,
        );
    }

    /**
     * Ожидающие предложения игры или участника.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $viewAll Ключ.
     * @param array{type: string, id: int}|null $entity Участник или null.
     *
     * @return array<int, array<string, mixed>> Предложения.
     *
     * @throws GameNotFoundException Если карточки нет.
     */
    public function checkOffers(int $gameId, int $actorUserId, bool $viewAll, ?array $entity = null): array
    {
        $this->visibleGame($gameId, $actorUserId, $viewAll);
        $sessionId = $this->sessions->findSessionId($gameId);
        if ($sessionId === null) {
            return [];
        }

        $party = $entity === null ? null : $this->party($entity);
        $offers = [];
        foreach ($this->checks->findPending($sessionId) as $row) {
            $offer = $this->offer($gameId, $row, $party);
            if ($offer !== null) {
                $offers[] = $offer;
            }
        }

        return $offers;
    }

    /**
     * Собирает доступ к сторонам проверки.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     *
     * @return GameStrikeAccess Доступ.
     */
    private function buildAccess(ISmartTableGateway $smartTableGateway): GameStrikeAccess
    {
        return new GameStrikeAccess(
            $this->members,
            new GameCharacterRepository($smartTableGateway),
            $this->battles,
            $this->cardAccess,
        );
    }

    /**
     * Готовность предложения и повтор ключа.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $viewAll Ключ.
     * @param int|null $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     *
     * @return array{game: GameRecord, replay: array<string, mixed>|null} Ход.
     */
    private function proposalReady(
        int $gameId,
        int $actorUserId,
        bool $viewAll,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
    ): array {
        return $this->ready($gameId, $actorUserId, $viewAll, $idempotencyKey, [
            'battleId' => $battleId,
            'proposal' => $choice,
            'expectedSheetVersion' => $expectedSheetVersion,
        ]);
    }

    /**
     * Пишет предложение и объявляет событие.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой из запроса.
     * @param int|null $checkBattleId Бой проверки.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function proposeCommit(
        GameRecord $game,
        ?int $battleId,
        ?int $checkBattleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        int $actorUserId,
    ): array {
        $result = $this->commitProposal(
            $game,
            $battleId,
            $checkBattleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $actorUserId,
        );
        $this->announce($game->getId(), $idempotencyKey);

        return $result;
    }

    /**
     * Проверяет предложение до транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой из запроса.
     * @param array $choice Решение.
     * @param int $expectedSheetVersion Версия листа.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     *
     * @return int|null Бой проверки.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если цели нет.
     * @throws GameInvalidException Если карточка или жетоны чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    private function prepareProposal(
        GameRecord $game,
        ?int $battleId,
        array $choice,
        int $expectedSheetVersion,
        int $actorUserId,
        bool $editAll,
    ): ?int {
        $this->assertSide($game, $actorUserId, $editAll, $choice['participant']);
        $this->roll->specs->assertRule(
            $game->getSpaceId(),
            $game->getRulesRevision(),
            $choice['ruleCode'],
            'joint',
            $choice['asked'],
        );
        $this->assertTarget($game->getId(), $battleId, $choice['participant'], $choice['target']);
        $checkBattleId = $battleId ?? $this->roster->findOpenBattle($game->getId())?->getId();
        $sheet = $this->participantSheet($game, $choice['participant'], $expectedSheetVersion);
        $this->assertBlockConcentration(
            $game,
            $sheet,
            $choice['ruleCode'],
            is_array($choice['proposal']['initiator'] ?? null) ? $choice['proposal']['initiator'] : [],
        );

        return $checkBattleId;
    }

    /**
     * Лист участника по ожидаемой версии.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     * @param int $expected Версия листа.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameNotFoundException Если строки нет.
     */
    private function participantSheet(GameRecord $game, array $participant, int $expected): array
    {
        return $this->sheet($game->getId(), $participant['type'], $participant['id'], $expected);
    }

    /**
     * Принимает или отклоняет предложение в своей транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param string $decision accept или decline.
     * @param array $answer Ответ.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или сторона чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    private function answer(
        GameRecord $game,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        string $decision,
        array $answer,
        int $actorUserId,
        bool $editAll,
    ): array {
        [$open, $proposal, $side] = $this->answerReady($game, $processId, $actorUserId, $editAll, $answer);
        $proposal = $this->withAnswerProposal($proposal, $answer['proposal'] ?? null, $side, $expectedSheetVersion);
        $open['proposal'] = $proposal;
        $versions = $this->answerVersions($proposal, $side, $expectedSheetVersion);
        $sheets = $this->answerSheets($game->getId(), $proposal, $versions);
        $this->answerBlock($game, $open, $proposal, $sheets, $side);

        return $this->commitAnswer(
            $game,
            $processId,
            $idempotencyKey,
            $expectedSheetVersion,
            $decision,
            $open,
            $sheets['initiator'],
            $sheets['opponent'],
            $versions,
            $side,
            $actorUserId,
        );
    }

    /**
     * Проверяет трату жетонов отвечающей стороны.
     *
     * @param GameRecord $game Игра.
     * @param array $open Открытый процесс.
     * @param array<string, mixed> $proposal Предложение.
     * @param array{initiator: array<string, mixed>, opponent: array<string, mixed>} $sheets Листы.
     * @param string $side Сторона.
     *
     * @return void
     *
     * @throws GameInvalidException Если жетон недоступен.
     */
    private function answerBlock(GameRecord $game, array $open, array $proposal, array $sheets, string $side): void
    {
        $block = $side === 'initiator' ? $sheets['initiator'] : $sheets['opponent'];
        $this->assertBlockConcentration(
            $game,
            $block,
            $open['ruleCode'],
            is_array($proposal[$side]) ? $proposal[$side] : [],
        );
    }

    /**
     * Открытый процесс, предложение и отвечающая сторона.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param array $answer Ответ.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: string} Открытое, предложение, сторона.
     *
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или сторона чужие.
     */
    private function answerReady(
        GameRecord $game,
        int $processId,
        int $actorUserId,
        bool $editAll,
        array $answer,
    ): array {
        $open = $this->stored($game->getId(), $processId);
        $proposal = is_array($open['proposal']) ? $open['proposal'] : null;
        if ($proposal === null || $open['mode'] !== 'pairwise') {
            throw new GameInvalidException('Game check proposal is invalid');
        }

        $side = $this->answerSide($game, $actorUserId, $editAll, $proposal, $answer);
        if (($proposal['waitingOn'] ?? null) !== $side) {
            throw new GameInvalidException('Game check is not waiting for this side');
        }

        return [$open, $proposal, $side];
    }

    /**
     * Листы обеих сторон.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $proposal Предложение.
     * @param array{initiator: int, opponent: int} $versions Версии.
     *
     * @return array{initiator: array<string, mixed>, opponent: array<string, mixed>} Листы.
     *
     * @throws GameBattleConflictException Если версия листа другая.
     * @throws GameNotFoundException Если строки нет.
     */
    private function answerSheets(int $gameId, array $proposal, array $versions): array
    {
        return [
            'initiator' => $this->sheet(
                $gameId,
                $proposal['initiator']['type'],
                $proposal['initiator']['id'],
                $versions['initiator'],
            ),
            'opponent' => $this->sheet(
                $gameId,
                $proposal['opponent']['type'],
                $proposal['opponent']['id'],
                $versions['opponent'],
            ),
        ];
    }

    /**
     * Сторона, которая отвечает на предложение.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param array<string, mixed> $proposal Предложение.
     * @param array $answer Ответ.
     *
     * @return string initiator или opponent.
     *
     * @throws GameInvalidException Если сторона чужая.
     */
    private function answerSide(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        array $proposal,
        array $answer,
    ): string {
        $actor = $answer['actor'] ?? null;
        if (is_array($actor)) {
            return $this->actorSide($game, $actorUserId, $editAll, $proposal, $actor);
        }

        $waiting = $proposal['waitingOn'] ?? null;
        if ($waiting === 'initiator') {
            $this->assertSide($game, $actorUserId, $editAll, $proposal['initiator']);

            return 'initiator';
        }

        if ($waiting === 'opponent') {
            $this->assertSide($game, $actorUserId, $editAll, $proposal['opponent']);

            return 'opponent';
        }

        throw new GameInvalidException('Game check waiting side is invalid');
    }

    /**
     * Сторона по явному актору ответа.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param array<string, mixed> $proposal Предложение.
     * @param array $actor Участник.
     *
     * @return string initiator или opponent.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameInvalidException Если актор чужой.
     */
    private function actorSide(
        GameRecord $game,
        int $actorUserId,
        bool $editAll,
        array $proposal,
        array $actor,
    ): string {
        $party = $this->party($actor);
        $initiator = $this->sameParty($party, $proposal['initiator']);
        if (!$initiator && !$this->sameParty($party, $proposal['opponent'])) {
            throw new GameInvalidException('Game check actor is invalid');
        }

        $this->assertSide($game, $actorUserId, $editAll, $party);

        return $initiator ? 'initiator' : 'opponent';
    }

    /**
     * Версии листов обеих сторон для принятия.
     *
     * @param array<string, mixed> $proposal Предложение.
     * @param string $side Отвечающая сторона.
     * @param int $expectedSheetVersion Версия отвечающей стороны.
     *
     * @return array{initiator: int, opponent: int} Версии.
     *
     * @throws GameInvalidException Если версия второй стороны неизвестна.
     */
    private function answerVersions(array $proposal, string $side, int $expectedSheetVersion): array
    {
        $initiator = $side === 'initiator'
            ? $expectedSheetVersion
            : ($proposal['initiatorSheetVersion'] ?? null);
        $opponent = $side === 'opponent'
            ? $expectedSheetVersion
            : ($proposal['opponentSheetVersion'] ?? null);
        if (!is_int($initiator) || !is_int($opponent)) {
            throw new GameInvalidException('Game check sheet version is unknown');
        }

        return ['initiator' => $initiator, 'opponent' => $opponent];
    }

    /**
     * Пишет правку и объявляет событие.
     *
     * @param GameRecord $game Игра.
     * @param array{open: array<string, mixed>, stored: array<string, mixed>, side: string, blocks: array<string, array<string, mixed>>} $context Контекст.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $proposal Тело.
     *
     * @return array<string, mixed> Итог.
     */
    private function reviseResult(
        GameRecord $game,
        array $context,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $proposal,
    ): array {
        $result = $this->smartTableGateway->transaction(
            fn (): array => $this->applyRevision(
                $game,
                $context['open'],
                $processId,
                $idempotencyKey,
                $expectedSheetVersion,
                $proposal,
                $context['side'],
                $context['blocks'],
                $context['stored'],
            ),
        );
        $this->announce($game->getId(), $idempotencyKey);

        return $result;
    }

    /**
     * Проверяет правку до транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param array $proposal Предложение.
     * @param int $expectedSheetVersion Версия листа.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     *
     * @return array{open: array<string, mixed>, stored: array<string, mixed>, side: string, blocks: array<string, array<string, mixed>>} Контекст.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или жетоны чужие.
     * @throws GameBattleConflictException Если версия листа другая.
     */
    private function reviseContext(
        GameRecord $game,
        int $processId,
        array $proposal,
        int $expectedSheetVersion,
        int $actorUserId,
        bool $editAll,
    ): array {
        $open = $this->stored($game->getId(), $processId);
        $stored = is_array($open['proposal']) ? $open['proposal'] : null;
        if ($stored === null) {
            throw new GameInvalidException('Game check proposal is invalid');
        }

        $actor = $this->party($proposal['actor'] ?? null);
        $side = $this->sideOf($stored, $actor);
        $this->assertSide($game, $actorUserId, $editAll, $actor);
        $sheet = $this->sheet($game->getId(), $actor['type'], $actor['id'], $expectedSheetVersion);
        $flat = is_array($proposal['proposal'] ?? null) ? $proposal['proposal'] : $proposal;
        $blocks = $this->proposalBlocks($flat);
        $this->assertBlockConcentration($game, $sheet, $open['ruleCode'], $blocks[$side]);

        return ['open' => $open, 'stored' => $stored, 'side' => $side, 'blocks' => $blocks];
    }

    /**
     * Пишет правку внутри транзакции.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $open Открытый процесс.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия листа.
     * @param array $proposal Тело.
     * @param string $side Сторона.
     * @param array<string, array<string, mixed>> $blocks Блоки.
     * @param array<string, mixed> $stored Предложение.
     *
     * @return array<string, mixed> Итог.
     */
    private function applyRevision(
        GameRecord $game,
        array $open,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $proposal,
        string $side,
        array $blocks,
        array $stored,
    ): array {
        $stored[$side] = array_merge($stored[$side], $blocks[$side]);
        $stored['waitingOn'] = $side === 'initiator' ? 'opponent' : 'initiator';
        $stored['revision'] = (int) ($stored['revision'] ?? 0) + 1;
        $stored[$side . 'SheetVersion'] = $expectedSheetVersion;
        $this->checks->storeProposal($processId, $stored);
        $result = $this->revisionView($processId, $open, $stored);
        $this->commands->add($game->getId(), $open['sessionId'], 'check', $idempotencyKey, [
            'processId' => $processId,
            'proposal' => $proposal,
            'expectedSheetVersion' => $expectedSheetVersion,
        ], $result);

        return $result;
    }

    /**
     * Ответ на правку предложения.
     *
     * @param int $processId Process.
     * @param array<string, mixed> $open Открытый процесс.
     * @param array<string, mixed> $stored Предложение.
     *
     * @return array<string, mixed> Итог.
     */
    private function revisionView(int $processId, array $open, array $stored): array
    {
        return [
            'processId' => $processId,
            'status' => 'pending',
            'ruleCode' => $open['ruleCode'],
            'proposal' => $this->flatProposal($stored),
            'waitingOn' => $stored['waitingOn'],
            'initiator' => $stored['initiator']['type'] . ':' . $stored['initiator']['id'],
            'opponent' => $stored['opponent']['type'] . ':' . $stored['opponent']['id'],
        ];
    }

    /**
     * Отменяет и объявляет событие.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $open Открытый процесс.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param array{type: string, id: int} $actor Сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function cancelResult(
        GameRecord $game,
        array $open,
        int $processId,
        string $idempotencyKey,
        array $actor,
        int $actorUserId,
    ): array {
        $result = $this->smartTableGateway->transaction(
            fn (): array => $this->applyCancel($game, $open, $processId, $idempotencyKey, $actor, $actorUserId),
        );
        $this->announce($game->getId(), $idempotencyKey);

        return $result;
    }

    /**
     * Открытый процесс и сторона отмены.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param array $proposal Тело.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     *
     * @return array{open: array<string, mixed>, actor: array{type: string, id: int}} Контекст.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если процесса или карточки нет.
     * @throws GameInvalidException Если предложение или сторона чужие.
     */
    private function cancelContext(
        GameRecord $game,
        int $processId,
        array $proposal,
        int $actorUserId,
        bool $editAll,
    ): array {
        $open = $this->stored($game->getId(), $processId);
        $stored = is_array($open['proposal']) ? $open['proposal'] : null;
        if ($stored === null) {
            throw new GameInvalidException('Game check proposal is invalid');
        }

        $actor = $this->party($proposal['actor'] ?? null);
        $this->sideOf($stored, $actor);
        $this->assertSide($game, $actorUserId, $editAll, $actor);

        return ['open' => $open, 'actor' => $actor];
    }

    /**
     * Отменяет внутри транзакции.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $open Открытый процесс.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param array{type: string, id: int} $actor Сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function applyCancel(
        GameRecord $game,
        array $open,
        int $processId,
        string $idempotencyKey,
        array $actor,
        int $actorUserId,
    ): array {
        $this->processes->cancel($processId);
        $this->checks->storeOutcome($processId, 'cancelled', null);
        $this->chat->postCancelled(
            $game,
            $actorUserId,
            $this->checkThread($processId, $open['battleId'], $open['sessionId']),
            $actor,
            $open['ruleCode'],
        );
        $result = ['processId' => $processId, 'status' => 'cancelled'];
        $this->commands->add($game->getId(), $open['sessionId'], 'check', $idempotencyKey, [
            'processId' => $processId,
            'cancel' => true,
        ], $result);

        return $result;
    }

    /**
     * Игра, видимая актору.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     * @param bool $viewAll Ключ.
     *
     * @return GameRecord Игра.
     *
     * @throws GameNotFoundException Если карточки нет.
     */
    private function visibleGame(int $gameId, int $actorUserId, bool $viewAll): GameRecord
    {
        $game = $this->games->get($gameId);
        if (!$this->cardAccess->isVisible($game, $actorUserId, $viewAll)) {
            throw new GameNotFoundException('Game was not found');
        }

        return $game;
    }

    /**
     * Предложение игры, если оно относится к участнику.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $row Строка.
     * @param array{type: string, id: int}|null $party Участник или null.
     *
     * @return array<string, mixed>|null Предложение или null.
     *
     * @throws GameInvalidException Если участник битый.
     */
    private function offer(int $gameId, array $row, ?array $party): ?array
    {
        $proposal = is_array($row['proposal'] ?? null) ? $row['proposal'] : null;
        $initiator = is_array($proposal['initiator'] ?? null) ? $proposal['initiator'] : null;
        $opponent = is_array($proposal['opponent'] ?? null) ? $proposal['opponent'] : null;
        if ($proposal === null || $initiator === null || $opponent === null) {
            return null;
        }

        if ($party !== null && !$this->sameParty($party, $initiator) && !$this->sameParty($party, $opponent)) {
            return null;
        }

        return $this->offerView($gameId, $row, $proposal);
    }

    /**
     * Предложение в форме CheckOffer.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $row Строка.
     * @param array<string, mixed> $proposal Предложение.
     *
     * @return array<string, mixed> Предложение.
     */
    private function offerView(int $gameId, array $row, array $proposal): array
    {
        $initiator = $proposal['initiator'];
        $opponent = $proposal['opponent'];

        return [
            'id' => $row['processId'],
            'gameId' => $gameId,
            'checkCode' => $row['ruleCode'],
            'initiator' => $initiator['type'] . ':' . $initiator['id'],
            'opponent' => $opponent['type'] . ':' . $opponent['id'],
            'proposal' => $this->flatProposal($proposal),
            'waitingOn' => $proposal['waitingOn'] ?? 'opponent',
            'status' => 'pending',
            'updatedAt' => '',
        ];
    }

    /**
     * Плоская форма предложения для фронта.
     *
     * @param array<string, mixed> $proposal Предложение.
     *
     * @return array<string, mixed> Плоская форма.
     */
    private function flatProposal(array $proposal): array
    {
        $initiator = is_array($proposal['initiator'] ?? null) ? $proposal['initiator'] : [];
        $opponent = is_array($proposal['opponent'] ?? null) ? $proposal['opponent'] : [];

        return [
            'initiatorCharacteristic' => $initiator['characteristic'] ?? null,
            'opponentCharacteristic' => $opponent['characteristic'] ?? null,
            'initiatorAdv' => $initiator['advantage'] ?? 0,
            'opponentAdv' => $opponent['advantage'] ?? 0,
            'initiatorFree' => $initiator['free'] ?? null,
            'opponentFree' => $opponent['free'] ?? null,
            'initiatorSpendConcentration' => $initiator['spendConcentration'] ?? 0,
            'opponentSpendConcentration' => $opponent['spendConcentration'] ?? 0,
        ];
    }

    /**
     * Сторона участника в предложении.
     *
     * @param array<string, mixed> $proposal Предложение.
     * @param array{type: string, id: int} $party Участник.
     *
     * @return string initiator или opponent.
     *
     * @throws GameInvalidException Если участника нет в предложении.
     */
    private function sideOf(array $proposal, array $party): string
    {
        if ($this->sameParty($party, $proposal['initiator'])) {
            return 'initiator';
        }

        if ($this->sameParty($party, $proposal['opponent'])) {
            return 'opponent';
        }

        throw new GameInvalidException('Game check actor is invalid');
    }

    /**
     * Видимость, повтор, право и сессия.
     *
     * @param int $gameId Игра.
     * @param int $_actorUserId Актор.
     * @param bool $viewAll Ключ.
     * @param string $idempotencyKey Ключ.
     * @param array<string, mixed> $body Тело.
     *
     * @return array{game: GameRecord, replay: array<string, mixed>|null} Ход.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если карточки нет.
     * @throws GameInvalidException Если ключ, статус или сессия.
     * @throws GameBattleConflictException Если тело другое.
     */
    private function ready(
        int $gameId,
        int $_actorUserId,
        bool $viewAll,
        string $idempotencyKey,
        array $body,
    ): array {
        $game = $this->games->get($gameId);
        if (!$this->cardAccess->isVisible($game, $_actorUserId, $viewAll)) {
            throw new GameNotFoundException('Game was not found');
        }

        $replay = $this->replay($gameId, $idempotencyKey, $body);
        if ($replay !== null) {
            return ['game' => $game, 'replay' => $replay];
        }

        if ($idempotencyKey === '' || $game->isCompleted() || $this->sessions->findSessionId($gameId) === null) {
            throw new GameInvalidException('Game check is invalid');
        }

        return ['game' => $game, 'replay' => null];
    }

    /**
     * Соло в одной транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param array<string, mixed> $sheet Лист.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function commitSolo(
        GameRecord $game,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        array $sheet,
        int $actorUserId,
    ): array {
        $result = $this->view(0, 'resolved', null, null);
        $this->smartTableGateway->transaction(function () use (
            $game,
            $battleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $sheet,
            $actorUserId,
            &$result,
        ): void {
            $result = $this->applySolo(
                $game,
                $battleId,
                $idempotencyKey,
                $expectedSheetVersion,
                $choice,
                $sheet,
                $actorUserId,
            );
        });

        return $result;
    }

    /**
     * Ресурс жетонов, если трата допустима.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $sheet Лист.
     * @param string $checkCode Карточка проверки.
     * @param int $amount Сколько жетонов.
     * @param string|null $characteristic Характеристика стороны или null.
     *
     * @return string Код ресурса.
     *
     * @throws GameInvalidException Если жетон недоступен.
     */
    private function concentrationResource(
        GameRecord $game,
        array $sheet,
        string $checkCode,
        int $amount,
        ?string $characteristic = null,
    ): string {
        $slice = $this->roll->specs->slice($game->getSpaceId(), $game->getRulesRevision());
        $resource = $this->concentration->resourceCode($slice, $sheet);
        if ($resource === null) {
            throw new GameInvalidException('Game concentration resource is missing');
        }

        $levels = is_array($sheet['abilityLevels'] ?? null) ? $sheet['abilityLevels'] : [];
        $characteristic ??= $this->characteristicOf($slice, $checkCode);
        if (!$this->concentration->allows($slice, $checkCode, $characteristic, $levels)) {
            throw new GameInvalidException('Game concentration is not allowed');
        }

        $this->concentration->assertAmount($slice, $sheet, $levels, $resource, $amount);

        return $resource;
    }

    /**
     * Проверяет трату жетонов стороны до открытия или правки предложения.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $sheet Лист стороны.
     * @param string $checkCode Карточка проверки.
     * @param array<string, mixed> $block Блок стороны.
     *
     * @return void
     *
     * @throws GameInvalidException Если жетон недоступен.
     */
    private function assertBlockConcentration(
        GameRecord $game,
        array $sheet,
        string $checkCode,
        array $block,
    ): void {
        $amount = is_int($block['spendConcentration'] ?? null) ? $block['spendConcentration'] : 0;
        if ($amount < 1) {
            return;
        }

        $this->concentrationResource(
            $game,
            $sheet,
            $checkCode,
            $amount,
            is_string($block['characteristic'] ?? null) ? $block['characteristic'] : null,
        );
    }

    /**
     * Трата жетонов и отметка цикла.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     * @param array<string, mixed> $sheet Лист.
     * @param int $version Версия листа.
     * @param int|null $battleId Бой или null.
     * @param string $checkCode Карточка проверки.
     * @param int $amount Сколько жетонов.
     * @param string|null $characteristic Характеристика стороны или null.
     *
     * @return array{version: int, battleVersion: int|null, resource: string|null, amount: int} Итог.
     *
     * @throws GameInvalidException Если жетон недоступен.
     */
    private function spendConcentration(
        GameRecord $game,
        array $participant,
        array $sheet,
        int $version,
        ?int $battleId,
        string $checkCode,
        int $amount,
        ?string $characteristic = null,
    ): array {
        if ($amount < 1) {
            return ['version' => $version, 'battleVersion' => null, 'resource' => null, 'amount' => 0];
        }

        $resource = $this->concentrationResource($game, $sheet, $checkCode, $amount, $characteristic);
        $battle = $battleId === null ? null : $this->battles->find($battleId);
        $written = $this->writeSpend($game, $participant, $version, $resource, $amount);
        if ($battle === null) {
            return ['version' => $written, 'battleVersion' => null, 'resource' => $resource, 'amount' => $amount];
        }

        return $this->markCycle($battle, $participant, $written, $resource, $amount);
    }

    /**
     * Списывает ресурс жетонов в лист.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     * @param int $version Версия листа.
     * @param string $resource Код ресурса.
     * @param int $amount Количество.
     *
     * @return int Новая версия.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameInvalidException Если операция чужая.
     * @throws GameNotFoundException Если строки нет.
     */
    private function writeSpend(
        GameRecord $game,
        array $participant,
        int $version,
        string $resource,
        int $amount,
    ): int {
        return $this->sheetWrites->writeResources(
            $game,
            $participant['type'],
            $participant['id'],
            $version,
            [new ResourceSpend($resource, new ScalarResourceValue($amount))],
        );
    }

    /**
     * Отмечает жетон в цикле боя.
     *
     * @param GameBattleRecord $battle Бой.
     * @param array{type: string, id: int} $participant Участник.
     * @param int $written Версия листа.
     * @param string $resource Код ресурса.
     * @param int $amount Количество.
     *
     * @return array{version: int, battleVersion: int, resource: string, amount: int} Итог.
     */
    private function markCycle(
        GameBattleRecord $battle,
        array $participant,
        int $written,
        string $resource,
        int $amount,
    ): array {
        $actorKey = $participant['type'] . ':' . $participant['id'];
        $cycle = $this->concentrationCycle->markUsed($battle->getConcentrationCycle(), $actorKey);
        $saved = $this->battles->replaceTracked(
            $battle->getId(),
            $battle->getStateVersion(),
            null,
            null,
            null,
            null,
            $cycle,
        );

        return [
            'version' => $written,
            'battleVersion' => $saved->getStateVersion(),
            'resource' => $resource,
            'amount' => $amount,
        ];
    }

    /**
     * Характеристика проверки.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $checkCode Карточка.
     *
     * @return string|null Код.
     */
    private function characteristicOf(CharacterRuleSlice $slice, string $checkCode): ?string
    {
        $rule = $slice->findLive($checkCode);
        $spec = $rule?->getSpec();

        return $spec instanceof CheckSpec ? $spec->getCharacteristicCode() : null;
    }

    /**
     * Пишет соло внутри уже открытой транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param array<string, mixed> $sheet Лист.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function applySolo(
        GameRecord $game,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        array $sheet,
        int $actorUserId,
    ): array {
        $opened = $this->processes->open(
            $game->getId(),
            $battleId,
            $choice['participant']['type'],
            $choice['participant']['id'],
        );
        $spent = $this->spendConcentration(
            $game,
            $choice['participant'],
            $sheet,
            $expectedSheetVersion,
            $battleId,
            $choice['ruleCode'],
            is_int($choice['concentration'] ?? null) ? $choice['concentration'] : 0,
        );
        $thrown = $this->soloThrow($game, $choice, $sheet, $spent);
        $written = $this->writeSheet(
            $game,
            $choice['participant']['type'],
            $choice['participant']['id'],
            $spent['version'],
        );
        $sheetVersion = $spent['resource'] === null ? $written : ($written ?? $spent['version']);
        $this->processes->resolve($opened['processId']);
        $result = $this->soloView($opened['processId'], $battleId, $thrown, $sheetVersion, $spent);
        $this->soloStore(
            $game,
            $opened,
            $battleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $thrown,
            $spent,
            $actorUserId,
            $result,
        );

        return $result;
    }

    /**
     * Пишет строку, команду и сообщение соло.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $opened Процесс.
     * @param int|null $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param array<string, mixed> $thrown Бросок.
     * @param array<string, mixed> $spent Трата.
     * @param int $actorUserId Автор сообщения.
     * @param array<string, mixed> $result Итог.
     *
     * @return void
     */
    private function soloStore(
        GameRecord $game,
        array $opened,
        ?int $battleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        array $thrown,
        array $spent,
        int $actorUserId,
        array $result,
    ): void {
        $this->checks->add($this->row($opened, 'solo', $choice, 'accepted', $thrown));
        $this->commands->add($game->getId(), $opened['sessionId'], 'check', $idempotencyKey, [
            'battleId' => $battleId,
            'check' => $choice,
            'expectedSheetVersion' => $expectedSheetVersion,
        ], $result);
        $this->chat->postSolo(
            $game,
            $actorUserId,
            $this->checkThread($opened['processId'], $battleId, $opened['sessionId']),
            $choice['participant'],
            $choice['ruleCode'],
            $thrown,
            $spent['amount'],
        );
    }

    /**
     * Бросок соло с тратой жетонов.
     *
     * @param GameRecord $game Игра.
     * @param array $choice Решение.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $spent Трата.
     *
     * @return array<string, mixed> Бросок.
     *
     * @throws GameInvalidException Если карточка или пул чужие.
     */
    private function soloThrow(GameRecord $game, array $choice, array $sheet, array $spent): array
    {
        $override = $spent['amount'] > 0
            ? new GameCheckThrowOverride(null, null, $spent['amount'], null, null, $spent['resource'])
            : null;
        $thrown = $this->roll->throwCheck(
            $game->getSpaceId(),
            $game->getRulesRevision(),
            $choice['ruleCode'],
            'solo',
            $sheet,
            $choice['asked'],
            $override,
        );
        $thrown['actorKey'] = $choice['participant']['type'] . ':' . $choice['participant']['id'];

        return $thrown;
    }

    /**
     * Итог соло с боевыми версиями.
     *
     * @param int $processId Process.
     * @param int|null $battleId Бой.
     * @param array<string, mixed> $thrown Бросок.
     * @param int|null $sheetVersion Версия листа.
     * @param array<string, mixed> $spent Трата.
     *
     * @return array<string, mixed> Итог.
     */
    private function soloView(
        int $processId,
        ?int $battleId,
        array $thrown,
        ?int $sheetVersion,
        array $spent,
    ): array {
        $result = $this->view($processId, 'resolved', $thrown, $sheetVersion);
        if ($battleId !== null) {
            $result['battleId'] = $battleId;
        }

        if ($spent['battleVersion'] !== null) {
            $result['battleVersion'] = $spent['battleVersion'];
        }

        return $result;
    }

    /**
     * Предложение в одной транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой из запроса.
     * @param int|null $checkBattleId Бой проверки: явный или текущий бой сессии.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function commitProposal(
        GameRecord $game,
        ?int $battleId,
        ?int $checkBattleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        int $actorUserId,
    ): array {
        return $this->smartTableGateway->transaction(
            fn (): array => $this->applyProposal(
                $game,
                $battleId,
                $checkBattleId,
                $idempotencyKey,
                $expectedSheetVersion,
                $choice,
                $actorUserId,
            ),
        );
    }

    /**
     * Открывает предложение внутри транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int|null $battleId Бой из запроса.
     * @param int|null $checkBattleId Бой проверки.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function applyProposal(
        GameRecord $game,
        ?int $battleId,
        ?int $checkBattleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        int $actorUserId,
    ): array {
        $opened = $this->processes->open(
            $game->getId(),
            $checkBattleId,
            $choice['participant']['type'],
            $choice['participant']['id'],
        );
        $document = $this->proposalDocument($choice, $expectedSheetVersion);
        $proposal = $document['proposal'];
        $choice = $document['choice'];
        $result = $this->proposalView($opened['processId'], $checkBattleId, $choice, $proposal);
        $this->proposalStore(
            $game,
            $opened,
            $battleId,
            $checkBattleId,
            $idempotencyKey,
            $expectedSheetVersion,
            $choice,
            $proposal,
            $actorUserId,
            $result,
        );

        return $result;
    }

    /**
     * Пишет строку, команду и сообщение предложения.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $opened Процесс.
     * @param int|null $battleId Бой из запроса.
     * @param int|null $checkBattleId Бой проверки.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия.
     * @param array $choice Решение.
     * @param array<string, mixed> $proposal Предложение.
     * @param int $actorUserId Автор сообщения.
     * @param array<string, mixed> $result Итог.
     *
     * @return void
     */
    private function proposalStore(
        GameRecord $game,
        array $opened,
        ?int $battleId,
        ?int $checkBattleId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        array $choice,
        array $proposal,
        int $actorUserId,
        array $result,
    ): void {
        $this->checks->add($this->row($opened, 'pairwise', $choice, 'pending', null));
        $this->commands->add($game->getId(), $opened['sessionId'], 'check', $idempotencyKey, [
            'battleId' => $battleId,
            'proposal' => $choice,
            'expectedSheetVersion' => $expectedSheetVersion,
        ], $result);
        $this->chat->postProposal(
            $game,
            $actorUserId,
            $this->checkThread($opened['processId'], $checkBattleId, $opened['sessionId']),
            $choice['participant'],
            $choice['target'],
            $choice['ruleCode'],
            is_int($proposal['initiator']['spendConcentration'] ?? null)
                ? $proposal['initiator']['spendConcentration']
                : 0,
        );
    }

    /**
     * Документ предложения с обеими сторонами.
     *
     * @param array $choice Решение.
     * @param int $expectedSheetVersion Версия.
     *
     * @return array{choice: array<string, mixed>, proposal: array<string, mixed>} Решение и предложение.
     */
    private function proposalDocument(array $choice, int $expectedSheetVersion): array
    {
        $proposal = is_array($choice['proposal'] ?? null) ? $choice['proposal'] : [];
        $proposal['initiator']['type'] = $choice['participant']['type'];
        $proposal['initiator']['id'] = $choice['participant']['id'];
        $proposal['opponent']['type'] = $choice['target']['type'];
        $proposal['opponent']['id'] = $choice['target']['id'];
        $proposal['waitingOn'] = 'opponent';
        $proposal['revision'] = 0;
        $proposal['initiatorSheetVersion'] = $expectedSheetVersion;
        $proposal['opponentSheetVersion'] = null;
        $choice['proposal'] = $proposal;

        return ['choice' => $choice, 'proposal' => $proposal];
    }

    /**
     * Ответ на открытие предложения.
     *
     * @param int $processId Process.
     * @param int|null $checkBattleId Бой проверки.
     * @param array $choice Решение.
     * @param array<string, mixed> $proposal Предложение.
     *
     * @return array<string, mixed> Итог.
     */
    private function proposalView(int $processId, ?int $checkBattleId, array $choice, array $proposal): array
    {
        $result = $this->view($processId, 'pending', null, null);
        $result['ruleCode'] = $choice['ruleCode'];
        if ($checkBattleId !== null) {
            $result['battleId'] = $checkBattleId;
        }

        $result['target'] = $choice['target'];
        $result['proposal'] = $this->flatProposal($proposal);
        $result['waitingOn'] = 'opponent';
        $result['initiator'] = $choice['participant']['type'] . ':' . $choice['participant']['id'];
        $result['opponent'] = $choice['target']['type'] . ':' . $choice['target']['id'];

        return $result;
    }

    /**
     * Ответ в одной транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия отвечающей стороны.
     * @param string $decision accept или decline.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $initiatorSheet Лист инициатора.
     * @param array<string, mixed> $opponentSheet Лист цели.
     * @param array{initiator: int, opponent: int} $versions Версии сторон.
     * @param string $side Отвечающая сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function commitAnswer(
        GameRecord $game,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        string $decision,
        array $open,
        array $initiatorSheet,
        array $opponentSheet,
        array $versions,
        string $side,
        int $actorUserId,
    ): array {
        return $this->smartTableGateway->transaction(
            fn (): array => $this->applyAnswerTransaction(
                $game,
                $processId,
                $idempotencyKey,
                $expectedSheetVersion,
                $decision,
                $open,
                $initiatorSheet,
                $opponentSheet,
                $versions,
                $side,
                $actorUserId,
            ),
        );
    }

    /**
     * Принятие или отказ внутри транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedSheetVersion Версия отвечающей стороны.
     * @param string $decision accept или decline.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $initiatorSheet Лист инициатора.
     * @param array<string, mixed> $opponentSheet Лист цели.
     * @param array{initiator: int, opponent: int} $versions Версии сторон.
     * @param string $side Отвечающая сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function applyAnswerTransaction(
        GameRecord $game,
        int $processId,
        string $idempotencyKey,
        int $expectedSheetVersion,
        string $decision,
        array $open,
        array $initiatorSheet,
        array $opponentSheet,
        array $versions,
        string $side,
        int $actorUserId,
    ): array {
        $result = $this->applyAnswer(
            $game,
            $processId,
            $decision,
            $open,
            $initiatorSheet,
            $opponentSheet,
            $versions,
            $side,
            $actorUserId,
        );
        $this->commands->add($game->getId(), $open['sessionId'], 'check', $idempotencyKey, [
            'processId' => $processId, 'answer' => $decision, 'side' => $side,
            'expectedSheetVersion' => $expectedSheetVersion,
        ], $result);

        return $result;
    }

    /**
     * Принимает или отклоняет внутри транзакции.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param string $decision accept или decline.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $initiatorSheet Лист инициатора.
     * @param array<string, mixed> $opponentSheet Лист цели.
     * @param array{initiator: int, opponent: int} $versions Версии сторон.
     * @param string $side Отвечающая сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если предложение битое.
     */
    private function applyAnswer(
        GameRecord $game,
        int $processId,
        string $decision,
        array $open,
        array $initiatorSheet,
        array $opponentSheet,
        array $versions,
        string $side,
        int $actorUserId,
    ): array {
        $proposal = is_array($open['proposal']) ? $open['proposal'] : null;
        if ($proposal === null) {
            throw new GameInvalidException('Game check proposal is invalid');
        }

        if ($decision !== 'accept') {
            return $this->declineAnswer($game, $processId, $open, $proposal, $side, $actorUserId);
        }

        $spent = $this->answerSpent($game, $open, $proposal, $initiatorSheet, $opponentSheet, $versions);
        $versions = $spent['versions'];
        $rolls = $this->answerRolls($game, $open, $proposal, $initiatorSheet, $opponentSheet, $spent);
        $this->answerStore($game, $processId, $proposal, $versions, $rolls);
        $result = $this->answerView($processId, $open, $proposal, $versions, $rolls);
        $this->answerChat($game, $processId, $open, $proposal, $rolls, $actorUserId);

        return $result;
    }

    /**
     * Пишет листы, закрывает процесс и сохраняет итог.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param array<string, mixed> $proposal Предложение.
     * @param array{initiator: int, opponent: int} $versions Версии.
     * @param array<string, mixed> $rolls Броски.
     *
     * @return void
     */
    private function answerStore(
        GameRecord $game,
        int $processId,
        array $proposal,
        array $versions,
        array $rolls,
    ): void {
        $this->writeAnswers($game, $proposal, $versions);
        $this->processes->resolve($processId);
        $this->checks->storeOutcome($processId, 'accepted', $rolls['initiator']);
        $this->checks->storeRolls($processId, $rolls);
    }

    /**
     * Сообщение об итоге совместной проверки.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $proposal Предложение.
     * @param array<string, mixed> $rolls Броски.
     * @param int $actorUserId Автор сообщения.
     *
     * @return void
     */
    private function answerChat(
        GameRecord $game,
        int $processId,
        array $open,
        array $proposal,
        array $rolls,
        int $actorUserId,
    ): void {
        $this->chat->postResolution(
            $game,
            $actorUserId,
            $this->checkThread($processId, $open['battleId'], $open['sessionId']),
            $proposal,
            $open['ruleCode'],
            $rolls,
        );
    }

    /**
     * Отказ от предложения.
     *
     * @param GameRecord $game Игра.
     * @param int $processId Process.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $proposal Предложение.
     * @param string $side Отвечающая сторона.
     * @param int $actorUserId Автор сообщения.
     *
     * @return array<string, mixed> Итог.
     */
    private function declineAnswer(
        GameRecord $game,
        int $processId,
        array $open,
        array $proposal,
        string $side,
        int $actorUserId,
    ): array {
        $this->processes->cancel($processId);
        $this->checks->storeOutcome($processId, 'declined', null);
        $this->chat->postDeclined(
            $game,
            $actorUserId,
            $this->checkThread($processId, $open['battleId'], $open['sessionId']),
            $proposal[$side],
            $open['ruleCode'],
        );

        return $this->view($processId, 'cancelled', null, null);
    }

    /**
     * Траты жетонов обеих сторон.
     *
     * @param GameRecord $game Игра.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $proposal Предложение.
     * @param array<string, mixed> $initiatorSheet Лист инициатора.
     * @param array<string, mixed> $opponentSheet Лист цели.
     * @param array{initiator: int, opponent: int} $versions Версии сторон.
     *
     * @return array{initiator: array<string, mixed>, opponent: array<string, mixed>, versions: array{initiator: int, opponent: int}} Траты и версии.
     */
    private function answerSpent(
        GameRecord $game,
        array $open,
        array $proposal,
        array $initiatorSheet,
        array $opponentSheet,
        array $versions,
    ): array {
        $initiator = $this->answerSideSpend(
            $game,
            $open,
            $proposal['initiator'],
            $initiatorSheet,
            $versions['initiator'],
        );
        $opponent = $this->answerSideSpend($game, $open, $proposal['opponent'], $opponentSheet, $versions['opponent']);
        $versions['initiator'] = $initiator['version'];
        $versions['opponent'] = $opponent['version'];

        return ['initiator' => $initiator, 'opponent' => $opponent, 'versions' => $versions];
    }

    /**
     * Трата жетонов одной стороны.
     *
     * @param GameRecord $game Игра.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $block Блок стороны.
     * @param array<string, mixed> $sheet Лист.
     * @param int $version Версия листа.
     *
     * @return array{version: int, battleVersion: int|null, resource: string|null, amount: int} Трата.
     */
    private function answerSideSpend(
        GameRecord $game,
        array $open,
        array $block,
        array $sheet,
        int $version,
    ): array {
        return $this->spendConcentration(
            $game,
            $block,
            $sheet,
            $version,
            $open['battleId'],
            $open['ruleCode'],
            is_int($block['spendConcentration'] ?? null) ? $block['spendConcentration'] : 0,
            is_string($block['characteristic'] ?? null) ? $block['characteristic'] : null,
        );
    }

    /**
     * Броски обеих сторон.
     *
     * @param GameRecord $game Игра.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $proposal Предложение.
     * @param array<string, mixed> $initiatorSheet Лист инициатора.
     * @param array<string, mixed> $opponentSheet Лист цели.
     * @param array<string, mixed> $spent Траты.
     *
     * @return array<string, mixed> Броски.
     *
     * @throws GameInvalidException Если карточка или пул чужие.
     */
    private function answerRolls(
        GameRecord $game,
        array $open,
        array $proposal,
        array $initiatorSheet,
        array $opponentSheet,
        array $spent,
    ): array {
        $rolls = $this->roll->throwJointCheck(
            $game->getSpaceId(),
            $game->getRulesRevision(),
            $open['ruleCode'],
            $initiatorSheet,
            $this->throwOverride(
                $proposal['initiator'],
                $spent['initiator']['amount'],
                $spent['initiator']['resource'],
            ),
            $opponentSheet,
            $this->throwOverride(
                $proposal['opponent'],
                $spent['opponent']['amount'],
                $spent['opponent']['resource'],
            ),
        );
        $rolls['initiator']['actorKey'] = $proposal['initiator']['type'] . ':' . $proposal['initiator']['id'];
        $rolls['opponent']['actorKey'] = $proposal['opponent']['type'] . ':' . $proposal['opponent']['id'];

        return $rolls;
    }

    /**
     * Пишет листы обеих сторон.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $proposal Предложение.
     * @param array{initiator: int, opponent: int} $versions Версии.
     *
     * @return void
     */
    private function writeAnswers(GameRecord $game, array $proposal, array $versions): void
    {
        $this->writeSheet($game, $proposal['initiator']['type'], $proposal['initiator']['id'], $versions['initiator']);
        $this->writeSheet($game, $proposal['opponent']['type'], $proposal['opponent']['id'], $versions['opponent']);
    }

    /**
     * Итог принятого предложения.
     *
     * @param int $processId Process.
     * @param array $open Сохранённое предложение.
     * @param array<string, mixed> $proposal Предложение.
     * @param array{initiator: int, opponent: int} $versions Версии.
     * @param array<string, mixed> $rolls Броски.
     *
     * @return array<string, mixed> Итог.
     */
    private function answerView(
        int $processId,
        array $open,
        array $proposal,
        array $versions,
        array $rolls,
    ): array {
        $result = $this->view($processId, 'resolved', $rolls['initiator'], $versions['initiator']);
        $result['rolls'] = $rolls;
        $result['proposal'] = $this->flatProposal($proposal);
        $result['status'] = 'resolved';
        $result['initiator'] = $proposal['initiator']['type'] . ':' . $proposal['initiator']['id'];
        $result['opponent'] = $proposal['opponent']['type'] . ':' . $proposal['opponent']['id'];
        $result['sheetVersions'] = $versions;
        if (is_int($open['battleId'] ?? null)) {
            $result['battleId'] = $open['battleId'];
        }

        return $result;
    }

    /**
     * Смена пула из блока предложения.
     *
     * @param array<string, mixed> $block Блок стороны.
     * @param int $tokenAdvantage Преимущество жетонов.
     * @param string|null $tokenSource Источник жетонов.
     *
     * @return GameCheckThrowOverride Смена.
     */
    private function throwOverride(
        array $block,
        int $tokenAdvantage = 0,
        ?string $tokenSource = null,
    ): GameCheckThrowOverride {
        $advantage = (is_int($block['advantage'] ?? null) ? $block['advantage'] : 0) + $tokenAdvantage;
        $source = $tokenAdvantage > 0 ? $tokenSource : null;
        $free = is_array($block['free'] ?? null) ? $block['free'] : null;
        if ($free !== null) {
            return new GameCheckThrowOverride(
                null,
                $free['diceCount'],
                $advantage,
                $free['dieSize'],
                $free['efficiency'],
                $source,
            );
        }

        return new GameCheckThrowOverride(
            is_string($block['characteristic'] ?? null) ? $block['characteristic'] : null,
            null,
            $advantage,
            null,
            null,
            $source,
        );
    }

    /**
     * Версия листа совпала. Возвращает sheet.
     *
     * @param int $gameId Игра.
     * @param string $type Вид.
     * @param int $id Участник.
     * @param int $expected Ожидание.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameNotFoundException Если строки нет.
     */
    private function sheet(int $gameId, string $type, int $id, int $expected): array
    {
        if ($type === 'character') {
            $pair = $this->roll->specs->characterSheet($id);
            if ($pair['version'] !== $expected) {
                throw new GameBattleConflictException($pair['version'], 'Game check sheet version conflict');
            }

            return $pair['sheet'];
        }

        $npc = $this->npcs->getById($id);
        if ($npc->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game NPC was not found');
        }

        if ($npc->getActualVersion() !== $expected) {
            throw new GameBattleConflictException($npc->getActualVersion(), 'Game check sheet version conflict');
        }

        $version = $this->refresh->applyOrFail($npc->getVersion());
        $sheet = $version['sheet'] ?? null;
        if (!is_array($sheet)) {
            throw new GameInvalidException('Game check sheet is invalid');
        }

        return $sheet;
    }

    /**
     * Пишет лист, если список операций не пуст. Пустой список версию не меняет.
     *
     * @param GameRecord $game Игра.
     * @param string $type Вид.
     * @param int $id Участник.
     * @param int $expected Версия.
     *
     * @return int|null Новая версия или null.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameInvalidException Если операция чужая.
     * @throws GameNotFoundException Если строки нет.
     */
    private function writeSheet(GameRecord $game, string $type, int $id, int $expected): ?int
    {
        $operations = $this->roll->operations();
        if ($operations === []) {
            return null;
        }

        try {
            return $type === 'character'
                ? $this->writeCharacter($id, $expected, $operations)
                : $this->writeNpc($game, $id, $expected, $operations);
        } catch (CharacterConflictException $exception) {
            throw new GameBattleConflictException(
                $exception->getCurrentVersion(),
                'Game check sheet version conflict',
                $exception,
            );
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('Game check sheet is invalid', $exception);
        } catch (CharacterNotFoundException $exception) {
            throw new GameNotFoundException('Game check sheet was not found', $exception);
        }
    }

    /**
     * Персонаж через порт G10.
     *
     * @param int $characterId Персонаж.
     * @param int $expected Версия.
     * @param array<int, array<string, mixed>> $operations Список.
     *
     * @return int Версия.
     */
    private function writeCharacter(int $characterId, int $expected, array $operations): int
    {
        return $this->mutations->apply($characterId, $expected, $operations)->getActualVersion();
    }

    /**
     * NPC через документ и replaceVersion уже лежащей строки.
     *
     * @param GameRecord $game Игра.
     * @param int $npcId NPC.
     * @param int $expected Версия.
     * @param array<int, array<string, mixed>> $operations Список.
     *
     * @return int Версия.
     *
     * @throws GameInvalidException Если документ без ревизии.
     * @throws GameNotFoundException Если строки нет.
     */
    private function writeNpc(GameRecord $game, int $npcId, int $expected, array $operations): int
    {
        $npc = $this->npcs->getById($npcId);
        if ($npc->getGameId() !== $game->getId()) {
            throw new GameNotFoundException('Game NPC was not found');
        }

        $document = $npc->getVersion();
        $choices = $document['choices'] ?? null;
        $sheet = $document['sheet'] ?? null;
        $spaceId = $document['spaceId'] ?? null;
        $revision = $document['rulesRevision'] ?? null;
        if (!is_array($choices) || !is_array($sheet) || !is_int($spaceId) || !is_int($revision)) {
            throw new GameInvalidException('Game check sheet is invalid');
        }

        $patched = $this->mutations->applyToDocument($spaceId, $revision, $choices, $sheet, $operations);
        $document['choices'] = $patched['choices'];
        $document['sheet'] = $patched['sheet'];

        return $this->npcs->replaceVersion($npcId, $document, $expected)->getActualVersion();
    }

    /**
     * Цель в той же границе и не совпадает с проверяемым.
     *
     * @param int $gameId Игра.
     * @param int|null $battleId Бой.
     * @param array{type: string, id: int} $participant Проверяемый.
     * @param array{type: string, id: int}|null $target Цель.
     *
     * @return void
     *
     * @throws GameNotFoundException Если цели нет.
     * @throws GameInvalidException Если цель совпала.
     */
    private function assertTarget(int $gameId, ?int $battleId, array $participant, ?array $target): void
    {
        if ($target === null || $this->sameParty($participant, $target)) {
            throw new GameInvalidException('Game check target is invalid');
        }

        if ($battleId === null) {
            $this->assertSessionTarget($gameId, $target);

            return;
        }

        $this->assertBattleTarget($gameId, $battleId, $target);
    }

    /**
     * Цель и проверяемый — одна строка.
     *
     * @param array{type: string, id: int} $participant Проверяемый.
     * @param array{type: string, id: int} $target Цель.
     *
     * @return bool Совпали.
     */
    private function sameParty(array $participant, array $target): bool
    {
        return $target['type'] === $participant['type'] && $target['id'] === $participant['id'];
    }

    /**
     * Цель входит в состав этого боя.
     *
     * @param int $gameId Игра.
     * @param int $battleId Бой.
     * @param array{type: string, id: int} $target Цель.
     *
     * @return void
     *
     * @throws GameNotFoundException Если цели нет.
     */
    private function assertBattleTarget(int $gameId, int $battleId, array $target): void
    {
        $battle = $this->battles->find($battleId);
        $sessionId = $this->sessions->findSessionId($gameId);
        if ($battle === null || $sessionId === null || $battle->getSessionId() !== $sessionId) {
            throw new GameNotFoundException('Game battle was not found');
        }

        foreach ($this->battles->participants->find($battleId) as $row) {
            if ($row['type'] === $target['type'] && $row['id'] === $target['id']) {
                return;
            }
        }

        throw new GameNotFoundException('Game battle participant was not found');
    }

    /**
     * Цель сессии.
     *
     * @param int $gameId Игра.
     * @param array{type: string, id: int} $target Цель.
     *
     * @return void
     *
     * @throws GameNotFoundException Если цели нет.
     */
    private function assertSessionTarget(int $gameId, array $target): void
    {
        if ($target['type'] === 'character' && !$this->roster->isParticipant($gameId, $target['id'])) {
            throw new GameNotFoundException('Game character was not found');
        }

        if ($target['type'] === 'npc' && $this->npcs->getById($target['id'])->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game NPC was not found');
        }
    }

    /**
     * Открытый process этой сессии и сохранённое предложение.
     *
     * @param int $gameId Игра.
     * @param int $processId Process.
     *
     * @return array{sessionId: int, battleId: int|null, participantType: string, participantId: int, ruleCode: string, asked: array{base: int, size: int}|null, targetType: string|null, targetId: int|null, proposal: array<string, mixed>|null, rolls: array<string, mixed>|null, mode: string, offer: string} Пара.
     *
     * @throws GameNotFoundException Если process чужой.
     * @throws GameInvalidException Если статус не open.
     */
    private function stored(int $gameId, int $processId): array
    {
        $sessionId = $this->sessions->findSessionId($gameId);
        $row = $this->processRows->getById($processId);
        if ($sessionId === null || $row->getSessionId() !== $sessionId) {
            throw new GameNotFoundException('Game process was not found');
        }

        if ($row->getStatus() !== 'open') {
            throw new GameInvalidException('Game process is not open');
        }

        $check = $this->checks->findByProcess($processId);
        if ($check === null) {
            throw new GameNotFoundException('Game check was not found');
        }

        return $this->storedView($sessionId, $row, $check);
    }

    /**
     * Поля открытой проверки.
     *
     * @param int $sessionId Сессия.
     * @param GameProcessRecord $row Строка процесса.
     * @param array<string, mixed> $check Строка проверки.
     *
     * @return array<string, mixed> Поля.
     */
    private function storedView(int $sessionId, GameProcessRecord $row, array $check): array
    {
        return [
            'sessionId' => $sessionId,
            'battleId' => $row->getBattleId(),
            'participantType' => $row->getParticipantType(),
            'participantId' => $row->getParticipantId(),
            'ruleCode' => $check['ruleCode'],
            'asked' => $check['asked'],
            'targetType' => $check['targetType'],
            'targetId' => $check['targetId'],
            'proposal' => $check['proposal'] ?? null,
            'rolls' => $check['rolls'] ?? null,
            'mode' => $check['mode'],
            'offer' => $check['offer'],
        ];
    }

    /**
     * Право действовать за сторону: писатель или владелец активного персонажа.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param bool $editAll Ключ.
     * @param array{type: string, id: int} $side Сторона.
     *
     * @return void
     *
     * @throws ActionException AUTH_DENIED.
     */
    private function assertSide(GameRecord $game, int $actorUserId, bool $editAll, array $side): void
    {
        if ($this->access->canAnswer($game, $actorUserId, $editAll, $side)) {
            return;
        }

        throw new ActionException('AUTH_DENIED', 'Permission denied');
    }

    /**
     * Решение соло или предложения.
     *
     * @param array $body Тело.
     * @param bool $withTarget Нужна цель.
     *
     * @return array{participant: array{type: string, id: int}, ruleCode: string, asked: array{base: int, size: int}|null, target: array{type: string, id: int}|null, proposal: array<string, mixed>|null} Выбор.
     *
     * @throws GameInvalidException Если поле чужое.
     */
    private function choice(array $body, bool $withTarget): array
    {
        foreach (['difficulty', 'roll', 'success', 'damage', 'operations', 'sheet', 'targets'] as $key) {
            if (array_key_exists($key, $body)) {
                throw new ActionException('INVALID_PARAMS', 'Game check field is invalid');
            }
        }

        $participant = $this->party($body['initiator'] ?? $body['participant'] ?? null);
        $ruleCode = $body['ruleCode'] ?? $body['checkCode'] ?? null;
        if (!is_string($ruleCode) || $ruleCode === '') {
            throw new GameInvalidException('Game check rule is invalid');
        }

        return [
            'participant' => $participant,
            'ruleCode' => $ruleCode,
            'asked' => $this->asked($body['askedDifficulty'] ?? null),
            'target' => $withTarget ? $this->party($body['opponent'] ?? $body['target'] ?? null) : null,
            'proposal' => $withTarget ? $this->proposalBlocks($body) : null,
            'concentration' => $withTarget
                ? 0
                : $this->concentrationAmount($body['concentration'] ?? $body['spendConcentration'] ?? 0),
        ];
    }

    /**
     * Принятие с правкой своей стороны: блок ждущей стороны заменяется.
     *
     * @param array<string, mixed> $proposal Сохранённое предложение.
     * @param mixed $flat Плоское предложение из ответа или null.
     * @param string $side initiator или opponent.
     * @param int $expectedSheetVersion Версия листа отвечающей стороны.
     *
     * @return array<string, mixed> Предложение.
     *
     * @throws GameInvalidException Если блок чужой.
     */
    private function withAnswerProposal(array $proposal, mixed $flat, string $side, int $expectedSheetVersion): array
    {
        if (!is_array($flat) || !$this->hasCheckFields($flat)) {
            return $proposal;
        }

        $blocks = $this->proposalBlocks($flat);
        $proposal[$side] = array_merge($proposal[$side], $blocks[$side]);
        $proposal[$side . 'SheetVersion'] = $expectedSheetVersion;

        return $proposal;
    }

    /**
     * Плоское предложение содержит поля проверки.
     *
     * @param array<string, mixed> $flat Плоское предложение.
     *
     * @return bool Истина, если поле найдено.
     */
    private function hasCheckFields(array $flat): bool
    {
        foreach (
            [
                'initiatorCharacteristic',
                'opponentCharacteristic',
                'initiatorAdv',
                'opponentAdv',
                'initiatorFree',
                'opponentFree',
                'initiatorSpendConcentration',
                'opponentSpendConcentration',
            ] as $key
        ) {
            if (array_key_exists($key, $flat)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Блоки предложения: характеристики, преимущества, свободные пулы, жетоны.
     *
     * @param array $body Тело.
     *
     * @return array{initiator: array<string, mixed>, opponent: array<string, mixed>} Блоки.
     *
     * @throws GameInvalidException Если поле чужое.
     */
    private function proposalBlocks(array $body): array
    {
        return [
            'initiator' => [
                'characteristic' => $this->optionalString($body['initiatorCharacteristic'] ?? null),
                'advantage' => $this->optionalInt($body['initiatorAdv'] ?? 0, 'Game check advantage is invalid'),
                'free' => $this->freePool($body['initiatorFree'] ?? null),
                'spendConcentration' => $this->concentrationAmount($body['initiatorSpendConcentration'] ?? 0),
            ],
            'opponent' => [
                'characteristic' => $this->optionalString($body['opponentCharacteristic'] ?? null),
                'advantage' => $this->optionalInt($body['opponentAdv'] ?? 0, 'Game check advantage is invalid'),
                'free' => $this->freePool($body['opponentFree'] ?? null),
                'spendConcentration' => $this->concentrationAmount($body['opponentSpendConcentration'] ?? 0),
            ],
        ];
    }

    /**
     * Количество жетонов не меньше нуля.
     *
     * @param mixed $value Значение.
     *
     * @return int Количество.
     *
     * @throws GameInvalidException Если число отрицательное.
     */
    private function concentrationAmount(mixed $value): int
    {
        if (!is_int($value) || $value < 0) {
            throw new GameInvalidException('Game check concentration is invalid');
        }

        return $value;
    }

    /**
     * Строка или null.
     *
     * @param mixed $value Значение.
     *
     * @return string|null Строка.
     *
     * @throws GameInvalidException Если не строка и не null.
     */
    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value) || $value === '') {
            throw new GameInvalidException('Game check characteristic is invalid');
        }

        return $value;
    }

    /**
     * Целое или значение по умолчанию.
     *
     * @param mixed $value Значение.
     * @param string $error Текст ошибки.
     *
     * @return int Целое.
     *
     * @throws GameInvalidException Если не целое.
     */
    private function optionalInt(mixed $value, string $error): int
    {
        if (!is_int($value)) {
            throw new GameInvalidException($error);
        }

        return $value;
    }

    /**
     * Свободный пул или null.
     *
     * @param mixed $value Значение.
     *
     * @return array{diceCount: int, dieSize: int, efficiency: int}|null Пул.
     *
     * @throws GameInvalidException Если поле чужое.
     */
    private function freePool(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value)) {
            throw new GameInvalidException('Game check free pool is invalid');
        }

        $diceCount = $value['diceCount'] ?? null;
        $dieSize = $value['dieSize'] ?? null;
        $efficiency = $value['efficiency'] ?? null;
        if (!is_int($diceCount) || $diceCount < 1 || !is_int($dieSize) || !is_int($efficiency)) {
            throw new GameInvalidException('Game check free pool is invalid');
        }

        return ['diceCount' => $diceCount, 'dieSize' => $dieSize, 'efficiency' => $efficiency];
    }

    /**
     * Ответ цели.
     *
     * @param array $body Тело.
     *
     * @return string accept или decline.
     *
     * @throws GameInvalidException Если решение чужое.
     */
    private function decision(array $body): string
    {
        $decision = $body['decision'] ?? null;
        if ($decision !== 'accept' && $decision !== 'decline') {
            throw new GameInvalidException('Game check answer is invalid');
        }

        return $decision;
    }

    /**
     * Участник.
     *
     * @param mixed $value Тело.
     *
     * @return array{type: string, id: int} Пара.
     *
     * @throws GameInvalidException Если вид чужой.
     */
    private function party(mixed $value): array
    {
        if (
            !is_array($value)
             || !in_array($value['type'] ?? null, ['character', 'npc'], true)
             || !is_int($value['id'] ?? null)
            || $value['id'] < 1
        ) {
            throw new GameInvalidException('Game check participant is invalid');
        }

        return ['type' => $value['type'], 'id' => $value['id']];
    }

    /**
     * Трудность ask или null.
     *
     * @param mixed $value Тело.
     *
     * @return array{base: int, size: int}|null Пара.
     *
     * @throws GameInvalidException Если форма чужая.
     */
    private function asked(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value) || !is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
            throw new GameInvalidException('Game check difficulty is invalid');
        }

        return ['base' => $value['base'], 'size' => $value['size']];
    }

    /**
     * Ответ HTTP.
     *
     * @param int $processId Process.
     * @param string $status Статус.
     * @param array{difficulty: array{base: int, size: int}, roll: array{base: int, size: int}, success: bool, rating: int}|null $thrown Итог или null.
     * @param int|null $sheetVersion Версия листа.
     *
     * @return array<string, mixed> Тело.
     */
    private function view(int $processId, string $status, ?array $thrown, ?int $sheetVersion): array
    {
        $result = [
            'processId' => $processId,
            'status' => $status,
            'difficulty' => $thrown['difficulty'] ?? null,
            'roll' => $thrown['roll'] ?? null,
            'success' => $thrown['success'] ?? null,
            'rating' => $thrown['rating'] ?? null,
            'sheetVersion' => $sheetVersion,
        ];
        foreach (self::VIEW_KEYS as $key) {
            if (is_array($thrown) && array_key_exists($key, $thrown)) {
                $result[$key] = $thrown[$key];
            }
        }

        return $result;
    }

    /**
     * Колонки проверки.
     *
     * @param array<string, mixed> $opened Строка process.
     * @param string $mode solo или pairwise.
     * @param array{participant: array{type: string, id: int}, ruleCode: string, asked: array{base: int, size: int}|null, target: array{type: string, id: int}|null, proposal: array<string, mixed>|null} $choice Выбор.
     * @param string $offer Статус предложения.
     * @param array{difficulty: array{base: int, size: int}, roll: array{base: int, size: int}, success: bool, rating: int}|null $thrown Итог.
     *
     * @return array<string, mixed> Колонки.
     */
    private function row(array $opened, string $mode, array $choice, string $offer, ?array $thrown): array
    {
        $fields = [
            'process_id' => $opened['processId'],
            'session_id' => $opened['sessionId'],
            'mode' => $mode,
            'rule_code' => $choice['ruleCode'],
            'offer' => $offer,
            'asked_base' => $choice['asked']['base'] ?? null,
            'asked_size' => $choice['asked']['size'] ?? null,
        ];

        return array_merge($fields, $this->choiceFields($choice), $this->thrownFields($thrown));
    }

    /**
     * Колонки цели и предложения.
     *
     * @param array $choice Выбор.
     *
     * @return array<string, mixed> Колонки.
     */
    private function choiceFields(array $choice): array
    {
        $fields = [];
        if ($choice['target'] !== null) {
            $fields['target_type'] = $choice['target']['type'];
            $fields['target_id'] = $choice['target']['id'];
        }

        if (is_array($choice['proposal'])) {
            $fields['proposal'] = $choice['proposal'];
        }

        return $fields;
    }

    /**
     * Колонки броска.
     *
     * @param array<string, mixed>|null $thrown Итог.
     *
     * @return array<string, mixed> Колонки.
     */
    private function thrownFields(?array $thrown): array
    {
        if ($thrown === null) {
            return [];
        }

        return [
            'difficulty_base' => $thrown['difficulty']['base'],
            'difficulty_size' => $thrown['difficulty']['size'],
            'success_base' => $thrown['roll']['base'],
            'success_size' => $thrown['roll']['size'],
            'passed' => $thrown['success'],
            'rating' => $thrown['rating'],
        ];
    }

    /**
     * Тред проверки: ход боя или сессия.
     *
     * @param int $processId Process.
     * @param int|null $battleId Бой или null.
     * @param int $sessionId Сессия.
     *
     * @return array{id: string, parentId: string, kind: string} Тред.
     */
    private function checkThread(int $processId, ?int $battleId, int $sessionId): array
    {
        $battle = $battleId === null ? null : $this->battles->find($battleId);
        if ($battle === null) {
            $ids = $this->battles->findIdsBySession($sessionId);
            $battle = $ids === [] ? null : $this->battles->find($ids[array_key_last($ids)]);
        }

        return GameCombatThread::buildCheck($processId, $battle, $sessionId);
    }

    /**
     * Пишет событие check в outbox после коммита. Ошибку транспорта глотает сигнал.
     *
     * @param int $gameId Игра.
     * @param string $idempotencyKey Ключ команды журнала.
     *
     * @return void
     */
    private function announce(int $gameId, string $idempotencyKey): void
    {
        $stored = $this->commands->findByKey($gameId, 'check', $idempotencyKey);
        if ($stored !== null) {
            $this->delivery->recorded($gameId, 'check', $stored['id'], []);
        }
    }

    /**
     * Повтор ключа.
     *
     * @param int $gameId Игра.
     * @param string $idempotencyKey Ключ.
     * @param array<string, mixed> $requestBody Тело.
     *
     * @return array<string, mixed>|null Итог или null.
     *
     * @throws GameBattleConflictException Если тело другое.
     * @throws GameInvalidException Если JSON битый.
     */
    private function replay(int $gameId, string $idempotencyKey, array $requestBody): ?array
    {
        $stored = $this->commands->findByKey($gameId, 'check', $idempotencyKey);
        if ($stored === null) {
            return null;
        }

        try {
            $same = json_encode($this->sortKeys($stored['body']), JSON_THROW_ON_ERROR)
                === json_encode($this->sortKeys($requestBody), JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new GameInvalidException('Game check body is invalid', $exception);
        }

        if (!$same) {
            throw new GameBattleConflictException(null, 'Game check key body conflict');
        }

        return $stored['result'];
    }

    /**
     * Стабильный порядок ключей.
     *
     * @param mixed $value Документ.
     *
     * @return mixed Документ.
     */
    private function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->sortKeys(...), $value);
        }

        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->sortKeys($item);
        }

        return $value;
    }
}
