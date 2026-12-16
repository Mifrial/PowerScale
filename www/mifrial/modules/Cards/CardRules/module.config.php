<?php

declare(strict_types=1);

use Mifrial\Cards\CardRules\Action\AdminListCardGuideSectionsAction;
use Mifrial\Cards\CardRules\Action\CreateCardGuideSectionAction;
use Mifrial\Cards\CardRules\Action\GetCardGuideSectionAction;
use Mifrial\Cards\CardRules\Action\ListCardGuideSectionsAction;
use Mifrial\Cards\CardRules\Action\ReorderCardGuideSectionsAction;
use Mifrial\Cards\CardRules\Action\SetCardGuideSectionActiveAction;
use Mifrial\Cards\CardRules\Action\UpdateCardGuideSectionAction;
use Mifrial\Cards\CardRules\Container\CardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Cards\CardRules\Service\CardGuideHttpService;
use Mifrial\Cards\CardRules\Service\CardRulesPortFactory;
use Mifrial\Cards\CardRules\Setup\CardRulesModuleSetup;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => CardRulesContainer::class,
    'locator' => ICardRulesContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): CardRulesModuleSetup {
        $cardGuideAdmin = $serviceLocator->get(ICardRulesContainer::class)->get(ICardGuideAdmin::class);
        if (!$cardGuideAdmin instanceof ICardGuideAdmin) {
            throw new KernelException('PORT_TYPE', 'CardRules setup requires ICardGuideAdmin');
        }

        return new CardRulesModuleSetup($cardGuideAdmin);
    },
    'ports' => [
        ICardGuides::class => static function (IServiceLocator $serviceLocator): ICardGuides {
            return (new CardRulesPortFactory())->createGuides($serviceLocator);
        },
        ICardGuideAdmin::class => static function (IServiceLocator $serviceLocator): ICardGuideAdmin {
            return (new CardRulesPortFactory())->createAdmin($serviceLocator);
        },
        CardGuideHttpService::class => static function (IServiceLocator $serviceLocator): CardGuideHttpService {
            return (new CardRulesPortFactory())->createHttp($serviceLocator);
        },
        CardGuideAdminHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardGuideAdminHttpService {
            return (new CardRulesPortFactory())->createAdminHttp($serviceLocator);
        },
        ListCardGuideSectionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ListCardGuideSectionsAction {
            return new ListCardGuideSectionsAction((new CardRulesPortFactory())->fromContainer($serviceLocator));
        },
        AdminListCardGuideSectionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AdminListCardGuideSectionsAction {
            $factory = new CardRulesPortFactory();

            return new AdminListCardGuideSectionsAction($factory->fromAdminContainer($serviceLocator));
        },
        GetCardGuideSectionAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetCardGuideSectionAction {
            return new GetCardGuideSectionAction((new CardRulesPortFactory())->fromAdminContainer($serviceLocator));
        },
        CreateCardGuideSectionAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateCardGuideSectionAction {
            return new CreateCardGuideSectionAction((new CardRulesPortFactory())->fromAdminContainer($serviceLocator));
        },
        UpdateCardGuideSectionAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateCardGuideSectionAction {
            return new UpdateCardGuideSectionAction((new CardRulesPortFactory())->fromAdminContainer($serviceLocator));
        },
        SetCardGuideSectionActiveAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardGuideSectionActiveAction {
            $factory = new CardRulesPortFactory();

            return new SetCardGuideSectionActiveAction($factory->fromAdminContainer($serviceLocator));
        },
        ReorderCardGuideSectionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ReorderCardGuideSectionsAction {
            $factory = new CardRulesPortFactory();

            return new ReorderCardGuideSectionsAction($factory->fromAdminContainer($serviceLocator));
        },
    ],
    'routes' => [
        'cardGuide.list' => [
            'handler' => ListCardGuideSectionsAction::class,
            'csrf' => true,
        ],
        'cardGuide.adminList' => [
            'handler' => AdminListCardGuideSectionsAction::class,
            'csrf' => true,
        ],
        'cardGuide.get' => [
            'handler' => GetCardGuideSectionAction::class,
            'csrf' => true,
        ],
        'cardGuide.create' => [
            'handler' => CreateCardGuideSectionAction::class,
            'csrf' => true,
        ],
        'cardGuide.update' => [
            'handler' => UpdateCardGuideSectionAction::class,
            'csrf' => true,
        ],
        'cardGuide.setActive' => [
            'handler' => SetCardGuideSectionActiveAction::class,
            'csrf' => true,
        ],
        'cardGuide.reorder' => [
            'handler' => ReorderCardGuideSectionsAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
