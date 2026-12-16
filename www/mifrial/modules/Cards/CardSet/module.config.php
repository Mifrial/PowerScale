<?php

declare(strict_types=1);

use Mifrial\Cards\CardSet\Action\CreateCardAction;
use Mifrial\Cards\CardSet\Action\CreateCardSetAction;
use Mifrial\Cards\CardSet\Action\DeactivateCardAction;
use Mifrial\Cards\CardSet\Action\DeactivateCardSetAction;
use Mifrial\Cards\CardSet\Action\FindCardPageAction;
use Mifrial\Cards\CardSet\Action\FindCardSetPageAction;
use Mifrial\Cards\CardSet\Action\GetCardAction;
use Mifrial\Cards\CardSet\Action\GetCardSetAction;
use Mifrial\Cards\CardSet\Action\UpdateCardAction;
use Mifrial\Cards\CardSet\Action\UpdateCardSetAction;
use Mifrial\Cards\CardSet\Container\CardSetContainer;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Cards\CardSet\Service\CardSetPortFactory;
use Mifrial\Cards\CardSet\Setup\CardSetModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => CardSetContainer::class,
    'locator' => ICardSetContainer::class,
    'setup' => CardSetModuleSetup::class,
    'ports' => [
        ICardSets::class => static function (IServiceLocator $serviceLocator): ICardSets {
            return (new CardSetPortFactory())->createSets($serviceLocator);
        },
        ICardDefinitions::class => static function (IServiceLocator $serviceLocator): ICardDefinitions {
            return (new CardSetPortFactory())->createDefinitions($serviceLocator);
        },
        ICardDefinitionViews::class => static function (IServiceLocator $serviceLocator): ICardDefinitionViews {
            return (new CardSetPortFactory())->createDefinitionViews($serviceLocator);
        },
        ICardPublicImages::class => static function (IServiceLocator $serviceLocator): ICardPublicImages {
            return (new CardSetPortFactory())->createPublicImages($serviceLocator);
        },
        CardSetHttpService::class => static function (IServiceLocator $serviceLocator): CardSetHttpService {
            return (new CardSetPortFactory())->createSetHttp($serviceLocator);
        },
        CardDefinitionHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardDefinitionHttpService {
            return (new CardSetPortFactory())->createDefinitionHttp($serviceLocator);
        },
        FindCardSetPageAction::class => static function (IServiceLocator $serviceLocator): FindCardSetPageAction {
            return new FindCardSetPageAction((new CardSetPortFactory())->fromContainer($serviceLocator));
        },
        GetCardSetAction::class => static function (IServiceLocator $serviceLocator): GetCardSetAction {
            return new GetCardSetAction((new CardSetPortFactory())->fromContainer($serviceLocator));
        },
        CreateCardSetAction::class => static function (IServiceLocator $serviceLocator): CreateCardSetAction {
            return new CreateCardSetAction((new CardSetPortFactory())->fromContainer($serviceLocator));
        },
        UpdateCardSetAction::class => static function (IServiceLocator $serviceLocator): UpdateCardSetAction {
            return new UpdateCardSetAction((new CardSetPortFactory())->fromContainer($serviceLocator));
        },
        DeactivateCardSetAction::class => static function (IServiceLocator $serviceLocator): DeactivateCardSetAction {
            return new DeactivateCardSetAction((new CardSetPortFactory())->fromContainer($serviceLocator));
        },
        FindCardPageAction::class => static function (IServiceLocator $serviceLocator): FindCardPageAction {
            return new FindCardPageAction((new CardSetPortFactory())->fromDefinitionContainer($serviceLocator));
        },
        GetCardAction::class => static function (IServiceLocator $serviceLocator): GetCardAction {
            return new GetCardAction((new CardSetPortFactory())->fromDefinitionContainer($serviceLocator));
        },
        CreateCardAction::class => static function (IServiceLocator $serviceLocator): CreateCardAction {
            return new CreateCardAction((new CardSetPortFactory())->fromDefinitionContainer($serviceLocator));
        },
        UpdateCardAction::class => static function (IServiceLocator $serviceLocator): UpdateCardAction {
            return new UpdateCardAction((new CardSetPortFactory())->fromDefinitionContainer($serviceLocator));
        },
        DeactivateCardAction::class => static function (IServiceLocator $serviceLocator): DeactivateCardAction {
            return new DeactivateCardAction((new CardSetPortFactory())->fromDefinitionContainer($serviceLocator));
        },
    ],
    'routes' => [
        'cardSet.findPage' => [
            'handler' => FindCardSetPageAction::class,
            'csrf' => true,
        ],
        'cardSet.get' => [
            'handler' => GetCardSetAction::class,
            'csrf' => true,
        ],
        'cardSet.create' => [
            'handler' => CreateCardSetAction::class,
            'csrf' => true,
        ],
        'cardSet.update' => [
            'handler' => UpdateCardSetAction::class,
            'csrf' => true,
        ],
        'cardSet.deactivate' => [
            'handler' => DeactivateCardSetAction::class,
            'csrf' => true,
        ],
        'card.findPage' => [
            'handler' => FindCardPageAction::class,
            'csrf' => true,
        ],
        'card.get' => [
            'handler' => GetCardAction::class,
            'csrf' => true,
        ],
        'card.create' => [
            'handler' => CreateCardAction::class,
            'csrf' => true,
        ],
        'card.update' => [
            'handler' => UpdateCardAction::class,
            'csrf' => true,
        ],
        'card.deactivate' => [
            'handler' => DeactivateCardAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
