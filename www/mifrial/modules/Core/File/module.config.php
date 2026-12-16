<?php

declare(strict_types=1);

use Mifrial\Core\File\Action\FindFilePageAction;
use Mifrial\Core\File\Action\FindOwnImagesAction;
use Mifrial\Core\File\Action\GetFileAction;
use Mifrial\Core\File\Container\FileContainer;
use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\File\Interface\Service\IFileDerivedStore;
use Mifrial\Core\File\Interface\Service\IFilePublicBytes;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\File\Service\FileHttpService;
use Mifrial\Core\File\Service\FilePortFactory;
use Mifrial\Core\File\Setup\FileModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => FileContainer::class,
    'locator' => IFileContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): FileModuleSetup {
        return (new FilePortFactory())->createSetup($serviceLocator);
    },
    'ports' => [
        IFiles::class => static function (IServiceLocator $serviceLocator): IFiles {
            return (new FilePortFactory())->create($serviceLocator);
        },
        IFileDerivedStore::class => static function (IServiceLocator $serviceLocator): IFileDerivedStore {
            return (new FilePortFactory())->createDerivedStore($serviceLocator);
        },
        IFileAttachments::class => static function (IServiceLocator $serviceLocator): IFileAttachments {
            return (new FilePortFactory())->createAttachments($serviceLocator);
        },
        IFilePublicBytes::class => static function (IServiceLocator $serviceLocator): IFilePublicBytes {
            return (new FilePortFactory())->createPublicBytes($serviceLocator);
        },
        FileHttpService::class => static function (IServiceLocator $serviceLocator): FileHttpService {
            return (new FilePortFactory())->createHttp($serviceLocator);
        },
        FindFilePageAction::class => static function (IServiceLocator $serviceLocator): FindFilePageAction {
            return new FindFilePageAction((new FilePortFactory())->fromContainer($serviceLocator));
        },
        FindOwnImagesAction::class => static function (IServiceLocator $serviceLocator): FindOwnImagesAction {
            return new FindOwnImagesAction((new FilePortFactory())->fromContainer($serviceLocator));
        },
        GetFileAction::class => static function (IServiceLocator $serviceLocator): GetFileAction {
            return new GetFileAction((new FilePortFactory())->fromContainer($serviceLocator));
        },
    ],
    'routes' => [
        'file.findPage' => [
            'handler' => FindFilePageAction::class,
            'csrf' => true,
        ],
        'file.findOwnImages' => [
            'handler' => FindOwnImagesAction::class,
            'csrf' => true,
        ],
        'file.get' => [
            'handler' => GetFileAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
