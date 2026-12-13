<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Roleplay\Standee\Action\CreateStandeeAction;
use Mifrial\Roleplay\Standee\Action\DisableStandeeAction;
use Mifrial\Roleplay\Standee\Action\FindStandeePageAction;
use Mifrial\Roleplay\Standee\Action\GetStandeeAction;
use Mifrial\Roleplay\Standee\Action\ListStandeeAction;
use Mifrial\Roleplay\Standee\Action\ReplaceStandeeFrameAction;
use Mifrial\Roleplay\Standee\Action\SetStandeeFrameAction;
use Mifrial\Roleplay\Standee\Action\SetStandeeListedAction;
use Mifrial\Roleplay\Standee\Action\UpdateStandeeAction;
use Mifrial\Roleplay\Standee\Container\StandeeContainer;
use Mifrial\Roleplay\Standee\Interface\Container\IStandeeContainer;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;
use Mifrial\Roleplay\Standee\Service\StandeePortFactory;
use Mifrial\Roleplay\Standee\Setup\StandeeModuleSetup;

return [
    'container' => StandeeContainer::class,
    'locator' => IStandeeContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): StandeeModuleSetup {
        return (new StandeePortFactory())->createSetup($serviceLocator);
    },
    'ports' => [
        StandeeHttpService::class => static function (IServiceLocator $serviceLocator): StandeeHttpService {
            return (new StandeePortFactory())->createHttp($serviceLocator);
        },
        ListStandeeAction::class => static function (IServiceLocator $serviceLocator): ListStandeeAction {
            return new ListStandeeAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        FindStandeePageAction::class => static function (IServiceLocator $serviceLocator): FindStandeePageAction {
            return new FindStandeePageAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        GetStandeeAction::class => static function (IServiceLocator $serviceLocator): GetStandeeAction {
            return new GetStandeeAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        CreateStandeeAction::class => static function (IServiceLocator $serviceLocator): CreateStandeeAction {
            return new CreateStandeeAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        UpdateStandeeAction::class => static function (IServiceLocator $serviceLocator): UpdateStandeeAction {
            return new UpdateStandeeAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        SetStandeeFrameAction::class => static function (IServiceLocator $serviceLocator): SetStandeeFrameAction {
            return new SetStandeeFrameAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        ReplaceStandeeFrameAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ReplaceStandeeFrameAction {
            return new ReplaceStandeeFrameAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        SetStandeeListedAction::class => static function (IServiceLocator $serviceLocator): SetStandeeListedAction {
            return new SetStandeeListedAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
        DisableStandeeAction::class => static function (IServiceLocator $serviceLocator): DisableStandeeAction {
            return new DisableStandeeAction((new StandeePortFactory())->fromContainer($serviceLocator));
        },
    ],
    'routes' => [
        'standee.list' => [
            'handler' => ListStandeeAction::class,
            'csrf' => true,
        ],
        'standee.findPage' => [
            'handler' => FindStandeePageAction::class,
            'csrf' => true,
        ],
        'standee.get' => [
            'handler' => GetStandeeAction::class,
            'csrf' => true,
        ],
        'standee.create' => [
            'handler' => CreateStandeeAction::class,
            'csrf' => true,
        ],
        'standee.update' => [
            'handler' => UpdateStandeeAction::class,
            'csrf' => true,
        ],
        'standee.setFrame' => [
            'handler' => SetStandeeFrameAction::class,
            'csrf' => true,
        ],
        'standee.replaceFrame' => [
            'handler' => ReplaceStandeeFrameAction::class,
            'csrf' => true,
        ],
        'standee.setListed' => [
            'handler' => SetStandeeListedAction::class,
            'csrf' => true,
        ],
        'standee.disable' => [
            'handler' => DisableStandeeAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
