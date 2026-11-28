<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneDetail;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;

/**
 * Собирает полный снимок игровой сцены без JSON-маппинга.
 */
final class GameSceneDetailService
{
    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $accessService Доступ.
     * @param GameSceneBoardRepository $boardRepository Поля.
     * @param GameSceneElementRepository $elementRepository Элементы.
     * @param GameSceneEnclosureRepository $enclosureRepository Вложения.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $accessService,
        private readonly GameSceneBoardRepository $boardRepository,
        private readonly GameSceneElementRepository $elementRepository,
        private readonly GameSceneEnclosureRepository $enclosureRepository,
    ) {
    }

    /**
     * Загружает сцену.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     *
     * @return GameSceneDetail Снимок.
     */
    public function load(RequestActor $actor, int $sceneId): GameSceneDetail
    {
        $sceneRecord = $this->accessService->requireSceneForView($actor, $sceneId);
        $boards = $this->boardRepository->findByScene($sceneId);
        $boardIds = $this->boardIds($boards);

        return new GameSceneDetail(
            $sceneRecord,
            $boards,
            $this->elementRepository->findByBoardIds($boardIds),
            $this->enclosureRepository->findByParentBoardIds($boardIds),
            $this->accessService->canEdit($actor, $sceneRecord),
        );
    }

    /**
     * Id полей.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     *
     * @return array<int, int> Id.
     */
    private function boardIds(array $boards): array
    {
        $ids = [];
        foreach ($boards as $boardRecord) {
            $ids[] = $boardRecord->getId();
        }

        return $ids;
    }
}
