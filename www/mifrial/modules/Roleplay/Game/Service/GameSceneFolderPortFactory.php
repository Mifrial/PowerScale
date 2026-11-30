<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameInvitationRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneFolderRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Сборка папок сцен.
 */
final class GameSceneFolderPortFactory
{
    /**
     * HTTP папок сцен.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameSceneFolderHttp Сценарий.
     *
     * @throws KernelException Если нет порта или шлюза.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameSceneFolderHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneFolderHttp(
            $this->userAccess($serviceLocator),
            $this->access($serviceLocator, $gateway),
            $this->folders($gateway),
            new GameSceneRepository($gateway),
        );
    }

    /**
     * Доменное дерево папок сцен.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameSceneFolders Сценарий.
     *
     * @throws KernelException Если нет шлюза.
     */
    public function createFolders(IServiceLocator $serviceLocator): GameSceneFolders
    {
        return $this->folders($this->smartTableGateway($serviceLocator));
    }

    /**
     * Доменное дерево папок из шлюза.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneFolders Сценарий.
     */
    private function folders(ISmartTableGateway $gateway): GameSceneFolders
    {
        $normalizer = new GameSceneFolderNormalizer();

        return new GameSceneFolders(
            new GameSceneFolderRepository($gateway),
            new GameSceneFolderTreeValidator($normalizer),
            $normalizer,
            $gateway,
        );
    }

    /**
     * Права сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneAccess Проверки.
     *
     * @throws KernelException Если порта нет.
     */
    private function access(IServiceLocator $serviceLocator, ISmartTableGateway $gateway): GameSceneAccess
    {
        return new GameSceneAccess(
            new GameAccess(
                $this->games($serviceLocator),
                new GameCardAccess(
                    new GameRepository($gateway),
                    new GameMemberRepository($gateway),
                    new GameInvitationRepository($gateway),
                ),
                new GameMemberRepository($gateway),
                new GameSessionRepository($gateway),
            ),
            new GameSceneRepository($gateway),
        );
    }

    /**
     * Шлюз таблиц.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если порта нет.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Game scene folders require ISmartTableGateway');
        }

        return $gateway;
    }

    /**
     * Фасад игр.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IGames Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function games(IServiceLocator $serviceLocator): IGames
    {
        $games = $serviceLocator->get(IGameContainer::class)->get(IGames::class);
        if (!$games instanceof IGames) {
            throw new KernelException('PORT_TYPE', 'Game scene folders require IGames');
        }

        return $games;
    }

    /**
     * Актор запроса.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Доступ.
     *
     * @throws KernelException Если порта нет.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Game scene folders require IUserAccess');
        }

        return $userAccess;
    }
}
