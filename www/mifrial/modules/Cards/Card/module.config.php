<?php

declare(strict_types=1);

use Mifrial\Cards\Card\Action\CreateCardRulesetAction;
use Mifrial\Cards\Card\Action\GetCardRulesetAction;
use Mifrial\Cards\Card\Action\GetCardRulesetListAction;
use Mifrial\Cards\Card\Action\GetRulesetByCodeAction;
use Mifrial\Cards\Card\Action\GetRulesetsAction;
use Mifrial\Cards\Card\Action\SetCardRulesetActiveAction;
use Mifrial\Cards\Card\Action\UpdateCardRulesetAction;
use Mifrial\Cards\Card\Container\CardContainer;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Service\CardHttpService;
use Mifrial\Cards\Card\Service\CardPortFactory;
use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Cards\Card\Setup\CardModuleSetup;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => CardContainer::class,
    'locator' => ICardContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): CardModuleSetup {
        $ruleSetManifests = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$ruleSetManifests instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'Card setup requires IRuleSetManifests');
        }

        return new CardModuleSetup($ruleSetManifests);
    },
    'ports' => [
        IRuleSetManifests::class => static function (IServiceLocator $serviceLocator): IRuleSetManifests {
            return (new CardPortFactory())->create($serviceLocator);
        },
        ICardRulesetAdmin::class => static function (IServiceLocator $serviceLocator): ICardRulesetAdmin {
            return (new CardPortFactory())->createAdmin($serviceLocator);
        },
        ICardHtmlSanitizer::class => static function (): ICardHtmlSanitizer {
            return (new CardPortFactory())->createHtmlSanitizer();
        },
        CardHttpService::class => static function (IServiceLocator $serviceLocator): CardHttpService {
            return (new CardPortFactory())->createHttp($serviceLocator);
        },
        CardRulesetAdminHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardRulesetAdminHttpService {
            return (new CardPortFactory())->createAdminHttp($serviceLocator);
        },
        GetRulesetsAction::class => static function (IServiceLocator $serviceLocator): GetRulesetsAction {
            return new GetRulesetsAction((new CardPortFactory())->fromContainer($serviceLocator));
        },
        GetRulesetByCodeAction::class => static function (IServiceLocator $serviceLocator): GetRulesetByCodeAction {
            return new GetRulesetByCodeAction((new CardPortFactory())->fromContainer($serviceLocator));
        },
        GetCardRulesetListAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetCardRulesetListAction {
            return new GetCardRulesetListAction((new CardPortFactory())->fromAdminContainer($serviceLocator));
        },
        GetCardRulesetAction::class => static function (IServiceLocator $serviceLocator): GetCardRulesetAction {
            return new GetCardRulesetAction((new CardPortFactory())->fromAdminContainer($serviceLocator));
        },
        CreateCardRulesetAction::class => static function (IServiceLocator $serviceLocator): CreateCardRulesetAction {
            return new CreateCardRulesetAction((new CardPortFactory())->fromAdminContainer($serviceLocator));
        },
        UpdateCardRulesetAction::class => static function (IServiceLocator $serviceLocator): UpdateCardRulesetAction {
            return new UpdateCardRulesetAction((new CardPortFactory())->fromAdminContainer($serviceLocator));
        },
        SetCardRulesetActiveAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardRulesetActiveAction {
            return new SetCardRulesetActiveAction((new CardPortFactory())->fromAdminContainer($serviceLocator));
        },
    ],
    'routes' => [
        'card.getRulesets' => [
            'handler' => GetRulesetsAction::class,
            'csrf' => true,
        ],
        'card.getRulesetByCode' => [
            'handler' => GetRulesetByCodeAction::class,
            'csrf' => true,
        ],
        'cardRuleset.getList' => [
            'handler' => GetCardRulesetListAction::class,
            'csrf' => true,
        ],
        'cardRuleset.get' => [
            'handler' => GetCardRulesetAction::class,
            'csrf' => true,
        ],
        'cardRuleset.create' => [
            'handler' => CreateCardRulesetAction::class,
            'csrf' => true,
        ],
        'cardRuleset.update' => [
            'handler' => UpdateCardRulesetAction::class,
            'csrf' => true,
        ],
        'cardRuleset.setActive' => [
            'handler' => SetCardRulesetActiveAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
