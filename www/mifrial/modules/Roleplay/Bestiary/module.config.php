<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Roleplay\Bestiary\Action\CopyBestiaryCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\CreateBestiaryCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\CreateBestiaryPackAction;
use Mifrial\Roleplay\Bestiary\Action\CreateBestiaryPackVariationAction;
use Mifrial\Roleplay\Bestiary\Action\FindBestiaryCreaturePageAction;
use Mifrial\Roleplay\Bestiary\Action\FindBestiaryPackCreaturesAction;
use Mifrial\Roleplay\Bestiary\Action\FindBestiaryPackPageAction;
use Mifrial\Roleplay\Bestiary\Action\FindBestiaryVariationCandidatesAction;
use Mifrial\Roleplay\Bestiary\Action\GetBestiaryCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\GetBestiaryPackAction;
use Mifrial\Roleplay\Bestiary\Action\MoveBestiaryPackCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\PublishBestiaryCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\RemoveBestiaryPackCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\SaveBestiaryPackTreeAction;
use Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackActiveAction;
use Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackVariationActiveAction;
use Mifrial\Roleplay\Bestiary\Action\UpdateBestiaryCreatureAction;
use Mifrial\Roleplay\Bestiary\Action\UpdateBestiaryPackAction;
use Mifrial\Roleplay\Bestiary\Container\BestiaryContainer;
use Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCopier;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCopyHttp;
use Mifrial\Roleplay\Bestiary\Service\BestiaryEditor;
use Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackPickerHttp;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPortFactory;
use Mifrial\Roleplay\Bestiary\Setup\BestiaryModuleSetup;

// Привязывает action к HTTP-сервису из контейнера модуля.
$bestiaryPackService = static function (IServiceLocator $serviceLocator, string $serviceClass): object {
    $service = $serviceLocator->get(IBestiaryContainer::class)->get($serviceClass);
    if (!$service instanceof $serviceClass) {
        throw new KernelException('PORT_TYPE', 'Bestiary pack HTTP has a wrong type');
    }

    return $service;
};

return [
    'container' => BestiaryContainer::class,
    'locator' => IBestiaryContainer::class,
    'setup' => BestiaryModuleSetup::class,
    'ports' => [
        IBestiaryCreatures::class => static function (IServiceLocator $serviceLocator): IBestiaryCreatures {
            return (new BestiaryPortFactory())->createCreatures($serviceLocator);
        },
        IBestiaryPacks::class => static function (IServiceLocator $serviceLocator): IBestiaryPacks {
            return (new BestiaryPortFactory())->createPacks($serviceLocator);
        },
        BestiaryEditor::class => static function (IServiceLocator $serviceLocator): BestiaryEditor {
            return (new BestiaryPortFactory())->createEditor($serviceLocator);
        },
        BestiaryCopier::class => static function (IServiceLocator $serviceLocator): BestiaryCopier {
            return (new BestiaryPortFactory())->createCopier($serviceLocator);
        },
        BestiaryCopyHttp::class => static function (IServiceLocator $serviceLocator): BestiaryCopyHttp {
            return (new BestiaryPortFactory())->createCopyHttp($serviceLocator);
        },
        BestiaryHttpService::class => static function (IServiceLocator $serviceLocator): BestiaryHttpService {
            return (new BestiaryPortFactory())->createHttp($serviceLocator);
        },
        BestiaryPackHttp::class => static function (IServiceLocator $serviceLocator): BestiaryPackHttp {
            return (new BestiaryPortFactory())->createPackHttp($serviceLocator);
        },
        BestiaryPackVariationHttp::class => static function (
            IServiceLocator $serviceLocator,
        ): BestiaryPackVariationHttp {
            return (new BestiaryPortFactory())->createPackVariationHttp($serviceLocator);
        },
        BestiaryPackPickerHttp::class => static function (IServiceLocator $serviceLocator): BestiaryPackPickerHttp {
            return (new BestiaryPortFactory())->createPackPickerHttp($serviceLocator);
        },
        CreateBestiaryCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateBestiaryCreatureAction {
            return new CreateBestiaryCreatureAction((new BestiaryPortFactory())->fromContainer($serviceLocator));
        },
        UpdateBestiaryCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateBestiaryCreatureAction {
            return new UpdateBestiaryCreatureAction((new BestiaryPortFactory())->fromContainer($serviceLocator));
        },
        GetBestiaryCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetBestiaryCreatureAction {
            return new GetBestiaryCreatureAction((new BestiaryPortFactory())->fromContainer($serviceLocator));
        },
        FindBestiaryCreaturePageAction::class => static function (
            IServiceLocator $serviceLocator,
        ): FindBestiaryCreaturePageAction {
            return new FindBestiaryCreaturePageAction((new BestiaryPortFactory())->fromContainer($serviceLocator));
        },
        PublishBestiaryCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ): PublishBestiaryCreatureAction {
            return new PublishBestiaryCreatureAction((new BestiaryPortFactory())->fromContainer($serviceLocator));
        },
        CopyBestiaryCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CopyBestiaryCreatureAction {
            $service = $serviceLocator->get(IBestiaryContainer::class)->get(BestiaryCopyHttp::class);
            if (!$service instanceof BestiaryCopyHttp) {
                throw new KernelException('PORT_TYPE', 'Bestiary copy HTTP has a wrong type');
            }

            return new CopyBestiaryCreatureAction($service);
        },
        CreateBestiaryPackAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): CreateBestiaryPackAction {
            return new CreateBestiaryPackAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        UpdateBestiaryPackAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): UpdateBestiaryPackAction {
            return new UpdateBestiaryPackAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        SetBestiaryPackActiveAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): SetBestiaryPackActiveAction {
            return new SetBestiaryPackActiveAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        GetBestiaryPackAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): GetBestiaryPackAction {
            return new GetBestiaryPackAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        FindBestiaryPackPageAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): FindBestiaryPackPageAction {
            return new FindBestiaryPackPageAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        SaveBestiaryPackTreeAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): SaveBestiaryPackTreeAction {
            return new SaveBestiaryPackTreeAction($bestiaryPackService($serviceLocator, BestiaryPackHttp::class));
        },
        CreateBestiaryPackVariationAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): CreateBestiaryPackVariationAction {
            return new CreateBestiaryPackVariationAction(
                $bestiaryPackService($serviceLocator, BestiaryPackVariationHttp::class),
            );
        },
        SetBestiaryPackVariationActiveAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): SetBestiaryPackVariationActiveAction {
            return new SetBestiaryPackVariationActiveAction(
                $bestiaryPackService($serviceLocator, BestiaryPackVariationHttp::class),
            );
        },
        SetBestiaryPackCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): SetBestiaryPackCreatureAction {
            return new SetBestiaryPackCreatureAction(
                $bestiaryPackService($serviceLocator, BestiaryPackVariationHttp::class),
            );
        },
        MoveBestiaryPackCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): MoveBestiaryPackCreatureAction {
            return new MoveBestiaryPackCreatureAction(
                $bestiaryPackService($serviceLocator, BestiaryPackVariationHttp::class),
            );
        },
        RemoveBestiaryPackCreatureAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): RemoveBestiaryPackCreatureAction {
            return new RemoveBestiaryPackCreatureAction(
                $bestiaryPackService($serviceLocator, BestiaryPackVariationHttp::class),
            );
        },
        FindBestiaryPackCreaturesAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): FindBestiaryPackCreaturesAction {
            return new FindBestiaryPackCreaturesAction(
                $bestiaryPackService($serviceLocator, BestiaryPackPickerHttp::class),
            );
        },
        FindBestiaryVariationCandidatesAction::class => static function (
            IServiceLocator $serviceLocator,
        ) use ($bestiaryPackService): FindBestiaryVariationCandidatesAction {
            return new FindBestiaryVariationCandidatesAction(
                $bestiaryPackService($serviceLocator, BestiaryPackPickerHttp::class),
            );
        },
    ],
    'routes' => [
        'bestiary.create' => ['handler' => CreateBestiaryCreatureAction::class, 'csrf' => true],
        'bestiary.update' => ['handler' => UpdateBestiaryCreatureAction::class, 'csrf' => true],
        'bestiary.get' => ['handler' => GetBestiaryCreatureAction::class, 'csrf' => true],
        'bestiary.findPage' => ['handler' => FindBestiaryCreaturePageAction::class, 'csrf' => true],
        'bestiary.publish' => ['handler' => PublishBestiaryCreatureAction::class, 'csrf' => true],
        'bestiary.copyTo' => ['handler' => CopyBestiaryCreatureAction::class, 'csrf' => true],
        'bestiary.createPack' => ['handler' => CreateBestiaryPackAction::class, 'csrf' => true],
        'bestiary.updatePack' => ['handler' => UpdateBestiaryPackAction::class, 'csrf' => true],
        'bestiary.setPackActive' => ['handler' => SetBestiaryPackActiveAction::class, 'csrf' => true],
        'bestiary.getPack' => ['handler' => GetBestiaryPackAction::class, 'csrf' => true],
        'bestiary.findPackPage' => ['handler' => FindBestiaryPackPageAction::class, 'csrf' => true],
        'bestiary.savePackTree' => ['handler' => SaveBestiaryPackTreeAction::class, 'csrf' => true],
        'bestiary.createPackVariation' => ['handler' => CreateBestiaryPackVariationAction::class, 'csrf' => true],
        'bestiary.setPackActiveVariation' => ['handler' => SetBestiaryPackVariationActiveAction::class, 'csrf' => true],
        'bestiary.setPackCreature' => ['handler' => SetBestiaryPackCreatureAction::class, 'csrf' => true],
        'bestiary.movePackCreature' => ['handler' => MoveBestiaryPackCreatureAction::class, 'csrf' => true],
        'bestiary.removePackCreature' => ['handler' => RemoveBestiaryPackCreatureAction::class, 'csrf' => true],
        'bestiary.findPackCreatures' => ['handler' => FindBestiaryPackCreaturesAction::class, 'csrf' => true],
        'bestiary.findVariationCandidates' => [
            'handler' => FindBestiaryVariationCandidatesAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
