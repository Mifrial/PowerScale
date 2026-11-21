<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\CreateGameInput;
use Mifrial\Roleplay\Game\Dto\Action\CreateGameWithSpaceInput;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceNotFoundException;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Service\RuleSpacePermissionKeys;

/**
 * Создаёт игру вместе с наследником основного пространства правил.
 */
final class GameSpaceFork
{
    /**
     * Создаёт сценарий форка.
     *
     * @param IUserAccess $userAccess Права актора.
     * @param IRuleSpaces $ruleSpaces Оператор миров.
     * @param GameHttp $gameHttp Создание игры.
     * @param ISmartTableGateway $smartTableGateway Транзакция.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IRuleSpaces $ruleSpaces,
        private readonly GameHttp $gameHttp,
        private readonly ISmartTableGateway $smartTableGateway,
    ) {
    }

    /**
     * Форкит мир и создаёт игру в одной транзакции.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     *
     * @return array<string, mixed> Карточка игры.
     *
     * @throws ActionException AUTH_REQUIRED или AUTH_DENIED.
     * @throws GameInvalidException Если вход или голова родителя изменились.
     * @throws GameNotFoundException Если родителя нет.
     */
    public function create(CreateGameWithSpaceInput $input): array
    {
        $actor = $this->userAccess->requireKey(GamePermissionKeys::CREATE);
        $parent = $this->requireParent($input->inheritFromSpaceId);
        $this->assertHead($input, $parent);

        return $this->smartTableGateway->transaction(
            fn (): array => $this->forkAndCreate($input, $actor->getUserId()),
        );
    }

    /**
     * Проверяет право читать родителя.
     *
     * @param int $parentId Родитель.
     *
     * @return RuleSpaceRecord Родитель.
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameInvalidException Если запись битая.
     * @throws GameNotFoundException Если родителя нет.
     */
    private function requireParent(int $parentId): RuleSpaceRecord
    {
        try {
            $parent = $this->ruleSpaces->get($parentId);
        } catch (RuleSpaceNotFoundException $exception) {
            throw new GameNotFoundException('Parent rule space was not found', $exception);
        } catch (RuleSpaceInvalidException $exception) {
            throw new GameInvalidException('Parent rule space is invalid', $exception);
        }

        $this->userAccess->requireSelfOrKey($parent->getOwnerId(), RuleSpacePermissionKeys::VIEW_ALL);

        return $parent;
    }

    /**
     * Сверяет ожидаемую голову родителя с текущей.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     * @param RuleSpaceRecord $parent Родитель.
     *
     * @return void
     *
     * @throws GameInvalidException Если ревизий нет или голова другая.
     * @throws GameNotFoundException Если лента недоступна.
     */
    private function assertHead(CreateGameWithSpaceInput $input, RuleSpaceRecord $parent): void
    {
        try {
            $list = $this->ruleSpaces->getRevisionList($parent->getId());
        } catch (RuleSpaceNotFoundException $exception) {
            throw new GameNotFoundException('Parent rule space was not found', $exception);
        } catch (RuleSpaceInvalidException $exception) {
            throw new GameInvalidException('Parent revision feed is invalid', $exception);
        }

        if ($list === []) {
            throw new GameInvalidException('Parent rule space has no revisions');
        }

        if ($input->inheritRevision !== $list[0]->getRevision()) {
            throw new GameInvalidException('Parent rule space head is different');
        }
    }

    /**
     * Форкит мир и создаёт игру внутри открытой транзакции.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     * @param int $ownerUserId Владелец.
     *
     * @return array<string, mixed> Карточка игры.
     *
     * @throws GameInvalidException Если форк изменил базу.
     * @throws GameNotFoundException Если источник форка исчез.
     */
    private function forkAndCreate(CreateGameWithSpaceInput $input, int $ownerUserId): array
    {
        $record = $this->fork($input, $ownerUserId);
        $this->assertFork($record, $input);

        return $this->gameHttp->create($this->newGameInput($input, $record->getId()));
    }

    /**
     * Создаёт мир-наследника.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     * @param int $ownerUserId Владелец.
     *
     * @return RuleSpaceRecord Наследник.
     *
     * @throws GameInvalidException Если код или имя недопустимы.
     * @throws GameNotFoundException Если родителя нет.
     */
    private function fork(CreateGameWithSpaceInput $input, int $ownerUserId): RuleSpaceRecord
    {
        try {
            return $this->ruleSpaces->add(
                'game-' . bin2hex(random_bytes(8)),
                'Игра: ' . $input->name,
                $ownerUserId,
                $input->description ?? $input->shortDescription ?? '',
                $input->inheritFromSpaceId,
            );
        } catch (RuleSpaceInvalidException $exception) {
            throw new GameInvalidException('Game rule space could not be forked', $exception);
        } catch (RuleSpaceNotFoundException $exception) {
            throw new GameNotFoundException('Parent rule space was not found', $exception);
        }
    }

    /**
     * Проверяет, что форк скопировал запрошенную голову.
     *
     * @param RuleSpaceRecord $record Наследник.
     * @param CreateGameWithSpaceInput $input JSON.
     *
     * @return void
     *
     * @throws GameInvalidException Если база форка другая.
     */
    private function assertFork(RuleSpaceRecord $record, CreateGameWithSpaceInput $input): void
    {
        if (
            $record->getInheritedFromSpaceId() !== $input->inheritFromSpaceId
            || $record->getInheritedRevision() !== $input->inheritRevision
            || $record->getMergeBaseRevision() !== $input->inheritRevision
        ) {
            throw new GameInvalidException('Fork base has changed');
        }
    }

    /**
     * Собирает обычный вход создания игры.
     *
     * @param CreateGameWithSpaceInput $input JSON.
     * @param int $spaceId Наследник.
     *
     * @return CreateGameInput Вход game.create.
     */
    private function newGameInput(CreateGameWithSpaceInput $input, int $spaceId): CreateGameInput
    {
        return new CreateGameInput(
            $input->name,
            $input->status,
            $input->visibility,
            $input->joinPolicy,
            $spaceId,
            1,
            $input->osPointsLimit,
            $input->olPointsLimit,
            $input->orPointsLimit,
            $input->moneyLimit,
            $input->shortDescription,
            $input->description,
        );
    }
}
