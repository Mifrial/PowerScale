<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\ReorderGameNpcInput;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcOrderRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Порядок НПС внутри папки: позиции пишутся без изменения версии листа.
 */
final class GameNpcOrderHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameProjectionAccess $projectionAccess Доступ к игре.
     * @param GameNpcFolders $folders Папки игры.
     * @param GameNpcRepository $npcs Строки NPC.
     * @param GameNpcOrderRepository $orderRepository Запись порядка.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameProjectionAccess $projectionAccess,
        private readonly GameNpcFolders $folders,
        private readonly GameNpcRepository $npcs,
        private readonly GameNpcOrderRepository $orderRepository,
    ) {
    }

    /**
     * Переставляет NPC внутри папки и возвращает новые позиции.
     *
     * @param ReorderGameNpcInput $input JSON.
     *
     * @return array<string, mixed> positions.
     *
     * @throws ActionException AUTH_REQUIRED, GAME_NOT_FOUND или INVALID_PARAMS.
     * @throws GameNotFoundException Если NPC или папки нет.
     */
    public function reorder(ReorderGameNpcInput $input): array
    {
        $this->assertEditor($input->gameId);
        $folderCode = $this->folders->assertCode($input->gameId, $input->folderCode);
        if (!in_array($input->placement, ['before', 'after'], true)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: placement');
        }

        $order = $this->orderedIds($input->gameId, $folderCode);
        if (!in_array($input->npcId, $order, true)) {
            throw new GameNotFoundException();
        }

        $order = $this->placed($order, $input);
        $positions = [];
        foreach ($order as $index => $npcId) {
            $positions[$npcId] = $index;
        }

        $this->orderRepository->setSortOrders($positions);

        return ['positions' => $this->positionsJson($positions)];
    }

    /**
     * Порядок NPC папки: sortOrder, затем id.
     *
     * @param int $gameId Игра.
     * @param string $folderCode Папка.
     *
     * @return array<int, int> Id по порядку.
     */
    private function orderedIds(int $gameId, string $folderCode): array
    {
        $records = array_values(array_filter(
            $this->npcs->getListByGame($gameId),
            static fn (GameNpcRecord $record): bool => $record->getFolderCode() === $folderCode,
        ));
        usort(
            $records,
            static fn (GameNpcRecord $left, GameNpcRecord $right): int =>
                $left->getSortOrder() <=> $right->getSortOrder() ?: $left->getId() <=> $right->getId(),
        );

        return array_map(static fn (GameNpcRecord $record): int => $record->getId(), $records);
    }

    /**
     * Убирает NPC из текущего места и вставляет рядом с целью.
     *
     * @param array<int, int> $order Текущий порядок.
     * @param ReorderGameNpcInput $input Вход.
     *
     * @return array<int, int> Новый порядок.
     */
    private function placed(array $order, ReorderGameNpcInput $input): array
    {
        $sourceIndex = array_search($input->npcId, $order, true);
        if ($sourceIndex === false) {
            return $order;
        }

        array_splice($order, $sourceIndex, 1);
        $targetIndex = $input->targetNpcId === null
            ? count($order)
            : array_search($input->targetNpcId, $order, true);
        if ($targetIndex === false) {
            $targetIndex = count($order);
        }

        $insertAt = $targetIndex + ($input->placement === 'after' ? 1 : 0);
        array_splice($order, $insertAt, 0, [$input->npcId]);

        return $order;
    }

    /**
     * JSON новых позиций.
     *
     * @param array<int, int> $positions id NPC и их позиции.
     *
     * @return array<int, array<string, int>> JSON.
     */
    private function positionsJson(array $positions): array
    {
        return array_map(
            static fn (int $npcId, int $sortOrder): array => ['npcId' => $npcId, 'sortOrder' => $sortOrder],
            array_keys($positions),
            $positions,
        );
    }

    /**
     * Проверяет право вести игру.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если прав нет.
     */
    private function assertEditor(int $gameId): void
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
    }
}
