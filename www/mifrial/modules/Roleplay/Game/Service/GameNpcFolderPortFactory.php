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
use Mifrial\Roleplay\Game\Repository\GameNpcFolderRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcOrderRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;

/**
 * Сборка папок NPC. Не шестнадцатый метод GamePortFactory.
 */
final class GameNpcFolderPortFactory
{
    /**
     * HTTP папок NPC.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameNpcFolderHttp Сценарий.
     *
     * @throws KernelException Если нет порта или шлюза.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameNpcFolderHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $access = $this->projectionAccess($serviceLocator, $gateway);
        $npcRepository = new GameNpcRepository($gateway);

        return new GameNpcFolderHttp(
            $this->userAccess($serviceLocator),
            $access,
            $this->folders($gateway),
            new GameNpcFolderCounts(
                $npcRepository,
                $access,
                new GameNpcCandidateSearch(
                    $npcRepository,
                    new GameNpcTagRepository($gateway),
                    new GameNpcTagNormalizer(),
                ),
            ),
            new GameNpcRepository($gateway),
        );
    }

    /**
     * HTTP порядка NPC в папке.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameNpcOrderHttp Сценарий.
     *
     * @throws KernelException Если нет порта или шлюза.
     */
    public function createOrderHttp(IServiceLocator $serviceLocator): GameNpcOrderHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameNpcOrderHttp(
            $this->userAccess($serviceLocator),
            $this->projectionAccess($serviceLocator, $gateway),
            $this->folders($gateway),
            new GameNpcRepository($gateway),
            new GameNpcOrderRepository($gateway),
        );
    }

    /**
     * Доменное дерево папок.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameNpcFolders Сценарий.
     *
     * @throws KernelException Если нет шлюза.
     */
    public function createFolders(IServiceLocator $serviceLocator): GameNpcFolders
    {
        return $this->folders($this->smartTableGateway($serviceLocator));
    }

    /**
     * Доменное дерево папок из шлюза.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameNpcFolders Сценарий.
     */
    private function folders(ISmartTableGateway $gateway): GameNpcFolders
    {
        $normalizer = new GameNpcFolderNormalizer();

        return new GameNpcFolders(
            new GameNpcFolderRepository($gateway),
            new GameNpcFolderTreeValidator($normalizer),
            $normalizer,
            $gateway,
        );
    }

    /**
     * Проверка доступа к игре и NPC.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameProjectionAccess Проверки.
     *
     * @throws KernelException Если порта нет.
     */
    private function projectionAccess(
        IServiceLocator $serviceLocator,
        ISmartTableGateway $gateway,
    ): GameProjectionAccess {
        return new GameProjectionAccess($this->games($serviceLocator), $this->cardAccess($gateway));
    }

    /**
     * Видимость карточки.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameCardAccess Фильтр.
     */
    private function cardAccess(ISmartTableGateway $gateway): GameCardAccess
    {
        return new GameCardAccess(
            new GameRepository($gateway),
            new GameMemberRepository($gateway),
            new GameInvitationRepository($gateway),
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
            throw new KernelException('PORT_TYPE', 'Game npc folders require ISmartTableGateway');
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
            throw new KernelException('PORT_TYPE', 'Game npc folders require IGames');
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
            throw new KernelException('PORT_TYPE', 'Game npc folders require IUserAccess');
        }

        return $userAccess;
    }
}
