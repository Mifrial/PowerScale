<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardDeck\Repository\CardDeckEntryRepository;
use Mifrial\Cards\CardDeck\Repository\CardDeckRepository;
use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка портов и HTTP-сценария CardDeck из локатора.
 */
final class CardDeckPortFactory
{
    /**
     * Создаёт порт колод.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDecks Порт.
     */
    public function createDecks(IServiceLocator $serviceLocator): ICardDecks
    {
        return new CardDecks(
            $this->deckRepository($serviceLocator),
            $this->entryRepository($serviceLocator),
            new CardDeckRules($this->manifests($serviceLocator)),
            $this->definitionsPort($serviceLocator),
            $this->setsPort($serviceLocator),
            $this->transactionRunner($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий колод.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDeckHttpService Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): CardDeckHttpService
    {
        $rules = new CardDeckRules($this->manifests($serviceLocator));

        return new CardDeckHttpService(
            $this->userAccess($serviceLocator),
            $this->decksPort($serviceLocator),
            new CardDeckViewAssembler(
                $this->definitionViewsPort($serviceLocator),
                $this->setsPort($serviceLocator),
            ),
            $rules,
            new CardDeckCandidates(
                $rules,
                $this->definitionsPort($serviceLocator),
                $this->setsPort($serviceLocator),
                $this->definitionViewsPort($serviceLocator),
            ),
        );
    }

    /**
     * HTTP-сценарий колод из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDeckHttpService Сценарий.
     */
    public function fromContainer(IServiceLocator $serviceLocator): CardDeckHttpService
    {
        $httpService = $serviceLocator->get(ICardDeckContainer::class)->get(CardDeckHttpService::class);
        if (!$httpService instanceof CardDeckHttpService) {
            throw new KernelException('PORT_TYPE', 'CardDeck HTTP service has a wrong type');
        }

        return $httpService;
    }

    /**
     * Репозиторий колод.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDeckRepository Репозиторий.
     */
    private function deckRepository(IServiceLocator $serviceLocator): CardDeckRepository
    {
        return new CardDeckRepository(
            $this->smartTableGateway($serviceLocator)->open(CardDeckTable::class)->records(),
        );
    }

    /**
     * Репозиторий состава.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDeckEntryRepository Репозиторий.
     */
    private function entryRepository(IServiceLocator $serviceLocator): CardDeckEntryRepository
    {
        return new CardDeckEntryRepository(
            $this->smartTableGateway($serviceLocator)->open(CardDeckEntryTable::class)->records(),
        );
    }

    /**
     * Транзакции SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ITransactionRunner Транзакции.
     */
    private function transactionRunner(IServiceLocator $serviceLocator): ITransactionRunner
    {
        return new SmartTableTransactionRunner($this->smartTableGateway($serviceLocator));
    }

    /**
     * Порт колод из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDecks Порт.
     */
    private function decksPort(IServiceLocator $serviceLocator): ICardDecks
    {
        $decks = $serviceLocator->get(ICardDeckContainer::class)->get(ICardDecks::class);
        if (!$decks instanceof ICardDecks) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires ICardDecks');
        }

        return $decks;
    }

    /**
     * Порт определений из контейнера CardSet.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitions Порт.
     */
    private function definitionsPort(IServiceLocator $serviceLocator): ICardDefinitions
    {
        $definitions = $serviceLocator->get(ICardSetContainer::class)->get(ICardDefinitions::class);
        if (!$definitions instanceof ICardDefinitions) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires ICardDefinitions');
        }

        return $definitions;
    }

    /**
     * Порт видов определений из контейнера CardSet.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitionViews Порт.
     */
    private function definitionViewsPort(IServiceLocator $serviceLocator): ICardDefinitionViews
    {
        $views = $serviceLocator->get(ICardSetContainer::class)->get(ICardDefinitionViews::class);
        if (!$views instanceof ICardDefinitionViews) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires ICardDefinitionViews');
        }

        return $views;
    }

    /**
     * Порт наборов из контейнера CardSet.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardSets Порт.
     */
    private function setsPort(IServiceLocator $serviceLocator): ICardSets
    {
        $sets = $serviceLocator->get(ICardSetContainer::class)->get(ICardSets::class);
        if (!$sets instanceof ICardSets) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires ICardSets');
        }

        return $sets;
    }

    /**
     * Манифесты из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $manifests = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$manifests instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires IRuleSetManifests');
        }

        return $manifests;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Шлюз SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'CardDeck requires ISmartTableGateway');
        }

        return $gateway;
    }
}
