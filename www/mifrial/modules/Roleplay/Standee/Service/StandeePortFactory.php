<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Library\Asset\Service\AssetHttpService;
use Mifrial\Roleplay\Standee\Interface\Container\IStandeeContainer;
use Mifrial\Roleplay\Standee\Repository\StandeeFrameRepository;
use Mifrial\Roleplay\Standee\Repository\StandeePackRepository;
use Mifrial\Roleplay\Standee\Setup\StandeeModuleSetup;
use Mifrial\Roleplay\Standee\Table\StandeeFrameTable;
use Mifrial\Roleplay\Standee\Table\StandeePackTable;

/**
 * Сборка сервисов Roleplay/Standee из локатора.
 */
final class StandeePortFactory
{
    /**
     * HTTP-сценарий Standee.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return StandeeHttpService Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): StandeeHttpService
    {
        $validator = new StandeeFrameValidator();
        $assets = new StandeeFrameAssets(
            $this->assetLookup($serviceLocator),
            $this->assetHttp($serviceLocator),
            $this->files($serviceLocator),
            $validator,
        );
        $packs = $this->packRepository($serviceLocator);
        $frames = $this->frameRepository($serviceLocator);
        $assembler = new StandeeViewAssembler();

        return new StandeeHttpService(
            $this->userAccess($serviceLocator),
            new StandeeCatalog($packs, $frames, $assets, $assembler),
            new StandeeAdmin(
                $packs,
                $frames,
                $assets,
                $validator,
                $this->smartTableGateway($serviceLocator),
            ),
            $validator,
        );
    }

    /**
     * Setup модуля.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return StandeeModuleSetup Setup.
     */
    public function createSetup(IServiceLocator $serviceLocator): StandeeModuleSetup
    {
        return new StandeeModuleSetup($this->assetCollections($serviceLocator));
    }

    /**
     * HTTP-сценарий из контейнера модуля.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return StandeeHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromContainer(IServiceLocator $serviceLocator): StandeeHttpService
    {
        $service = $serviceLocator->get(IStandeeContainer::class)->get(StandeeHttpService::class);
        if (!$service instanceof StandeeHttpService) {
            throw new KernelException('PORT_TYPE', 'Standee HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * Наборы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return StandeePackRepository Репозиторий.
     */
    private function packRepository(IServiceLocator $serviceLocator): StandeePackRepository
    {
        return new StandeePackRepository(
            $this->smartTableGateway($serviceLocator)->open(StandeePackTable::class)->records(),
        );
    }

    /**
     * Кадры.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return StandeeFrameRepository Репозиторий.
     */
    private function frameRepository(IServiceLocator $serviceLocator): StandeeFrameRepository
    {
        return new StandeeFrameRepository(
            $this->smartTableGateway($serviceLocator)->open(StandeeFrameTable::class)->records(),
        );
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
            throw new KernelException('PORT_TYPE', 'Standee requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Файлы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFiles Порт.
     */
    private function files(IServiceLocator $serviceLocator): IFiles
    {
        $files = $serviceLocator->get(IFileContainer::class)->get(IFiles::class);
        if (!$files instanceof IFiles) {
            throw new KernelException('PORT_TYPE', 'Standee requires IFiles');
        }

        return $files;
    }

    /**
     * Чтение ассетов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IAssetLookup Порт.
     */
    private function assetLookup(IServiceLocator $serviceLocator): IAssetLookup
    {
        $lookup = $serviceLocator->get(IAssetContainer::class)->get(IAssetLookup::class);
        if (!$lookup instanceof IAssetLookup) {
            throw new KernelException('PORT_TYPE', 'Standee requires IAssetLookup');
        }

        return $lookup;
    }

    /**
     * Запись ассетов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return AssetHttpService Сценарий.
     */
    private function assetHttp(IServiceLocator $serviceLocator): AssetHttpService
    {
        $service = $serviceLocator->get(IAssetContainer::class)->get(AssetHttpService::class);
        if (!$service instanceof AssetHttpService) {
            throw new KernelException('PORT_TYPE', 'Standee requires AssetHttpService');
        }

        return $service;
    }

    /**
     * Коллекции ассетов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IAssetCollections Порт.
     */
    private function assetCollections(IServiceLocator $serviceLocator): IAssetCollections
    {
        $collections = $serviceLocator->get(IAssetContainer::class)->get(IAssetCollections::class);
        if (!$collections instanceof IAssetCollections) {
            throw new KernelException('PORT_TYPE', 'Standee requires IAssetCollections');
        }

        return $collections;
    }

    /**
     * Шлюз таблиц.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Standee requires ISmartTableGateway');
        }

        return $gateway;
    }
}
