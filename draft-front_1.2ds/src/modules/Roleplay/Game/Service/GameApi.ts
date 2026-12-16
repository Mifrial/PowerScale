import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import type { Game } from '@/modules/Roleplay/Game/Dto/Game';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameStateSnapshot } from '@/modules/Roleplay/Game/Dto/GameStateSnapshot';
import type { GameLifecycleCommand } from '@/modules/Roleplay/Game/Dto/GameLifecycleCommand';
import type { GameLifecycleResult } from '@/modules/Roleplay/Game/Dto/GameLifecycleResult';
import type { GameCombatCommand } from '@/modules/Roleplay/Game/Dto/GameCombatCommand';
import type { GameAuthoritativeCommandResult } from '@/modules/Roleplay/Game/Dto/GameAuthoritativeCommandResult';
import type { GameRuntimeMutationCommand } from '@/modules/Roleplay/Game/Dto/GameRuntimeMutationCommand';
import type { GameMember } from '@/modules/Roleplay/Game/Dto/GameMember';
import type { GameManualSheetRequest } from '@/modules/Roleplay/Game/Dto/GameManualSheetRequest';
import type { GameManualSheetResult } from '@/modules/Roleplay/Game/Dto/GameManualSheetResult';
import type { CreateGameData } from '@/modules/Roleplay/Game/Dto/CreateGameData';
import type { CreateGameWithSpaceData } from '@/modules/Roleplay/Game/Dto/CreateGameWithSpaceData';
import type { UpdateGameMemberData } from '@/modules/Roleplay/Game/Dto/UpdateGameMemberData';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameInvitation } from '@/modules/Roleplay/Game/Dto/GameInvitation';
import type { GameModerationAction } from '@/modules/Roleplay/Game/Enum/GameModerationAction';
import type { GameCharacterModerationAction } from '@/modules/Roleplay/Game/Enum/GameCharacterModerationAction';
import type { GameMemberRole } from '@/modules/Roleplay/Game/Enum/GameMemberRole';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameNpcRef } from '@/modules/Roleplay/Game/Dto/GameNpcRef';
import type { CreateNpcData } from '@/modules/Roleplay/Game/Dto/CreateNpcData';
import type { MoveGameNpcToFolderData } from '@/modules/Roleplay/Game/Dto/MoveGameNpcToFolderData';
import type { ReorderGameNpcData } from '@/modules/Roleplay/Game/Dto/ReorderGameNpcData';
import type { UpdateNpcData } from '@/modules/Roleplay/Game/Dto/UpdateNpcData';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import type { NpcMassTranslateSkip } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateSkip';
import type { NpcTranslationDocument, NpcTranslationPreview } from '@/modules/Roleplay/Game/Dto/NpcTranslationPreview';
import type { SheetVisibility } from '@/modules/Roleplay/Character/Dto/SheetVisibility';
import type { SheetSection } from '@/modules/Roleplay/Character/Enum/SheetSection';
import type { CharacterGameContext } from '@/modules/Roleplay/Game/Dto/CharacterGameContext';
import type { GameLoot } from '@/modules/Roleplay/Game/Dto/GameLoot';
import type { CreateLootData } from '@/modules/Roleplay/Game/Dto/CreateLootData';
import type { DistributeLootData } from '@/modules/Roleplay/Game/Dto/DistributeLootData';
import type { GameJoinRequest } from '@/modules/Roleplay/Game/Dto/GameJoinRequest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameInitiative } from '@/modules/Roleplay/Game/Dto/GameInitiative';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpManeuver, GamePhpManeuverTarget } from '@/modules/Roleplay/Game/Dto/GamePhpManeuver';
import type { GamePhpBattleMark } from '@/modules/Roleplay/Game/Dto/GamePhpBattleMark';
import type { GamePhpOpenStrikeCoverer } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrikeCoverer';
import type { GamePhpStrikeAwaiting } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GamePhpOpenStrikeSupporter } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrikeSupporter';
import type { GamePhpStrikeConditions } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeConditions';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type { Chronicle } from '@/modules/Roleplay/Game/Dto/Chronicle';
import type { ChronicleEntry } from '@/modules/Roleplay/Game/Dto/ChronicleEntry';
import type { CreateChronicleEntryData } from '@/modules/Roleplay/Game/Dto/CreateChronicleEntryData';
import type { UpdateChronicleEntryData } from '@/modules/Roleplay/Game/Dto/UpdateChronicleEntryData';
import type { GameActionModifier } from '@/modules/Roleplay/Game/Dto/GameActionModifier';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CheckOfferProposal } from '@/modules/Roleplay/Game/Dto/CheckOfferProposal';
import type { CreateCheckOfferData } from '@/modules/Roleplay/Game/Dto/CreateCheckOfferData';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { ActiveSpell } from '@/modules/Roleplay/Game/Dto/Spell/ActiveSpell';
import type { GameActiveEffect } from '@/modules/Roleplay/Game/Dto/GameActiveEffect';
import type { GamePhpSustainSpellRequest } from '@/modules/Roleplay/Game/Dto/GamePhpSustainSpellRequest';
import type { GamePhpDropSpellRequest } from '@/modules/Roleplay/Game/Dto/GamePhpDropSpellRequest';
import type { GamePhpActiveSpellResult } from '@/modules/Roleplay/Game/Dto/GamePhpActiveSpellResult';
import type { GamePhpDropSpellResult } from '@/modules/Roleplay/Game/Dto/GamePhpDropSpellResult';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { GameRuntimeEntityBatchRequest } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityBatchRequest';
import type { GameRuntimeEntityBatchResult } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityBatchResult';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcFolderListResult } from '@/modules/Roleplay/Game/Dto/GameNpcFolderListResult';
import type { GameNpcFolderCountFilter } from '@/modules/Roleplay/Game/Dto/GameNpcFolderCountFilter';
import type { GameNpcListQuery } from '@/modules/Roleplay/Game/Dto/GameNpcListQuery';
import type { GameNpcListResult } from '@/modules/Roleplay/Game/Dto/GameNpcListResult';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import type { BestiaryPackCompatibility } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibility';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { GameRoster } from '@/modules/Roleplay/Game/Dto/GameRoster';
import type { GameSheets } from '@/modules/Roleplay/Game/Dto/GameSheets';
import type { GameParticipantCandidateQuery } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidateQuery';
import type { GameParticipantCandidateResult } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidateResult';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { GameCharacterModerationCommand } from '@/modules/Roleplay/Game/Dto/GameCharacterModerationCommand';
import type { GameCharacterModerationResult } from '@/modules/Roleplay/Game/Dto/GameCharacterModerationResult';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GamePhpTurnResult } from '@/modules/Roleplay/Game/Dto/GamePhpTurnResult';
import type { GamePhpCheckResult } from '@/modules/Roleplay/Game/Dto/GamePhpCheckResult';
import type { GamePhpRunActionRequest } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionRequest';
import type { GamePhpRunActionResult } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionResult';
import type { GamePhpSpellCastRequest } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastRequest';
import type { GamePhpSpellCastResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastResult';
import type { GamePhpSpellChainDistance, GamePhpSpellChainResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellChain';
import type { GameInitiativeRoll } from '@/modules/Roleplay/Game/Dto/GameInitiativeRoll';
import type { GameInitiativeRollRequest } from '@/modules/Roleplay/Game/Dto/GameInitiativeRollRequest';
import type { GameInitiativeRollResult } from '@/modules/Roleplay/Game/Dto/GameInitiativeRollResult';
import type { GameInitiativeOrderEntry } from '@/modules/Roleplay/Game/Dto/GameInitiativeOrderEntry';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { GameBattleSheetsCache } from '@/modules/Roleplay/Game/Service/GameBattleSheetsCache';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { processSessionSourceService } from '@/modules/Roleplay/Game/Service/Instance/processSessionSourceService';
import { gamePhpCardService } from '@/modules/Roleplay/Game/Service/Instance/gamePhpCardService';
import { characterHttpSaveService, characterHttpViewService } from '@/modules/Roleplay/Character/init';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import { SHEET_VISIBLE_SECTIONS } from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_SECTIONS';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';

/** HTTP-клиент `game.*` для PHP. Action, которых нет в бэке, не уходят в сеть. */
export class GameApi implements IGameApi {
  /**
   * Номер последнего запроса карточки по игре.
   *
   * `game.get` ходит из загрузки, realtime и действий; ответы могут прийти
   * не по порядку. Боевой контекст применяет только последний запрос, иначе
   * запоздавший снимок воскрешает закрытый удар.
   */
  private readonly gameRequestSequence = new Map<number, number>();

  constructor(
    private readonly engine: Engine,
    private readonly battleSheetsCache: GameBattleSheetsCache = new GameBattleSheetsCache(),
  ) {}

  async getGames(signal?: AbortSignal): Promise<Game[]> {
    const rows = await this.requireData<unknown>('game.getList', undefined, signal);

    return gamePhpCardService.listOf(rows);
  }

  async getGame(id: number, signal?: AbortSignal): Promise<GameDetail> {
    const sequence = (this.gameRequestSequence.get(id) ?? 0) + 1;
    this.gameRequestSequence.set(id, sequence);
    const row = await this.requireData<unknown>('game.get', { id }, signal);
    if (this.gameRequestSequence.get(id) === sequence) this.rememberPhpBattle(id, row);

    return this.detailWithMembers(gamePhpCardService.detailOf(row), signal);
  }

  async createGame(data: CreateGameData, signal?: AbortSignal): Promise<GameDetail> {
    const row = await this.requireData<unknown>('game.create', gamePhpCardService.createBody(data), signal);

    return this.detailWithMembers(gamePhpCardService.detailOf(row), signal);
  }

  async createGameWithSpace(data: CreateGameWithSpaceData, signal?: AbortSignal): Promise<GameDetail> {
    const row = await this.requireData<unknown>(
      'game.createWithSpace',
      gamePhpCardService.createWithSpaceBody(data),
      signal,
    );

    return this.detailWithMembers(gamePhpCardService.detailOf(row), signal);
  }

  async updateGame(id: number, data: CreateGameData, signal?: AbortSignal): Promise<GameDetail> {
    const row = await this.requireData<unknown>('game.update', gamePhpCardService.updateBody(id, data), signal);

    return this.detailWithMembers(gamePhpCardService.detailOf(row), signal);
  }

  async startGameSession(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult> {
    const res = await this.engine.runAction<GameDetail | GameLifecycleResult>(
      'game.startSession',
      { gameId: command.gameId },
      signal,
    );
    if (res.error?.code === 'GAME_CONFLICT') {
      return this.phpSessionTransition(command, 'already_active', 'session_already_active');
    }
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new GameApiError('GAME_EMPTY_RESPONSE', 'Game session start failed');
    if ('kind' in res.data) return res.data;

    return this.phpSessionTransition(command, 'created', 'session_created');
  }

  async startGameBattle(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult> {
    if (command.commandType !== 'startBattle') {
      throw new GameApiError('INVALID_PARAMS', 'startBattle expected');
    }
    const participants = command.participants ?? [];
    const res = await this.engine.runAction<
      { battleId: number; version: number; ended: boolean; order?: GameInitiativeOrderEntry[] } | GameLifecycleResult
    >(
      'game.startBattle',
      {
        gameId: command.gameId,
        idempotencyKey: command.commandId,
        participants,
        ...(command.rolls !== undefined ? { rolls: command.rolls } : {}),
        ...(command.sceneId != null ? { sceneId: command.sceneId } : {}),
      },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new GameApiError('GAME_EMPTY_RESPONSE', 'Game battle start failed');
    if ('kind' in res.data) return res.data;
    gamePhpBattleContext.rememberBattle(res.data.battleId, res.data.version, command.sceneId ?? null);
    if (res.data.order !== undefined) {
      gamePhpBattleContext.rememberOrder(res.data.order);
      gamePhpBattleContext.rememberScale(this.scaleOf(command.gameId, res.data.order, 0, 1));
    }
    const battleIdText = String(res.data.battleId);

    return {
      kind: 'transition',
      commandId: command.commandId,
      status: 'created',
      snapshot: {
        gameId: command.gameId,
        session: {
          gameId: command.gameId,
          sessionId: command.sessionId,
          status: 'active',
          sessionStateVersion: command.expectedSessionStateVersion,
          participantEntityKeys: [],
          activeBattleId: battleIdText,
          sessionMarkers: {},
          startedAt: '',
          updatedAt: '',
        },
        battle: {
          gameId: command.gameId,
          sessionId: command.sessionId,
          battleId: battleIdText,
          status: 'active',
          battleStateVersion: res.data.version,
          initiative: null,
          processSessions: {},
          combatProcesses: {},
          checkOffers: [],
          pendingActionEffects: {},
          committedActionSessions: {},
          activeSpells: [],
          currentSpeed: {},
          quickRolls: {},
          battleMarkers: {},
          startedAt: '',
          updatedAt: '',
        },
      },
      transition: {
        type: 'battle_created',
        sessionId: command.sessionId,
        battleId: battleIdText,
        endedBattleId: null,
        cleanup: null,
      },
    };
  }

  async endGameBattle(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult> {
    if (command.commandType !== 'endBattle') {
      throw new GameApiError('INVALID_PARAMS', 'endBattle expected');
    }
    const battleId = Number(command.battleId);
    const res = await this.engine.runAction<{ ended?: boolean }>(
      'game.endBattle',
      {
        gameId: command.gameId,
        battleId,
        idempotencyKey: command.commandId,
        expectedVersion: command.expectedBattleStateVersion,
      },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new GameApiError('GAME_EMPTY_RESPONSE', 'Game battle end failed');
    gamePhpBattleContext.clear();

    return {
      kind: 'transition',
      commandId: command.commandId,
      status: 'ended',
      snapshot: { gameId: command.gameId, session: null, battle: null },
      transition: {
        type: 'battle_ended',
        sessionId: command.sessionId,
        battleId: null,
        endedBattleId: command.battleId,
        cleanup: null,
      },
    };
  }

  async stopGameStateSession(_command: GameLifecycleCommand, _signal?: AbortSignal): Promise<GameLifecycleResult> {
    this.throwPhpUnsupported();
  }

  async stopGameSession(gameId: number, signal?: AbortSignal): Promise<GameDetail> {
    const row = await this.requireData<unknown>('game.stopSession', { gameId }, signal);
    gamePhpBattleContext.clear();

    return this.detailWithMembers(gamePhpCardService.detailOf(row), signal);
  }

  async getGameStateSnapshot(gameId: number, _signal?: AbortSignal): Promise<GameStateSnapshot> {
    return { gameId, session: null, battle: null };
  }

  async submitCombatCommand(
    _command: GameCombatCommand,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async mutateRuntimeEntity(
    _command: GameRuntimeMutationCommand,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async getRuntimeEntity(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _projectionLevel: 'summary' | 'full',
    _signal?: AbortSignal,
  ): Promise<GameRuntimeEntityProjection | null> {
    return null;
  }

  async getRuntimeEntities(
    _gameId: number,
    request: GameRuntimeEntityBatchRequest,
    _signal?: AbortSignal,
  ): Promise<GameRuntimeEntityBatchResult> {
    return { projections: [], missingEntityKeys: request.entityKeys };
  }

  async getCharacterModerationProjections(
    _gameId: number,
    _characterIds: number[],
    _signal?: AbortSignal,
  ): Promise<CharacterModerationProjection[]> {
    return [];
  }

  async getGameCharacters(gameId: number, signal?: AbortSignal): Promise<GameCharacterMembership[]> {
    return this.getCharacterList({ gameId }, signal);
  }

  async submitCharacterToGame(
    gameId: number,
    characterId: number,
    signal?: AbortSignal,
  ): Promise<GameCharacterMembership> {
    const res = await this.engine.runAction<GameCharacterMembership>(
      'game.submitCharacter',
      { gameId, characterId },
      signal,
    );
    if (!res.data) throw new Error('Submit character failed');

    return res.data;
  }

  async moderateCharacter(
    _gameId: number,
    _characterId: number,
    _action: GameCharacterModerationAction,
    _signal?: AbortSignal,
  ): Promise<GameCharacterMembership> {
    this.throwPhpUnsupported();
  }

  async moderateCharacterCommand(
    command: GameCharacterModerationCommand,
    signal?: AbortSignal,
  ): Promise<GameCharacterModerationResult> {
    const body = {
      gameId: command.gameId,
      characterId: command.characterId,
      membershipRevision: command.expectedMembershipRevision,
    };
    const status =
      command.action === 'approve' ? 'approved' : command.action === 'returnForRework' ? 'returned' : 'rejected';
    let membershipRow: Record<string, unknown> = {
      gameId: command.gameId,
      characterId: command.characterId,
      characterOwnerId: 0,
      status: status === 'approved' ? 'active' : status === 'rejected' ? 'left' : 'submitted',
      membershipRevision: command.expectedMembershipRevision,
    };
    if (command.action === 'approve') {
      membershipRow = await this.requireData(
        'game.approveCharacter',
        {
          ...body,
          actualVersion: command.expectedActualVersion,
        },
        signal,
      );
    } else if (command.action === 'returnForRework') {
      membershipRow = await this.requireData('game.returnCharacter', { ...body, reason: 'Возврат' }, signal);
    } else {
      await this.engine.runAction('game.rejectCharacter', body, signal);
    }

    return {
      kind: 'transition',
      commandId: command.commandId,
      status,
      membership: this.membershipOfPhp(membershipRow),
    };
  }

  async leaveGame(_gameId: number, _characterId: number, _signal?: AbortSignal): Promise<GameCharacterMembership> {
    this.throwPhpUnsupported();
  }

  async updateMembershipVisibility(
    _gameId: number,
    _characterId: number,
    _visibility: SheetVisibility,
    _signal?: AbortSignal,
  ): Promise<GameCharacterMembership> {
    this.throwPhpUnsupported();
  }

  async updateCharacterGrants(
    _gameId: number,
    _characterId: number,
    _data: { osBonus: number; orBonus: number; olBonus: number },
    _signal?: AbortSignal,
  ): Promise<GameCharacterMembership> {
    this.throwPhpUnsupported();
  }

  async submitCharacterMigration(
    _gameId: number,
    _characterId: number,
    _version: CharacterVersion,
    _expectedActualToken?: string,
    _signal?: AbortSignal,
  ): Promise<GameCharacterMembership> {
    this.throwPhpUnsupported();
  }

  async getCharacterGameContexts(_characterId: number, _signal?: AbortSignal): Promise<CharacterGameContext[]> {
    return [];
  }

  async updateGameMember(
    gameId: number,
    userId: number,
    data: UpdateGameMemberData,
    signal?: AbortSignal,
  ): Promise<GameMember> {
    const row = await this.requireData<unknown>('game.updateMember', { gameId, userId, role: data.role }, signal);

    return { ...gamePhpCardService.memberOf(row), permissions: data.permissions };
  }

  async addGameMember(gameId: number, userId: number, role: GameMemberRole, signal?: AbortSignal): Promise<GameMember> {
    const row = await this.requireData<unknown>('game.addMember', { gameId, userId, role }, signal);

    return gamePhpCardService.memberOf(row);
  }

  async removeGameMember(gameId: number, userId: number, signal?: AbortSignal): Promise<void> {
    await this.engine.runAction<void>('game.removeMember', { gameId, userId }, signal);
  }

  async getGameInvitations(gameId: number, signal?: AbortSignal): Promise<GameInvitation[]> {
    const res = await this.engine.runAction<unknown[]>('game.getInvitations', { gameId }, signal);

    return (res.data ?? []).map((row) => this.invitationOfPhp(row));
  }

  async getMyInvitations(signal?: AbortSignal): Promise<GameInvitation[]> {
    const res = await this.engine.runAction<unknown[]>('game.getMyInvitations', {}, signal);

    return (res.data ?? []).map((row) => this.invitationOfPhp(row));
  }

  async createInvitation(gameId: number, inviteeId: number, signal?: AbortSignal): Promise<GameInvitation> {
    const res = await this.engine.runAction<GameInvitation>('game.invite', { gameId, inviteeId }, signal);
    if (!res.data) throw new Error('Create invitation failed');

    return res.data;
  }

  async respondInvitation(
    invitationId: number,
    action: 'accept' | 'decline',
    signal?: AbortSignal,
  ): Promise<GameInvitation> {
    const res = await this.engine.runAction<GameInvitation>('game.respondInvitation', { invitationId, action }, signal);
    if (!res.data) throw new Error('Respond invitation failed');

    return res.data;
  }

  async getJoinRequests(gameId: number, signal?: AbortSignal): Promise<GameJoinRequest[]> {
    const res = await this.engine.runAction<GameJoinRequest[]>('game.getJoinRequests', { gameId }, signal);

    return res.data ?? [];
  }

  async requestJoinGame(gameId: number, signal?: AbortSignal): Promise<GameJoinRequest> {
    const res = await this.engine.runAction<GameJoinRequest>('game.requestJoin', { gameId }, signal);
    if (!res.data) throw new Error('Join request failed');

    return res.data;
  }

  async respondJoinRequest(
    gameId: number,
    userId: number,
    action: 'accept' | 'decline',
    signal?: AbortSignal,
  ): Promise<GameJoinRequest> {
    const res = await this.engine.runAction<GameJoinRequest>(
      'game.respondJoinRequest',
      { gameId, userId, action },
      signal,
    );
    if (!res.data) throw new Error('Respond join request failed');

    return res.data;
  }

  async getNpcList(query: GameNpcListQuery, signal?: AbortSignal): Promise<GameNpcListResult> {
    const payload: Record<string, unknown> = { gameId: query.gameId };
    if (query.query) payload.query = query.query;
    if (query.tags?.length) payload.tags = query.tags;
    if (query.folderCodes?.length) payload.folderCodes = query.folderCodes;
    if (query.limit !== undefined) payload.limit = query.limit;
    if (query.cursor !== undefined) payload.cursor = query.cursor;
    if (query.withFacets) payload.withFacets = true;
    if (query.lifeStatus && query.lifeStatus !== 'all') payload.lifeStatus = query.lifeStatus;
    const data = await this.requireData<Record<string, unknown>>('game.getNpcList', payload, signal);
    const rows = Array.isArray(data.items) ? data.items : [];
    const rawFacets =
      data.facets && typeof data.facets === 'object' ? (data.facets as Record<string, unknown>).tags : undefined;
    const result: GameNpcListResult = {
      items: rows.map((row) => this.npcListItemOf(row)),
      nextCursor: typeof data.nextCursor === 'string' ? data.nextCursor : null,
    };
    if (Array.isArray(rawFacets)) {
      result.facets = { tags: this.npcTagsOf(rawFacets) };
    }

    return result;
  }

  async getNpcFolders(
    gameId: number,
    withCounts = false,
    filter?: GameNpcFolderCountFilter,
    signal?: AbortSignal,
  ): Promise<GameNpcFolderListResult> {
    const data = await this.requireData<Record<string, unknown>>(
      'game.getNpcFolders',
      {
        gameId,
        withCounts,
        ...(filter?.query === undefined ? {} : { query: filter.query }),
        ...(filter?.tags === undefined || filter.tags.length === 0 ? {} : { tags: filter.tags }),
        ...(filter?.lifeStatus === undefined || filter.lifeStatus === 'all' ? {} : { lifeStatus: filter.lifeStatus }),
      },
      signal,
    );
    const rows = Array.isArray(data.folders) ? data.folders : [];

    return { folders: rows.map((row) => this.npcFolderOf(row)) };
  }

  async saveNpcFolders(gameId: number, folders: GameNpcFolder[], signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction<unknown>('game.saveNpcFolders', { gameId, folders }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
  }

  async moveNpcToFolder(
    gameId: number,
    data: MoveGameNpcToFolderData,
    signal?: AbortSignal,
  ): Promise<{ npcId: number; folderCode: string; actualVersion: number }> {
    const res = await this.engine.runAction<Record<string, unknown>>(
      'game.moveNpcToFolder',
      { gameId, ...data },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Move npc to folder failed');

    return {
      npcId: Number(res.data.npcId),
      folderCode: typeof res.data.folderCode === 'string' ? res.data.folderCode : '',
      actualVersion: Number(res.data.actualVersion ?? 0),
    };
  }

  async reorderNpc(
    gameId: number,
    data: ReorderGameNpcData,
    signal?: AbortSignal,
  ): Promise<{ positions: { npcId: number; sortOrder: number }[] }> {
    const res = await this.engine.runAction<Record<string, unknown>>('game.reorderNpc', { gameId, ...data }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Reorder npc failed');
    const rows = Array.isArray(res.data.positions) ? res.data.positions : [];

    return {
      positions: rows.map((row) => {
        const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

        return { npcId: Number(record.npcId), sortOrder: Number(record.sortOrder ?? 0) };
      }),
    };
  }

  async getRoster(query: { gameId: number }, signal?: AbortSignal): Promise<GameRoster> {
    const data = await this.requireData<Record<string, unknown>>('game.getRoster', { gameId: query.gameId }, signal);
    const characters = Array.isArray(data.characters) ? data.characters : [];
    const npcs = Array.isArray(data.npcs) ? data.npcs : [];

    return {
      characters: characters.map((row) => {
        const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

        return {
          id: Number(record.id),
          name: typeof record.name === 'string' ? record.name : '',
          status: typeof record.status === 'string' ? record.status : '',
          actualVersion: Number(record.actualVersion ?? 0),
        };
      }),
      npcs: npcs.map((row) => {
        const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

        return {
          id: Number(record.id ?? record.npcId),
          name: typeof record.name === 'string' ? record.name : '',
          actualVersion: Number(record.actualVersion ?? 0),
        };
      }),
    };
  }

  async getSheets(
    query: { gameId: number; keys: { type: 'character' | 'npc'; id: number }[] },
    signal?: AbortSignal,
  ): Promise<GameSheets> {
    const data = await this.requireData<GameSheets>('game.getSheets', query, signal);

    return {
      sheets: Array.isArray(data.sheets) ? data.sheets : [],
      missing: Array.isArray(data.missing) ? data.missing : [],
    };
  }

  async getParticipantCandidates(
    _query: GameParticipantCandidateQuery,
    _signal?: AbortSignal,
  ): Promise<GameParticipantCandidateResult> {
    return { items: [], nextCursor: null };
  }

  async getNpc(gameId: number, npcId: number, signal?: AbortSignal): Promise<GameNpc> {
    const res = await this.engine.runAction<unknown>('game.getNpc', { gameId, npcId }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('NPC not found');

    return this.npcOfPhp(res.data);
  }

  async findNpc(npcId: number, signal?: AbortSignal): Promise<GameNpcRef> {
    const res = await this.engine.runAction<unknown>('game.findNpc', { npcId }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    const record = res.data && typeof res.data === 'object' ? (res.data as Record<string, unknown>) : null;
    const gameId = record ? Number(record.gameId) : Number.NaN;
    if (!record || !Number.isInteger(gameId) || gameId <= 0) throw new Error('NPC not found');

    return {
      id: typeof record.id === 'number' ? record.id : npcId,
      gameId,
      name: typeof record.name === 'string' ? record.name : '',
    };
  }

  async createNpc(gameId: number, data: CreateNpcData, signal?: AbortSignal): Promise<GameNpc> {
    const res = await this.engine.runAction<GameNpc>(
      'game.createNpc',
      {
        gameId,
        name: data.name,
        visibility: { scope: 'all', userIds: [], sections: [] },
        tags: data.tags,
        folderCode: data.folderCode ?? '',
      },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Create npc failed');

    return this.npcOfPhp(res.data);
  }

  async spawnBestiary(gameId: number, data: SpawnBestiaryData, signal?: AbortSignal): Promise<SpawnBestiaryResult> {
    const payload: Record<string, unknown> = {
      gameId,
      creatureId: data.creatureId,
      count: data.count,
      names: data.names,
      idempotencyKey: data.idempotencyKey,
    };
    if (data.sessionId !== undefined) payload.sessionId = data.sessionId;
    if (data.variationId !== undefined) payload.variationId = data.variationId;
    if (data.acknowledgeLoss === true) payload.acknowledgeLoss = true;
    const res = await this.engine.runAction<SpawnBestiaryResult>('game.spawnBestiary', payload, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Spawn bestiary failed');
    if (!Array.isArray(res.data.npcIds)) throw new Error('Spawn bestiary returned no npcIds');

    return {
      npcIds: res.data.npcIds,
      creatureId: Number(res.data.creatureId),
      batchId: Number(res.data.batchId),
      ...(res.data.migration ? { migration: res.data.migration } : {}),
    };
  }

  async attachBestiaryPack(gameId: number, variationId: number, signal?: AbortSignal): Promise<BestiaryPackAttachment> {
    const res = await this.engine.runAction<BestiaryPackAttachment>(
      'game.attachBestiaryPack',
      { gameId, variationId },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Attach bestiary pack failed');

    return res.data;
  }

  async detachBestiaryPack(gameId: number, variationId: number, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction('game.detachBestiaryPack', { gameId, variationId }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
  }

  async getBestiaryPacks(gameId: number, signal?: AbortSignal): Promise<BestiaryPackAttachment[]> {
    const res = await this.engine.runAction<{ items: BestiaryPackAttachment[] }>(
      'game.getBestiaryPacks',
      { gameId },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);

    return res.data?.items ?? [];
  }

  async checkBestiaryPackCompatibility(
    gameId: number,
    variationId: number,
    creatureIds?: number[],
    signal?: AbortSignal,
  ): Promise<BestiaryPackCompatibility> {
    const payload: Record<string, unknown> = { gameId, variationId };
    if (creatureIds !== undefined) payload.creatureIds = creatureIds;
    const res = await this.engine.runAction<BestiaryPackCompatibility>(
      'game.checkBestiaryPackCompatibility',
      payload,
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Check bestiary compatibility failed');

    return res.data;
  }

  async proposeNpc(_gameId: number, _data: CreateNpcData, _signal?: AbortSignal): Promise<GameNpc> {
    this.throwPhpUnsupported();
  }

  async updateNpc(npcId: number, data: UpdateNpcData, signal?: AbortSignal): Promise<GameNpc> {
    const unlimited: CharacterCreationConfig = { osTotal: null, orTotal: null, moneyBudget: null };
    const config = data.creationConfig ?? unlimited;
    const choices = data.choices
      ? characterHttpSaveService.documentOf(data.choices, config)
      : data.version
        ? characterHttpSaveService.documentFromVersion(
            {
              ...data.version,
              shortDescription: data.shortDescription ?? '',
              fullDescription: data.fullDescription ?? '',
            },
            unlimited,
          )
        : characterHttpSaveService.documentOf(
            {
              name: data.name,
              shortDescription: data.shortDescription,
              fullDescription: data.fullDescription,
              spaceId: data.spaceId ?? 0,
              spaceCode: data.spaceCode ?? '',
              rulesRevision: data.rulesRevision ?? 0,
              raceRuleCode: null,
              characteristicPurchases: [],
              abilities: [],
              resources: [],
              inventory: [],
              states: [],
              money: 0,
              ageYears: null,
              olTotal: 0,
            } satisfies CharacterBuild,
            unlimited,
          );
    const payload: Record<string, unknown> = {
      gameId: data.gameId,
      npcId,
      name: data.name,
      visibility: this.phpNpcVisibilityOf(data.visibility),
      choices,
      expectedNpcActualVersion: data.expectedNpcActualVersion,
      tags: data.tags,
    };
    if (data.spaceId !== undefined) payload.spaceId = data.spaceId;
    if (data.spaceCode !== undefined) payload.spaceCode = data.spaceCode;
    if (data.rulesRevision !== undefined) payload.rulesRevision = data.rulesRevision;
    const res = await this.engine.runAction<unknown>('game.updateNpc', payload, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Update npc failed');
    const body = res.data !== null && typeof res.data === 'object' ? (res.data as Record<string, unknown>) : {};
    const problems = Array.isArray(body.problems) ? body.problems : [];
    if (body.kind === 'conflicts') {
      const messages = problems
        .map((row) => (row !== null && typeof row === 'object' ? (row as Record<string, unknown>).message : null))
        .filter((message): message is string => typeof message === 'string' && message !== '');

      throw new GameApiError('CHARACTER_INVALID', messages.join('; ') || 'Update npc failed', problems);
    }

    return this.npcOfPhp(res.data);
  }

  async translateNpc(npcId: number, data: UpdateNpcData, signal?: AbortSignal): Promise<GameNpc> {
    const unlimited: CharacterCreationConfig = { osTotal: null, orTotal: null, moneyBudget: null };
    const choices = data.choices
      ? characterHttpSaveService.documentOf(data.choices, data.creationConfig ?? unlimited)
      : data.version
        ? characterHttpSaveService.documentFromVersion(data.version, unlimited)
        : null;
    const payload: Record<string, unknown> = {
      gameId: data.gameId,
      npcId,
      expectedNpcActualVersion: data.expectedNpcActualVersion,
      name: data.name,
    };
    if (choices) payload.choices = choices;
    const res = await this.engine.runAction<unknown>('game.translateNpc', payload, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Translate npc failed');
    const body = res.data !== null && typeof res.data === 'object' ? (res.data as Record<string, unknown>) : {};
    const problems = Array.isArray(body.problems) ? body.problems : [];
    if (body.kind === 'conflicts') {
      const messages = problems
        .map((row) => (row !== null && typeof row === 'object' ? (row as Record<string, unknown>).message : null))
        .filter((message): message is string => typeof message === 'string' && message !== '');

      throw new GameApiError('CHARACTER_INVALID', messages.join('; ') || 'Translate npc failed', problems);
    }

    return this.npcOfPhp(res.data);
  }

  async getNpcTranslationPreview(npcId: number, signal?: AbortSignal): Promise<NpcTranslationPreview> {
    const res = await this.engine.runAction<unknown>('game.previewNpcTranslation', { npcId }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Preview npc translation failed');

    return this.npcTranslationPreviewOf(res.data);
  }

  async translateNpcs(
    gameId: number,
    cursorNpcId: number,
    limit: number,
    signal?: AbortSignal,
  ): Promise<NpcMassTranslateBatch> {
    const res = await this.engine.runAction<unknown>('game.translateNpcs', { gameId, cursorNpcId, limit }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new Error('Translate npcs failed');

    return this.npcMassTranslateBatchOf(res.data);
  }

  async moderateNpc(_npcId: number, _action: GameModerationAction, _signal?: AbortSignal): Promise<GameNpc> {
    this.throwPhpUnsupported();
  }

  async deleteNpc(_npcId: number, _signal?: AbortSignal): Promise<void> {
    this.throwPhpUnsupported();
  }

  async setNpcTagColors(
    gameId: number,
    colors: { code: string; color: string }[],
    signal?: AbortSignal,
  ): Promise<void> {
    const res = await this.engine.runAction<unknown>('game.setNpcTagColors', { gameId, colors }, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
  }

  async getLoot(_gameId: number, _signal?: AbortSignal): Promise<GameLoot[]> {
    return [];
  }

  async addLoot(_gameId: number, _data: CreateLootData, _signal?: AbortSignal): Promise<GameLoot> {
    this.throwPhpUnsupported();
  }

  async updateLoot(_lootId: number, _data: CreateLootData, _signal?: AbortSignal): Promise<GameLoot> {
    this.throwPhpUnsupported();
  }

  async handoutLoot(_lootIds: number[], _signal?: AbortSignal): Promise<GameLoot[]> {
    this.throwPhpUnsupported();
  }

  async toggleLootInterest(_lootId: number, _signal?: AbortSignal): Promise<GameLoot> {
    this.throwPhpUnsupported();
  }

  async distributeLoot(_lootId: number, _data: DistributeLootData, _signal?: AbortSignal): Promise<GameLoot> {
    this.throwPhpUnsupported();
  }

  async deleteLoot(_lootId: number, _signal?: AbortSignal): Promise<void> {
    this.throwPhpUnsupported();
  }

  async getInitiative(gameId: number, _signal?: AbortSignal): Promise<GameInitiative> {
    return {
      gameId,
      active: false,
      participants: [],
      activeIndex: null,
      round: 1,
      updatedAt: '',
    };
  }

  async saveInitiative(
    gameId: number,
    data: GameInitiative,
    signal?: AbortSignal,
    rolls?: GameInitiativeRoll[],
  ): Promise<GameInitiative> {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null || !data.active) {
      this.throwPhpUnsupported();
    }
    const participants = data.participants.map((participant) => ({
      type: participant.kind,
      id: participant.entityId ?? 0,
    }));
    const res = await this.engine.runAction<{
      battleId: number;
      version: number;
      ended: boolean;
      order?: GameInitiativeOrderEntry[];
    }>(
      'game.setBattleRoster',
      {
        gameId,
        battleId,
        idempotencyKey: createRandomId(),
        participants,
        expectedVersion: gamePhpBattleContext.battleVersion,
        ...(rolls !== undefined ? { rolls } : {}),
      },
      signal,
    );
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.data) throw new GameApiError('GAME_EMPTY_RESPONSE', 'Game battle roster failed');
    gamePhpBattleContext.rememberBattle(res.data.battleId, res.data.version);
    if (res.data.order !== undefined) {
      gamePhpBattleContext.rememberOrder(res.data.order);
      const names = new Map(data.participants.map((participant) => [participant.id, participant.name]));
      const scale = this.scaleOf(gameId, res.data.order, data.activeIndex ?? 0, data.round, names);
      gamePhpBattleContext.rememberScale(scale);

      return scale;
    }

    return data;
  }

  async rollInitiative(body: GameInitiativeRollRequest, signal?: AbortSignal): Promise<GameInitiativeRollResult> {
    const data = await this.requireData<GameInitiativeRollResult>('game.rollInitiative', body, signal);
    gamePhpBattleContext.rememberBattle(data.battleId, data.version);
    const order: GameInitiativeOrderEntry[] = Array.isArray(data.order) ? data.order : [];

    return { battleId: data.battleId, version: data.version, order };
  }

  async getCombatOverlays(_gameId: number, _signal?: AbortSignal): Promise<GameCombatOverlay[]> {
    return [];
  }

  async getActionModifiers(
    gameId: number,
    actorKey: CombatEntityKey,
    signal?: AbortSignal,
  ): Promise<GameActionModifier[]> {
    const [actorType, rawId] = actorKey.split(':');
    const actorId = Number(rawId);
    if ((actorType !== 'character' && actorType !== 'npc') || !Number.isInteger(actorId) || actorId <= 0) {
      throw new GameApiError('GAME_INVALID_PARAMS', 'Game action modifier actor is invalid');
    }

    const data = await this.requireData<{ modifiers?: unknown }>(
      'game.getActionOptions',
      { gameId, actorType, actorId },
      signal,
    );
    const rows = Array.isArray(data.modifiers) ? data.modifiers : [];

    return rows
      .map((row) => {
        const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

        return {
          actionCode: typeof record.actionCode === 'string' ? record.actionCode : '',
          actionName: typeof record.actionName === 'string' ? record.actionName : '',
          code: typeof record.code === 'string' ? record.code : '',
          name: typeof record.name === 'string' ? record.name : '',
          summary: typeof record.summary === 'string' ? record.summary : '',
        };
      })
      .filter((row) => row.code !== '' && row.actionCode !== '');
  }

  async getPendingActionEffects(
    _gameId: number,
    _signal?: AbortSignal,
  ): Promise<Record<CombatEntityKey, PendingActionEffect[]>> {
    return gamePhpBattleContext.pendingActionEffects as Record<CombatEntityKey, PendingActionEffect[]>;
  }

  async setCombatActionEffects(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _effects: PendingActionEffect[],
    _signal?: AbortSignal,
  ): Promise<PendingActionEffect[]> {
    this.throwPhpUnsupported();
  }

  async getProcessSessions(gameId: number, signal?: AbortSignal): Promise<Record<CombatEntityKey, ProcessSession>> {
    if (gamePhpBattleContext.battleId === null) {
      await this.getGame(gameId, signal);
    }
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return {};
    const sheets = await this.getBattleSheets({ gameId, battleId }, signal);

    return processSessionSourceService.fromBattleSheets(gameId, sheets.processSessions);
  }

  async setProcessSession(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _session: ProcessSession | null,
    _signal?: AbortSignal,
  ): Promise<ProcessSession | null> {
    this.throwPhpUnsupported();
  }

  async getCommittedActionSessions(
    gameId: number,
    signal?: AbortSignal,
  ): Promise<Record<CombatEntityKey, CommittedActionSession>> {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return {};
    const sheets = await this.getBattleSheets({ gameId, battleId }, signal).catch(() => null);
    const debt = sheets?.actionDebt ?? {};
    const sessions: Record<CombatEntityKey, CommittedActionSession> = {};
    for (const [key, raw] of Object.entries(debt)) {
      if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) continue;
      const slot = raw as Record<string, unknown>;
      // Долг действия и шага процесса продолжается общим окном
      // «Продолжить/Сорвать»: без него слот нельзя ни оплатить, ни увидеть.
      // Касание ведёт долг удара, но оплачивается как сотворение. Обычный
      // удар остаётся окну удара.
      const spellCode = this.debtSpellCode(slot);
      if (slot.kind !== 'spell' && slot.kind !== 'action' && spellCode === null) continue;
      const remaining = typeof slot.remaining === 'number' ? slot.remaining : 0;
      sessions[key as CombatEntityKey] = {
        gameId,
        entityKey: key as CombatEntityKey,
        actionRuleCode: spellCode ?? (typeof slot.actionRuleCode === 'string' ? slot.actionRuleCode : ''),
        remainingOd: remaining,
        totalOd: typeof slot.total === 'number' ? slot.total : remaining,
        targetKey: null,
        stateIndices: [],
        startedAt: '',
        updatedAt: '',
      };
    }

    return sessions;
  }

  /** Код заклинания касания в слоте долга удара. */
  private debtSpellCode(slot: Record<string, unknown>): string | null {
    if (slot.kind !== 'strike') return null;
    const payload = slot.payload ?? slot.attack;
    if (payload === null || typeof payload !== 'object' || Array.isArray(payload)) return null;
    const spell = (payload as Record<string, unknown>).spellCast;
    if (spell === null || typeof spell !== 'object' || Array.isArray(spell)) return null;
    const code = (spell as Record<string, unknown>).spellCode;

    return typeof code === 'string' && code !== '' ? code : null;
  }

  async setCommittedActionSession(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _session: CommittedActionSession | null,
    _signal?: AbortSignal,
  ): Promise<CommittedActionSession | null> {
    this.throwPhpUnsupported();
  }

  async getActiveSpells(gameId: number, signal?: AbortSignal): Promise<ActiveSpell[]> {
    return this.requireData<ActiveSpell[]>('game.getActiveSpells', { gameId }, signal);
  }

  async getActiveEffects(gameId: number, signal?: AbortSignal): Promise<GameActiveEffect[]> {
    return this.requireData<GameActiveEffect[]>('game.getActiveEffects', { gameId }, signal);
  }

  async upsertActiveSpell(_gameId: number, _spell: ActiveSpell, _signal?: AbortSignal): Promise<ActiveSpell> {
    this.throwPhpUnsupported();
  }

  async sustainActiveSpell(body: GamePhpSustainSpellRequest, signal?: AbortSignal): Promise<GamePhpActiveSpellResult> {
    const result = await this.requireData<GamePhpActiveSpellResult>('game.sustainSpell', body, signal);
    if (typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }
    if (result.spell && typeof result.sheetVersion === 'number') {
      gamePhpBattleContext.rememberSheet(result.spell.casterKey, result.sheetVersion);
    }

    return result;
  }

  async dropActiveSpell(body: GamePhpDropSpellRequest, signal?: AbortSignal): Promise<GamePhpDropSpellResult> {
    const result = await this.requireData<GamePhpDropSpellResult>('game.dropSpell', body, signal);
    if (typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }

    return result;
  }

  async getCurrentSpeed(_gameId: number, _entityKey: CombatEntityKey, _signal?: AbortSignal): Promise<CurrentSpeed> {
    return this.emptyCurrentSpeed();
  }

  async setCurrentSpeed(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _currentSpeed: CurrentSpeed,
    _signal?: AbortSignal,
  ): Promise<CurrentSpeed> {
    this.throwPhpUnsupported();
  }

  async setCombatResource(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _ruleCode: string,
    _current: DimensionalNumberValue,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async setCombatConcentrationUsedInCycle(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _used: boolean,
    _signal?: AbortSignal,
  ): Promise<GameCombatOverlay> {
    this.throwPhpUnsupported();
  }

  async setCombatWoundBandagedOnce(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _bandaged: boolean,
    _signal?: AbortSignal,
  ): Promise<GameCombatOverlay> {
    this.throwPhpUnsupported();
  }

  async addCombatState(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _state: CharacterStateValue,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async replaceCombatState(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _index: number,
    _state: CharacterStateValue,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async setCombatStateValue(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _index: number,
    _value?: number,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async removeCombatState(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _index: number,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async setCombatItemEquipped(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _itemId: number,
    _equipped: boolean,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async setCombatItemOccupyHands(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _itemId: number,
    _occupyHands: number,
    _signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult> {
    this.throwPhpUnsupported();
  }

  async getQuickRolls(_gameId: number, _signal?: AbortSignal): Promise<Record<CombatEntityKey, string[]>> {
    return {};
  }

  async addQuickRoll(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _ruleCode: string,
    _signal?: AbortSignal,
  ): Promise<string[]> {
    this.throwPhpUnsupported();
  }

  async removeQuickRoll(
    _gameId: number,
    _entityKey: CombatEntityKey,
    _ruleCode: string,
    _signal?: AbortSignal,
  ): Promise<string[]> {
    this.throwPhpUnsupported();
  }

  async getChronicle(gameId: number, signal?: AbortSignal): Promise<Chronicle> {
    const res = await this.engine.runAction<Chronicle>('game.getChronicle', { gameId }, signal);
    if (!res.data) throw new Error('Get chronicle failed');

    return res.data;
  }

  async getChronicleEntries(gameId: number, signal?: AbortSignal): Promise<ChronicleEntry[]> {
    const res = await this.engine.runAction<ChronicleEntry[]>('game.getChronicleEntries', { gameId }, signal);

    return res.data ?? [];
  }

  async createChronicleEntry(
    gameId: number,
    data: CreateChronicleEntryData,
    signal?: AbortSignal,
  ): Promise<ChronicleEntry> {
    const res = await this.engine.runAction<ChronicleEntry>('game.createChronicleEntry', { gameId, ...data }, signal);
    if (!res.data) throw new Error('Create chronicle entry failed');

    return res.data;
  }

  async updateChronicleEntry(
    entryId: number,
    data: UpdateChronicleEntryData,
    signal?: AbortSignal,
  ): Promise<ChronicleEntry> {
    const res = await this.engine.runAction<ChronicleEntry>('game.updateChronicleEntry', { entryId, ...data }, signal);
    if (!res.data) throw new Error('Update chronicle entry failed');

    return res.data;
  }

  async deleteChronicleEntry(entryId: number, signal?: AbortSignal): Promise<void> {
    await this.engine.runAction<void>('game.deleteChronicleEntry', { entryId }, signal);
  }

  async createCheckOffer(gameId: number, data: CreateCheckOfferData): Promise<CheckOffer> {
    const initiator = this.checkPartyOf(data.initiator);
    const opponent = this.checkPartyOf(data.opponent);
    const row = await this.requireData<Record<string, unknown>>('game.proposeCheck', {
      gameId,
      idempotencyKey: createRandomId(),
      expectedSheetVersion: await this.checkSheetVersion(gameId, data.initiator),
      proposal: {
        checkCode: data.checkCode,
        initiator,
        opponent,
        ...data.proposal,
      },
    });

    return this.checkOfferOf(row, gameId);
  }

  async declareCheck(
    body: {
      gameId: number;
      battleId?: number | null;
      idempotencyKey: string;
      expectedSheetVersion: number;
      check: {
        participant: { type: 'character' | 'npc'; id: number };
        ruleCode: string;
        askedDifficulty?: { base: number; size: number };
        concentration?: number;
      };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpCheckResult> {
    const result = await this.requireData<GamePhpCheckResult>('game.declareCheck', body, signal);
    if (typeof result.battleVersion === 'number') {
      gamePhpBattleContext.rememberBattle(gamePhpBattleContext.battleId ?? body.battleId ?? 0, result.battleVersion);
    }
    if (typeof result.sheetVersion === 'number' && result.sheetVersion > 0) {
      gamePhpBattleContext.rememberSheet(
        `${body.check.participant.type}:${body.check.participant.id}`,
        result.sheetVersion,
      );
    }

    return result;
  }

  async reviseCheckOffer(
    offerId: number,
    actorKey: CombatEntityKey,
    proposal: CheckOfferProposal,
    gameId?: number,
  ): Promise<CheckOffer> {
    const id = this.checkGameId(gameId);
    const row = await this.requireData<Record<string, unknown>>('game.reviseCheck', {
      gameId: id,
      processId: offerId,
      idempotencyKey: createRandomId(),
      expectedSheetVersion: await this.checkSheetVersion(id, actorKey),
      actor: this.checkPartyOf(actorKey),
      proposal,
    });

    return this.checkOfferOf(row, id);
  }

  async acceptCheckOffer(
    offerId: number,
    actorKey: CombatEntityKey,
    proposal?: CheckOfferProposal,
    gameId?: number,
  ): Promise<CheckOffer> {
    const id = this.checkGameId(gameId);
    const row = await this.requireData<Record<string, unknown>>('game.answerCheck', {
      gameId: id,
      processId: offerId,
      idempotencyKey: createRandomId(),
      expectedSheetVersion: await this.checkSheetVersion(id, actorKey),
      answer: {
        decision: 'accept',
        actor: this.checkPartyOf(actorKey),
        ...(proposal ? { proposal } : {}),
      },
    });
    this.rememberOfferSheets(row);

    return this.checkOfferOf(row, id);
  }

  async cancelCheckOffer(offerId: number, actorKey: CombatEntityKey, gameId?: number): Promise<CheckOffer> {
    const id = this.checkGameId(gameId);
    const row = await this.requireData<Record<string, unknown>>('game.cancelCheck', {
      gameId: id,
      processId: offerId,
      idempotencyKey: createRandomId(),
      proposal: { actor: this.checkPartyOf(actorKey) },
    });

    return this.checkOfferOf(row, id);
  }

  async getPendingCheckOffers(gameId: number, entityKey: CombatEntityKey, signal?: AbortSignal): Promise<CheckOffer[]> {
    return this.getCheckOffersForEntity(gameId, entityKey, signal);
  }

  async getCheckOffersForEntity(
    gameId: number,
    entityKey: CombatEntityKey,
    signal?: AbortSignal,
  ): Promise<CheckOffer[]> {
    return this.checkOffersOf(gameId, this.checkPartyOf(entityKey), signal);
  }

  async getCheckOffersForGame(gameId: number, signal?: AbortSignal): Promise<CheckOffer[]> {
    return this.checkOffersOf(gameId, null, signal);
  }

  private async checkOffersOf(
    gameId: number,
    entity: { type: 'character' | 'npc'; id: number } | null,
    signal?: AbortSignal,
  ): Promise<CheckOffer[]> {
    const rows = await this.requireData<Record<string, unknown>[]>('game.getCheckOffers', { gameId, entity }, signal);

    return (Array.isArray(rows) ? rows : []).map((row) => this.checkOfferOf(row, gameId));
  }

  private checkOfferOf(row: Record<string, unknown>, gameId: number): CheckOffer {
    const status =
      row.status === 'resolved' || row.status === 'accepted'
        ? 'accepted'
        : row.status === 'cancelled' || row.status === 'declined'
          ? 'cancelled'
          : 'pending';

    return {
      id: Number(row.processId ?? row.id ?? 0),
      gameId,
      checkCode: typeof row.ruleCode === 'string' ? row.ruleCode : String(row.checkCode ?? ''),
      initiator: String(row.initiator ?? '') as CombatEntityKey,
      opponent: String(row.opponent ?? '') as CombatEntityKey,
      proposal: (row.proposal ?? {}) as CheckOfferProposal,
      waitingOn: row.waitingOn === 'initiator' ? 'initiator' : 'opponent',
      status,
      ...(row.rolls !== undefined ? { rolls: row.rolls as Record<string, unknown> } : {}),
      updatedAt: '',
    };
  }

  private rememberOfferSheets(row: Record<string, unknown>): void {
    const versions = row.sheetVersions;
    if (versions === null || typeof versions !== 'object' || Array.isArray(versions)) return;
    for (const side of ['initiator', 'opponent'] as const) {
      const key = row[side];
      const version = (versions as Record<string, unknown>)[side];
      if (typeof key === 'string' && typeof version === 'number' && version > 0) {
        gamePhpBattleContext.rememberSheet(key as CombatEntityKey, version);
      }
    }
  }

  private checkGameId(gameId?: number): number {
    if (typeof gameId === 'number' && gameId > 0) return gameId;

    throw new GameApiError('GAME_INVALID_PARAMS', 'Game check game is unknown');
  }

  private checkPartyOf(key: CombatEntityKey): { type: 'character' | 'npc'; id: number } {
    const [kind, rawId] = key.split(':');
    const id = Number(rawId);
    if ((kind !== 'character' && kind !== 'npc') || !Number.isInteger(id) || id <= 0) {
      throw new GameApiError('GAME_INVALID_PARAMS', 'Game check actor is invalid');
    }

    return { type: kind, id };
  }

  private async checkSheetVersion(gameId: number, key: CombatEntityKey): Promise<number> {
    const known = gamePhpBattleContext.sheetVersionByKey[key];
    if (typeof known === 'number' && known > 0) return known;
    const party = this.checkPartyOf(key);
    const sheets = await this.getSheets({ gameId, keys: [party] });
    const sheet = sheets.sheets.find((row) => row.type === party.type && row.id === party.id);
    if (!sheet) throw new GameApiError('GAME_INVALID', 'Версия листа неизвестна');
    gamePhpBattleContext.rememberSheet(key, sheet.actualVersion);

    return sheet.actualVersion;
  }

  async getCharacterList(query: { gameId: number }, signal?: AbortSignal): Promise<GameCharacterMembership[]> {
    const rows = await this.requireData<Record<string, unknown>[]>(
      'game.getCharacterList',
      { gameId: query.gameId },
      signal,
    );
    let names = new Map<number, string>();
    try {
      const roster = await this.getRoster({ gameId: query.gameId }, signal);
      names = new Map(roster.characters.map((entry) => [entry.id, entry.name]));
    } catch {
      names = new Map();
    }

    return rows.map((row) => {
      const membership = this.membershipOfPhp(row);

      return {
        ...membership,
        characterName: names.get(membership.characterId) || membership.characterName,
      };
    });
  }

  async getBattleSheets(query: { gameId: number; battleId: number }, signal?: AbortSignal): Promise<GameBattleSheets> {
    const load = () => this.requireData<GameBattleSheets>('game.getBattleSheets', query, signal);
    const result =
      signal === undefined
        ? await this.battleSheetsCache.read(query.gameId, query.battleId, gamePhpBattleContext.battleVersion, load)
        : await load();
    const version =
      typeof result.battleVersion === 'number' && result.battleVersion > 0 ? result.battleVersion : undefined;
    if (version !== undefined) gamePhpBattleContext.rememberBattle(query.battleId, version);
    if (result.openStrike !== undefined) gamePhpBattleContext.rememberOpenStrike(result.openStrike, version);
    gamePhpBattleContext.rememberOpenWideStrike(result.openWideStrike ?? null, version);
    if (result.concomitant !== undefined) {
      gamePhpBattleContext.rememberConcomitant(result.concomitant);
    }

    return result;
  }

  async runAction(body: GamePhpRunActionRequest, signal?: AbortSignal): Promise<GamePhpRunActionResult> {
    const result = await this.requireData<GamePhpRunActionResult>('game.runAction', body, signal);
    if (body.battleId > 0) gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    if (result.pendingSpellCast !== undefined) {
      gamePhpBattleContext.rememberPendingSpellCast(result.pendingSpellCast);
    }
    if (result.casterSheetVersion) {
      gamePhpBattleContext.rememberSheet(
        `${result.casterSheetVersion.type}:${result.casterSheetVersion.id}`,
        result.casterSheetVersion.sheetVersion,
      );
    }
    if (body.action.kind === 'strike' && body.action.phase === 'declare') {
      gamePhpBattleContext.rememberDebt(result.debt === true, result.version);
    }

    if (body.action.kind === 'action') {
      const actor = body.action.actor;
      gamePhpBattleContext.rememberPending(result.pendingActionEffects ?? {});
      if (actor && typeof result.sheetVersion === 'number') {
        gamePhpBattleContext.rememberSheet(`${actor.type}:${actor.id}`, result.sheetVersion);
      }
      if (actor && result.concomitant?.riders) {
        gamePhpBattleContext.rememberRiders(`${actor.type}:${actor.id}`, result.concomitant.riders);
      }
    }

    if (body.action.kind === 'reaction') {
      const actor = body.action.actor;
      if (actor && typeof result.sheetVersion === 'number') {
        gamePhpBattleContext.rememberSheet(`${actor.type}:${actor.id}`, result.sheetVersion);
      }
    }

    if (body.action.kind === 'strike' && body.action.phase === 'respond') {
      for (const row of result.strikes ?? []) {
        if (typeof row.sheetVersion === 'number') {
          gamePhpBattleContext.rememberSheet(`${row.target.type}:${row.target.id}`, row.sheetVersion);
        }
      }
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  /** Серверный каст заклинания. */
  async castSpell(body: GamePhpSpellCastRequest, signal?: AbortSignal): Promise<GamePhpSpellCastResult> {
    const result = await this.requireData<GamePhpSpellCastResult>(
      'game.runAction',
      {
        gameId: body.gameId,
        battleId: body.battleId,
        idempotencyKey: body.idempotencyKey,
        expectedVersion: body.expectedVersion,
        action: {
          phase: 'check',
          kind: 'spell',
          code: body.spellCode,
          actor: body.actor,
          context: {
            expectedSheetVersion: body.expectedSheetVersion,
            pathCode: body.pathCode,
            parameters: body.parameters,
            usedPower: body.usedPower,
            ...(body.target ? { target: body.target, expectedTargetVersion: body.expectedTargetVersion } : {}),
            ...(body.targets ? { targets: body.targets } : {}),
            ...(body.areaDirection !== undefined ? { areaDirection: body.areaDirection } : {}),
            ...(body.distance ? { distance: body.distance } : {}),
            ...(body.upgrades ? { upgrades: body.upgrades } : {}),
            ...(body.chargeSpellId ? { chargeSpellId: body.chargeSpellId } : {}),
            ...(body.recordSourceKey ? { recordSourceKey: body.recordSourceKey } : {}),
            ...(body.instrumentInventoryId ? { instrumentInventoryId: body.instrumentInventoryId } : {}),
          },
        },
      },
      signal,
    );
    if (body.battleId > 0 && typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }
    gamePhpBattleContext.rememberPendingSpellCast(result.pendingSpellCast ?? null);
    gamePhpBattleContext.rememberSheet(`${result.caster.type}:${result.caster.id}`, result.caster.sheetVersion);
    if (result.target) {
      gamePhpBattleContext.rememberSheet(`${result.target.type}:${result.target.id}`, result.target.sheetVersion);
    }
    for (const target of result.targets ?? []) {
      gamePhpBattleContext.rememberSheet(`${target.type}:${target.id}`, target.sheetVersion);
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  /** Применяет выбранные шаги насыщения к отложенному касту. */
  async resolveSpellCast(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      castId: string;
      saturationSteps: number;
      burstTargets?: { type: 'character' | 'npc'; id: number; distanceIpari: number }[];
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellCastResult> {
    const result = await this.requireData<GamePhpSpellCastResult>(
      'game.runAction',
      {
        gameId: body.gameId,
        battleId: body.battleId,
        idempotencyKey: body.idempotencyKey,
        expectedVersion: body.expectedVersion,
        action: {
          phase: 'resolve',
          kind: 'spell',
          context: {
            castId: body.castId,
            saturationSteps: body.saturationSteps,
            ...(body.burstTargets ? { burstTargets: body.burstTargets } : {}),
          },
        },
      },
      signal,
    );
    if (body.battleId > 0 && typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }
    gamePhpBattleContext.rememberPendingSpellCast(null);
    gamePhpBattleContext.rememberSheet(`${result.caster.type}:${result.caster.id}`, result.caster.sheetVersion);
    if (result.target) {
      gamePhpBattleContext.rememberSheet(`${result.target.type}:${result.target.id}`, result.target.sheetVersion);
    }
    for (const target of result.targets ?? []) {
      gamePhpBattleContext.rememberSheet(`${target.type}:${target.id}`, target.sheetVersion);
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  /** Прыжок цепи к следующей цели. */
  async chainSpellHop(
    body: {
      gameId: number;
      battleId: number;
      expectedVersion: number;
      castId: string;
      target: { type: 'character' | 'npc'; id: number; distance: GamePhpSpellChainDistance };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellChainResult> {
    const result = await this.requireData<GamePhpSpellChainResult>(
      'game.runAction',
      {
        gameId: body.gameId,
        battleId: body.battleId,
        idempotencyKey: createRandomId(),
        expectedVersion: body.expectedVersion,
        action: {
          phase: 'chain',
          kind: 'spell',
          context: { castId: body.castId, chainTarget: body.target },
        },
      },
      signal,
    );
    this.rememberChainResult(result);

    return result;
  }

  /** Останавливает цепь без следующей цели. */
  async stopSpellChain(
    body: {
      gameId: number;
      battleId: number;
      expectedVersion: number;
      castId: string;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellChainResult> {
    const result = await this.requireData<GamePhpSpellChainResult>(
      'game.runAction',
      {
        gameId: body.gameId,
        battleId: body.battleId,
        idempotencyKey: createRandomId(),
        expectedVersion: body.expectedVersion,
        action: {
          phase: 'chainStop',
          kind: 'spell',
          context: { castId: body.castId },
        },
      },
      signal,
    );
    this.rememberChainResult(result);

    return result;
  }

  /** Прерывает отложенный каст без трат. */
  async abortSpellCast(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      castId: string;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpRunActionResult> {
    const result = await this.requireData<GamePhpRunActionResult>(
      'game.runAction',
      {
        gameId: body.gameId,
        battleId: body.battleId,
        idempotencyKey: body.idempotencyKey,
        expectedVersion: body.expectedVersion,
        action: {
          phase: 'abort',
          kind: 'spell',
          context: { castId: body.castId },
        },
      },
      signal,
    );
    if (body.battleId > 0 && typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }
    gamePhpBattleContext.rememberPendingSpellCast(null);
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  /** Решение окна удара: выбор фактической цели после провала прикрытий. */
  async resolveStrikeWindow(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      window:
        | { row?: string; actualTarget: string }
        | { actor: { type: string; id: number }; check: string; characteristic: string }
        | { actor: { type: string; id: number }; decision: 'keep' | 'refuse' };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpRunActionResult> {
    const result = await this.requireData<GamePhpRunActionResult>('game.resolveStrikeWindow', body, signal);
    if (body.battleId > 0) gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    for (const row of result.strikes ?? []) {
      if (typeof row.sheetVersion === 'number') {
        gamePhpBattleContext.rememberSheet(`${row.target.type}:${row.target.id}`, row.sheetVersion);
      }
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  async manualSheet(body: GameManualSheetRequest, signal?: AbortSignal): Promise<GameManualSheetResult> {
    const result = await this.requireData<GameManualSheetResult>('game.manualSheet', body, signal);
    this.battleSheetsCache.invalidate(body.gameId);

    return result;
  }

  async endTurn(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult> {
    return this.turnCommand('game.endTurn', body, signal);
  }

  async continueAction(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult> {
    return this.turnCommand('game.continueAction', body, signal);
  }

  async abortAction(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult> {
    return this.turnCommand('game.abortAction', body, signal);
  }

  async abortProcess(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
      mode: 'normal' | 'emergency';
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult> {
    return this.turnCommand('game.abortProcess', body, signal);
  }

  async cancelConcomitant(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      actor: { type: 'character' | 'npc'; id: number };
      actionCode: string;
    },
    signal?: AbortSignal,
  ): Promise<{ battleId: number; version: number; cancelled: boolean }> {
    const result = await this.requireData<{ battleId: number; version: number; cancelled: boolean }>(
      'game.cancelConcomitant',
      body,
      signal,
    );
    if (typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  private async turnCommand(
    action: string,
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult> {
    const result = await this.requireData<GamePhpTurnResult>(action, body, signal);
    gamePhpBattleContext.rememberBattle(body.battleId, result.version);
    gamePhpBattleContext.rememberDebt(false, result.version);
    if (result.chain && typeof result.castId === 'string') {
      gamePhpBattleContext.rememberPendingChain({
        chain: result.chain,
        castId: result.castId,
        version: typeof result.version === 'number' ? result.version : gamePhpBattleContext.battleVersion,
      });
    }
    const scale = gamePhpBattleContext.getScale();
    if (scale !== null && typeof result.activeIndex === 'number') {
      gamePhpBattleContext.rememberScale({
        ...scale,
        activeIndex: result.activeIndex,
        round: typeof result.round === 'number' ? result.round : scale.round,
      });
    }
    if (result.pendingActionEffects) {
      gamePhpBattleContext.rememberPending(result.pendingActionEffects);
    }
    this.battleSheetsCache.invalidate(body.gameId, body.battleId);

    return result;
  }

  private phpSessionTransition(
    command: GameLifecycleCommand,
    status: 'created' | 'already_active',
    type: 'session_created' | 'session_already_active',
  ): GameLifecycleResult {
    return {
      kind: 'transition',
      commandId: command.commandId,
      status,
      snapshot: {
        gameId: command.gameId,
        session: {
          gameId: command.gameId,
          sessionId: 'php',
          status: 'active',
          sessionStateVersion: 1,
          participantEntityKeys: [],
          activeBattleId: null,
          sessionMarkers: {},
          startedAt: '',
          updatedAt: '',
        },
        battle: null,
      },
      transition: {
        type,
        sessionId: 'php',
        battleId: null,
        endedBattleId: null,
        cleanup: null,
      },
    };
  }

  private async detailWithMembers(detail: GameDetail, signal?: AbortSignal): Promise<GameDetail> {
    detail.members = await this.readMemberList(detail.game.id, signal);

    return detail;
  }

  private async readMemberList(gameId: number, signal?: AbortSignal): Promise<GameMember[]> {
    try {
      const rows = await this.requireData<unknown>('game.getMemberList', { gameId }, signal);

      return gamePhpCardService.membersOf(rows);
    } catch (error) {
      if (error instanceof GameApiError && error.code === 'GAME_NOT_FOUND') return [];

      throw error;
    }
  }

  /** Локальный отказ без HTTP: PHP ещё не регистрирует этот action. */
  private throwPhpUnsupported(): never {
    throw new GameApiError('GAME_PHP_UNSUPPORTED', 'Действие пока не реализовано на PHP');
  }

  private emptyCurrentSpeed(): CurrentSpeed {
    return {
      horizontal: { stepsPerActionPoint: 0, direction: null },
      vertical: { stepsPerActionPoint: 0, direction: null },
    };
  }

  private async requireData<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const res = await this.engine.runAction<T>(action, payload, signal);
    if (res.error) throw GameApiError.fromActionError(res.error);
    if (!res.success || res.data === null) {
      throw new GameApiError('GAME_EMPTY_RESPONSE', `${action} failed`);
    }

    return res.data;
  }

  private invitationOfPhp(row: unknown): GameInvitation {
    const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};
    const status = record.status;
    const invitationStatus =
      status === 'sent' || status === 'viewed' || status === 'accepted' || status === 'declined' ? status : 'sent';

    return {
      id: Number(record.id),
      gameId: Number(record.gameId),
      inviterId: Number(record.inviterId),
      inviterName: typeof record.inviterName === 'string' ? record.inviterName : '',
      inviteeId: Number(record.inviteeId),
      inviteeName: typeof record.inviteeName === 'string' ? record.inviteeName : '',
      status: invitationStatus,
      createdAt: typeof record.createdAt === 'string' ? record.createdAt : '',
    };
  }

  /** Папка NPC из ответа game.getNpcFolders. */
  private npcFolderOf(row: unknown): GameNpcFolder {
    const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

    return {
      code: typeof record.code === 'string' ? record.code : '',
      name: typeof record.name === 'string' ? record.name : '',
      description: typeof record.description === 'string' ? record.description : '',
      parentCode: typeof record.parentCode === 'string' ? record.parentCode : '',
      sortOrder: typeof record.sortOrder === 'number' ? record.sortOrder : 0,
      icon: typeof record.icon === 'string' ? record.icon : '',
      ...(typeof record.count === 'number' ? { count: record.count } : {}),
    };
  }

  /** Строка списка NPC: id, имя, CAS и теги с цветами. */
  private npcListItemOf(row: unknown): GameNpcListItem {
    const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};

    return {
      id: Number(record.id),
      name: typeof record.name === 'string' ? record.name : '',
      actualVersion: Number(record.actualVersion ?? 0),
      tags: this.npcTagsOf(record.tags),
      rulesRevision: typeof record.rulesRevision === 'number' ? record.rulesRevision : null,
      spaceCode: typeof record.spaceCode === 'string' ? record.spaceCode : null,
      batchId: typeof record.batchId === 'number' ? record.batchId : null,
      creatureId: typeof record.creatureId === 'number' ? record.creatureId : null,
      folderCode: typeof record.folderCode === 'string' ? record.folderCode : '',
      sortOrder: typeof record.sortOrder === 'number' ? record.sortOrder : 0,
      dead: record.dead === true,
    };
  }

  /** Разбор массива тегов `{code, label, color}` с отбрасыванием некорректных записей. */
  private npcTagsOf(raw: unknown): GameNpcTag[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((entry): GameNpcTag[] => {
      if (entry === null || typeof entry !== 'object') return [];
      const record = entry as Record<string, unknown>;
      if (
        typeof record.code !== 'string' ||
        record.code === '' ||
        typeof record.label !== 'string' ||
        typeof record.color !== 'string'
      ) {
        return [];
      }

      return [{ code: record.code, label: record.label, color: record.color }];
    });
  }

  /** Итог батча массового перевода: явное приведение полей ответа. */
  private npcMassTranslateBatchOf(raw: unknown): NpcMassTranslateBatch {
    const record = raw && typeof raw === 'object' ? (raw as Record<string, unknown>) : {};
    const intOf = (key: 'processed' | 'translated' | 'unchanged' | 'changed' | 'total' | 'nextCursorNpcId'): number => {
      const value = record[key];

      return typeof value === 'number' ? value : 0;
    };

    return {
      processed: intOf('processed'),
      translated: intOf('translated'),
      unchanged: intOf('unchanged'),
      changed: intOf('changed'),
      total: intOf('total'),
      nextCursorNpcId: intOf('nextCursorNpcId'),
      done: record.done === true,
      skipped: this.npcMassTranslateSkipsOf(record.skipped),
    };
  }

  /** Пропущенные НПС с причиной: явное приведение полей ответа. */
  private npcMassTranslateSkipsOf(raw: unknown): NpcMassTranslateSkip[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row): NpcMassTranslateSkip[] => {
      if (!row || typeof row !== 'object') return [];
      const record = row as Record<string, unknown>;

      return [
        {
          npcId: typeof record.npcId === 'number' ? record.npcId : 0,
          name: typeof record.name === 'string' ? record.name : '',
          reason: typeof record.reason === 'string' ? record.reason : '',
          details: Array.isArray(record.details)
            ? record.details.filter((detail): detail is string => typeof detail === 'string')
            : [],
        },
      ];
    });
  }

  /** Предпросмотр перевода НПС: явное приведение полей ответа. */
  private npcTranslationPreviewOf(raw: unknown): NpcTranslationPreview {
    const record = raw && typeof raw === 'object' ? (raw as Record<string, unknown>) : {};

    return {
      kind: typeof record.kind === 'string' ? record.kind : 'ok',
      problems: Array.isArray(record.problems)
        ? record.problems.flatMap((problem) => {
            if (!problem || typeof problem !== 'object') return [];
            const row = problem as Record<string, unknown>;

            return [{ message: typeof row.message === 'string' ? row.message : undefined }];
          })
        : [],
      changes: Array.isArray(record.changes)
        ? record.changes.filter((change): change is string => typeof change === 'string')
        : [],
      before: this.npcTranslationDocumentOf(record.before),
      after: this.npcTranslationDocumentOf(record.after),
    };
  }

  /** Документ листа из предпросмотра; некорректные записи отбрасываются. */
  private npcTranslationDocumentOf(raw: unknown): NpcTranslationDocument | null {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return null;
    const record = raw as Record<string, unknown>;
    const partOf = (value: unknown): Record<string, unknown> =>
      value && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, unknown>) : {};

    return { choices: partOf(record.choices), sheet: partOf(record.sheet) };
  }

  /**
   * Карточка NPC: оболочка игры + тот же PHP-лист, что у персонажа (`choices`/`sheet`).
   */
  private npcOfPhp(row: unknown): GameNpc {
    const record = row && typeof row === 'object' ? (row as Record<string, unknown>) : {};
    const version = characterHttpViewService.versionFromStored(record.version);
    const status = record.status === 'proposed' ? 'proposed' : 'active';

    return {
      id: typeof record.npcId === 'number' ? record.npcId : Number(record.id),
      gameId: Number(record.gameId),
      name: typeof record.name === 'string' ? record.name : (version?.name ?? ''),
      shortDescription: version?.shortDescription ?? null,
      fullDescription: version?.fullDescription ?? null,
      tags: this.npcTagsOf(record.tags),
      version,
      actualVersion: typeof record.actualVersion === 'number' ? record.actualVersion : 1,
      status,
      proposedBy: this.npcProposedByOf(record.proposedBy),
      visibility: this.npcVisibilityOf(record.visibility),
      updatedAt: typeof record.updatedAt === 'string' ? record.updatedAt : '',
      folderCode: typeof record.folderCode === 'string' ? record.folderCode : '',
      sortOrder: typeof record.sortOrder === 'number' ? record.sortOrder : 0,
    };
  }

  private npcProposedByOf(raw: unknown): GameNpc['proposedBy'] {
    if (raw === null || typeof raw !== 'object') return null;
    const record = raw as Record<string, unknown>;
    const userId = typeof record.userId === 'number' ? record.userId : 0;
    if (userId <= 0) return null;

    return { userId, userName: typeof record.userName === 'string' ? record.userName : '' };
  }

  private npcVisibilityOf(raw: unknown): SheetVisibility {
    if (Array.isArray(raw)) return raw as SheetVisibility;
    const record = raw && typeof raw === 'object' ? (raw as Record<string, unknown>) : {};
    const allowed = new Set<string>(SHEET_VISIBLE_SECTIONS);
    const sections = Array.isArray(record.sections)
      ? record.sections.filter(
          (section): section is SheetSection => typeof section === 'string' && allowed.has(section),
        )
      : [...SHEET_VISIBLE_SECTIONS];
    if (record.scope === 'gm') return [{ audience: 'gm', sections }];
    if (record.scope === 'users') {
      const userIds = Array.isArray(record.userIds)
        ? record.userIds.filter((id): id is number => typeof id === 'number')
        : [];

      return [{ audience: userIds, sections }];
    }

    return [{ audience: 'all', sections }];
  }

  private phpNpcVisibilityOf(visibility: SheetVisibility): {
    scope: string;
    userIds: number[];
    sections: string[];
  } {
    const allowed = new Set(['characteristics', 'abilities', 'inventory', 'resources']);
    const rule = visibility[0];
    const sections = (rule?.sections ?? []).filter((section) => allowed.has(section));
    if (!rule || rule.audience === 'all') return { scope: 'all', userIds: [], sections };
    if (rule.audience === 'gm') return { scope: 'gm', userIds: [], sections };

    return { scope: 'users', userIds: rule.audience, sections };
  }

  private membershipOfPhp(row: Record<string, unknown>): GameCharacterMembership {
    const status = row.status === 'submitted' || row.status === 'left' ? row.status : 'active';
    const review = row.reviewState === 'changes_pending' || row.reviewState === 'returned' ? row.reviewState : 'clean';

    return {
      gameId: Number(row.gameId),
      characterId: Number(row.characterId),
      characterName: typeof row.characterName === 'string' ? row.characterName : '',
      characterOwnerId: Number(row.characterOwnerId),
      characterOwnerName: '',
      role: 'player',
      membershipStatus: status,
      canStartSession: row.canStartSession === true,
      isActiveSessionParticipant: row.isActiveSessionParticipant === true,
      approvedCharacterVersion: characterHttpViewService.versionFromStored(row.approvedCharacterVersion),
      reviewState: review,
      membershipRevision: Number(row.membershipRevision ?? 0),
      dead: row.dead === true,
      returnedAt: row.returnedAt == null ? null : String(row.returnedAt),
      returnReason: typeof row.returnReason === 'string' ? row.returnReason : null,
      returnMessageId: typeof row.returnMessageId === 'number' ? row.returnMessageId : null,
      overlay: null,
      visibility: Array.isArray(row.sectionVisibility) ? row.sectionVisibility : [],
      osBonus: Number(row.osBonus ?? 0),
      orBonus: Number(row.orBonus ?? 0),
      olBonus: Number(row.olBonus ?? 0),
      updatedAt: '',
    };
  }

  private rememberPhpBattle(gameId: number, row: unknown): void {
    if (row === null || typeof row !== 'object') return;
    const battle = (row as Record<string, unknown>).battle;
    if (battle === null || typeof battle !== 'object') {
      gamePhpBattleContext.clear();

      return;
    }
    const record = battle as Record<string, unknown>;
    const battleId = record.battleId;
    const version = record.version;
    if (typeof battleId !== 'number' || typeof version !== 'number') return;
    const sceneId = typeof record.sceneId === 'number' ? record.sceneId : null;
    gamePhpBattleContext.rememberBattle(battleId, version, sceneId);
    const order = Array.isArray(record.order) ? (record.order as GameInitiativeOrderEntry[]) : [];
    if (order.length > 0) {
      gamePhpBattleContext.rememberOrder(order);
      const activeIndex = typeof record.activeIndex === 'number' ? record.activeIndex : 0;
      const round = typeof record.round === 'number' && record.round > 0 ? record.round : 1;
      gamePhpBattleContext.rememberScale(this.scaleOf(gameId, order, activeIndex, round));
    }
    gamePhpBattleContext.rememberOpenStrike(this.openStrikeOf(record.openStrike), version);
    gamePhpBattleContext.rememberPending(this.pendingOf(record.pendingActionEffects));
    gamePhpBattleContext.rememberPendingSpellCast(this.pendingSpellCastOf(record.pendingSpellCast));
    gamePhpBattleContext.rememberBattleMarks(this.battleMarksOf(record.marks));
  }

  private battleMarksOf(value: unknown): GamePhpBattleMark[] {
    if (!Array.isArray(value)) return [];
    const marks: GamePhpBattleMark[] = [];
    for (const entry of value) {
      if (entry === null || typeof entry !== 'object' || Array.isArray(entry)) continue;
      const row = entry as Record<string, unknown>;
      const subject = this.actorOf(row.subject);
      const scope = row.scope;
      const against =
        scope !== null && typeof scope === 'object' && !Array.isArray(scope)
          ? this.actorOf((scope as Record<string, unknown>).defense_against)
          : null;
      if (subject === null || against === null) continue;
      if (typeof row.kind !== 'string' || typeof row.source_code !== 'string') continue;
      const valueRow = row.value;
      if (typeof valueRow !== 'number') continue;
      marks.push({
        subject,
        kind: row.kind,
        value: valueRow,
        source_code: row.source_code,
        source_label: typeof row.source_label === 'string' ? row.source_label : null,
        source_rule_code: typeof row.source_rule_code === 'string' ? row.source_rule_code : null,
        scope: { defense_against: against },
        consumes: typeof row.consumes === 'string' ? row.consumes : 'first_defense',
        expires: { kind: 'turn', of: against },
      });
    }

    return marks;
  }

  private actorOf(value: unknown): { type: string; id: number } | null {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;
    const row = value as Record<string, unknown>;
    const id = this.intField(row.id);
    if (typeof row.type !== 'string' || id === null) return null;

    return { type: row.type, id };
  }

  private pendingOf(value: unknown): Record<string, PendingActionEffect[]> {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return {};
    const pending: Record<string, PendingActionEffect[]> = {};
    for (const [key, rows] of Object.entries(value)) {
      if (!Array.isArray(rows)) continue;
      const effects: PendingActionEffect[] = [];
      for (const row of rows) {
        if (row === null || typeof row !== 'object') continue;
        const entry = row as Record<string, unknown>;
        const effect = entry.effect;
        if (typeof entry.sourceRuleCode !== 'string' || effect === null || typeof effect !== 'object') continue;
        effects.push({ sourceRuleCode: entry.sourceRuleCode, effect: effect as PendingActionEffect['effect'] });
      }
      if (effects.length > 0) pending[key] = effects;
    }

    return pending;
  }

  private pendingSpellCastOf(value: unknown): GamePhpPendingSpellCast | null {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;
    const row = value as Record<string, unknown>;
    if (typeof row.castId !== 'string' || row.castId === '') return null;
    if (typeof row.spellCode !== 'string' || typeof row.pathCode !== 'string') return null;
    if (typeof row.touch !== 'boolean') return null;
    if (row.actor === null || typeof row.actor !== 'object' || Array.isArray(row.actor)) return null;
    if (row.phase === 'chain') return null;

    return value as GamePhpPendingSpellCast;
  }

  private rememberChainResult(result: GamePhpSpellChainResult): void {
    if (result.battleId > 0 && typeof result.version === 'number') {
      gamePhpBattleContext.rememberBattle(result.battleId, result.version);
    }
    const hop = result.hop;
    if (hop) {
      gamePhpBattleContext.rememberSheet(`${hop.target.type}:${hop.target.id}`, hop.sheetVersion);
    }
    this.battleSheetsCache.invalidate(undefined, result.battleId);
  }

  private openStrikeOf(value: unknown): GamePhpOpenStrike | null {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;
    const row = value as Record<string, unknown>;
    const strikeId = this.intField(row.strikeId);
    const attackerId = this.intField(row.attackerId);
    const defenderId = this.intField(row.defenderId);
    const itemInventoryId = this.intField(row.itemInventoryId);
    const profileIndex = this.intField(row.profileIndex);
    const conditions =
      row.conditions !== null && typeof row.conditions === 'object' && !Array.isArray(row.conditions)
        ? (row.conditions as GamePhpStrikeConditions)
        : undefined;
    if (typeof row.attackerKind !== 'string' || attackerId === null) return null;
    if (typeof row.defenderKind !== 'string' || defenderId === null) return null;
    if (typeof row.actionRuleCode !== 'string' || typeof row.itemRuleCode !== 'string') return null;
    if (itemInventoryId === null || typeof row.profileType !== 'string' || profileIndex === null) return null;
    const supporters = this.openStrikeSupportersOf(row.supporters);
    const coverers = this.openStrikeCoverersOf(row.coverers);
    const awaiting = this.openStrikeAwaitingOf(row.awaiting);
    const maneuver = this.openStrikeManeuverOf(row.maneuver);

    return {
      ...(strikeId !== null && strikeId > 0 ? { strikeId } : {}),
      attackerKind: row.attackerKind,
      attackerId,
      defenderKind: row.defenderKind,
      defenderId,
      actionRuleCode: row.actionRuleCode,
      itemInventoryId,
      itemRuleCode: row.itemRuleCode,
      profileType: row.profileType,
      profileIndex,
      ...(conditions ? { conditions } : {}),
      ...(supporters.length > 0 ? { supporters } : {}),
      ...(coverers.length > 0 ? { coverers } : {}),
      ...(awaiting.length > 0 ? { awaiting } : {}),
      ...(maneuver ? { maneuver } : {}),
    };
  }

  private openStrikeManeuverOf(value: unknown): GamePhpManeuver | null {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;
    const row = value as Record<string, unknown>;
    if (typeof row.ruleCode !== 'string' || typeof row.phase !== 'string') return null;
    const targets: Record<string, GamePhpManeuverTarget> = {};
    const rawTargets = row.targets;
    if (rawTargets !== null && typeof rawTargets === 'object' && !Array.isArray(rawTargets)) {
      for (const [key, target] of Object.entries(rawTargets as Record<string, unknown>)) {
        if (target === null || typeof target !== 'object' || Array.isArray(target)) continue;
        const targetRow = target as Record<string, unknown>;
        const actor = targetRow.actor;
        const check = targetRow.check;
        targets[key] = {
          actor:
            actor !== null && typeof actor === 'object' && !Array.isArray(actor)
              ? {
                  type: String((actor as Record<string, unknown>).type ?? ''),
                  id: this.intField((actor as Record<string, unknown>).id) ?? 0,
                }
              : null,
          check:
            check !== null && typeof check === 'object' && !Array.isArray(check)
              ? {
                  check: String((check as Record<string, unknown>).check ?? ''),
                  characteristic: String((check as Record<string, unknown>).characteristic ?? ''),
                }
              : null,
          roll:
            targetRow.roll !== null && typeof targetRow.roll === 'object' && !Array.isArray(targetRow.roll)
              ? (targetRow.roll as Record<string, unknown>)
              : null,
          won: typeof targetRow.won === 'boolean' ? targetRow.won : null,
          decision: targetRow.decision === 'keep' || targetRow.decision === 'refuse' ? targetRow.decision : null,
        };
      }
    }
    const attacker = row.attacker;

    return {
      ruleCode: row.ruleCode,
      phase: row.phase,
      ...(attacker !== null && typeof attacker === 'object' && !Array.isArray(attacker)
        ? {
            attacker: {
              type: String((attacker as Record<string, unknown>).type ?? ''),
              id: this.intField((attacker as Record<string, unknown>).id) ?? 0,
            },
          }
        : {}),
      targets,
    };
  }

  private openStrikeCoverersOf(value: unknown): GamePhpOpenStrikeCoverer[] {
    if (!Array.isArray(value)) return [];
    const coverers: GamePhpOpenStrikeCoverer[] = [];
    for (const entry of value) {
      if (entry === null || typeof entry !== 'object' || Array.isArray(entry)) continue;
      const row = entry as Record<string, unknown>;
      const actor = row.actor;
      if (actor === null || typeof actor !== 'object' || Array.isArray(actor)) continue;
      const actorRow = actor as Record<string, unknown>;
      const type = actorRow.type;
      const id = this.intField(actorRow.id);
      if ((type !== 'character' && type !== 'npc') || id === null) continue;
      if (typeof row.ruleCode !== 'string' || typeof row.reaction !== 'string') continue;
      coverers.push({
        actor: { type, id },
        ruleCode: row.ruleCode,
        reaction: row.reaction,
        ...(this.intField(row.blockItemInventoryId) !== null
          ? { blockItemInventoryId: this.intField(row.blockItemInventoryId) }
          : {}),
        ...(this.intField(row.blockItemProfileIndex) !== null
          ? { blockItemProfileIndex: this.intField(row.blockItemProfileIndex) }
          : {}),
        ...(typeof row.blockItemRuleCode === 'string' ? { blockItemRuleCode: row.blockItemRuleCode } : {}),
      });
    }

    return coverers;
  }

  private openStrikeAwaitingOf(value: unknown): GamePhpStrikeAwaiting[] {
    if (!Array.isArray(value)) return [];
    const awaiting: GamePhpStrikeAwaiting[] = [];
    for (const entry of value) {
      if (entry === null || typeof entry !== 'object' || Array.isArray(entry)) continue;
      const row = entry as Record<string, unknown>;
      const actor = row.actor;
      if (actor === null || typeof actor !== 'object' || Array.isArray(actor)) continue;
      const actorRow = actor as Record<string, unknown>;
      const type = actorRow.type;
      const id = this.intField(actorRow.id);
      if (typeof row.kind !== 'string' || typeof type !== 'string' || id === null) continue;
      const options: GamePhpStrikeAwaiting['options'] = [];
      for (const option of Array.isArray(row.options) ? row.options : []) {
        if (option === null || typeof option !== 'object' || Array.isArray(option)) continue;
        const optionRow = option as Record<string, unknown>;
        const optionActor = optionRow.actor;
        if (typeof optionRow.check === 'string' && typeof optionRow.characteristic === 'string') {
          options.push({ check: optionRow.check, characteristic: optionRow.characteristic });
          continue;
        }
        if (typeof optionRow.key === 'string' && (optionActor === null || typeof optionActor !== 'object')) {
          options.push({ key: optionRow.key });
          continue;
        }
        if (typeof optionRow.key !== 'string' || optionActor === null || typeof optionActor !== 'object') continue;
        const optionActorRow = optionActor as Record<string, unknown>;
        const optionType = optionActorRow.type;
        const optionId = this.intField(optionActorRow.id);
        if (typeof optionType !== 'string' || optionId === null) continue;
        options.push({ key: optionRow.key, actor: { type: optionType, id: optionId } });
      }
      awaiting.push({
        kind: row.kind,
        actor: { type, id },
        options,
        ...(typeof row.phase === 'string' ? { phase: row.phase } : {}),
        ...(row.roll !== null && typeof row.roll === 'object' && !Array.isArray(row.roll)
          ? { roll: row.roll as Record<string, unknown> }
          : {}),
        ...(typeof row.won === 'boolean' ? { won: row.won } : {}),
      });
    }

    return awaiting;
  }

  private openStrikeSupportersOf(value: unknown): GamePhpOpenStrikeSupporter[] {
    if (!Array.isArray(value)) return [];
    const supporters: GamePhpOpenStrikeSupporter[] = [];
    for (const entry of value) {
      if (entry === null || typeof entry !== 'object' || Array.isArray(entry)) continue;
      const row = entry as Record<string, unknown>;
      const actor = row.actor;
      if (actor === null || typeof actor !== 'object' || Array.isArray(actor)) continue;
      const actorRow = actor as Record<string, unknown>;
      const type = actorRow.type;
      const id = this.intField(actorRow.id);
      if ((type !== 'character' && type !== 'npc') || id === null) continue;
      if (typeof row.ruleCode !== 'string' || typeof row.side !== 'string') continue;
      const advantage = this.intField(row.advantage) ?? 0;
      const source = typeof row.source === 'string' ? row.source : 'circumstances';
      const weapon = row.weapon;
      supporters.push({
        actor: { type, id },
        ruleCode: row.ruleCode,
        side: row.side,
        advantage,
        source,
        ...(weapon !== null && typeof weapon === 'object' && !Array.isArray(weapon)
          ? { weapon: weapon as GamePhpOpenStrikeSupporter['weapon'] }
          : {}),
      });
    }

    return supporters;
  }

  private intField(value: unknown): number | null {
    if (typeof value === 'number' && Number.isInteger(value) && value >= 0) return value;
    if (typeof value === 'string' && value.trim() !== '') {
      const parsed = Number(value);

      return Number.isInteger(parsed) && parsed >= 0 ? parsed : null;
    }

    return null;
  }

  private scaleOf(
    gameId: number,
    order: GameInitiativeOrderEntry[],
    activeIndex: number,
    round: number,
    names?: ReadonlyMap<string, string>,
  ): GameInitiative {
    return {
      gameId,
      active: order.length > 0,
      participants: order.map((entry) => {
        const key = `${entry.type}:${entry.id}`;

        return {
          id: key,
          name: names?.get(key) ?? entry.name ?? key,
          kind: entry.type,
          entityId: entry.id,
        };
      }),
      activeIndex,
      round,
      updatedAt: '',
    };
  }
}
