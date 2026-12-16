<?php

declare(strict_types=1);

use Mifrial\Cards\CardDeck\Action\CreateCardDeckAction;
use Mifrial\Cards\CardDeck\Action\DeactivateCardDeckAction;
use Mifrial\Cards\CardDeck\Action\FindCardDeckCandidatePageAction;
use Mifrial\Cards\CardDeck\Action\FindCardDeckPageAction;
use Mifrial\Cards\CardDeck\Action\GetCardDeckAction;
use Mifrial\Cards\CardDeck\Action\UpdateCardDeckAction;
use Mifrial\Cards\CardDeck\Action\UpdateCardDeckEntriesAction;
use Mifrial\Cards\CardDeck\Container\CardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Cards\CardDeck\Service\CardDeckPortFactory;
use Mifrial\Cards\CardDeck\Setup\CardDeckModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => CardDeckContainer::class,
    'locator' => ICardDeckContainer::class,
    'setup' => CardDeckModuleSetup::class,
    'ports' => [
        ICardDecks::class => static function (IServiceLocator $serviceLocator): ICardDecks {
            return (new CardDeckPortFactory())->createDecks($serviceLocator);
        },
        CardDeckHttpService::class => static function (IServiceLocator $serviceLocator): CardDeckHttpService {
            return (new CardDeckPortFactory())->createHttp($serviceLocator);
        },
        FindCardDeckCandidatePageAction::class => static function (
            IServiceLocator $serviceLocator,
        ): FindCardDeckCandidatePageAction {
            return new FindCardDeckCandidatePageAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        FindCardDeckPageAction::class => static function (IServiceLocator $serviceLocator): FindCardDeckPageAction {
            return new FindCardDeckPageAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        GetCardDeckAction::class => static function (IServiceLocator $serviceLocator): GetCardDeckAction {
            return new GetCardDeckAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        CreateCardDeckAction::class => static function (IServiceLocator $serviceLocator): CreateCardDeckAction {
            return new CreateCardDeckAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        UpdateCardDeckAction::class => static function (IServiceLocator $serviceLocator): UpdateCardDeckAction {
            return new UpdateCardDeckAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        DeactivateCardDeckAction::class => static function (IServiceLocator $serviceLocator): DeactivateCardDeckAction {
            return new DeactivateCardDeckAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
        UpdateCardDeckEntriesAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateCardDeckEntriesAction {
            return new UpdateCardDeckEntriesAction((new CardDeckPortFactory())->fromContainer($serviceLocator));
        },
    ],
    'routes' => [
        'cardDeck.findCandidates' => [
            'handler' => FindCardDeckCandidatePageAction::class,
            'csrf' => true,
        ],
        'cardDeck.findPage' => [
            'handler' => FindCardDeckPageAction::class,
            'csrf' => true,
        ],
        'cardDeck.get' => [
            'handler' => GetCardDeckAction::class,
            'csrf' => true,
        ],
        'cardDeck.create' => [
            'handler' => CreateCardDeckAction::class,
            'csrf' => true,
        ],
        'cardDeck.update' => [
            'handler' => UpdateCardDeckAction::class,
            'csrf' => true,
        ],
        'cardDeck.deactivate' => [
            'handler' => DeactivateCardDeckAction::class,
            'csrf' => true,
        ],
        'cardDeck.updateEntries' => [
            'handler' => UpdateCardDeckEntriesAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
