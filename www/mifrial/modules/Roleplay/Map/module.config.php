<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Action\ArchiveMapAction;
use Mifrial\Roleplay\Map\Action\FindMapLibrariesAction;
use Mifrial\Roleplay\Map\Action\FindMapPageAction;
use Mifrial\Roleplay\Map\Action\GetMapAction;
use Mifrial\Roleplay\Map\Action\GetMapLibraryAction;
use Mifrial\Roleplay\Map\Action\MoveMapToFolderAction;
use Mifrial\Roleplay\Map\Action\RouteMapAction;
use Mifrial\Roleplay\Map\Action\SaveMapAction;
use Mifrial\Roleplay\Map\Action\SaveMapFoldersAction;
use Mifrial\Roleplay\Map\Action\SaveMapLibraryAction;
use Mifrial\Roleplay\Map\Container\MapContainer;
use Mifrial\Roleplay\Map\Interface\Container\IMapContainer;
use Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews;
use Mifrial\Roleplay\Map\Service\MapCatalogHttp;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;
use Mifrial\Roleplay\Map\Service\MapPortFactory;
use Mifrial\Roleplay\Map\Service\MapRouteHttp;
use Mifrial\Roleplay\Map\Service\MapSaveHttp;
use Mifrial\Roleplay\Map\Setup\MapModuleSetup;

return [
    'container' => MapContainer::class,
    'locator' => IMapContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): MapModuleSetup {
        $smartTableGateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$smartTableGateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Map setup requires ISmartTableGateway');
        }

        $assetCollections = $serviceLocator->get(IAssetContainer::class)->get(IAssetCollections::class);
        if (!$assetCollections instanceof IAssetCollections) {
            throw new KernelException('PORT_TYPE', 'Map setup requires IAssetCollections');
        }

        $assetLookup = $serviceLocator->get(IAssetContainer::class)->get(IAssetLookup::class);
        if (!$assetLookup instanceof IAssetLookup) {
            throw new KernelException('PORT_TYPE', 'Map setup requires IAssetLookup');
        }

        return new MapModuleSetup($smartTableGateway, $assetCollections, $assetLookup);
    },
    'ports' => [
        MapCatalogHttp::class => static function (IServiceLocator $serviceLocator): MapCatalogHttp {
            return (new MapPortFactory())->createCatalogHttp($serviceLocator);
        },
        MapLibraryHttp::class => static function (IServiceLocator $serviceLocator): MapLibraryHttp {
            return (new MapPortFactory())->createLibraryHttp($serviceLocator);
        },
        MapSaveHttp::class => static function (IServiceLocator $serviceLocator): MapSaveHttp {
            return (new MapPortFactory())->createSaveHttp($serviceLocator);
        },
        MapRouteHttp::class => static function (IServiceLocator $serviceLocator): MapRouteHttp {
            return (new MapPortFactory())->createRouteHttp($serviceLocator);
        },
        IMapSharedViews::class => static function (IServiceLocator $serviceLocator): IMapSharedViews {
            return (new MapPortFactory())->createSharedViews($serviceLocator);
        },
        FindMapPageAction::class => static function (IServiceLocator $serviceLocator): FindMapPageAction {
            return new FindMapPageAction((new MapPortFactory())->fromCatalogContainer($serviceLocator));
        },
        GetMapAction::class => static function (IServiceLocator $serviceLocator): GetMapAction {
            return new GetMapAction((new MapPortFactory())->fromCatalogContainer($serviceLocator));
        },
        ArchiveMapAction::class => static function (IServiceLocator $serviceLocator): ArchiveMapAction {
            return new ArchiveMapAction((new MapPortFactory())->fromCatalogContainer($serviceLocator));
        },
        SaveMapAction::class => static function (IServiceLocator $serviceLocator): SaveMapAction {
            return new SaveMapAction((new MapPortFactory())->fromSaveContainer($serviceLocator));
        },
        RouteMapAction::class => static function (IServiceLocator $serviceLocator): RouteMapAction {
            return new RouteMapAction((new MapPortFactory())->fromRouteContainer($serviceLocator));
        },
        GetMapLibraryAction::class => static function (IServiceLocator $serviceLocator): GetMapLibraryAction {
            return new GetMapLibraryAction((new MapPortFactory())->fromLibraryContainer($serviceLocator));
        },
        SaveMapLibraryAction::class => static function (IServiceLocator $serviceLocator): SaveMapLibraryAction {
            return new SaveMapLibraryAction((new MapPortFactory())->fromLibraryContainer($serviceLocator));
        },
        FindMapLibrariesAction::class => static function (IServiceLocator $serviceLocator): FindMapLibrariesAction {
            return new FindMapLibrariesAction((new MapPortFactory())->fromLibraryContainer($serviceLocator));
        },
        SaveMapFoldersAction::class => static function (IServiceLocator $serviceLocator): SaveMapFoldersAction {
            return new SaveMapFoldersAction((new MapPortFactory())->fromLibraryContainer($serviceLocator));
        },
        MoveMapToFolderAction::class => static function (IServiceLocator $serviceLocator): MoveMapToFolderAction {
            return new MoveMapToFolderAction((new MapPortFactory())->fromLibraryContainer($serviceLocator));
        },
    ],
    'routes' => [
        'map.findPage' => ['handler' => FindMapPageAction::class, 'csrf' => true],
        'map.get' => ['handler' => GetMapAction::class, 'csrf' => true],
        'map.save' => ['handler' => SaveMapAction::class, 'csrf' => true],
        'map.archive' => ['handler' => ArchiveMapAction::class, 'csrf' => true],
        'map.route' => ['handler' => RouteMapAction::class, 'csrf' => true],
        'map.getLibrary' => ['handler' => GetMapLibraryAction::class, 'csrf' => true],
        'map.saveLibrary' => ['handler' => SaveMapLibraryAction::class, 'csrf' => true],
        'map.findLibraries' => ['handler' => FindMapLibrariesAction::class, 'csrf' => true],
        'map.saveFolders' => ['handler' => SaveMapFoldersAction::class, 'csrf' => true],
        'map.moveToFolder' => ['handler' => MoveMapToFolderAction::class, 'csrf' => true],
    ],
    'events' => [],
];
