<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Interface\Container\IMapContainer;
use Mifrial\Roleplay\Map\Repository\MapAreaGroupRepository;
use Mifrial\Roleplay\Map\Repository\MapAreaRepository;
use Mifrial\Roleplay\Map\Repository\MapAreaShapeRepository;
use Mifrial\Roleplay\Map\Repository\MapFolderRepository;
use Mifrial\Roleplay\Map\Repository\MapLibraryRepository;
use Mifrial\Roleplay\Map\Repository\MapLineRepository;
use Mifrial\Roleplay\Map\Repository\MapNodeRepository;
use Mifrial\Roleplay\Map\Repository\MapPlacementRepository;
use Mifrial\Roleplay\Map\Repository\MapRepository;
use Mifrial\Roleplay\Map\Repository\MapSymbolRepository;
use Mifrial\Roleplay\Map\Repository\MapVariantRepository;
use Mifrial\Roleplay\Map\Table\MapAreaGroupTable;
use Mifrial\Roleplay\Map\Table\MapAreaTable;
use Mifrial\Roleplay\Map\Table\MapLibraryTable;
use Mifrial\Roleplay\Map\Table\MapNodeTable;
use Mifrial\Roleplay\Map\Table\MapSymbolTable;
use Mifrial\Roleplay\Map\Table\MapTable;
use Mifrial\Roleplay\Map\Table\MapVariantAreaTable;
use Mifrial\Roleplay\Map\Table\MapVariantLineTable;
use Mifrial\Roleplay\Map\Table\MapVariantNodeTable;
use Mifrial\Roleplay\Map\Table\MapVariantTable;

/**
 * Сборка сервисов Roleplay/Map из локатора.
 */
final class MapPortFactory
{
    /**
     * Чтение карт для других модулей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSharedViews Порт.
     */
    public function createSharedViews(IServiceLocator $serviceLocator): MapSharedViews
    {
        return new MapSharedViews(
            $this->mapRepository($serviceLocator),
            $this->accessService($serviceLocator),
            $this->detailService($serviceLocator),
            $this->viewAssembler($serviceLocator),
            $this->linkResolver($serviceLocator),
        );
    }

    /**
     * HTTP каталога.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapCatalogHttp Сценарий.
     */
    public function createCatalogHttp(IServiceLocator $serviceLocator): MapCatalogHttp
    {
        return new MapCatalogHttp(
            $this->accessService($serviceLocator),
            $this->catalogService($serviceLocator),
            $this->detailService($serviceLocator),
            $this->viewAssembler($serviceLocator),
            $this->linkResolver($serviceLocator),
        );
    }

    /**
     * HTTP публикации.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSaveHttp Сценарий.
     */
    public function createSaveHttp(IServiceLocator $serviceLocator): MapSaveHttp
    {
        return new MapSaveHttp(
            $this->accessService($serviceLocator),
            $this->saveService($serviceLocator),
            $this->viewAssembler($serviceLocator),
            $this->linkResolver($serviceLocator),
        );
    }

    /**
     * HTTP маршрута.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapRouteHttp Сценарий.
     */
    public function createRouteHttp(IServiceLocator $serviceLocator): MapRouteHttp
    {
        return new MapRouteHttp(
            $this->accessService($serviceLocator),
            $this->routeService($serviceLocator),
            $this->viewAssembler($serviceLocator),
        );
    }

    /**
     * HTTP библиотеки карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLibraryHttp Сценарий.
     */
    public function createLibraryHttp(IServiceLocator $serviceLocator): MapLibraryHttp
    {
        return new MapLibraryHttp(
            $this->accessService($serviceLocator),
            $this->getLibraryAccess($serviceLocator),
            $this->getLibraryService($serviceLocator),
            $this->getMapFolders($serviceLocator),
            $this->mapRepository($serviceLocator),
            $this->viewAssembler($serviceLocator),
        );
    }

    /**
     * HTTP каталога из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapCatalogHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromCatalogContainer(IServiceLocator $serviceLocator): MapCatalogHttp
    {
        $service = $serviceLocator->get(IMapContainer::class)->get(MapCatalogHttp::class);
        if (!$service instanceof MapCatalogHttp) {
            throw new KernelException('PORT_TYPE', 'Map catalog HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP публикации из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSaveHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromSaveContainer(IServiceLocator $serviceLocator): MapSaveHttp
    {
        $service = $serviceLocator->get(IMapContainer::class)->get(MapSaveHttp::class);
        if (!$service instanceof MapSaveHttp) {
            throw new KernelException('PORT_TYPE', 'Map save HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP маршрута из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapRouteHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromRouteContainer(IServiceLocator $serviceLocator): MapRouteHttp
    {
        $service = $serviceLocator->get(IMapContainer::class)->get(MapRouteHttp::class);
        if (!$service instanceof MapRouteHttp) {
            throw new KernelException('PORT_TYPE', 'Map route HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP библиотеки из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLibraryHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromLibraryContainer(IServiceLocator $serviceLocator): MapLibraryHttp
    {
        $service = $serviceLocator->get(IMapContainer::class)->get(MapLibraryHttp::class);
        if (!$service instanceof MapLibraryHttp) {
            throw new KernelException('PORT_TYPE', 'Map library HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * Доступ.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapAccessService Сервис.
     */
    private function accessService(IServiceLocator $serviceLocator): MapAccessService
    {
        return new MapAccessService(
            $this->userAccess($serviceLocator),
            $this->mapRepository($serviceLocator),
            $this->getLibraryAccess($serviceLocator),
        );
    }

    /**
     * Связанные карты узлов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLinkResolver Резолвер.
     */
    private function linkResolver(IServiceLocator $serviceLocator): MapLinkResolver
    {
        return new MapLinkResolver(
            $this->mapRepository($serviceLocator),
            $this->accessService($serviceLocator),
        );
    }

    /**
     * Варианты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapVariantService Сервис.
     */
    private function variantService(IServiceLocator $serviceLocator): MapVariantService
    {
        return new MapVariantService($this->variantRepository($serviceLocator));
    }

    /**
     * Каталог.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapCatalogService Сервис.
     */
    private function catalogService(IServiceLocator $serviceLocator): MapCatalogService
    {
        return new MapCatalogService(
            $this->mapRepository($serviceLocator),
            $this->accessService($serviceLocator),
            $this->getLibraryAccess($serviceLocator),
            $this->getLibraryService($serviceLocator),
        );
    }

    /**
     * Публикация.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSaveService Сервис.
     */
    private function saveService(IServiceLocator $serviceLocator): MapSaveService
    {
        return new MapSaveService(
            $this->accessService($serviceLocator),
            $this->saveValidator($serviceLocator),
            $this->saveWriter($serviceLocator),
            $this->transactionRunner($serviceLocator),
            $this->detailService($serviceLocator),
            $this->getMapFolders($serviceLocator),
        );
    }

    /**
     * Валидатор снимка.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSaveValidator Валидатор.
     */
    private function saveValidator(IServiceLocator $serviceLocator): MapSaveValidator
    {
        $fields = new MapSaveFields();

        return new MapSaveValidator(
            $fields,
            new MapSaveSets(),
            $this->files($serviceLocator),
            new MapGraphSaveValidator(
                $fields,
                new MapSaveSets(),
                new MapSaveGeometryFields($fields),
                new MapSaveDecorFields($fields),
            ),
            new MapLinkValidator(
                $this->mapRepository($serviceLocator),
                $this->accessService($serviceLocator),
            ),
            new MapSymbolValidator(
                $fields,
                new MapSaveSets(),
                $this->assetLookup($serviceLocator),
            ),
        );
    }

    /**
     * Писатель снимка.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSaveWriter Писатель.
     */
    private function saveWriter(IServiceLocator $serviceLocator): MapSaveWriter
    {
        $rows = new MapSaveRows();

        return new MapSaveWriter(
            $this->mapRepository($serviceLocator),
            new MapVariantWriter($this->variantRepository($serviceLocator), $rows),
            new MapNodeWriter($this->nodeStore($serviceLocator), $rows),
            new MapGroupSaveWriter($this->groupStore($serviceLocator), $rows),
            new MapGraphSaveWriter($this->areaStore($serviceLocator), $rows),
            new MapLineSaveWriter($this->lineStore($serviceLocator)),
            new MapLinkSaveWriter(
                $this->nodeStore($serviceLocator),
                $this->areaStore($serviceLocator),
            ),
            new MapSymbolSaveWriter($this->symbolStore($serviceLocator)),
        );
    }

    /**
     * Узлы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapNodeStore Стор.
     */
    private function nodeStore(IServiceLocator $serviceLocator): MapNodeStore
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new MapNodeStore(
            new MapNodeRepository($gateway->open(MapNodeTable::class)->records()),
            new MapPlacementRepository($gateway->open(MapVariantNodeTable::class)->records()),
        );
    }

    /**
     * Области.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapAreaStore Стор.
     */
    private function areaStore(IServiceLocator $serviceLocator): MapAreaStore
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new MapAreaStore(
            new MapAreaRepository($gateway->open(MapAreaTable::class)->records()),
            new MapAreaShapeRepository($gateway->open(MapVariantAreaTable::class)->records()),
        );
    }

    /**
     * Группы областей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapAreaGroupStore Стор.
     */
    private function groupStore(IServiceLocator $serviceLocator): MapAreaGroupStore
    {
        return new MapAreaGroupStore(
            new MapAreaGroupRepository(
                $this->smartTableGateway($serviceLocator)->open(MapAreaGroupTable::class)->records(),
            ),
        );
    }

    /**
     * Ленты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLineStore Стор.
     */
    private function lineStore(IServiceLocator $serviceLocator): MapLineStore
    {
        return new MapLineStore(
            new MapLineRepository(
                $this->smartTableGateway($serviceLocator)->open(MapVariantLineTable::class)->records(),
            ),
        );
    }

    /**
     * Штампы карты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapSymbolStore Стор.
     */
    private function symbolStore(IServiceLocator $serviceLocator): MapSymbolStore
    {
        return new MapSymbolStore(
            new MapSymbolRepository(
                $this->smartTableGateway($serviceLocator)->open(MapSymbolTable::class)->records(),
            ),
        );
    }

    /**
     * Ассеты символов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IAssetLookup Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function assetLookup(IServiceLocator $serviceLocator): IAssetLookup
    {
        $assetLookup = $serviceLocator->get(IAssetContainer::class)->get(IAssetLookup::class);
        if (!$assetLookup instanceof IAssetLookup) {
            throw new KernelException('PORT_TYPE', 'Map requires IAssetLookup');
        }

        return $assetLookup;
    }

    /**
     * Снимок.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapDetailService Сервис.
     */
    private function detailService(IServiceLocator $serviceLocator): MapDetailService
    {
        return new MapDetailService(
            $this->accessService($serviceLocator),
            $this->mapRepository($serviceLocator),
            $this->variantService($serviceLocator),
            $this->nodeStore($serviceLocator),
            $this->areaStore($serviceLocator),
            $this->groupStore($serviceLocator),
            $this->lineStore($serviceLocator),
            $this->symbolStore($serviceLocator),
        );
    }

    /**
     * Маршрут.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapRouteService Сервис.
     */
    private function routeService(IServiceLocator $serviceLocator): MapRouteService
    {
        $grid = new MapRouteGrid(new MapGeometry());

        return new MapRouteService(
            $this->accessService($serviceLocator),
            $this->variantService($serviceLocator),
            $this->areaStore($serviceLocator),
            $this->lineStore($serviceLocator),
            $grid,
            new MapRouteFinder($grid),
        );
    }

    /**
     * Представление JSON.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapViewAssembler Сборщик.
     */
    private function viewAssembler(IServiceLocator $serviceLocator): MapViewAssembler
    {
        return new MapViewAssembler($this->files($serviceLocator), $this->assetLookup($serviceLocator));
    }

    /**
     * Доступ к библиотекам.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLibraryAccess Сервис.
     */
    private function getLibraryAccess(IServiceLocator $serviceLocator): MapLibraryAccess
    {
        return new MapLibraryAccess(
            $this->getMapLibraryRepository($serviceLocator),
            $this->getMapFolderRepository($serviceLocator),
        );
    }

    /**
     * Библиотеки карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLibraryService Сервис.
     */
    private function getLibraryService(IServiceLocator $serviceLocator): MapLibraryService
    {
        return new MapLibraryService(
            $this->getMapLibraryRepository($serviceLocator),
            $this->getLibraryAccess($serviceLocator),
            $this->mapRepository($serviceLocator),
            $this->getUserAccounts($serviceLocator),
        );
    }

    /**
     * Папки библиотеки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapFolders Сервис.
     */
    private function getMapFolders(IServiceLocator $serviceLocator): MapFolders
    {
        $normalizer = new MapFolderNormalizer();

        return new MapFolders(
            $this->getMapFolderRepository($serviceLocator),
            new MapFolderTreeValidator($normalizer),
            $normalizer,
            $this->smartTableGateway($serviceLocator),
            $this->getLibraryService($serviceLocator),
        );
    }

    /**
     * Карты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapRepository Строки.
     */
    private function mapRepository(IServiceLocator $serviceLocator): MapRepository
    {
        return new MapRepository(
            $this->smartTableGateway($serviceLocator)->open(MapTable::class)->records(),
        );
    }

    /**
     * Библиотеки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapLibraryRepository Строки.
     */
    private function getMapLibraryRepository(IServiceLocator $serviceLocator): MapLibraryRepository
    {
        return new MapLibraryRepository(
            $this->smartTableGateway($serviceLocator)->open(MapLibraryTable::class)->records(),
        );
    }

    /**
     * Папки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapFolderRepository Строки.
     */
    private function getMapFolderRepository(IServiceLocator $serviceLocator): MapFolderRepository
    {
        return new MapFolderRepository($this->smartTableGateway($serviceLocator));
    }

    /**
     * Профили пользователей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccounts Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function getUserAccounts(IServiceLocator $serviceLocator): IUserAccounts
    {
        $accounts = $serviceLocator->get(IUserContainer::class)->get(IUserAccounts::class);
        if (!$accounts instanceof IUserAccounts) {
            throw new KernelException('PORT_TYPE', 'Map requires IUserAccounts');
        }

        return $accounts;
    }

    /**
     * Варианты.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return MapVariantRepository Строки.
     */
    private function variantRepository(IServiceLocator $serviceLocator): MapVariantRepository
    {
        return new MapVariantRepository(
            $this->smartTableGateway($serviceLocator)->open(MapVariantTable::class)->records(),
        );
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Map requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Файлы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFiles Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function files(IServiceLocator $serviceLocator): IFiles
    {
        $files = $serviceLocator->get(IFileContainer::class)->get(IFiles::class);
        if (!$files instanceof IFiles) {
            throw new KernelException('PORT_TYPE', 'Map requires IFiles');
        }

        return $files;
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
     * Шлюз ST.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Map requires ISmartTableGateway');
        }

        return $gateway;
    }
}
