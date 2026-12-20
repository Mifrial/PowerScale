<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

/**
 * Сборка новых портов инструментов и HTTP-сервисов шага 5 из локатора.
 */
final class CardTableToolsPortFactory
{
    /**
     * Создаёт порт счётчиков.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableCounters Порт.
     */
    public function createCounters(IServiceLocator $serviceLocator): ICardTableCounters
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableCounters(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            $deps->counterRepository($serviceLocator),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт оверрайдов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableOverrides Порт.
     */
    public function createOverrides(IServiceLocator $serviceLocator): ICardTableOverrides
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableOverrides(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            $deps->overrideRules($serviceLocator),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->overrideRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт связей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableLinks Порт.
     */
    public function createLinks(IServiceLocator $serviceLocator): ICardTableLinks
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableLinks(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            new CardTableLinkRules(),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->linkRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт фишек.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableTokens Порт.
     */
    public function createTokens(IServiceLocator $serviceLocator): ICardTableTokens
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableTokens(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            $deps->overrideRules($serviceLocator),
            new CardTableZoneOrder(),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->overrideRepository($serviceLocator),
            $deps->counterRepository($serviceLocator),
            $deps->linkRepository($serviceLocator),
            $deps->definitions($serviceLocator),
            $deps->sets($serviceLocator),
        );
    }

    /**
     * Создаёт порт стека.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableStack Порт.
     */
    public function createStack(IServiceLocator $serviceLocator): ICardTableStack
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableStack(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            new CardTableZoneOrder(),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт массовых команд.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableBulk Порт.
     */
    public function createBulk(IServiceLocator $serviceLocator): ICardTableBulk
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableBulk(
            $deps->mutationRunner($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            $deps->toolRules($serviceLocator),
            new CardTableZoneOrder(),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
        );
    }

    /**
     * Создаёт порт прогресса.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableProgress Порт.
     */
    public function createProgress(IServiceLocator $serviceLocator): ICardTableProgress
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableProgress($deps->mutationRunner($serviceLocator), $deps->toolRules($serviceLocator));
    }

    /**
     * Создаёт порт показа карт и заявок.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableOffers Порт.
     */
    public function createOffers(IServiceLocator $serviceLocator): ICardTableOffers
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableOffers(
            $deps->mutationRunner($serviceLocator),
            $deps->rules($serviceLocator),
            $deps->zoneResolver($serviceLocator),
            new CardTableZoneOrder(),
            $deps->zoneRepository($serviceLocator),
            $deps->instanceRepository($serviceLocator),
            $deps->offerRepository($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий инструментов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableToolsHttpService Сценарий.
     */
    public function createToolsHttp(IServiceLocator $serviceLocator): CardTableToolsHttpService
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableToolsHttpService(
            $deps->userAccess($serviceLocator),
            $deps->countersPort($serviceLocator),
            $deps->overridesPort($serviceLocator),
            $deps->linksPort($serviceLocator),
            $deps->offersPort($serviceLocator),
            $this->responder($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий фишек.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableTokensHttpService Сценарий.
     */
    public function createTokensHttp(IServiceLocator $serviceLocator): CardTableTokensHttpService
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableTokensHttpService(
            $deps->userAccess($serviceLocator),
            $deps->tokensPort($serviceLocator),
            $this->responder($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий потока.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableFlowHttpService Сценарий.
     */
    public function createFlowHttp(IServiceLocator $serviceLocator): CardTableFlowHttpService
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableFlowHttpService(
            $deps->userAccess($serviceLocator),
            $deps->stackPort($serviceLocator),
            $deps->bulkPort($serviceLocator),
            $deps->progressPort($serviceLocator),
            $this->responder($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий инструментов из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableToolsHttpService Сценарий.
     */
    public function fromToolsContainer(IServiceLocator $serviceLocator): CardTableToolsHttpService
    {
        $service = $serviceLocator->get(ICardTableContainer::class)->get(CardTableToolsHttpService::class);
        if (!$service instanceof CardTableToolsHttpService) {
            throw new KernelException('PORT_TYPE', 'CardTable HTTP service has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP-сценарий фишек из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableTokensHttpService Сценарий.
     */
    public function fromTokensContainer(IServiceLocator $serviceLocator): CardTableTokensHttpService
    {
        $service = $serviceLocator->get(ICardTableContainer::class)->get(CardTableTokensHttpService::class);
        if (!$service instanceof CardTableTokensHttpService) {
            throw new KernelException('PORT_TYPE', 'CardTable HTTP service has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP-сценарий потока из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableFlowHttpService Сценарий.
     */
    public function fromFlowContainer(IServiceLocator $serviceLocator): CardTableFlowHttpService
    {
        $service = $serviceLocator->get(ICardTableContainer::class)->get(CardTableFlowHttpService::class);
        if (!$service instanceof CardTableFlowHttpService) {
            throw new KernelException('PORT_TYPE', 'CardTable HTTP service has a wrong type');
        }

        return $service;
    }

    /**
     * Пост-обработчик HTTP с журналом из контейнера Chat.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableHttpResponder Пост-обработчик.
     */
    private function responder(IServiceLocator $serviceLocator): CardTableHttpResponder
    {
        $deps = new CardTableDependencyFactory();

        return new CardTableHttpResponder(
            $deps->tablesPort($serviceLocator),
            new CardTableViewAssembler($deps->definitionViews($serviceLocator), $deps->rules($serviceLocator)),
            (new CardTableChatPortFactory())->createJournal($serviceLocator),
        );
    }
}
