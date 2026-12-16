<?php

declare(strict_types=1);

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Character\Action\MigrateCharacterAction;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSessionParticipants;
use Mifrial\Roleplay\Character\Service\CharacterPortFactory;
use Mifrial\Roleplay\Game\Action\AbortGameAction;
use Mifrial\Roleplay\Game\Action\AbortProcessGameAction;
use Mifrial\Roleplay\Game\Action\AddGameMemberAction;
use Mifrial\Roleplay\Game\Action\AddGameScenePieceAction;
use Mifrial\Roleplay\Game\Action\AnswerGameCheckAction;
use Mifrial\Roleplay\Game\Action\ApplyGameEconomyAction;
use Mifrial\Roleplay\Game\Action\ApproveGameCharacterAction;
use Mifrial\Roleplay\Game\Action\AttachBestiaryPackAction;
use Mifrial\Roleplay\Game\Action\CancelGameCheckAction;
use Mifrial\Roleplay\Game\Action\CancelGameConcomitantAction;
use Mifrial\Roleplay\Game\Action\CastGameSpellAction;
use Mifrial\Roleplay\Game\Action\CheckBestiaryPackCompatibilityAction;
use Mifrial\Roleplay\Game\Action\ContinueGameAction;
use Mifrial\Roleplay\Game\Action\CopyGameSceneAction;
use Mifrial\Roleplay\Game\Action\CreateGameAction;
use Mifrial\Roleplay\Game\Action\CreateGameChronicleEntryAction;
use Mifrial\Roleplay\Game\Action\CreateGameNpcAction;
use Mifrial\Roleplay\Game\Action\CreateGameWithSpaceAction;
use Mifrial\Roleplay\Game\Action\DeclareGameCheckAction;
use Mifrial\Roleplay\Game\Action\DeleteGameChronicleEntryAction;
use Mifrial\Roleplay\Game\Action\DetachBestiaryPackAction;
use Mifrial\Roleplay\Game\Action\DropGameSpellAction;
use Mifrial\Roleplay\Game\Action\EndGameBattleAction;
use Mifrial\Roleplay\Game\Action\EndGameTurnAction;
use Mifrial\Roleplay\Game\Action\FindGameNpcAction;
use Mifrial\Roleplay\Game\Action\GameManualSheetAction;
use Mifrial\Roleplay\Game\Action\GetBestiaryPacksAction;
use Mifrial\Roleplay\Game\Action\GetGameAction;
use Mifrial\Roleplay\Game\Action\GetGameActionOptionsAction;
use Mifrial\Roleplay\Game\Action\GetGameActiveEffectsAction;
use Mifrial\Roleplay\Game\Action\GetGameActiveSpellsAction;
use Mifrial\Roleplay\Game\Action\GetGameBattleSheetsAction;
use Mifrial\Roleplay\Game\Action\GetGameCharacterAction;
use Mifrial\Roleplay\Game\Action\GetGameCharacterListAction;
use Mifrial\Roleplay\Game\Action\GetGameCheckOffersAction;
use Mifrial\Roleplay\Game\Action\GetGameChronicleAction;
use Mifrial\Roleplay\Game\Action\GetGameChronicleEntriesAction;
use Mifrial\Roleplay\Game\Action\GetGameInvitationsAction;
use Mifrial\Roleplay\Game\Action\GetGameJoinRequestsAction;
use Mifrial\Roleplay\Game\Action\GetGameListAction;
use Mifrial\Roleplay\Game\Action\GetGameMemberListAction;
use Mifrial\Roleplay\Game\Action\GetGameNpcAction;
use Mifrial\Roleplay\Game\Action\GetGameNpcFoldersAction;
use Mifrial\Roleplay\Game\Action\GetGameNpcListAction;
use Mifrial\Roleplay\Game\Action\GetGameRosterAction;
use Mifrial\Roleplay\Game\Action\GetGameWorldMapAction;
use Mifrial\Roleplay\Game\Action\GetGameWorldMapListAction;
use Mifrial\Roleplay\Game\Action\GetGameMapFoldersAction;
use Mifrial\Roleplay\Game\Action\SaveGameMapFoldersAction;
use Mifrial\Roleplay\Game\Action\MoveGameMapToFolderAction;
use Mifrial\Roleplay\Game\Action\AddGameWorldMapAction;
use Mifrial\Roleplay\Game\Action\RemoveGameWorldMapAction;
use Mifrial\Roleplay\Game\Action\UpdateGameWorldMapAction;
use Mifrial\Roleplay\Game\Action\GetGameSceneFoldersAction;
use Mifrial\Roleplay\Game\Action\GetGameSceneFogAction;
use Mifrial\Roleplay\Game\Action\GetGameSceneGeometryAction;
use Mifrial\Roleplay\Game\Action\GetGameScenePiecesAction;
use Mifrial\Roleplay\Game\Action\GetGameSceneRosterAction;
use Mifrial\Roleplay\Game\Action\GetGameScenesAction;
use Mifrial\Roleplay\Game\Action\GetGameSceneStateAction;
use Mifrial\Roleplay\Game\Action\GetGameSheetsAction;
use Mifrial\Roleplay\Game\Action\GetGameShopAction;
use Mifrial\Roleplay\Game\Action\GetGameWhitelistAction;
use Mifrial\Roleplay\Game\Action\GetMyGameInvitationsAction;
use Mifrial\Roleplay\Game\Action\InviteGameAction;
use Mifrial\Roleplay\Game\Action\JoinGameWhitelistAction;
use Mifrial\Roleplay\Game\Action\LeaveGameCharacterAction;
use Mifrial\Roleplay\Game\Action\MoveGameNpcToFolderAction;
use Mifrial\Roleplay\Game\Action\MoveGameScenePieceAction;
use Mifrial\Roleplay\Game\Action\MoveGameSceneToFolderAction;
use Mifrial\Roleplay\Game\Action\PreviewGameNpcTranslationAction;
use Mifrial\Roleplay\Game\Action\ProposeGameCheckAction;
use Mifrial\Roleplay\Game\Action\RejectGameCharacterAction;
use Mifrial\Roleplay\Game\Action\RemoveGameMemberAction;
use Mifrial\Roleplay\Game\Action\RemoveGameScenePieceAction;
use Mifrial\Roleplay\Game\Action\ResetGameSceneFogAction;
use Mifrial\Roleplay\Game\Action\ReorderGameNpcAction;
use Mifrial\Roleplay\Game\Action\ReplaceGameShopAction;
use Mifrial\Roleplay\Game\Action\RequestGameJoinAction;
use Mifrial\Roleplay\Game\Action\ResolveGameStrikeWindowAction;
use Mifrial\Roleplay\Game\Action\RespondGameInvitationAction;
use Mifrial\Roleplay\Game\Action\RespondGameJoinRequestAction;
use Mifrial\Roleplay\Game\Action\ReturnGameCharacterAction;
use Mifrial\Roleplay\Game\Action\ReviseGameCheckAction;
use Mifrial\Roleplay\Game\Action\RollGameInitiativeAction;
use Mifrial\Roleplay\Game\Action\RunGameActionAction;
use Mifrial\Roleplay\Game\Action\SaveGameNpcFoldersAction;
use Mifrial\Roleplay\Game\Action\SaveGameSceneAction;
use Mifrial\Roleplay\Game\Action\SaveGameSceneFoldersAction;
use Mifrial\Roleplay\Game\Action\SetCurrentGameSceneAction;
use Mifrial\Roleplay\Game\Action\SetGameBattleRosterAction;
use Mifrial\Roleplay\Game\Action\SetGameCharacterBonusAction;
use Mifrial\Roleplay\Game\Action\SetGameCharacterSectionVisibilityAction;
use Mifrial\Roleplay\Game\Action\SetGameNpcTagColorsAction;
use Mifrial\Roleplay\Game\Action\SetGameSceneFogOptionsAction;
use Mifrial\Roleplay\Game\Action\SetGameSceneGridOptionsAction;
use Mifrial\Roleplay\Game\Action\SetGameScenePhaseAction;
use Mifrial\Roleplay\Game\Action\SetGameScenePolicyAction;
use Mifrial\Roleplay\Game\Action\SetGameScenePieceVisibilityAction;
use Mifrial\Roleplay\Game\Action\SetGameSceneRosterAction;
use Mifrial\Roleplay\Game\Action\SetGameWhitelistAction;
use Mifrial\Roleplay\Game\Action\SpawnBestiaryBatchAction;
use Mifrial\Roleplay\Game\Action\StartGameBattleAction;
use Mifrial\Roleplay\Game\Action\StartGameSessionAction;
use Mifrial\Roleplay\Game\Action\StopGameSessionAction;
use Mifrial\Roleplay\Game\Action\SubmitGameCharacterAction;
use Mifrial\Roleplay\Game\Action\SustainGameSpellAction;
use Mifrial\Roleplay\Game\Action\TranslateGameNpcAction;
use Mifrial\Roleplay\Game\Action\TranslateGameNpcsAction;
use Mifrial\Roleplay\Game\Action\UpdateGameAction;
use Mifrial\Roleplay\Game\Action\UpdateGameChronicleEntryAction;
use Mifrial\Roleplay\Game\Action\UpdateGameMemberAction;
use Mifrial\Roleplay\Game\Action\UpdateGameNpcAction;
use Mifrial\Roleplay\Game\Container\GameContainer;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameAdmissions;
use Mifrial\Roleplay\Game\Interface\Service\IGameBattles;
use Mifrial\Roleplay\Game\Interface\Service\IGameChecks;
use Mifrial\Roleplay\Game\Interface\Service\IGameChronicles;
use Mifrial\Roleplay\Game\Interface\Service\IGameEconomy;
use Mifrial\Roleplay\Game\Interface\Service\IGameMemberships;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Interface\Service\IGameProjections;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Interface\Service\IGameStrikes;
use Mifrial\Roleplay\Game\Interface\Service\IGameWideStrikes;
use Mifrial\Roleplay\Game\Service\GameBattlePortFactory;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackCompatibilityHttp;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackHttp;
use Mifrial\Roleplay\Game\Service\GameCheckPortFactory;
use Mifrial\Roleplay\Game\Service\GameChroniclePortFactory;
use Mifrial\Roleplay\Game\Service\GameEconomyPortFactory;
use Mifrial\Roleplay\Game\Service\GameManualSheetPortFactory;
use Mifrial\Roleplay\Game\Service\GameMapPortFactory;
use Mifrial\Roleplay\Game\Service\GameNpcCreateHttp;
use Mifrial\Roleplay\Game\Service\GameNpcFolderPortFactory;
use Mifrial\Roleplay\Game\Service\GamePortFactory;
use Mifrial\Roleplay\Game\Service\GameProcessPortFactory;
use Mifrial\Roleplay\Game\Service\GameProjectionPortFactory;
use Mifrial\Roleplay\Game\Service\GameSceneFolderPortFactory;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Game\Service\GameStrikeHttpFactory;
use Mifrial\Roleplay\Game\Service\GameStrikePortFactory;
use Mifrial\Roleplay\Game\Setup\GameModuleSetup;

return [
    'container' => GameContainer::class,
    'locator' => IGameContainer::class,
    'setup' => static function (IServiceLocator $serviceLocator): GameModuleSetup {
        $smartTableGateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$smartTableGateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Game setup requires ISmartTableGateway');
        }

        return new GameModuleSetup($smartTableGateway);
    },
    'ports' => [
        IGames::class => static function (IServiceLocator $serviceLocator): IGames {
            return (new GamePortFactory())->create($serviceLocator);
        },
        IGameMemberships::class => static function (IServiceLocator $serviceLocator): IGameMemberships {
            return (new GamePortFactory())->createMemberships($serviceLocator);
        },
        IGameAdmissions::class => static function (IServiceLocator $serviceLocator): IGameAdmissions {
            return (new GamePortFactory())->createAdmissions($serviceLocator);
        },
        IGameChronicles::class => static function (IServiceLocator $serviceLocator): IGameChronicles {
            return (new GameChroniclePortFactory())->create($serviceLocator);
        },
        IGameEconomy::class => static function (IServiceLocator $serviceLocator): IGameEconomy {
            return (new GameEconomyPortFactory())->create($serviceLocator);
        },
        IGameBattles::class => static function (IServiceLocator $serviceLocator): IGameBattles {
            return (new GameBattlePortFactory())->create($serviceLocator);
        },
        IGameProcesses::class => static function (IServiceLocator $serviceLocator): IGameProcesses {
            return (new GameProcessPortFactory())->create($serviceLocator);
        },
        IGameChecks::class => static function (IServiceLocator $serviceLocator): IGameChecks {
            return (new GameCheckPortFactory())->create($serviceLocator);
        },
        IGameStrikes::class => static function (IServiceLocator $serviceLocator): IGameStrikes {
            return (new GameStrikePortFactory())->create($serviceLocator);
        },
        IGameWideStrikes::class => static function (IServiceLocator $serviceLocator): IGameWideStrikes {
            return (new GameStrikePortFactory())->createWide($serviceLocator);
        },
        IGameProjections::class => static function (IServiceLocator $serviceLocator): IGameProjections {
            return (new GameProjectionPortFactory())->create($serviceLocator);
        },
        GetGameRosterAction::class => static function (IServiceLocator $serviceLocator): GetGameRosterAction {
            return new GetGameRosterAction((new GameProjectionPortFactory())->createHttp($serviceLocator));
        },
        GetGameSheetsAction::class => static function (IServiceLocator $serviceLocator): GetGameSheetsAction {
            return new GetGameSheetsAction((new GameProjectionPortFactory())->createHttp($serviceLocator));
        },
        GetGameBattleSheetsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameBattleSheetsAction {
            return new GetGameBattleSheetsAction((new GameProjectionPortFactory())->createHttp($serviceLocator));
        },
        GetGameActionOptionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameActionOptionsAction {
            return new GetGameActionOptionsAction(
                (new GameStrikeHttpFactory())->createActionOptionsHttp($serviceLocator),
            );
        },
        DeclareGameCheckAction::class => static function (IServiceLocator $serviceLocator): DeclareGameCheckAction {
            return new DeclareGameCheckAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        ProposeGameCheckAction::class => static function (IServiceLocator $serviceLocator): ProposeGameCheckAction {
            return new ProposeGameCheckAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        AnswerGameCheckAction::class => static function (IServiceLocator $serviceLocator): AnswerGameCheckAction {
            return new AnswerGameCheckAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        ReviseGameCheckAction::class => static function (IServiceLocator $serviceLocator): ReviseGameCheckAction {
            return new ReviseGameCheckAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        CancelGameCheckAction::class => static function (IServiceLocator $serviceLocator): CancelGameCheckAction {
            return new CancelGameCheckAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        GetGameCheckOffersAction::class => static function (IServiceLocator $serviceLocator): GetGameCheckOffersAction {
            return new GetGameCheckOffersAction((new GameCheckPortFactory())->createHttp($serviceLocator));
        },
        GameManualSheetAction::class => static function (IServiceLocator $serviceLocator): GameManualSheetAction {
            return new GameManualSheetAction((new GameManualSheetPortFactory())->createHttp($serviceLocator));
        },
        EndGameTurnAction::class => static function (IServiceLocator $serviceLocator): EndGameTurnAction {
            return new EndGameTurnAction((new GameStrikeHttpFactory())->createTurnHttp($serviceLocator));
        },
        ContinueGameAction::class => static function (IServiceLocator $serviceLocator): ContinueGameAction {
            return new ContinueGameAction((new GameStrikeHttpFactory())->createTurnHttp($serviceLocator));
        },
        AbortGameAction::class => static function (IServiceLocator $serviceLocator): AbortGameAction {
            return new AbortGameAction((new GameStrikeHttpFactory())->createTurnHttp($serviceLocator));
        },
        AbortProcessGameAction::class => static function (IServiceLocator $serviceLocator): AbortProcessGameAction {
            return new AbortProcessGameAction((new GameStrikeHttpFactory())->createTurnHttp($serviceLocator));
        },
        CancelGameConcomitantAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CancelGameConcomitantAction {
            return new CancelGameConcomitantAction((new GameStrikeHttpFactory())->createTurnHttp($serviceLocator));
        },
        RunGameActionAction::class => static function (IServiceLocator $serviceLocator): RunGameActionAction {
            return new RunGameActionAction((new GameStrikeHttpFactory())->createRunActionHttp($serviceLocator));
        },
        CastGameSpellAction::class => static function (IServiceLocator $serviceLocator): CastGameSpellAction {
            return new CastGameSpellAction((new GameStrikeHttpFactory())->createSpellCastHttp($serviceLocator));
        },
        SustainGameSpellAction::class => static function (IServiceLocator $serviceLocator): SustainGameSpellAction {
            return new SustainGameSpellAction((new GameStrikeHttpFactory())->createActiveSpellHttp($serviceLocator));
        },
        DropGameSpellAction::class => static function (IServiceLocator $serviceLocator): DropGameSpellAction {
            return new DropGameSpellAction((new GameStrikeHttpFactory())->createActiveSpellHttp($serviceLocator));
        },
        GetGameActiveSpellsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameActiveSpellsAction {
            return new GetGameActiveSpellsAction(
                (new GameStrikeHttpFactory())->createActiveSpellQueryHttp($serviceLocator),
            );
        },
        GetGameActiveEffectsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameActiveEffectsAction {
            return new GetGameActiveEffectsAction(
                (new GameStrikeHttpFactory())->createActiveEffectQueryHttp($serviceLocator),
            );
        },
        ResolveGameStrikeWindowAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ResolveGameStrikeWindowAction {
            return new ResolveGameStrikeWindowAction(
                (new GameStrikeHttpFactory())->createWindowHttp($serviceLocator),
            );
        },
        StartGameBattleAction::class => static function (IServiceLocator $serviceLocator): StartGameBattleAction {
            return new StartGameBattleAction((new GameBattlePortFactory())->createHttp($serviceLocator));
        },
        GetGameScenesAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameScenesAction {
            return new GetGameScenesAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameSceneFoldersAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameSceneFoldersAction {
            return new GetGameSceneFoldersAction(
                (new GameSceneFolderPortFactory())->createHttp($serviceLocator),
            );
        },
        SaveGameSceneFoldersAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SaveGameSceneFoldersAction {
            return new SaveGameSceneFoldersAction(
                (new GameSceneFolderPortFactory())->createHttp($serviceLocator),
            );
        },
        MoveGameSceneToFolderAction::class => static function (
            IServiceLocator $serviceLocator,
        ): MoveGameSceneToFolderAction {
            return new MoveGameSceneToFolderAction(
                (new GameSceneFolderPortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameSceneGeometryAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameSceneGeometryAction {
            return new GetGameSceneGeometryAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameSceneStateAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameSceneStateAction {
            return new GetGameSceneStateAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameSceneFogAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameSceneFogAction {
            return new GetGameSceneFogAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameSceneFogOptionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameSceneFogOptionsAction {
            return new SetGameSceneFogOptionsAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        ResetGameSceneFogAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ResetGameSceneFogAction {
            return new ResetGameSceneFogAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameScenePiecesAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameScenePiecesAction {
            return new GetGameScenePiecesAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        GetGameSceneRosterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameSceneRosterAction {
            return new GetGameSceneRosterAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        CopyGameSceneAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CopyGameSceneAction {
            return new CopyGameSceneAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SaveGameSceneAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SaveGameSceneAction {
            return new SaveGameSceneAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameSceneGridOptionsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameSceneGridOptionsAction {
            return new SetGameSceneGridOptionsAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameScenePhaseAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameScenePhaseAction {
            return new SetGameScenePhaseAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameScenePolicyAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameScenePolicyAction {
            return new SetGameScenePolicyAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetCurrentGameSceneAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetCurrentGameSceneAction {
            return new SetCurrentGameSceneAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameSceneRosterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameSceneRosterAction {
            return new SetGameSceneRosterAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        AddGameScenePieceAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AddGameScenePieceAction {
            return new AddGameScenePieceAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        MoveGameScenePieceAction::class => static function (
            IServiceLocator $serviceLocator,
        ): MoveGameScenePieceAction {
            return new MoveGameScenePieceAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameScenePieceVisibilityAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameScenePieceVisibilityAction {
            return new SetGameScenePieceVisibilityAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        RemoveGameScenePieceAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RemoveGameScenePieceAction {
            return new RemoveGameScenePieceAction(
                (new GameScenePortFactory())->createHttp($serviceLocator),
            );
        },
        SetGameBattleRosterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameBattleRosterAction {
            return new SetGameBattleRosterAction((new GameBattlePortFactory())->createHttp($serviceLocator));
        },
        EndGameBattleAction::class => static function (IServiceLocator $serviceLocator): EndGameBattleAction {
            return new EndGameBattleAction((new GameBattlePortFactory())->createHttp($serviceLocator));
        },
        RollGameInitiativeAction::class => static function (IServiceLocator $serviceLocator): RollGameInitiativeAction {
            return new RollGameInitiativeAction((new GameBattlePortFactory())->createInitiativeHttp($serviceLocator));
        },
        ApplyGameEconomyAction::class => static function (IServiceLocator $serviceLocator): ApplyGameEconomyAction {
            return new ApplyGameEconomyAction((new GameEconomyPortFactory())->createHttp($serviceLocator));
        },
        GetGameShopAction::class => static function (IServiceLocator $serviceLocator): GetGameShopAction {
            return new GetGameShopAction((new GameEconomyPortFactory())->createHttp($serviceLocator));
        },
        ReplaceGameShopAction::class => static function (IServiceLocator $serviceLocator): ReplaceGameShopAction {
            return new ReplaceGameShopAction((new GameEconomyPortFactory())->createHttp($serviceLocator));
        },
        GetGameChronicleAction::class => static function (IServiceLocator $serviceLocator): GetGameChronicleAction {
            return new GetGameChronicleAction((new GameChroniclePortFactory())->createHttp($serviceLocator));
        },
        GetGameChronicleEntriesAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameChronicleEntriesAction {
            return new GetGameChronicleEntriesAction((new GameChroniclePortFactory())->createHttp($serviceLocator));
        },
        CreateGameChronicleEntryAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateGameChronicleEntryAction {
            return new CreateGameChronicleEntryAction((new GameChroniclePortFactory())->createHttp($serviceLocator));
        },
        UpdateGameChronicleEntryAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateGameChronicleEntryAction {
            return new UpdateGameChronicleEntryAction((new GameChroniclePortFactory())->createHttp($serviceLocator));
        },
        DeleteGameChronicleEntryAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DeleteGameChronicleEntryAction {
            return new DeleteGameChronicleEntryAction((new GameChroniclePortFactory())->createHttp($serviceLocator));
        },
        InviteGameAction::class => static function (IServiceLocator $serviceLocator): InviteGameAction {
            return new InviteGameAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        GetGameInvitationsAction::class => static function (IServiceLocator $serviceLocator): GetGameInvitationsAction {
            return new GetGameInvitationsAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        GetMyGameInvitationsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetMyGameInvitationsAction {
            return new GetMyGameInvitationsAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        RespondGameInvitationAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RespondGameInvitationAction {
            return new RespondGameInvitationAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        RequestGameJoinAction::class => static function (IServiceLocator $serviceLocator): RequestGameJoinAction {
            return new RequestGameJoinAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        GetGameJoinRequestsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameJoinRequestsAction {
            return new GetGameJoinRequestsAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        RespondGameJoinRequestAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RespondGameJoinRequestAction {
            return new RespondGameJoinRequestAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        GetGameWhitelistAction::class => static function (IServiceLocator $serviceLocator): GetGameWhitelistAction {
            return new GetGameWhitelistAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        SetGameWhitelistAction::class => static function (IServiceLocator $serviceLocator): SetGameWhitelistAction {
            return new SetGameWhitelistAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        JoinGameWhitelistAction::class => static function (IServiceLocator $serviceLocator): JoinGameWhitelistAction {
            return new JoinGameWhitelistAction((new GamePortFactory())->createAdmissionHttp($serviceLocator));
        },
        CreateGameAction::class => static function (IServiceLocator $serviceLocator): CreateGameAction {
            return new CreateGameAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        CreateGameWithSpaceAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CreateGameWithSpaceAction {
            return new CreateGameWithSpaceAction((new GamePortFactory())->createSpaceFork($serviceLocator));
        },
        GetGameAction::class => static function (IServiceLocator $serviceLocator): GetGameAction {
            return new GetGameAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        GetGameListAction::class => static function (IServiceLocator $serviceLocator): GetGameListAction {
            return new GetGameListAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        GetGameWorldMapListAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameWorldMapListAction {
            return new GetGameWorldMapListAction((new GameMapPortFactory())->createHttp($serviceLocator));
        },
        GetGameWorldMapAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameWorldMapAction {
            return new GetGameWorldMapAction((new GameMapPortFactory())->createHttp($serviceLocator));
        },
        AddGameWorldMapAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AddGameWorldMapAction {
            return new AddGameWorldMapAction((new GameMapPortFactory())->createHttp($serviceLocator));
        },
        RemoveGameWorldMapAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RemoveGameWorldMapAction {
            return new RemoveGameWorldMapAction((new GameMapPortFactory())->createHttp($serviceLocator));
        },
        UpdateGameWorldMapAction::class => static function (
            IServiceLocator $serviceLocator,
        ): UpdateGameWorldMapAction {
            return new UpdateGameWorldMapAction((new GameMapPortFactory())->createHttp($serviceLocator));
        },
        GetGameMapFoldersAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameMapFoldersAction {
            return new GetGameMapFoldersAction((new GameMapPortFactory())->createFolderHttp($serviceLocator));
        },
        SaveGameMapFoldersAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SaveGameMapFoldersAction {
            return new SaveGameMapFoldersAction((new GameMapPortFactory())->createFolderHttp($serviceLocator));
        },
        MoveGameMapToFolderAction::class => static function (
            IServiceLocator $serviceLocator,
        ): MoveGameMapToFolderAction {
            return new MoveGameMapToFolderAction((new GameMapPortFactory())->createFolderHttp($serviceLocator));
        },
        UpdateGameAction::class => static function (IServiceLocator $serviceLocator): UpdateGameAction {
            return new UpdateGameAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        AddGameMemberAction::class => static function (IServiceLocator $serviceLocator): AddGameMemberAction {
            return new AddGameMemberAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        UpdateGameMemberAction::class => static function (IServiceLocator $serviceLocator): UpdateGameMemberAction {
            return new UpdateGameMemberAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        RemoveGameMemberAction::class => static function (IServiceLocator $serviceLocator): RemoveGameMemberAction {
            return new RemoveGameMemberAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        GetGameMemberListAction::class => static function (IServiceLocator $serviceLocator): GetGameMemberListAction {
            return new GetGameMemberListAction((new GamePortFactory())->createHttp($serviceLocator));
        },
        SubmitGameCharacterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SubmitGameCharacterAction {
            return new SubmitGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        ApproveGameCharacterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ApproveGameCharacterAction {
            return new ApproveGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        ReturnGameCharacterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): ReturnGameCharacterAction {
            return new ReturnGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        RejectGameCharacterAction::class => static function (
            IServiceLocator $serviceLocator,
        ): RejectGameCharacterAction {
            return new RejectGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        LeaveGameCharacterAction::class => static function (IServiceLocator $serviceLocator): LeaveGameCharacterAction {
            return new LeaveGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        SetGameCharacterBonusAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameCharacterBonusAction {
            return new SetGameCharacterBonusAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        SetGameCharacterSectionVisibilityAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameCharacterSectionVisibilityAction {
            return new SetGameCharacterSectionVisibilityAction(
                (new GamePortFactory())->createCharacterSectionHttp($serviceLocator),
            );
        },
        GetGameCharacterAction::class => static function (IServiceLocator $serviceLocator): GetGameCharacterAction {
            return new GetGameCharacterAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        GetGameCharacterListAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetGameCharacterListAction {
            return new GetGameCharacterListAction((new GamePortFactory())->createCharacterHttp($serviceLocator));
        },
        ICharacterSessionParticipants::class => static function (
            IServiceLocator $serviceLocator,
        ): ICharacterSessionParticipants {
            return (new GamePortFactory())->createSessionParticipants($serviceLocator);
        },
        IBestiaryGameScope::class => static function (IServiceLocator $serviceLocator): IBestiaryGameScope {
            return (new GamePortFactory())->createBestiaryScope($serviceLocator);
        },
        GameBestiaryPackHttp::class => static function (IServiceLocator $serviceLocator): GameBestiaryPackHttp {
            return (new GamePortFactory())->createBestiaryPackHttp($serviceLocator);
        },
        GameBestiaryPackCompatibilityHttp::class => static function (
            IServiceLocator $serviceLocator,
        ): GameBestiaryPackCompatibilityHttp {
            return (new GamePortFactory())->createBestiaryPackCompatibilityHttp($serviceLocator);
        },
        MigrateCharacterAction::class => static function (IServiceLocator $serviceLocator): MigrateCharacterAction {
            $sessionParticipants = (new GamePortFactory())->createSessionParticipants($serviceLocator);

            return new MigrateCharacterAction(
                (new CharacterPortFactory())->createMigration($serviceLocator, $sessionParticipants),
            );
        },
        StartGameSessionAction::class => static function (IServiceLocator $serviceLocator): StartGameSessionAction {
            return new StartGameSessionAction((new GamePortFactory())->createSessionHttp($serviceLocator));
        },
        StopGameSessionAction::class => static function (IServiceLocator $serviceLocator): StopGameSessionAction {
            return new StopGameSessionAction((new GamePortFactory())->createSessionHttp($serviceLocator));
        },
        CreateGameNpcAction::class => static function (IServiceLocator $serviceLocator): CreateGameNpcAction {
            return new CreateGameNpcAction(new GameNpcCreateHttp(
                (new GamePortFactory())->createNpcHttp($serviceLocator),
                (new GameNpcFolderPortFactory())->createFolders($serviceLocator),
            ));
        },
        SpawnBestiaryBatchAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SpawnBestiaryBatchAction {
            return new SpawnBestiaryBatchAction((new GamePortFactory())->createSpawnBestiaryHttp($serviceLocator));
        },
        AttachBestiaryPackAction::class => static function (
            IServiceLocator $serviceLocator,
        ): AttachBestiaryPackAction {
            $service = $serviceLocator->get(IGameContainer::class)->get(GameBestiaryPackHttp::class);
            if (!$service instanceof GameBestiaryPackHttp) {
                throw new KernelException('PORT_TYPE', 'Game bestiary pack HTTP has a wrong type');
            }

            return new AttachBestiaryPackAction($service);
        },
        DetachBestiaryPackAction::class => static function (
            IServiceLocator $serviceLocator,
        ): DetachBestiaryPackAction {
            $service = $serviceLocator->get(IGameContainer::class)->get(GameBestiaryPackHttp::class);
            if (!$service instanceof GameBestiaryPackHttp) {
                throw new KernelException('PORT_TYPE', 'Game bestiary pack HTTP has a wrong type');
            }

            return new DetachBestiaryPackAction($service);
        },
        GetBestiaryPacksAction::class => static function (
            IServiceLocator $serviceLocator,
        ): GetBestiaryPacksAction {
            $service = $serviceLocator->get(IGameContainer::class)->get(GameBestiaryPackHttp::class);
            if (!$service instanceof GameBestiaryPackHttp) {
                throw new KernelException('PORT_TYPE', 'Game bestiary pack HTTP has a wrong type');
            }

            return new GetBestiaryPacksAction($service);
        },
        CheckBestiaryPackCompatibilityAction::class => static function (
            IServiceLocator $serviceLocator,
        ): CheckBestiaryPackCompatibilityAction {
            $service = $serviceLocator->get(IGameContainer::class)->get(GameBestiaryPackCompatibilityHttp::class);
            if (!$service instanceof GameBestiaryPackCompatibilityHttp) {
                throw new KernelException('PORT_TYPE', 'Game bestiary compatibility HTTP has a wrong type');
            }

            return new CheckBestiaryPackCompatibilityAction($service);
        },
        GetGameNpcAction::class => static function (IServiceLocator $serviceLocator): GetGameNpcAction {
            return new GetGameNpcAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        GetGameNpcListAction::class => static function (IServiceLocator $serviceLocator): GetGameNpcListAction {
            return new GetGameNpcListAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        FindGameNpcAction::class => static function (IServiceLocator $serviceLocator): FindGameNpcAction {
            return new FindGameNpcAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        UpdateGameNpcAction::class => static function (IServiceLocator $serviceLocator): UpdateGameNpcAction {
            return new UpdateGameNpcAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        TranslateGameNpcAction::class => static function (IServiceLocator $serviceLocator): TranslateGameNpcAction {
            return new TranslateGameNpcAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        PreviewGameNpcTranslationAction::class => static function (
            IServiceLocator $serviceLocator,
        ): PreviewGameNpcTranslationAction {
            return new PreviewGameNpcTranslationAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        TranslateGameNpcsAction::class => static function (IServiceLocator $serviceLocator): TranslateGameNpcsAction {
            return new TranslateGameNpcsAction((new GamePortFactory())->createNpcMassTranslateHttp($serviceLocator));
        },
        SetGameNpcTagColorsAction::class => static function (
            IServiceLocator $serviceLocator,
        ): SetGameNpcTagColorsAction {
            return new SetGameNpcTagColorsAction((new GamePortFactory())->createNpcHttp($serviceLocator));
        },
        GetGameNpcFoldersAction::class => static function (IServiceLocator $serviceLocator): GetGameNpcFoldersAction {
            return new GetGameNpcFoldersAction((new GameNpcFolderPortFactory())->createHttp($serviceLocator));
        },
        SaveGameNpcFoldersAction::class => static function (IServiceLocator $serviceLocator): SaveGameNpcFoldersAction {
            return new SaveGameNpcFoldersAction((new GameNpcFolderPortFactory())->createHttp($serviceLocator));
        },
        MoveGameNpcToFolderAction::class => static function (
            IServiceLocator $serviceLocator,
        ): MoveGameNpcToFolderAction {
            return new MoveGameNpcToFolderAction((new GameNpcFolderPortFactory())->createHttp($serviceLocator));
        },
        ReorderGameNpcAction::class => static function (IServiceLocator $serviceLocator): ReorderGameNpcAction {
            return new ReorderGameNpcAction(
                (new GameNpcFolderPortFactory())->createOrderHttp($serviceLocator),
            );
        },
    ],
    'routes' => [
        'game.create' => [
            'handler' => CreateGameAction::class,
            'csrf' => true,
        ],
        'game.createWithSpace' => [
            'handler' => CreateGameWithSpaceAction::class,
            'csrf' => true,
        ],
        'game.get' => [
            'handler' => GetGameAction::class,
            'csrf' => true,
        ],
        'game.getList' => [
            'handler' => GetGameListAction::class,
            'csrf' => true,
        ],
        'game.update' => [
            'handler' => UpdateGameAction::class,
            'csrf' => true,
        ],
        'game.addMember' => [
            'handler' => AddGameMemberAction::class,
            'csrf' => true,
        ],
        'game.updateMember' => [
            'handler' => UpdateGameMemberAction::class,
            'csrf' => true,
        ],
        'game.removeMember' => [
            'handler' => RemoveGameMemberAction::class,
            'csrf' => true,
        ],
        'game.getMemberList' => [
            'handler' => GetGameMemberListAction::class,
            'csrf' => true,
        ],
        'game.submitCharacter' => [
            'handler' => SubmitGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.approveCharacter' => [
            'handler' => ApproveGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.returnCharacter' => [
            'handler' => ReturnGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.rejectCharacter' => [
            'handler' => RejectGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.leaveCharacter' => [
            'handler' => LeaveGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.setCharacterBonus' => [
            'handler' => SetGameCharacterBonusAction::class,
            'csrf' => true,
        ],
        'game.setCharacterSectionVisibility' => [
            'handler' => SetGameCharacterSectionVisibilityAction::class,
            'csrf' => true,
        ],
        'game.getCharacter' => [
            'handler' => GetGameCharacterAction::class,
            'csrf' => true,
        ],
        'game.getCharacterList' => [
            'handler' => GetGameCharacterListAction::class,
            'csrf' => true,
        ],
        'character.migrate' => [
            'handler' => MigrateCharacterAction::class,
            'csrf' => true,
        ],
        'game.startSession' => [
            'handler' => StartGameSessionAction::class,
            'csrf' => true,
        ],
        'game.stopSession' => [
            'handler' => StopGameSessionAction::class,
            'csrf' => true,
        ],
        'game.createNpc' => [
            'handler' => CreateGameNpcAction::class,
            'csrf' => true,
        ],
        'game.spawnBestiary' => [
            'handler' => SpawnBestiaryBatchAction::class,
            'csrf' => true,
        ],
        'game.attachBestiaryPack' => [
            'handler' => AttachBestiaryPackAction::class,
            'csrf' => true,
        ],
        'game.detachBestiaryPack' => [
            'handler' => DetachBestiaryPackAction::class,
            'csrf' => true,
        ],
        'game.getBestiaryPacks' => [
            'handler' => GetBestiaryPacksAction::class,
            'csrf' => true,
        ],
        'game.checkBestiaryPackCompatibility' => [
            'handler' => CheckBestiaryPackCompatibilityAction::class,
            'csrf' => true,
        ],
        'game.getNpc' => [
            'handler' => GetGameNpcAction::class,
            'csrf' => true,
        ],
        'game.getNpcList' => [
            'handler' => GetGameNpcListAction::class,
            'csrf' => true,
        ],
        'game.getNpcFolders' => [
            'handler' => GetGameNpcFoldersAction::class,
            'csrf' => true,
        ],
        'game.saveNpcFolders' => [
            'handler' => SaveGameNpcFoldersAction::class,
            'csrf' => true,
        ],
        'game.moveNpcToFolder' => [
            'handler' => MoveGameNpcToFolderAction::class,
            'csrf' => true,
        ],
        'game.reorderNpc' => [
            'handler' => ReorderGameNpcAction::class,
            'csrf' => true,
        ],
        'game.findNpc' => [
            'handler' => FindGameNpcAction::class,
            'csrf' => true,
        ],
        'game.getRoster' => [
            'handler' => GetGameRosterAction::class,
            'csrf' => true,
        ],
        'game.getSheets' => [
            'handler' => GetGameSheetsAction::class,
            'csrf' => true,
        ],
        'game.getActionOptions' => [
            'handler' => GetGameActionOptionsAction::class,
            'csrf' => true,
        ],
        'game.getBattleSheets' => [
            'handler' => GetGameBattleSheetsAction::class,
            'csrf' => true,
        ],
        'game.updateNpc' => [
            'handler' => UpdateGameNpcAction::class,
            'csrf' => true,
        ],
        'game.translateNpc' => [
            'handler' => TranslateGameNpcAction::class,
            'csrf' => true,
        ],
        'game.previewNpcTranslation' => [
            'handler' => PreviewGameNpcTranslationAction::class,
            'csrf' => true,
        ],
        'game.translateNpcs' => [
            'handler' => TranslateGameNpcsAction::class,
            'csrf' => true,
        ],
        'game.setNpcTagColors' => [
            'handler' => SetGameNpcTagColorsAction::class,
            'csrf' => true,
        ],
        'game.invite' => [
            'handler' => InviteGameAction::class,
            'csrf' => true,
        ],
        'game.getInvitations' => [
            'handler' => GetGameInvitationsAction::class,
            'csrf' => true,
        ],
        'game.getMyInvitations' => [
            'handler' => GetMyGameInvitationsAction::class,
            'csrf' => true,
        ],
        'game.respondInvitation' => [
            'handler' => RespondGameInvitationAction::class,
            'csrf' => true,
        ],
        'game.requestJoin' => [
            'handler' => RequestGameJoinAction::class,
            'csrf' => true,
        ],
        'game.getJoinRequests' => [
            'handler' => GetGameJoinRequestsAction::class,
            'csrf' => true,
        ],
        'game.respondJoinRequest' => [
            'handler' => RespondGameJoinRequestAction::class,
            'csrf' => true,
        ],
        'game.getWhitelist' => [
            'handler' => GetGameWhitelistAction::class,
            'csrf' => true,
        ],
        'game.setWhitelist' => [
            'handler' => SetGameWhitelistAction::class,
            'csrf' => true,
        ],
        'game.joinWhitelist' => [
            'handler' => JoinGameWhitelistAction::class,
            'csrf' => true,
        ],
        'game.getChronicle' => [
            'handler' => GetGameChronicleAction::class,
            'csrf' => true,
        ],
        'game.getChronicleEntries' => [
            'handler' => GetGameChronicleEntriesAction::class,
            'csrf' => true,
        ],
        'game.createChronicleEntry' => [
            'handler' => CreateGameChronicleEntryAction::class,
            'csrf' => true,
        ],
        'game.updateChronicleEntry' => [
            'handler' => UpdateGameChronicleEntryAction::class,
            'csrf' => true,
        ],
        'game.deleteChronicleEntry' => [
            'handler' => DeleteGameChronicleEntryAction::class,
            'csrf' => true,
        ],
        'game.sceneList' => [
            'handler' => GetGameScenesAction::class,
            'csrf' => true,
        ],
        'game.getSceneFolders' => [
            'handler' => GetGameSceneFoldersAction::class,
            'csrf' => true,
        ],
        'game.saveSceneFolders' => [
            'handler' => SaveGameSceneFoldersAction::class,
            'csrf' => true,
        ],
        'game.moveSceneToFolder' => [
            'handler' => MoveGameSceneToFolderAction::class,
            'csrf' => true,
        ],
        'game.sceneGetGeometry' => [
            'handler' => GetGameSceneGeometryAction::class,
            'csrf' => true,
        ],
        'game.sceneGetState' => [
            'handler' => GetGameSceneStateAction::class,
            'csrf' => true,
        ],
        'game.sceneGetFog' => [
            'handler' => GetGameSceneFogAction::class,
            'csrf' => true,
        ],
        'game.sceneSetFogOptions' => [
            'handler' => SetGameSceneFogOptionsAction::class,
            'csrf' => true,
        ],
        'game.sceneResetFog' => [
            'handler' => ResetGameSceneFogAction::class,
            'csrf' => true,
        ],
        'game.sceneGetPieces' => [
            'handler' => GetGameScenePiecesAction::class,
            'csrf' => true,
        ],
        'game.sceneGetRoster' => [
            'handler' => GetGameSceneRosterAction::class,
            'csrf' => true,
        ],
        'game.sceneCopy' => [
            'handler' => CopyGameSceneAction::class,
            'csrf' => true,
        ],
        'game.sceneSave' => [
            'handler' => SaveGameSceneAction::class,
            'csrf' => true,
        ],
        'game.sceneSetGridOptions' => [
            'handler' => SetGameSceneGridOptionsAction::class,
            'csrf' => true,
        ],
        'game.sceneSetPhase' => [
            'handler' => SetGameScenePhaseAction::class,
            'csrf' => true,
        ],
        'game.sceneSetPolicy' => [
            'handler' => SetGameScenePolicyAction::class,
            'csrf' => true,
        ],
        'game.sceneSetCurrent' => [
            'handler' => SetCurrentGameSceneAction::class,
            'csrf' => true,
        ],
        'game.sceneSetRoster' => [
            'handler' => SetGameSceneRosterAction::class,
            'csrf' => true,
        ],
        'game.sceneAddPiece' => [
            'handler' => AddGameScenePieceAction::class,
            'csrf' => true,
        ],
        'game.sceneMovePiece' => [
            'handler' => MoveGameScenePieceAction::class,
            'csrf' => true,
        ],
        'game.sceneSetPieceVisibility' => [
            'handler' => SetGameScenePieceVisibilityAction::class,
            'csrf' => true,
        ],
        'game.sceneRemovePiece' => [
            'handler' => RemoveGameScenePieceAction::class,
            'csrf' => true,
        ],
        'game.worldMapList' => [
            'handler' => GetGameWorldMapListAction::class,
            'csrf' => true,
        ],
        'game.worldMapGet' => [
            'handler' => GetGameWorldMapAction::class,
            'csrf' => true,
        ],
        'game.worldMapAdd' => [
            'handler' => AddGameWorldMapAction::class,
            'csrf' => true,
        ],
        'game.worldMapRemove' => [
            'handler' => RemoveGameWorldMapAction::class,
            'csrf' => true,
        ],
        'game.worldMapUpdate' => [
            'handler' => UpdateGameWorldMapAction::class,
            'csrf' => true,
        ],
        'game.getMapFolders' => [
            'handler' => GetGameMapFoldersAction::class,
            'csrf' => true,
        ],
        'game.saveMapFolders' => [
            'handler' => SaveGameMapFoldersAction::class,
            'csrf' => true,
        ],
        'game.moveMapToFolder' => [
            'handler' => MoveGameMapToFolderAction::class,
            'csrf' => true,
        ],
        'game.startBattle' => [
            'handler' => StartGameBattleAction::class,
            'csrf' => true,
        ],
        'game.setBattleRoster' => [
            'handler' => SetGameBattleRosterAction::class,
            'csrf' => true,
        ],
        'game.endBattle' => [
            'handler' => EndGameBattleAction::class,
            'csrf' => true,
        ],
        'game.rollInitiative' => [
            'handler' => RollGameInitiativeAction::class,
            'csrf' => true,
        ],
        'game.declareCheck' => [
            'handler' => DeclareGameCheckAction::class,
            'csrf' => true,
        ],
        'game.proposeCheck' => [
            'handler' => ProposeGameCheckAction::class,
            'csrf' => true,
        ],
        'game.answerCheck' => [
            'handler' => AnswerGameCheckAction::class,
            'csrf' => true,
        ],
        'game.reviseCheck' => [
            'handler' => ReviseGameCheckAction::class,
            'csrf' => true,
        ],
        'game.cancelCheck' => [
            'handler' => CancelGameCheckAction::class,
            'csrf' => true,
        ],
        'game.getCheckOffers' => [
            'handler' => GetGameCheckOffersAction::class,
            'csrf' => false,
        ],
        'game.manualSheet' => [
            'handler' => GameManualSheetAction::class,
            'csrf' => true,
        ],
        'game.endTurn' => [
            'handler' => EndGameTurnAction::class,
            'csrf' => true,
        ],
        'game.continueAction' => [
            'handler' => ContinueGameAction::class,
            'csrf' => true,
        ],
        'game.abortAction' => [
            'handler' => AbortGameAction::class,
            'csrf' => true,
        ],
        'game.abortProcess' => [
            'handler' => AbortProcessGameAction::class,
            'csrf' => true,
        ],
        'game.cancelConcomitant' => [
            'handler' => CancelGameConcomitantAction::class,
            'csrf' => true,
        ],
        'game.runAction' => [
            'handler' => RunGameActionAction::class,
            'csrf' => true,
        ],
        'game.castSpell' => [
            'handler' => CastGameSpellAction::class,
            'csrf' => true,
        ],
        'game.sustainSpell' => [
            'handler' => SustainGameSpellAction::class,
            'csrf' => true,
        ],
        'game.dropSpell' => [
            'handler' => DropGameSpellAction::class,
            'csrf' => true,
        ],
        'game.getActiveSpells' => [
            'handler' => GetGameActiveSpellsAction::class,
            'csrf' => false,
        ],
        'game.getActiveEffects' => [
            'handler' => GetGameActiveEffectsAction::class,
            'csrf' => false,
        ],
        'game.resolveStrikeWindow' => [
            'handler' => ResolveGameStrikeWindowAction::class,
            'csrf' => true,
        ],
        'game.applyEconomy' => [
            'handler' => ApplyGameEconomyAction::class,
            'csrf' => true,
        ],
        'game.getShop' => [
            'handler' => GetGameShopAction::class,
            'csrf' => true,
        ],
        'game.replaceShop' => [
            'handler' => ReplaceGameShopAction::class,
            'csrf' => true,
        ],
    ],
    'events' => [],
];
