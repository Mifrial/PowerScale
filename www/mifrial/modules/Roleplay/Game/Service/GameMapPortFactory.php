<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Event\Interface\Container\IEventContainer;
use Mifrial\Core\Event\Interface\Service\IEventManager;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameInvitationRepository;
use Mifrial\Roleplay\Game\Repository\GameMapFolderRepository;
use Mifrial\Roleplay\Game\Repository\GameMapRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Map\Interface\Container\IMapContainer;
use Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews;

/**
 * Сборка сервисов набора карт игры.
 */
final class GameMapPortFactory
{
    /**
     * HTTP набора карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameMapHttp Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameMapHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameMapHttp(
            $this->userAccess($serviceLocator),
            new GameMapService(
                $this->access($serviceLocator, $gateway),
                new GameMapRepository($gateway),
                $this->mapViews($serviceLocator),
                $this->transactionRunner($serviceLocator),
                $this->mutator($serviceLocator, $gateway),
            ),
            new GameMapViewAssembler($this->mapViews($serviceLocator)),
        );
    }

    /**
     * HTTP папок набора карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameMapFolderHttp Сценарий.
     */
    public function createFolderHttp(IServiceLocator $serviceLocator): GameMapFolderHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $normalizer = new GameMapFolderNormalizer();

        return new GameMapFolderHttp(
            $this->userAccess($serviceLocator),
            $this->access($serviceLocator, $gateway),
            new GameMapFolders(
                new GameMapFolderRepository($gateway),
                new GameMapFolderTreeValidator($normalizer),
                $normalizer,
                $gateway,
            ),
            new GameMapRepository($gateway),
        );
    }

    /**
     * Права набора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameMapAccess Проверки.
     */
    private function access(IServiceLocator $serviceLocator, ISmartTableGateway $gateway): GameMapAccess
    {
        return new GameMapAccess(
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
            new GameMapRepository($gateway),
        );
    }

    /**
     * Журнал изменений набора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameMapMutator Сервис.
     *
     * @throws KernelException Если нет порта событий.
     */
    private function mutator(IServiceLocator $serviceLocator, ISmartTableGateway $gateway): GameMapMutator
    {
        $events = $this->events($serviceLocator);
        // Мутация может идти раньше, чем клиент откроет SSE: подписка нужна заранее.
        GameDeliveryListener::register(
            $events,
            (new GameDeliveryPortFactory())->create($serviceLocator),
        );

        return new GameMapMutator(
            new GameCommandRepository($gateway),
            new GameSessionRepository($gateway),
            new GameDeliverySignal($events),
        );
    }

    /**
     * Порт чтения карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IMapSharedViews Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function mapViews(IServiceLocator $serviceLocator): IMapSharedViews
    {
        $port = $serviceLocator->get(IMapContainer::class)->get(IMapSharedViews::class);
        if (!$port instanceof IMapSharedViews) {
            throw new KernelException('PORT_TYPE', 'Game map requires IMapSharedViews');
        }

        return $port;
    }

    /**
     * События приложения.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IEventManager Менеджер.
     *
     * @throws KernelException Если порта нет.
     */
    private function events(IServiceLocator $serviceLocator): IEventManager
    {
        $events = $serviceLocator->get(IEventContainer::class)->get(IEventManager::class);
        if (!$events instanceof IEventManager) {
            throw new KernelException('PORT_TYPE', 'Game map requires IEventManager');
        }

        return $events;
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
            throw new KernelException('PORT_TYPE', 'Game map requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Фасад игры.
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
            throw new KernelException('PORT_TYPE', 'Game map requires IGames');
        }

        return $games;
    }

    /**
     * Единица работы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ITransactionRunner Runner.
     */
    private function transactionRunner(IServiceLocator $serviceLocator): ITransactionRunner
    {
        return new SmartTableTransactionRunner($this->smartTableGateway($serviceLocator));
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
            throw new KernelException('PORT_TYPE', 'Game map requires ISmartTableGateway');
        }

        return $gateway;
    }
}
