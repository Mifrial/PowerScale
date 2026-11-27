<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\CreateGameNpcInput;
use Mifrial\Roleplay\Game\Dto\Action\FindGameNpcInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcListInput;
use Mifrial\Roleplay\Game\Dto\Action\PreviewGameNpcTranslationInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameNpcTagColorsInput;
use Mifrial\Roleplay\Game\Dto\Action\TranslateGameNpcInput;
use Mifrial\Roleplay\Game\Dto\Action\UpdateGameNpcInput;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameNpcTagColorRepository;

/**
 * HTTP NPC. Сессию не открывает.
 */
final class GameNpcHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param IGames $games Игра и роль.
     * @param GameNpcs $npcs Строка NPC.
     * @param GameNpcView $npcView JSON.
     * @param GameNpcList $npcList Список NPC.
     * @param GameNpcTagColorRepository $colorRepository Цвета тегов игры.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IGames $games,
        private readonly GameNpcs $npcs,
        private readonly GameNpcView $npcView,
        private readonly GameNpcList $npcList,
        private readonly GameNpcTagColorRepository $colorRepository,
    ) {
    }

    /**
     * Создаёт NPC.
     *
     * @param CreateGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws ActionException AUTH или INVALID_PARAMS.
     * @throws GameNotFoundException Если нет права или игры.
     * @throws GameInvalidException Если completed.
     */
    public function create(CreateGameNpcInput $input): array
    {
        $this->assertEditor($input->gameId);
        $record = $this->npcs->add(
            $input->gameId,
            $input->name,
            $input->visibility,
            $input->tags,
            $input->folderCode,
        );

        return $this->npcView->detail(null, $record, true);
    }

    /**
     * Возвращает страницу списка NPC.
     *
     * @param GetGameNpcListInput $input JSON.
     *
     * @return array<string, mixed> items, nextCursor и опциональные facets.
     *
     * @throws ActionException AUTH_REQUIRED, GAME_NOT_FOUND или INVALID_PARAMS.
     */
    public function getList(GetGameNpcListInput $input): array
    {
        return $this->npcList->list($input);
    }

    /**
     * Пакетно меняет цвета уже существующих тегов игры.
     *
     * @param SetGameNpcTagColorsInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameNotFoundException Если права на игру нет.
     */
    public function setTagColors(SetGameNpcTagColorsInput $input): array
    {
        $this->assertEditor($input->gameId);
        $this->colorRepository->replaceFromPayload($input->gameId, $input->colors);

        return [];
    }

    /**
     * Читает NPC и режет секции.
     *
     * @param GetGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если нет права, строки или scope.
     */
    public function get(GetGameNpcInput $input): array
    {
        $actorUserId = $this->userAccess->requireActor()->getUserId();
        $game = $this->games->get($input->gameId);
        $this->assertReader($game, $actorUserId);
        $record = $this->npcs->get($input->gameId, $input->npcId);

        return $this->npcView->detail($game, $record, $this->allows($game, $record, $actorUserId));
    }

    /**
     * Находит NPC и его игру по одному id, без gameId на входе.
     *
     * @param FindGameNpcInput $input JSON.
     *
     * @return array{id: int, gameId: int, name: string} Ссылка на NPC.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если нет права или строки.
     */
    public function find(FindGameNpcInput $input): array
    {
        $actorUserId = $this->userAccess->requireActor()->getUserId();
        $record = $this->npcs->find($input->npcId);
        $game = $this->games->get($record->getGameId());
        $this->allows($game, $record, $actorUserId);

        return [
            'id' => $record->getId(),
            'gameId' => $record->getGameId(),
            'name' => $record->getName(),
        ];
    }

    /**
     * Меняет лист на той же ревизии.
     *
     * @param UpdateGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Строка или conflicts.
     *
     * @throws ActionException AUTH или INVALID_PARAMS.
     * @throws GameNotFoundException Если нет права.
     * @throws GameInvalidException Если мир не тот.
     */
    public function update(UpdateGameNpcInput $input): array
    {
        $this->assertEditor($input->gameId);
        $game = $this->npcs->openGame($input->gameId);
        $record = $this->npcs->get($input->gameId, $input->npcId);
        $this->assertSameWorld($record, $input->spaceId, $input->spaceCode, $input->rulesRevision);
        $changed = $this->npcs->change(
            $record,
            $game,
            $input->name,
            $input->choices,
            $input->sheet,
            $input->visibility,
            $input->expectedNpcActualVersion,
            $input->tags,
        );

        return $this->changed($changed, true, $game);
    }

    /**
     * Предпросмотр перевода листа на ревизию игры без записи.
     *
     * @param PreviewGameNpcTranslationInput $input JSON.
     *
     * @return array<string, mixed> kind, problems и changes.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если нет права, игры или строки.
     * @throws GameInvalidException Если игра завершена или лист битый.
     */
    public function preview(PreviewGameNpcTranslationInput $input): array
    {
        $record = $this->npcs->find($input->npcId);
        $this->assertEditor($record->getGameId());
        $game = $this->npcs->openGame($record->getGameId());

        return $this->npcs->preview($record, $game);
    }

    /**
     * Переводит лист на ревизию игры.
     *
     * @param TranslateGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Строка или conflicts.
     *
     * @throws ActionException AUTH или INVALID_PARAMS.
     * @throws GameNotFoundException Если нет права.
     * @throws GameInvalidException Если мир не тот или ревизия уже совпала.
     */
    public function translate(TranslateGameNpcInput $input): array
    {
        $this->assertEditor($input->gameId);
        $game = $this->npcs->openGame($input->gameId);
        $record = $this->npcs->get($input->gameId, $input->npcId);
        $this->assertSameWorld($record, $input->spaceId, $input->spaceCode, $input->rulesRevision);
        $changed = $this->npcs->translate(
            $record,
            $game,
            $input->expectedNpcActualVersion,
            $input->choices,
            $input->name,
            $input->sheet,
        );

        return $this->changed($changed, true, $game);
    }

    /**
     * Строка или conflicts.
     *
     * @param array{record: GameNpcRecord|null, report: array<string, mixed>} $changed Результат.
     * @param bool $fullSheet Ведущий пишет и видит лист.
     * @param GameRecord|null $game Игра или null.
     *
     * @return array<string, mixed> JSON.
     */
    private function changed(array $changed, bool $fullSheet, ?GameRecord $game = null): array
    {
        if (!$changed['record'] instanceof GameNpcRecord) {
            return $changed['report'];
        }

        return $this->npcView->detail($game, $changed['record'], $fullSheet);
    }

    /**
     * true, если актор видит лист целиком.
     *
     * @param GameRecord $game Игра.
     * @param GameNpcRecord $record Строка.
     * @param int $actorUserId Актор.
     *
     * @return bool true для владельца и gm.
     *
     * @throws GameNotFoundException Если scope не пускает.
     */
    private function allows(GameRecord $game, GameNpcRecord $record, int $actorUserId): bool
    {
        if ($game->getOwnerId() === $actorUserId || $this->roleOf($game->getId(), $actorUserId) === 'gm') {
            return true;
        }

        if ($this->scopeAllows($record->getVisibility(), $game->getId(), $actorUserId)) {
            return false;
        }

        throw new GameNotFoundException();
    }

    /**
     * Scope пускает игрока к урезанному листу.
     *
     * @param array<string, mixed> $visibility Объект.
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     *
     * @return bool true, если секции можно показать.
     */
    private function scopeAllows(array $visibility, int $gameId, int $actorUserId): bool
    {
        $scope = $visibility['scope'] ?? null;
        if ($scope === 'all') {
            return $this->roleOf($gameId, $actorUserId) !== null;
        }

        if ($scope !== 'users' || !is_array($visibility['userIds'] ?? null)) {
            return false;
        }

        return in_array($actorUserId, $visibility['userIds'], true);
    }

    /**
     * Читатель карточки NPC, не game.get.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     *
     * @return void
     *
     * @throws GameNotFoundException Если чужой.
     */
    private function assertReader(GameRecord $game, int $actorUserId): void
    {
        $actor = $this->userAccess->requireActor();
        $allowed = $game->getOwnerId() === $actorUserId
            || $actor->hasKey(GamePermissionKeys::VIEW_ALL)
            || $this->roleOf($game->getId(), $actorUserId) !== null;
        if (!$allowed) {
            throw new GameNotFoundException();
        }
    }

    /**
     * game.edit этой игры или game.edit_all.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если права нет.
     */
    private function assertEditor(int $gameId): void
    {
        $actor = $this->userAccess->requireActor();
        if ($actor->hasKey(GamePermissionKeys::EDIT_ALL)) {
            return;
        }

        $game = $this->games->get($gameId);
        $keys = GamePermissionKeys::keysFor(
            $game->getOwnerId() === $actor->getUserId(),
            $this->roleOf($gameId, $actor->getUserId()),
        );
        if (!in_array(GamePermissionKeys::EDIT, $keys, true)) {
            throw new GameNotFoundException();
        }
    }

    /**
     * Роль строки участника или null.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     *
     * @return string|null gm, player или null.
     */
    private function roleOf(int $gameId, int $actorUserId): ?string
    {
        try {
            return $this->games->getMember($gameId, $actorUserId)->getRole();
        } catch (GameNotFoundException) {
            return null;
        }
    }

    /**
     * Присланный мир совпадает со строкой, если ключ есть.
     *
     * @param GameNpcRecord $record Строка.
     * @param int|null $spaceId Мир.
     * @param string|null $spaceCode Код.
     * @param int|null $rulesRevision Ревизия листа.
     *
     * @return void
     *
     * @throws GameInvalidException Если значение другое.
     */
    private function assertSameWorld(
        GameNpcRecord $record,
        ?int $spaceId,
        ?string $spaceCode,
        ?int $rulesRevision,
    ): void {
        $version = $record->getVersion();
        $same = ($spaceId === null || $spaceId === ($version['spaceId'] ?? null))
            && ($spaceCode === null || $spaceCode === ($version['spaceCode'] ?? null))
            && ($rulesRevision === null || $rulesRevision === ($version['rulesRevision'] ?? null));
        if (!$same) {
            throw new GameInvalidException('NPC world does not match the sheet');
        }
    }
}
