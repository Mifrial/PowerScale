<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceConflictException;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceRepository;

/**
 * Контекст трёхстороннего мерджа и точка его базы.
 */
final class RuleSpaceMergeContextService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Права актора.
     * @param IRuleSpaces $ruleSpaces Оператор миров.
     * @param RuleSpaceRepository $ruleSpaceRepository Sidecar.
     * @param RuleSpaceViewAssembler $viewAssembler JSON срезов.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IRuleSpaces $ruleSpaces,
        private readonly RuleSpaceRepository $ruleSpaceRepository,
        private readonly RuleSpaceViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Читает базу, источник и целевой срез мерджа.
     *
     * @param int $spaceId Игровое пространство.
     *
     * @return array<string, mixed> Контекст.
     *
     * @throws ActionException AUTH_REQUIRED или AUTH_DENIED.
     * @throws RuleSpaceInvalidException Если пространство не наследник или лента пуста.
     */
    public function getContext(int $spaceId): array
    {
        $game = $this->requireGameSpace($spaceId);
        [$parentId, $inheritedRevision, $mergeBaseRevision] = $this->requireDescendant($game);
        $parent = $this->ruleSpaces->get($parentId);
        $sourceRevision = $this->head($parentId);

        return [
            'base' => $this->revisionView($parent, $parentId, $mergeBaseRevision),
            'source' => $this->revisionView($parent, $parentId, $sourceRevision),
            'target' => $this->revisionView($game, $spaceId, $this->head($spaceId)),
            'inheritedFromSpaceId' => $parentId,
            'inheritedRevision' => $inheritedRevision,
            'mergeBaseRevision' => $mergeBaseRevision,
            'sourceRevision' => $sourceRevision,
        ];
    }

    /**
     * Продвигает базу мерджа до ревизии использованного источника.
     *
     * @param int $spaceId Игровое пространство.
     * @param int $revision Ревизия источника.
     * @param int $expectedMergeBase Ожидаемая текущая база.
     *
     * @return array<string, int> Новая база.
     *
     * @throws ActionException AUTH_REQUIRED или AUTH_DENIED.
     * @throws RuleSpaceConflictException Если база уже другая.
     * @throws RuleSpaceInvalidException Если ревизия недопустима.
     */
    public function setMergeBase(int $spaceId, int $revision, int $expectedMergeBase): array
    {
        $game = $this->requireGameSpace($spaceId);
        [$parentId, , $current] = $this->requireDescendant($game);
        if ($revision < 1 || $revision > $this->head($parentId) || $revision < $current) {
            throw new RuleSpaceInvalidException('Merge base revision is invalid');
        }

        if ($expectedMergeBase !== $current) {
            throw new RuleSpaceConflictException($expectedMergeBase, $current);
        }

        $this->ruleSpaceRepository->updateBySpaceId($spaceId, ['merge_base_revision' => $revision]);

        return ['mergeBaseRevision' => $revision];
    }

    /**
     * Проверяет право редактировать игровое пространство.
     *
     * @param int $spaceId Игровое пространство.
     *
     * @return RuleSpaceRecord Мир.
     *
     * @throws ActionException AUTH_REQUIRED или AUTH_DENIED.
     */
    private function requireGameSpace(int $spaceId): RuleSpaceRecord
    {
        $game = $this->ruleSpaces->get($spaceId);
        $this->userAccess->requireSelfOrKey($game->getOwnerId(), RuleSpacePermissionKeys::EDIT_ALL);

        return $game;
    }

    /**
     * Возвращает происхождение наследника.
     *
     * @param RuleSpaceRecord $game Мир.
     *
     * @return array{0: int, 1: int, 2: int} Родитель, ревизия форка и база мерджа.
     *
     * @throws RuleSpaceInvalidException Если это не наследник.
     */
    private function requireDescendant(RuleSpaceRecord $game): array
    {
        $parentId = $game->getInheritedFromSpaceId();
        $inheritedRevision = $game->getInheritedRevision();
        $mergeBaseRevision = $game->getMergeBaseRevision();
        if ($parentId === null || $inheritedRevision === null || $mergeBaseRevision === null) {
            throw new RuleSpaceInvalidException('Rule space is not a merge descendant');
        }

        return [$parentId, $inheritedRevision, $mergeBaseRevision];
    }

    /**
     * Голова ленты ревизий.
     *
     * @param int $spaceId Мир.
     *
     * @return int Номер.
     *
     * @throws RuleSpaceInvalidException Если лента пуста.
     */
    private function head(int $spaceId): int
    {
        $list = $this->ruleSpaces->getRevisionList($spaceId);
        if ($list === []) {
            throw new RuleSpaceInvalidException('Rule space has no revisions');
        }

        return $list[0]->getRevision();
    }

    /**
     * JSON среза ревизии.
     *
     * @param RuleSpaceRecord $record Мир.
     * @param int $spaceId Мир.
     * @param int $revision Номер.
     *
     * @return array<string, mixed> SpaceRevision.
     */
    private function revisionView(RuleSpaceRecord $record, int $spaceId, int $revision): array
    {
        return $this->viewAssembler->assembleRevision(
            $record,
            $this->ruleSpaces->getRevision($spaceId, $revision),
            $this->ruleSpaces->getCatalog($spaceId, $revision),
        );
    }
}
