<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Theme\Action\ClearPageThemeAction;
use Mifrial\Core\Theme\Action\CreateThemeAction;
use Mifrial\Core\Theme\Action\DeleteThemeAction;
use Mifrial\Core\Theme\Action\GetStateAction;
use Mifrial\Core\Theme\Action\SetDefaultThemeAction;
use Mifrial\Core\Theme\Action\SetPageThemeAction;
use Mifrial\Core\Theme\Action\UpdateThemeAction;
use Mifrial\Core\Theme\Container\ThemeContainer;
use Mifrial\Core\Theme\Interface\Container\IThemeContainer;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Service\ThemeHttpService;
use Mifrial\Core\Theme\Service\ThemePortFactory;
use Mifrial\Core\Theme\Setup\ThemeModuleSetup;

return [
    'container' => ThemeContainer::class,
    'locator' => IThemeContainer::class,
    'setup' => ThemeModuleSetup::class,
    'ports' => [
        IThemes::class => static function (IServiceLocator $serviceLocator): IThemes {
            return (new ThemePortFactory())->create($serviceLocator);
        },
        ThemeHttpService::class => static function (IServiceLocator $serviceLocator): ThemeHttpService {
            return (new ThemePortFactory())->createHttp($serviceLocator);
        },
        GetStateAction::class => static function (IServiceLocator $serviceLocator): GetStateAction {
            return new GetStateAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        CreateThemeAction::class => static function (IServiceLocator $serviceLocator): CreateThemeAction {
            return new CreateThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        UpdateThemeAction::class => static function (IServiceLocator $serviceLocator): UpdateThemeAction {
            return new UpdateThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        DeleteThemeAction::class => static function (IServiceLocator $serviceLocator): DeleteThemeAction {
            return new DeleteThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        SetDefaultThemeAction::class => static function (IServiceLocator $serviceLocator): SetDefaultThemeAction {
            return new SetDefaultThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        SetPageThemeAction::class => static function (IServiceLocator $serviceLocator): SetPageThemeAction {
            return new SetPageThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
        ClearPageThemeAction::class => static function (IServiceLocator $serviceLocator): ClearPageThemeAction {
            return new ClearPageThemeAction((new ThemePortFactory())->fromContainer($serviceLocator));
        },
    ],
    'routes' => [
        'theme.getState' => [
            'handler' => GetStateAction::class,
            'csrf' => true,
        ],
        'theme.create' => [
            'handler' => CreateThemeAction::class,
            'csrf' => true,
        ],
        'theme.update' => [
            'handler' => UpdateThemeAction::class,
            'csrf' => true,
        ],
        'theme.delete' => [
            'handler' => DeleteThemeAction::class,
            'csrf' => true,
        ],
        'theme.setDefault' => [
            'handler' => SetDefaultThemeAction::class,
            'csrf' => true,
        ],
        'theme.setPageTheme' => [
            'handler' => SetPageThemeAction::class,
            'csrf' => true,
        ],
        'theme.clearPageTheme' => [
            'handler' => ClearPageThemeAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
