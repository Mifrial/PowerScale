<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcFoldersInput;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameNpcToFolderInput;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameNpcFoldersInput;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderRecord;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * HTTP-сценарий папок NPC: дерево, сохранение структуры и перенос.
 */
final class GameNpcFolderHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameProjectionAccess $projectionAccess Доступ к игре.
     * @param GameNpcFolders $folders Дерево папок.
     * @param GameNpcFolderCounts $counts Счётчики NPC.
     * @param GameNpcRepository $npcRepository Строки NPC.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameProjectionAccess $projectionAccess,
        private readonly GameNpcFolders $folders,
        private readonly GameNpcFolderCounts $counts,
        private readonly GameNpcRepository $npcRepository,
    ) {
    }

    /**
     * Возвращает дерево папок с опциональными счётчиками.
     *
     * @param GetGameNpcFoldersInput $input JSON.
     *
     * @return array<string, mixed> folders.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameInvalidException Если строка битая.
     * @throws GameNotFoundException Если игры нет или карточка скрыта.
     */
    public function getFolders(GetGameNpcFoldersInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $game = $this->projectionAccess->open(
            $input->gameId,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );
        $lifeStatus = GameNpcLifeStatus::normalize($input->lifeStatus);
        $counts = $input->withCounts
            ? $this->counts->countForGame($game, $actor->getUserId(), $input->query, $input->tags, $lifeStatus)
            : null;

        return ['folders' => $this->foldersJson($this->folders->getList($input->gameId), $counts)];
    }

    /**
     * Полностью заменяет дерево папок игры.
     *
     * @param SaveGameNpcFoldersInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameInvalidException Если поле/batch недопустимо.
     * @throws GameNotFoundException Если игры нет или права нет.
     */
    public function saveFolders(SaveGameNpcFoldersInput $input): array
    {
        $this->assertEditor($input->gameId);
        $this->folders->save($input->gameId, $input->folders);

        return [];
    }

    /**
     * Переносит NPC в папку с CAS по actual_version.
     *
     * @param MoveGameNpcToFolderInput $input JSON.
     *
     * @return array<string, mixed> npcId, folderCode и actualVersion.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameInvalidException Если поле некорректно.
     * @throws GameNotFoundException Если игры или NPC нет.
     */
    public function moveToFolder(MoveGameNpcToFolderInput $input): array
    {
        $this->assertEditor($input->gameId);
        $folderCode = $this->folders->assertCode($input->gameId, $input->folderCode);
        $record = $this->npcsOfGame($input->gameId, $input->npcId);
        if ($record->getFolderCode() === $folderCode) {
            return $this->movedJson($record->getId(), $folderCode, $record->getActualVersion());
        }

        $updated = $this->npcRepository->setFolder(
            $input->npcId,
            $folderCode,
            $input->expectedNpcActualVersion,
        );

        return $this->movedJson($updated->getId(), $updated->getFolderCode(), $updated->getActualVersion());
    }

    /**
     * Проверяет право вести игру и открывает карточку.
     *
     * @param int $gameId Игра.
     *
     * @return GameRecord Игра.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если игры нет или права нет.
     */
    private function assertEditor(int $gameId): GameRecord
    {
        $actor = $this->userAccess->requireActor();
        $game = $this->projectionAccess->open(
            $gameId,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );
        if (
            !$actor->hasKey(GamePermissionKeys::EDIT_ALL)
            && !$this->projectionAccess->leading($game, $actor->getUserId())
        ) {
            throw new GameNotFoundException();
        }

        return $game;
    }

    /**
     * Проверяет принадлежность NPC игре.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     *
     * @return GameNpcRecord Строка.
     *
     * @throws GameInvalidException Если строка битая.
     * @throws GameNotFoundException Если NPC нет.
     */
    private function npcsOfGame(int $gameId, int $npcId): GameNpcRecord
    {
        $record = $this->npcRepository->getById($npcId);
        if ($record->getGameId() !== $gameId) {
            throw new GameNotFoundException();
        }

        return $record;
    }

    /**
     * JSON дерева со счётчиками.
     *
     * @param array<int, GameNpcFolderRecord> $folders Папки.
     * @param array<string, int>|null $counts Счётчики или null.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function foldersJson(array $folders, ?array $counts): array
    {
        return array_map(
            static function (GameNpcFolderRecord $folder) use ($counts): array {
                $json = [
                    'code' => $folder->getCode(),
                    'name' => $folder->getName(),
                    'description' => $folder->getDescription(),
                    'parentCode' => $folder->getParentCode(),
                    'sortOrder' => $folder->getSortOrder(),
                    'icon' => $folder->getIcon(),
                ];
                if ($counts !== null) {
                    $json['count'] = $counts[$folder->getCode()] ?? 0;
                }

                return $json;
            },
            $folders,
        );
    }

    /**
     * JSON результата переноса.
     *
     * @param int $npcId NPC.
     * @param string $folderCode Код папки.
     * @param int $actualVersion CAS.
     *
     * @return array<string, mixed> JSON.
     */
    private function movedJson(int $npcId, string $folderCode, int $actualVersion): array
    {
        return [
            'npcId' => $npcId,
            'folderCode' => $folderCode,
            'actualVersion' => $actualVersion,
        ];
    }
}
