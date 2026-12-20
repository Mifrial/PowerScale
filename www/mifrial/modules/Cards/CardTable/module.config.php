<?php

declare(strict_types=1);

use Mifrial\Cards\CardTable\Action\AddCardTableSeatAction;
use Mifrial\Cards\CardTable\Action\AdjustCardTableCounterAction;
use Mifrial\Cards\CardTable\Action\CancelCardTableOfferAction;
use Mifrial\Cards\CardTable\Action\CancelCardTableOffersAction;
use Mifrial\Cards\CardTable\Action\ClaimCardTableOfferAction;
use Mifrial\Cards\CardTable\Action\ConvertCardTableTokenAction;
use Mifrial\Cards\CardTable\Action\CreateCardTableAction;
use Mifrial\Cards\CardTable\Action\CreateCardTableTokenAction;
use Mifrial\Cards\CardTable\Action\DealCardTableSharedAction;
use Mifrial\Cards\CardTable\Action\DeleteCardTableAction;
use Mifrial\Cards\CardTable\Action\DeleteCardTableTokenAction;
use Mifrial\Cards\CardTable\Action\DrawCardTableTopAction;
use Mifrial\Cards\CardTable\Action\FindCardTablePageAction;
use Mifrial\Cards\CardTable\Action\FinishCardTableAction;
use Mifrial\Cards\CardTable\Action\FlipCardTableCardAction;
use Mifrial\Cards\CardTable\Action\GetCardTableAction;
use Mifrial\Cards\CardTable\Action\JoinCardTableAction;
use Mifrial\Cards\CardTable\Action\LeaveCardTableAction;
use Mifrial\Cards\CardTable\Action\LinkCardTableCardsAction;
use Mifrial\Cards\CardTable\Action\MoveCardTableCardAction;
use Mifrial\Cards\CardTable\Action\PopCardTableStackAction;
use Mifrial\Cards\CardTable\Action\PushCardTableStackAction;
use Mifrial\Cards\CardTable\Action\RemoveCardTableCounterAction;
use Mifrial\Cards\CardTable\Action\RemoveCardTableOverrideAction;
use Mifrial\Cards\CardTable\Action\RemoveCardTableSeatAction;
use Mifrial\Cards\CardTable\Action\ResetCardTableHandAction;
use Mifrial\Cards\CardTable\Action\ResolveCardTableOfferClaimAction;
use Mifrial\Cards\CardTable\Action\RotateCardTableCardAction;
use Mifrial\Cards\CardTable\Action\SetCardTableCounterAction;
use Mifrial\Cards\CardTable\Action\SetCardTableOverrideAction;
use Mifrial\Cards\CardTable\Action\SetCardTablePhaseAction;
use Mifrial\Cards\CardTable\Action\SetCardTableReservationAction;
use Mifrial\Cards\CardTable\Action\SetCardTableRoundAction;
use Mifrial\Cards\CardTable\Action\SetCardTableSeatDeckAction;
use Mifrial\Cards\CardTable\Action\SetCardTableSeatSetupAction;
use Mifrial\Cards\CardTable\Action\SetCardTableTableSetupAction;
use Mifrial\Cards\CardTable\Action\SetCardTableTurnAction;
use Mifrial\Cards\CardTable\Action\ShowCardTableHandAction;
use Mifrial\Cards\CardTable\Action\ShuffleCardTableDeckAction;
use Mifrial\Cards\CardTable\Action\StackToGraveyardAction;
use Mifrial\Cards\CardTable\Action\StartCardTableAction;
use Mifrial\Cards\CardTable\Action\TransferCardTableCardAction;
use Mifrial\Cards\CardTable\Action\UnlinkCardTableCardsAction;
use Mifrial\Cards\CardTable\Action\UntapCardTableMineAction;
use Mifrial\Cards\CardTable\Action\UpdateCardTableAction;
use Mifrial\Cards\CardTable\Container\CardTableContainer;
use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Cards\CardTable\Service\CardTablePortFactory;
use Mifrial\Cards\CardTable\Service\CardTableTokensHttpService;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Cards\CardTable\Service\CardTableToolsPortFactory;
use Mifrial\Cards\CardTable\Setup\CardTableModuleSetup;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;

return [
    'container' => CardTableContainer::class,
    'locator' => ICardTableContainer::class,
    'setup' => CardTableModuleSetup::class,
    'ports' => [
        ICardTables::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTables {
            return (new CardTablePortFactory())->createTables($serviceLocator);
        },
        ICardTableSeats::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableSeats {
            return (new CardTablePortFactory())->createSeats($serviceLocator);
        },
        ICardTableCommands::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableCommands {
            return (new CardTablePortFactory())->createCommands($serviceLocator);
        },
        CardTableHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardTableHttpService {
            return (new CardTablePortFactory())->createHttp($serviceLocator);
        },
        FindCardTablePageAction::class => static function (
            IServiceLocator $serviceLocator,
        ): FindCardTablePageAction {
            return new FindCardTablePageAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        GetCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetCardTableAction {
            return new GetCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        CreateCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateCardTableAction {
            return new CreateCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        UpdateCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateCardTableAction {
            return new UpdateCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        DeleteCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DeleteCardTableAction {
            return new DeleteCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        JoinCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): JoinCardTableAction {
            return new JoinCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        LeaveCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): LeaveCardTableAction {
            return new LeaveCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        AddCardTableSeatAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AddCardTableSeatAction {
            return new AddCardTableSeatAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        RemoveCardTableSeatAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RemoveCardTableSeatAction {
            return new RemoveCardTableSeatAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        SetCardTableReservationAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableReservationAction {
            return new SetCardTableReservationAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        SetCardTableSeatDeckAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableSeatDeckAction {
            return new SetCardTableSeatDeckAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        SetCardTableSeatSetupAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableSeatSetupAction {
            return new SetCardTableSeatSetupAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        SetCardTableTableSetupAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableTableSetupAction {
            return new SetCardTableTableSetupAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        StartCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): StartCardTableAction {
            return new StartCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        FinishCardTableAction::class => static function (
            IServiceLocator $serviceLocator,
        ): FinishCardTableAction {
            return new FinishCardTableAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        ShuffleCardTableDeckAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ShuffleCardTableDeckAction {
            return new ShuffleCardTableDeckAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        MoveCardTableCardAction::class => static function (
            IServiceLocator $serviceLocator,
        ): MoveCardTableCardAction {
            return new MoveCardTableCardAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        DrawCardTableTopAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DrawCardTableTopAction {
            return new DrawCardTableTopAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        RotateCardTableCardAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RotateCardTableCardAction {
            return new RotateCardTableCardAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        FlipCardTableCardAction::class => static function (
            IServiceLocator $serviceLocator,
        ): FlipCardTableCardAction {
            return new FlipCardTableCardAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        TransferCardTableCardAction::class => static function (
            IServiceLocator $serviceLocator,
        ): TransferCardTableCardAction {
            return new TransferCardTableCardAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        DealCardTableSharedAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DealCardTableSharedAction {
            return new DealCardTableSharedAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        SetCardTableTurnAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableTurnAction {
            return new SetCardTableTurnAction(
                (new CardTablePortFactory())->fromContainer($serviceLocator),
            );
        },
        ICardTableCounters::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableCounters {
            return (new CardTableToolsPortFactory())->createCounters($serviceLocator);
        },
        ICardTableOverrides::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableOverrides {
            return (new CardTableToolsPortFactory())->createOverrides($serviceLocator);
        },
        ICardTableLinks::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableLinks {
            return (new CardTableToolsPortFactory())->createLinks($serviceLocator);
        },
        ICardTableOffers::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableOffers {
            return (new CardTableToolsPortFactory())->createOffers($serviceLocator);
        },
        ICardTableTokens::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableTokens {
            return (new CardTableToolsPortFactory())->createTokens($serviceLocator);
        },
        ICardTableStack::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableStack {
            return (new CardTableToolsPortFactory())->createStack($serviceLocator);
        },
        ICardTableBulk::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableBulk {
            return (new CardTableToolsPortFactory())->createBulk($serviceLocator);
        },
        ICardTableProgress::class => static function (
            IServiceLocator $serviceLocator,
        ): ICardTableProgress {
            return (new CardTableToolsPortFactory())->createProgress($serviceLocator);
        },
        CardTableToolsHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardTableToolsHttpService {
            return (new CardTableToolsPortFactory())->createToolsHttp($serviceLocator);
        },
        CardTableTokensHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardTableTokensHttpService {
            return (new CardTableToolsPortFactory())->createTokensHttp($serviceLocator);
        },
        CardTableFlowHttpService::class => static function (
            IServiceLocator $serviceLocator,
        ): CardTableFlowHttpService {
            return (new CardTableToolsPortFactory())->createFlowHttp($serviceLocator);
        },
        SetCardTableCounterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableCounterAction {
            return new SetCardTableCounterAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        AdjustCardTableCounterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AdjustCardTableCounterAction {
            return new AdjustCardTableCounterAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        RemoveCardTableCounterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RemoveCardTableCounterAction {
            return new RemoveCardTableCounterAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        SetCardTableOverrideAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableOverrideAction {
            return new SetCardTableOverrideAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        RemoveCardTableOverrideAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RemoveCardTableOverrideAction {
            return new RemoveCardTableOverrideAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        LinkCardTableCardsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): LinkCardTableCardsAction {
            return new LinkCardTableCardsAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        UnlinkCardTableCardsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UnlinkCardTableCardsAction {
            return new UnlinkCardTableCardsAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        ShowCardTableHandAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ShowCardTableHandAction {
            return new ShowCardTableHandAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        ClaimCardTableOfferAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ClaimCardTableOfferAction {
            return new ClaimCardTableOfferAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        ResolveCardTableOfferClaimAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ResolveCardTableOfferClaimAction {
            return new ResolveCardTableOfferClaimAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        CancelCardTableOfferAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CancelCardTableOfferAction {
            return new CancelCardTableOfferAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        CancelCardTableOffersAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CancelCardTableOffersAction {
            return new CancelCardTableOffersAction(
                (new CardTableToolsPortFactory())->fromToolsContainer($serviceLocator),
            );
        },
        CreateCardTableTokenAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateCardTableTokenAction {
            return new CreateCardTableTokenAction(
                (new CardTableToolsPortFactory())->fromTokensContainer($serviceLocator),
            );
        },
        DeleteCardTableTokenAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DeleteCardTableTokenAction {
            return new DeleteCardTableTokenAction(
                (new CardTableToolsPortFactory())->fromTokensContainer($serviceLocator),
            );
        },
        ConvertCardTableTokenAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ConvertCardTableTokenAction {
            return new ConvertCardTableTokenAction(
                (new CardTableToolsPortFactory())->fromTokensContainer($serviceLocator),
            );
        },
        PushCardTableStackAction::class => static function (
            IServiceLocator $serviceLocator,
        ): PushCardTableStackAction {
            return new PushCardTableStackAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        PopCardTableStackAction::class => static function (
            IServiceLocator $serviceLocator,
        ): PopCardTableStackAction {
            return new PopCardTableStackAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        StackToGraveyardAction::class => static function (
            IServiceLocator $serviceLocator,
        ): StackToGraveyardAction {
            return new StackToGraveyardAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        UntapCardTableMineAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UntapCardTableMineAction {
            return new UntapCardTableMineAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        ResetCardTableHandAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ResetCardTableHandAction {
            return new ResetCardTableHandAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        SetCardTableRoundAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTableRoundAction {
            return new SetCardTableRoundAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
        SetCardTablePhaseAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCardTablePhaseAction {
            return new SetCardTablePhaseAction(
                (new CardTableToolsPortFactory())->fromFlowContainer($serviceLocator),
            );
        },
    ],
    'routes' => [
        'cardTable.findPage' => [
            'handler' => FindCardTablePageAction::class,
            'csrf' => true,
        ],
        'cardTable.get' => [
            'handler' => GetCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.create' => [
            'handler' => CreateCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.update' => [
            'handler' => UpdateCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.delete' => [
            'handler' => DeleteCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.join' => [
            'handler' => JoinCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.leave' => [
            'handler' => LeaveCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.addSeat' => [
            'handler' => AddCardTableSeatAction::class,
            'csrf' => true,
        ],
        'cardTable.removeSeat' => [
            'handler' => RemoveCardTableSeatAction::class,
            'csrf' => true,
        ],
        'cardTable.setReservation' => [
            'handler' => SetCardTableReservationAction::class,
            'csrf' => true,
        ],
        'cardTable.setSeatDeck' => [
            'handler' => SetCardTableSeatDeckAction::class,
            'csrf' => true,
        ],
        'cardTable.setSeatSetup' => [
            'handler' => SetCardTableSeatSetupAction::class,
            'csrf' => true,
        ],
        'cardTable.setTableSetup' => [
            'handler' => SetCardTableTableSetupAction::class,
            'csrf' => true,
        ],
        'cardTable.start' => [
            'handler' => StartCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.finish' => [
            'handler' => FinishCardTableAction::class,
            'csrf' => true,
        ],
        'cardTable.shuffleDeck' => [
            'handler' => ShuffleCardTableDeckAction::class,
            'csrf' => true,
        ],
        'cardTable.moveCard' => [
            'handler' => MoveCardTableCardAction::class,
            'csrf' => true,
        ],
        'cardTable.drawTop' => [
            'handler' => DrawCardTableTopAction::class,
            'csrf' => true,
        ],
        'cardTable.rotateCard' => [
            'handler' => RotateCardTableCardAction::class,
            'csrf' => true,
        ],
        'cardTable.flipCard' => [
            'handler' => FlipCardTableCardAction::class,
            'csrf' => true,
        ],
        'cardTable.transferCard' => [
            'handler' => TransferCardTableCardAction::class,
            'csrf' => true,
        ],
        'cardTable.dealFromSharedDeck' => [
            'handler' => DealCardTableSharedAction::class,
            'csrf' => true,
        ],
        'cardTable.setTurn' => [
            'handler' => SetCardTableTurnAction::class,
            'csrf' => true,
        ],
        'cardTable.setCounter' => [
            'handler' => SetCardTableCounterAction::class,
            'csrf' => true,
        ],
        'cardTable.adjustCounter' => [
            'handler' => AdjustCardTableCounterAction::class,
            'csrf' => true,
        ],
        'cardTable.removeCounter' => [
            'handler' => RemoveCardTableCounterAction::class,
            'csrf' => true,
        ],
        'cardTable.setOverride' => [
            'handler' => SetCardTableOverrideAction::class,
            'csrf' => true,
        ],
        'cardTable.removeOverride' => [
            'handler' => RemoveCardTableOverrideAction::class,
            'csrf' => true,
        ],
        'cardTable.linkCard' => [
            'handler' => LinkCardTableCardsAction::class,
            'csrf' => true,
        ],
        'cardTable.unlinkCard' => [
            'handler' => UnlinkCardTableCardsAction::class,
            'csrf' => true,
        ],
        'cardTable.showHand' => [
            'handler' => ShowCardTableHandAction::class,
            'csrf' => true,
        ],
        'cardTable.claimOffer' => [
            'handler' => ClaimCardTableOfferAction::class,
            'csrf' => true,
        ],
        'cardTable.resolveOfferClaim' => [
            'handler' => ResolveCardTableOfferClaimAction::class,
            'csrf' => true,
        ],
        'cardTable.cancelOffer' => [
            'handler' => CancelCardTableOfferAction::class,
            'csrf' => true,
        ],
        'cardTable.cancelOffers' => [
            'handler' => CancelCardTableOffersAction::class,
            'csrf' => true,
        ],
        'cardTable.createToken' => [
            'handler' => CreateCardTableTokenAction::class,
            'csrf' => true,
        ],
        'cardTable.deleteToken' => [
            'handler' => DeleteCardTableTokenAction::class,
            'csrf' => true,
        ],
        'cardTable.convertToken' => [
            'handler' => ConvertCardTableTokenAction::class,
            'csrf' => true,
        ],
        'cardTable.pushToStack' => [
            'handler' => PushCardTableStackAction::class,
            'csrf' => true,
        ],
        'cardTable.popFromStack' => [
            'handler' => PopCardTableStackAction::class,
            'csrf' => true,
        ],
        'cardTable.stackToGraveyard' => [
            'handler' => StackToGraveyardAction::class,
            'csrf' => true,
        ],
        'cardTable.untapMine' => [
            'handler' => UntapCardTableMineAction::class,
            'csrf' => true,
        ],
        'cardTable.resetHand' => [
            'handler' => ResetCardTableHandAction::class,
            'csrf' => true,
        ],
        'cardTable.setRound' => [
            'handler' => SetCardTableRoundAction::class,
            'csrf' => true,
        ],
        'cardTable.setPhase' => [
            'handler' => SetCardTablePhaseAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
