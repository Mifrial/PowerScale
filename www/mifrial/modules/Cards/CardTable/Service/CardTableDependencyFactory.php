<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Cards\CardTable\Repository\CardCounterRepository;
use Mifrial\Cards\CardTable\Repository\CardInstanceRepository;
use Mifrial\Cards\CardTable\Repository\CardLinkRepository;
use Mifrial\Cards\CardTable\Repository\CardOverrideRepository;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Repository\CardTableOfferRepository;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSetupRepository;
use Mifrial\Cards\CardTable\Repository\CardZoneRepository;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardTableOfferTable;
use Mifrial\Cards\CardTable\Table\CardTableSeatTable;
use Mifrial\Cards\CardTable\Table\CardTableSetupTable;
use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Table\CardZoneTable;
use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Core\User\Interface\Service\IUserAccounts;

/**
 * Общая сборка зависимостей Cards/CardTable из локатора.
 */
final class CardTableDependencyFactory
{
    /**
     * Шлюз SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     */
    public function gateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ISmartTableGateway');
        }

        return $gateway;
    }

    /**
     * Репозиторий столов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableRepository Репозиторий.
     */
    public function tableRepository(IServiceLocator $serviceLocator): CardTableRepository
    {
        $opened = $this->gateway($serviceLocator)->open(CardTableTable::class);

        return new CardTableRepository($opened->records(), $opened->conditionalRecords());
    }

    /**
     * Репозиторий стульев.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableSeatRepository Репозиторий.
     */
    public function seatRepository(IServiceLocator $serviceLocator): CardTableSeatRepository
    {
        return new CardTableSeatRepository($this->records($serviceLocator, CardTableSeatTable::class));
    }

    /**
     * Репозиторий сетапа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableSetupRepository Репозиторий.
     */
    public function setupRepository(IServiceLocator $serviceLocator): CardTableSetupRepository
    {
        return new CardTableSetupRepository($this->records($serviceLocator, CardTableSetupTable::class));
    }

    /**
     * Репозиторий зон.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardZoneRepository Репозиторий.
     */
    public function zoneRepository(IServiceLocator $serviceLocator): CardZoneRepository
    {
        return new CardZoneRepository($this->records($serviceLocator, CardZoneTable::class));
    }

    /**
     * Репозиторий экземпляров.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardInstanceRepository Репозиторий.
     */
    public function instanceRepository(IServiceLocator $serviceLocator): CardInstanceRepository
    {
        return new CardInstanceRepository($this->records($serviceLocator, CardInstanceTable::class));
    }

    /**
     * Репозиторий счётчиков.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardCounterRepository Репозиторий.
     */
    public function counterRepository(IServiceLocator $serviceLocator): CardCounterRepository
    {
        return new CardCounterRepository($this->records($serviceLocator, CardCounterTable::class));
    }

    /**
     * Репозиторий оверрайдов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardOverrideRepository Репозиторий.
     */
    public function overrideRepository(IServiceLocator $serviceLocator): CardOverrideRepository
    {
        return new CardOverrideRepository($this->records($serviceLocator, CardOverrideTable::class));
    }

    /**
     * Репозиторий связей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardLinkRepository Репозиторий.
     */
    public function linkRepository(IServiceLocator $serviceLocator): CardLinkRepository
    {
        return new CardLinkRepository($this->records($serviceLocator, CardLinkTable::class));
    }

    /**
     * Репозиторий outbox-строк доставки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableDeliveryRepository Репозиторий.
     */
    public function deliveryRepository(IServiceLocator $serviceLocator): CardTableDeliveryRepository
    {
        return new CardTableDeliveryRepository($this->records($serviceLocator, CardTableDeliveryTable::class));
    }

    /**
     * Репозиторий показанных карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableOfferRepository Репозиторий.
     */
    public function offerRepository(IServiceLocator $serviceLocator): CardTableOfferRepository
    {
        return new CardTableOfferRepository($this->records($serviceLocator, CardTableOfferTable::class));
    }

    /**
     * Проектор безопасных ключей кадра.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableDeliveryProjector Проектор.
     */
    public function deliveryProjector(IServiceLocator $serviceLocator): CardTableDeliveryProjector
    {
        return new CardTableDeliveryProjector(
            $this->instanceRepository($serviceLocator),
            $this->zoneRepository($serviceLocator),
            new CardTablePrivacy(),
            new CardTableDeliveryKeys(),
        );
    }

    /**
     * Правила стола.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableRules Правила.
     */
    public function rules(IServiceLocator $serviceLocator): CardTableRules
    {
        return new CardTableRules($this->manifests($serviceLocator), $this->userAccounts($serviceLocator));
    }

    /**
     * Правила сетапа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableSetupRules Правила.
     */
    public function setupRules(IServiceLocator $serviceLocator): CardTableSetupRules
    {
        return new CardTableSetupRules(
            $this->manifests($serviceLocator),
            $this->decks($serviceLocator),
            $this->definitions($serviceLocator),
            $this->sets($serviceLocator),
        );
    }

    /**
     * Резолвер зон.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableZoneResolver Резолвер.
     */
    public function zoneResolver(IServiceLocator $serviceLocator): CardTableZoneResolver
    {
        return new CardTableZoneResolver($this->rules($serviceLocator));
    }

    /**
     * Правила инструментов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableToolRules Правила.
     */
    public function toolRules(IServiceLocator $serviceLocator): CardTableToolRules
    {
        return new CardTableToolRules($this->manifests($serviceLocator));
    }

    /**
     * Правила оверрайдов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableOverrideRules Правила.
     */
    public function overrideRules(IServiceLocator $serviceLocator): CardTableOverrideRules
    {
        return new CardTableOverrideRules(
            $this->manifests($serviceLocator),
            $this->definitions($serviceLocator),
            $this->sets($serviceLocator),
            $this->files($serviceLocator),
        );
    }

    /**
     * Фабрика метаданных команд.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableCommandMetaFactory Фабрика.
     */
    public function metaFactory(IServiceLocator $serviceLocator): CardTableCommandMetaFactory
    {
        return new CardTableCommandMetaFactory($this->definitions($serviceLocator));
    }

    /**
     * Каркас мутаций.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableMutationRunner Runner.
     */
    public function mutationRunner(IServiceLocator $serviceLocator): CardTableMutationRunner
    {
        return new CardTableMutationRunner(
            $this->tableRepository($serviceLocator),
            $this->seatRepository($serviceLocator),
            $this->rules($serviceLocator),
            $this->transactionRunner($serviceLocator),
            $this->metaFactory($serviceLocator),
            $this->deliveryRepository($serviceLocator),
        );
    }

    /**
     * Фасад доставки стола.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableDelivery Фасад.
     */
    public function delivery(IServiceLocator $serviceLocator): CardTableDelivery
    {
        return new CardTableDelivery(
            $this->tableRepository($serviceLocator),
            $this->seatRepository($serviceLocator),
            $this->rules($serviceLocator),
            $this->manifests($serviceLocator),
            $this->deliveryRepository($serviceLocator),
            $this->deliveryProjector($serviceLocator),
        );
    }

    /**
     * Читатель снимка.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardTableSnapshotReader Читатель.
     */
    public function snapshotReader(IServiceLocator $serviceLocator): CardTableSnapshotReader
    {
        return new CardTableSnapshotReader(
            $this->tableRepository($serviceLocator),
            $this->seatRepository($serviceLocator),
            $this->setupRepository($serviceLocator),
            $this->zoneRepository($serviceLocator),
            $this->instanceRepository($serviceLocator),
            $this->counterRepository($serviceLocator),
            $this->overrideRepository($serviceLocator),
            $this->linkRepository($serviceLocator),
            $this->offerRepository($serviceLocator),
            $this->rules($serviceLocator),
            $this->manifests($serviceLocator),
        );
    }

    /**
     * Транзакции SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ITransactionRunner Транзакции.
     */
    public function transactionRunner(IServiceLocator $serviceLocator): ITransactionRunner
    {
        return new SmartTableTransactionRunner($this->gateway($serviceLocator));
    }

    /**
     * Манифесты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IRuleSetManifests Порт.
     */
    public function manifests(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $port = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$port instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IRuleSetManifests');
        }

        return $port;
    }

    /**
     * Деки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDecks Порт.
     */
    public function decks(IServiceLocator $serviceLocator): ICardDecks
    {
        $port = $serviceLocator->get(ICardDeckContainer::class)->get(ICardDecks::class);
        if (!$port instanceof ICardDecks) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardDecks');
        }

        return $port;
    }

    /**
     * Определения.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitions Порт.
     */
    public function definitions(IServiceLocator $serviceLocator): ICardDefinitions
    {
        $port = $serviceLocator->get(ICardSetContainer::class)->get(ICardDefinitions::class);
        if (!$port instanceof ICardDefinitions) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardDefinitions');
        }

        return $port;
    }

    /**
     * Наборы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardSets Порт.
     */
    public function sets(IServiceLocator $serviceLocator): ICardSets
    {
        $port = $serviceLocator->get(ICardSetContainer::class)->get(ICardSets::class);
        if (!$port instanceof ICardSets) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardSets');
        }

        return $port;
    }

    /**
     * Виды определений.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitionViews Порт.
     */
    public function definitionViews(IServiceLocator $serviceLocator): ICardDefinitionViews
    {
        $port = $serviceLocator->get(ICardSetContainer::class)->get(ICardDefinitionViews::class);
        if (!$port instanceof ICardDefinitionViews) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardDefinitionViews');
        }

        return $port;
    }

    /**
     * Файлы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFiles Порт.
     */
    public function files(IServiceLocator $serviceLocator): IFiles
    {
        $port = $serviceLocator->get(IFileContainer::class)->get(IFiles::class);
        if (!$port instanceof IFiles) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IFiles');
        }

        return $port;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     */
    public function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $port = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$port instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IUserAccess');
        }

        return $port;
    }

    /**
     * Учётные записи.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccounts Порт.
     */
    public function userAccounts(IServiceLocator $serviceLocator): IUserAccounts
    {
        $port = $serviceLocator->get(IUserContainer::class)->get(IUserAccounts::class);
        if (!$port instanceof IUserAccounts) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IUserAccounts');
        }

        return $port;
    }

    /**
     * Порт столов из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTables Порт.
     */
    public function tablesPort(IServiceLocator $serviceLocator): ICardTables
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTables::class);
        if (!$port instanceof ICardTables) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTables');
        }

        return $port;
    }

    /**
     * Порт стульев из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableSeats Порт.
     */
    public function seatsPort(IServiceLocator $serviceLocator): ICardTableSeats
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableSeats::class);
        if (!$port instanceof ICardTableSeats) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableSeats');
        }

        return $port;
    }

    /**
     * Порт команд из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableCommands Порт.
     */
    public function commandsPort(IServiceLocator $serviceLocator): ICardTableCommands
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableCommands::class);
        if (!$port instanceof ICardTableCommands) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableCommands');
        }

        return $port;
    }

    /**
     * Порт счётчиков из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableCounters Порт.
     */
    public function countersPort(IServiceLocator $serviceLocator): ICardTableCounters
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableCounters::class);
        if (!$port instanceof ICardTableCounters) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableCounters');
        }

        return $port;
    }

    /**
     * Порт оверрайдов из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableOverrides Порт.
     */
    public function overridesPort(IServiceLocator $serviceLocator): ICardTableOverrides
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableOverrides::class);
        if (!$port instanceof ICardTableOverrides) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableOverrides');
        }

        return $port;
    }

    /**
     * Порт связей из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableLinks Порт.
     */
    public function linksPort(IServiceLocator $serviceLocator): ICardTableLinks
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableLinks::class);
        if (!$port instanceof ICardTableLinks) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableLinks');
        }

        return $port;
    }

    /**
     * Порт показа карт из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableOffers Порт.
     */
    public function offersPort(IServiceLocator $serviceLocator): ICardTableOffers
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableOffers::class);
        if (!$port instanceof ICardTableOffers) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableOffers');
        }

        return $port;
    }

    /**
     * Порт фишек из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableTokens Порт.
     */
    public function tokensPort(IServiceLocator $serviceLocator): ICardTableTokens
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableTokens::class);
        if (!$port instanceof ICardTableTokens) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableTokens');
        }

        return $port;
    }

    /**
     * Порт стека из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableStack Порт.
     */
    public function stackPort(IServiceLocator $serviceLocator): ICardTableStack
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableStack::class);
        if (!$port instanceof ICardTableStack) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableStack');
        }

        return $port;
    }

    /**
     * Порт массовых команд из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableBulk Порт.
     */
    public function bulkPort(IServiceLocator $serviceLocator): ICardTableBulk
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableBulk::class);
        if (!$port instanceof ICardTableBulk) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableBulk');
        }

        return $port;
    }

    /**
     * Порт прогресса из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardTableProgress Порт.
     */
    public function progressPort(IServiceLocator $serviceLocator): ICardTableProgress
    {
        $port = $serviceLocator->get(ICardTableContainer::class)->get(ICardTableProgress::class);
        if (!$port instanceof ICardTableProgress) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ICardTableProgress');
        }

        return $port;
    }

    /**
     * Открытые строки таблицы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param class-string<SmartTableDefinition> $tableClass Класс таблицы.
     *
     * @return IOpenedRecords Строки.
     */
    private function records(IServiceLocator $serviceLocator, string $tableClass): IOpenedRecords
    {
        return $this->gateway($serviceLocator)->open($tableClass)->records();
    }
}
