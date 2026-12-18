<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

/**
 * Сборка портов и HTTP-сценария шага 4 из локатора.
 */
final class CardTablePortFactory
{
    /**
     * Создаёт порт жизненного цикла.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTables Порт.
     */
    public function createTables(IServiceLocator $serviceLocator): ICardTables
    {
        $deps = new CardTableDependencyFactory();

        return new CardTables(
            $deps->tableRepository($serviceLocator),
            $deps->seatRepository($serviceLocator),
            $deps->setupRepository($serviceLocator),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->setupRules($serviceLocator),
            $deps->snapshotReader($serviceLocator),
            $deps->decks($serviceLocator),
            new CardTableShuffler(),
            $deps->transactionRunner($serviceLocator),
            $deps->metaFactory($serviceLocator),
            $deps->deliveryRepository($serviceLocator),
            $deps->definitions($serviceLocator),
            $deps->counterRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт стульев и сетапа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableSeats Порт.
     */
    public function createSeats(IServiceLocator $serviceLocator): ICardTableSeats
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableSeats(
            $deps->tableRepository($serviceLocator),
            $deps->seatRepository($serviceLocator),
            $deps->setupRepository($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->setupRules($serviceLocator),
            $deps->transactionRunner($serviceLocator),
            $deps->metaFactory($serviceLocator),
            $deps->deliveryRepository($serviceLocator),
            $deps->counterRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт команд.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableCommands Порт.
     */
    public function createCommands(IServiceLocator $serviceLocator): ICardTableCommands
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableCommands(
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            new CardTableZoneOrder(),
            new CardTableShuffler(),
            $deps->mutationRunner($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableHttpService Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): CardTableHttpService
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableHttpService(
            $deps->userAccess($serviceLocator),
            $deps->tablesPort($serviceLocator),
            $deps->seatsPort($serviceLocator),
            $deps->commandsPort($serviceLocator),
            new CardTableHttpResponder(
                $deps->tablesPort($serviceLocator),
                new CardTableViewAssembler($deps->definitionViews($serviceLocator), $deps->rules($serviceLocator)),
                (new CardTableChatPortFactory())->createJournal($serviceLocator),
            ),
        );
    }

    /**
     * Создаёт цикл SSE-потока стола.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableDeliverySync Поток.
     */
    public function createSync(IServiceLocator $serviceLocator): CardTableDeliverySync
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableDeliverySync(
            $deps->userAccess($serviceLocator),
            $deps->delivery($serviceLocator),
            new SystemCardTableSyncClock(),
        );
    }

    /**
     * HTTP-сценарий из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableHttpService Сценарий.
     */
    public function fromContainer(IServiceLocator $serviceLocator): CardTableHttpService
    {
        $httpService = $serviceLocator->get(ICardTableContainer::class)->get(CardTableHttpService::class);
        if (!$httpService instanceof CardTableHttpService) {
            throw new KernelException('PORT_TYPE', 'CardTable HTTP service has a wrong type');
        }

        return $httpService;
    }
}
