<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\SpawnBestiaryInput;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;

/**
 * HTTP-сценарий спавна пачки существ.
 */
final class GameBestiarySpawnHttp
{
    private const MAX_COUNT = 50;

    /**
     * Собирает сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param IGames $games Игра и роль.
     * @param GameBestiarySpawner $spawner Спавн.
     * @param GameNpcVisibility $visibility Нормализация видимости.
     * @param GameBestiaryPacks $packs Подключённые вариации паков.
     * @param GameNpcFolders $folders Дерево папок NPC.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IGames $games,
        private readonly GameBestiarySpawner $spawner,
        private readonly GameNpcVisibility $visibility,
        private readonly GameBestiaryPacks $packs,
        private readonly GameNpcFolders $folders,
    ) {
    }

    /**
     * Запускает спавн пачки.
     *
     * @param SpawnBestiaryInput $input JSON.
     *
     * @return array<string, mixed> npcIds, creatureId, batchId.
     *
     * @throws ActionException AUTH_REQUIRED, INVALID_PARAMS или GAME_NOT_FOUND.
     * @throws GameInvalidException Если дерево папок битое.
     */
    public function spawn(SpawnBestiaryInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->assertEditor($input->gameId, $actor);
        $count = $this->assertCount($input->count);
        $names = $this->assertNames($input->names);
        $key = trim($input->idempotencyKey);
        if ($key === '') {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: idempotencyKey');
        }

        $folderCode = $this->folders->ensureExtrasFolder($input->gameId);

        $visibility = $input->visibility->isPresent()
            ? $input->visibility->getValue()
            : ['scope' => 'all', 'userIds' => [], 'sections' => []];
        $variationId = $input->variationId->isPresent() ? $input->variationId->getValue() : null;
        if ($variationId !== null) {
            $this->packs->assertSpawnAllowed($input->gameId, $variationId, $input->creatureId, $actor);
        }

        return $this->spawner->spawnBatch(
            $input->gameId,
            $input->creatureId,
            $count,
            $names,
            $input->sessionId->isPresent() ? $input->sessionId->getValue() : null,
            $key,
            $this->visibility->normalize($visibility),
            $actor->getUserId(),
            $variationId,
            $input->acknowledgeLoss->isPresent() ? $input->acknowledgeLoss->getValue() : false,
            $folderCode,
        );
    }

    /**
     * Число экземпляров в допустимых границах.
     *
     * @param int $count Ввод.
     *
     * @return int Число.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function assertCount(int $count): int
    {
        if ($count < 1 || $count > self::MAX_COUNT) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: count');
        }

        return $count;
    }

    /**
     * Явные имена: пустая строка — маска «Имя #N» для этой позиции, пустой массив — маска для всех.
     *
     * @param array<mixed> $names Ввод.
     *
     * @return array<int, string> Имена.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function assertNames(array $names): array
    {
        $result = [];
        foreach ($names as $name) {
            if (!is_string($name)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: names');
            }

            $result[] = trim($name);
        }

        return $result;
    }

    /**
     * game.edit этой игры или game.edit_all.
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если права нет.
     */
    private function assertEditor(int $gameId, RequestActor $actor): void
    {
        if ($actor->hasKey(GamePermissionKeys::EDIT_ALL)) {
            return;
        }

        $game = $this->games->get($gameId);
        $role = null;
        try {
            $role = $this->games->getMember($gameId, $actor->getUserId())->getRole();
        } catch (GameNotFoundException) {
            $role = null;
        }

        $keys = GamePermissionKeys::keysFor($game->getOwnerId() === $actor->getUserId(), $role);
        if (!in_array(GamePermissionKeys::EDIT, $keys, true)) {
            throw new GameNotFoundException();
        }
    }
}
