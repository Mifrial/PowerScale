<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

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
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Roleplay\Scene\Interface\Container\ISceneContainer;
use Mifrial\Roleplay\Scene\Interface\ISceneElementKindPolicy;
use Mifrial\Roleplay\Scene\Repository\SceneBoardRepository;
use Mifrial\Roleplay\Scene\Repository\SceneElementRepository;
use Mifrial\Roleplay\Scene\Repository\SceneEnclosureRepository;
use Mifrial\Roleplay\Scene\Repository\SceneLocationRepository;
use Mifrial\Roleplay\Scene\Service\ElementKind\DecorElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\LocationElementKindPolicy;
use Mifrial\Roleplay\Scene\Service\ElementKind\MarkerElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\ObstacleElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\OpeningElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\SupportElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\TerrainElementProps;
use Mifrial\Roleplay\Scene\Setup\SceneModuleSetup;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneElementTable;
use Mifrial\Roleplay\Scene\Table\SceneEnclosureTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;

/**
 * Сборка сервисов Roleplay/Scene из локатора.
 */
final class ScenePortFactory
{
    /**
     * Setup модуля с коллекциями ассетов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneModuleSetup Setup.
     */
    public function createSetup(IServiceLocator $serviceLocator): SceneModuleSetup
    {
        return new SceneModuleSetup(
            $this->assetCollections($serviceLocator),
            $this->locationRepository($serviceLocator),
            $this->boardRepository($serviceLocator),
            $this->enclosureRepository($serviceLocator),
        );
    }

    /**
     * HTTP каталога.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneCatalogHttp Сценарий.
     */
    public function createCatalogHttp(IServiceLocator $serviceLocator): SceneCatalogHttp
    {
        return new SceneCatalogHttp(
            $this->accessService($serviceLocator),
            $this->catalogService($serviceLocator),
            $this->detailService($serviceLocator),
            $this->viewAssembler($serviceLocator),
        );
    }

    /**
     * HTTP сохранения.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneSaveHttp Сценарий.
     */
    public function createSaveHttp(IServiceLocator $serviceLocator): SceneSaveHttp
    {
        return new SceneSaveHttp(
            $this->accessService($serviceLocator),
            $this->saveService($serviceLocator),
            $this->viewAssembler($serviceLocator),
        );
    }

    /**
     * Снимок локации для других модулей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneDetailService Сервис.
     */
    public function createDetailService(IServiceLocator $serviceLocator): SceneDetailService
    {
        return $this->detailService($serviceLocator);
    }

    /**
     * Представление JSON для других модулей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneViewAssembler Сборщик.
     */
    public function createViewAssembler(IServiceLocator $serviceLocator): SceneViewAssembler
    {
        return $this->viewAssembler($serviceLocator);
    }

    /**
     * Политика типов элементов локации для других модулей.
     *
     * Игровая политика оборачивает её и добавляет свои kind’ы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISceneElementKindPolicy Политика.
     */
    public function createElementKindPolicy(IServiceLocator $serviceLocator): ISceneElementKindPolicy
    {
        return $this->elementKindPolicy($serviceLocator);
    }

    /**
     * Валидатор снимка с переданной политикой типов элементов.
     *
     * Локация передаёт локационную политику, игра — свою; остальные проверки
     * общие.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISceneElementKindPolicy $policy Политика типов элементов.
     *
     * @return SceneSaveValidator Валидатор.
     */
    public function createSaveValidator(
        IServiceLocator $serviceLocator,
        ISceneElementKindPolicy $policy,
    ): SceneSaveValidator {
        $fields = new SceneSaveFields();
        $files = new SceneSaveFileResolver($this->files($serviceLocator));
        $bounds = new SceneBoardBounds();
        $shapes = new SceneElementShapeValues();

        return new SceneSaveValidator(
            $fields,
            new SceneSaveRows(),
            $files,
            new SceneElementValidator($fields, $bounds, $policy, $shapes),
            $bounds,
        );
    }

    /**
     * HTTP каталога из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneCatalogHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromCatalogContainer(IServiceLocator $serviceLocator): SceneCatalogHttp
    {
        $service = $serviceLocator->get(ISceneContainer::class)->get(SceneCatalogHttp::class);
        if (!$service instanceof SceneCatalogHttp) {
            throw new KernelException('PORT_TYPE', 'Scene catalog HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * HTTP сохранения из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneSaveHttp Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromSaveContainer(IServiceLocator $serviceLocator): SceneSaveHttp
    {
        $service = $serviceLocator->get(ISceneContainer::class)->get(SceneSaveHttp::class);
        if (!$service instanceof SceneSaveHttp) {
            throw new KernelException('PORT_TYPE', 'Scene save HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * Доступ.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneAccessService Сервис.
     */
    private function accessService(IServiceLocator $serviceLocator): SceneAccessService
    {
        return new SceneAccessService(
            $this->userAccess($serviceLocator),
            $this->locationRepository($serviceLocator),
        );
    }

    /**
     * Каталог.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneCatalogService Сервис.
     */
    private function catalogService(IServiceLocator $serviceLocator): SceneCatalogService
    {
        return new SceneCatalogService(
            $this->locationRepository($serviceLocator),
            $this->accessService($serviceLocator),
        );
    }

    /**
     * Снимок.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneDetailService Сервис.
     */
    private function detailService(IServiceLocator $serviceLocator): SceneDetailService
    {
        return new SceneDetailService(
            $this->accessService($serviceLocator),
            $this->boardRepository($serviceLocator),
            $this->elementRepository($serviceLocator),
            $this->enclosureRepository($serviceLocator),
        );
    }

    /**
     * Сохранение.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneSaveService Сервис.
     */
    private function saveService(IServiceLocator $serviceLocator): SceneSaveService
    {
        return new SceneSaveService(
            $this->accessService($serviceLocator),
            $this->saveValidator($serviceLocator),
            $this->documentWriter($serviceLocator),
            $this->transactionRunner($serviceLocator),
            $this->detailService($serviceLocator),
        );
    }

    /**
     * Валидатор снимка.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneSaveValidator Валидатор.
     */
    private function saveValidator(IServiceLocator $serviceLocator): SceneSaveValidator
    {
        return $this->createSaveValidator($serviceLocator, $this->elementKindPolicy($serviceLocator));
    }

    /**
     * Политика типов элементов локации.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISceneElementKindPolicy Политика.
     */
    private function elementKindPolicy(IServiceLocator $serviceLocator): ISceneElementKindPolicy
    {
        $fields = new SceneSaveFields();
        $files = new SceneSaveFileResolver($this->files($serviceLocator));
        $shapes = new SceneElementShapeValues();

        return new LocationElementKindPolicy(
            new SupportElementProps($fields),
            new ObstacleElementProps($fields),
            new OpeningElementProps($fields),
            new TerrainElementProps($fields, $files),
            new DecorElementProps($fields, $files, $shapes),
            new MarkerElementProps($fields),
        );
    }

    /**
     * Писатель снимка через хранилище локации.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneDocumentWriter Писатель.
     */
    private function documentWriter(IServiceLocator $serviceLocator): SceneDocumentWriter
    {
        return new SceneDocumentWriter(
            new LocationDocumentStore(
                $this->locationRepository($serviceLocator),
                $this->boardRepository($serviceLocator),
                $this->elementRepository($serviceLocator),
                $this->enclosureRepository($serviceLocator),
                new SceneSaveRows(),
            ),
        );
    }

    /**
     * Представление JSON.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneViewAssembler Сборщик.
     */
    private function viewAssembler(IServiceLocator $serviceLocator): SceneViewAssembler
    {
        return new SceneViewAssembler($this->files($serviceLocator));
    }

    /**
     * Локации.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneLocationRepository Строки.
     */
    private function locationRepository(IServiceLocator $serviceLocator): SceneLocationRepository
    {
        return new SceneLocationRepository(
            $this->smartTableGateway($serviceLocator)->open(SceneLocationTable::class)->records(),
            new SceneRowErrors(),
        );
    }

    /**
     * Поля.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneBoardRepository Строки.
     */
    private function boardRepository(IServiceLocator $serviceLocator): SceneBoardRepository
    {
        return new SceneBoardRepository(
            $this->smartTableGateway($serviceLocator)->open(SceneBoardTable::class)->records(),
            new SceneRowErrors(),
        );
    }

    /**
     * Элементы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneElementRepository Строки.
     */
    private function elementRepository(IServiceLocator $serviceLocator): SceneElementRepository
    {
        return new SceneElementRepository(
            $this->smartTableGateway($serviceLocator)->open(SceneElementTable::class)->records(),
            new SceneRowErrors(),
        );
    }

    /**
     * Вложения.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneEnclosureRepository Строки.
     */
    private function enclosureRepository(IServiceLocator $serviceLocator): SceneEnclosureRepository
    {
        return new SceneEnclosureRepository(
            $this->smartTableGateway($serviceLocator)->open(SceneEnclosureTable::class)->records(),
            new SceneRowErrors(),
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
            throw new KernelException('PORT_TYPE', 'Scene requires IUserAccess');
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
            throw new KernelException('PORT_TYPE', 'Scene requires IFiles');
        }

        return $files;
    }

    /**
     * Коллекции ассетов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IAssetCollections Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function assetCollections(IServiceLocator $serviceLocator): IAssetCollections
    {
        $collections = $serviceLocator->get(IAssetContainer::class)->get(IAssetCollections::class);
        if (!$collections instanceof IAssetCollections) {
            throw new KernelException('PORT_TYPE', 'Scene requires IAssetCollections');
        }

        return $collections;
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
            throw new KernelException('PORT_TYPE', 'Scene requires ISmartTableGateway');
        }

        return $gateway;
    }
}
