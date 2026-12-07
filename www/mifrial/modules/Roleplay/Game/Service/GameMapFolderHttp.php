<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\GetGameMapFoldersInput;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameMapToFolderInput;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameMapFoldersInput;
use Mifrial\Roleplay\Game\Dto\GameMapFolderRecord;
use Mifrial\Roleplay\Game\Dto\GameMapRecord;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameMapRepository;

/**
 * HTTP-сценарий папок набора карт: дерево, сохранение структуры и перенос.
 */
final class GameMapFolderHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameMapAccess $access Права набора.
     * @param GameMapFolders $folders Дерево папок.
     * @param GameMapRepository $maps Строки набора.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameMapAccess $access,
        private readonly GameMapFolders $folders,
        private readonly GameMapRepository $maps,
    ) {
    }

    /**
     * Возвращает дерево папок набора карт игры.
     *
     * @param GetGameMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> folders.
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если игры нет или карточка скрыта.
     */
    public function getFolders(GetGameMapFoldersInput $input): array
    {
        $this->access->requireGameForView($this->actor(), $input->gameId);

        return ['folders' => $this->foldersJson($this->folders->getList($input->gameId))];
    }

    /**
     * Полностью заменяет дерево папок игры.
     *
     * @param SaveGameMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameNotFoundException Если игры нет или права нет.
     */
    public function saveFolders(SaveGameMapFoldersInput $input): array
    {
        $this->access->requireGameForWrite($this->actor(), $input->gameId);
        $this->folders->save($input->gameId, $input->folders);

        return [];
    }

    /**
     * Переносит карту набора в папку.
     *
     * @param MoveGameMapToFolderInput $input JSON.
     *
     * @return array<string, mixed> worldMapId и folderCode.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameNotFoundException Если игры или строки нет.
     */
    public function moveToFolder(MoveGameMapToFolderInput $input): array
    {
        $this->access->requireGameForWrite($this->actor(), $input->gameId);
        $folderCode = $this->folders->assertCode($input->gameId, $input->folderCode);
        $map = $this->mapOfGame($input->gameId, $input->worldMapId);
        if ($map->getFolderCode() === $folderCode) {
            return $this->movedJson($map->getId(), $folderCode);
        }

        $updated = $this->maps->setFolder($input->worldMapId, $folderCode);

        return $this->movedJson($updated->getId(), $updated->getFolderCode());
    }

    /**
     * Проверяет принадлежность строки игре.
     *
     * @param int $gameId Игра.
     * @param int $worldMapId Строка набора.
     *
     * @return GameMapRecord Строка.
     *
     * @throws GameNotFoundException Если строки нет в игре.
     */
    private function mapOfGame(int $gameId, int $worldMapId): GameMapRecord
    {
        return $this->maps->getById($gameId, $worldMapId);
    }

    /**
     * JSON дерева.
     *
     * @param array<int, GameMapFolderRecord> $folders Папки.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function foldersJson(array $folders): array
    {
        return array_map(
            static fn (GameMapFolderRecord $folder): array => [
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
     * @param int $worldMapId Строка набора.
     * @param string $folderCode Код папки.
     *
     * @return array<string, mixed> JSON.
     */
    private function movedJson(int $worldMapId, string $folderCode): array
    {
        return [
            'worldMapId' => $worldMapId,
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
