<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneFoldersInput;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameSceneToFolderInput;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameSceneFoldersInput;
use Mifrial\Roleplay\Game\Dto\GameSceneFolderRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * HTTP-сценарий папок сцен: дерево, сохранение структуры и перенос.
 */
final class GameSceneFolderHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneFolders $folders Дерево папок.
     * @param GameSceneRepository $scenes Строки сцен.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameSceneAccess $access,
        private readonly GameSceneFolders $folders,
        private readonly GameSceneRepository $scenes,
    ) {
    }

    /**
     * Возвращает дерево папок сцен игры.
     *
     * @param GetGameSceneFoldersInput $input JSON.
     *
     * @return array<string, mixed> folders.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameInvalidException Если строка битая.
     * @throws GameNotFoundException Если игры нет или карточка скрыта.
     */
    public function getFolders(GetGameSceneFoldersInput $input): array
    {
        $this->access->requireGameForView($this->actor(), $input->gameId);

        return ['folders' => $this->foldersJson($this->folders->getList($input->gameId))];
    }

    /**
     * Полностью заменяет дерево папок игры.
     *
     * @param SaveGameSceneFoldersInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameInvalidException Если поле/batch недопустимо.
     * @throws GameNotFoundException Если игры нет или права нет.
     */
    public function saveFolders(SaveGameSceneFoldersInput $input): array
    {
        $this->access->requireGameForWrite($this->actor(), $input->gameId);
        $this->folders->save($input->gameId, $input->folders);

        return [];
    }

    /**
     * Переносит сцену в папку.
     *
     * @param MoveGameSceneToFolderInput $input JSON.
     *
     * @return array<string, mixed> sceneId и folderCode.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameInvalidException Если поле некорректно.
     * @throws GameNotFoundException Если игры или сцены нет.
     */
    public function moveToFolder(MoveGameSceneToFolderInput $input): array
    {
        $this->access->requireGameForWrite($this->actor(), $input->gameId);
        $folderCode = $this->folders->assertCode($input->gameId, $input->folderCode);
        $scene = $this->sceneOfGame($input->gameId, $input->sceneId);
        if ($scene->getFolderCode() === $folderCode) {
            return $this->movedJson($scene->getId(), $folderCode);
        }

        $updated = $this->scenes->setFolder($input->sceneId, $folderCode);

        return $this->movedJson($updated->getId(), $updated->getFolderCode());
    }

    /**
     * Проверяет принадлежность сцены игре.
     *
     * @param int $gameId Игра.
     * @param int $sceneId Сцена.
     *
     * @return GameSceneRecord Строка.
     *
     * @throws GameNotFoundException Если сцены нет в игре.
     */
    private function sceneOfGame(int $gameId, int $sceneId): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getGameId() !== $gameId) {
            throw new GameNotFoundException();
        }

        return $scene;
    }

    /**
     * JSON дерева.
     *
     * @param array<int, GameSceneFolderRecord> $folders Папки.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function foldersJson(array $folders): array
    {
        return array_map(
            static fn (GameSceneFolderRecord $folder): array => [
                'code' => $folder->getCode(),
                'name' => $folder->getName(),
                'description' => $folder->getDescription(),
                'parentCode' => $folder->getParentCode(),
                'sortOrder' => $folder->getSortOrder(),
                'icon' => $folder->getIcon(),
            ],
            $folders,
        );
    }

    /**
     * JSON результата переноса.
     *
     * @param int $sceneId Сцена.
     * @param string $folderCode Код папки.
     *
     * @return array<string, mixed> JSON.
     */
    private function movedJson(int $sceneId, string $folderCode): array
    {
        return [
            'sceneId' => $sceneId,
            'folderCode' => $folderCode,
        ];
    }

    /**
     * Актор запроса.
     *
     * @return RequestActor Актор.
     *
     * @throws ActionException AUTH_REQUIRED.
     */
    private function actor(): RequestActor
    {
        return $this->userAccess->requireActor();
    }
}
