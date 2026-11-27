import type { ChatSpeaker } from '@/modules/Messages/Chat/Dto/ChatSpeaker';
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameAuthoritativeCommandResult } from '@/modules/Roleplay/Game/Dto/GameAuthoritativeCommandResult';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import { MechanicBindingList } from '@/modules/Roleplay/Mechanic/Dto/MechanicBindingList';
import { mechanicEngine, registerMechanicHandler } from '@/modules/Roleplay/Mechanic/init';
import type { MovementStateMechanicContext } from '@/modules/Roleplay/Game/Dto/MovementStateMechanicContext';
import { MovementStateMechanic } from '@/modules/Roleplay/Game/Service/Handler/MovementStateMechanic';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { CombatActionOption } from '@/modules/Roleplay/Game/Utils/combatActions';
import type { ActionOperationRequest } from '@/modules/Roleplay/Game/Dto/ActionOperationRequest';
import type { ActionOperation } from '@/modules/Roleplay/Rule/Dto/Ability/ActionOperation';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';
import { ActionOperationResolutionService } from '@/modules/Roleplay/Game/Service/ActionOperationResolutionService';
import { MovementStateService } from '@/modules/Roleplay/Game/Service/MovementStateService';
import { postureStateService } from '@/modules/Roleplay/Game/Service/Instance/postureStateService';
import { characterOverviewService } from '@/modules/Roleplay/Character/init';
import { addFlagState, removeStatesByCodes } from '@/modules/Roleplay/Game/Utils/combatStateWrite';
import { movementContextService } from '@/modules/Roleplay/Character/init';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { lastStrikeService } from '@/modules/Roleplay/Game/Service/Instance/lastStrikeService';
import { strikeManeuverService } from '@/modules/Roleplay/Game/Service/Instance/strikeManeuverService';
import { defenseCounterService } from '@/modules/Roleplay/Game/Service/Instance/defenseCounterService';
import { formatAttackActionMessage } from '@/modules/Roleplay/Game/Utils/attackDamageMessage';

registerMechanicHandler(new MovementStateMechanic());

export class ActionExecutionService {
  constructor(
    private readonly resolveGameApi: () => IGameApi,
    private readonly operationResolutionService = new ActionOperationResolutionService(),
    private readonly movementStateService = new MovementStateService(),
  ) {}

  async execute(input: {
    gameId: number;
    entityKey: CombatEntityKey;
    version: CharacterVersion;
    rule: Rule;
    action: CombatActionOption;
    rules: Rule[];
    pendingEffects: PendingActionEffect[];
    actionPointCost: number;
    followUpTargetKey?: CombatEntityKey | null;
    attackerName: string;
    chatId: number | null;
    speaker: ChatSpeaker;
    sendChat: (
      content: string,
      attachments: ChatAttachment[],
      chatId: number,
      speaker: ChatSpeaker,
    ) => Promise<unknown>;
    operations?: ActionOperation[];
    operationRequests?: ActionOperationRequest[];
    currentMovementStep?: DimensionalNumberValue;
    characteristicValues?: ReadonlyMap<string, DimensionalNumberValue>;
    spatialResolver?: ISpatialResolver;
    mechanics?: Mechanic[];
    processRuleCode?: string | null;
    processStepName?: string | null;
  }): Promise<{
    commandResult: GameAuthoritativeCommandResult;
    effects: PendingActionEffect[];
    spent: number;
    resolution: ReturnType<ActionOperationResolutionService['resolve']>;
  }> {
    const overview = characterOverviewService.build(input.version, input.rules);
    const resource = attackDamageService.actionPointsResource(overview, input.rules);
    if (!resource) throw new Error('ОД не найдено');
    if (input.actionPointCost <= 0) throw new Error('Укажите количество ОД');
    if (input.actionPointCost > resource.current.base) throw new Error('Недостаточно ОД для действия');
    let preparedDefense: { targetKey: string; reaction: string } | null = null;
    if (actionEffectService.requiresPreviousAttack(input.rule) || strikeManeuverService.isManeuver(input.rule)) {
      const snapshot = lastStrikeService.snapshotOf(input.pendingEffects);
      const targetKey = input.followUpTargetKey ?? null;
      if (!lastStrikeService.canFollowUp(input.rule, snapshot, targetKey)) {
        throw new Error('Противодействовать защите можно только сразу после атаки по этой цели');
      }
      const reaction = lastStrikeService.reactionOf(snapshot, targetKey);
      if (!targetKey || !reaction) {
        throw new Error('Противодействовать защите можно только сразу после атаки по этой цели');
      }
      preparedDefense = { targetKey, reaction };
    }
    const movementStep = movementContextService.resolveMovementStep(
      input.version,
      input.rules,
      input.currentMovementStep,
    );
    new ActionOperationResolutionService().resolve(input.operations ?? [], input.operationRequests ?? [], {
      currentMovementStep: movementStep,
      characteristicValues: input.characteristicValues ?? new Map(),
      spentActionPoints: input.actionPointCost,
    });

    const resolved = actionEffectService.resolveForNextAction(input.pendingEffects, {
      isAttack: false,
      component: 'strike',
      baseCost: input.actionPointCost,
    });
    const nextResource = attackDamageService.spendActionPoints(resource.current, input.actionPointCost);
    let commandResult = await this.resolveGameApi().setCombatResource(
      input.gameId,
      input.entityKey,
      resource.ruleCode,
      nextResource,
    );
    const effects = [
      ...actionEffectService.consumeResource(resolved.remainingEffects, resource.ruleCode, input.actionPointCost),
      ...actionEffectService.effectsAfterAction(input.rule),
    ];
    const nextEffects = preparedDefense
      ? defenseCounterService.replaceOnPending(effects, preparedDefense, input.rule.code)
      : effects;
    await this.resolveGameApi().setCombatActionEffects(input.gameId, input.entityKey, nextEffects);
    const operationResolutionService = input.spatialResolver
      ? new ActionOperationResolutionService(undefined, input.spatialResolver)
      : this.operationResolutionService;
    const resolution = operationResolutionService.resolve(input.operations ?? [], input.operationRequests ?? [], {
      currentMovementStep: input.currentMovementStep ?? { base: 1, size: 0 },
      characteristicValues: input.characteristicValues ?? new Map(),
      spentActionPoints: input.actionPointCost,
    });
    let nextSpeed = this.movementStateService.fromResolution(resolution, movementStep);
    if (input.mechanics) {
      const mechanicContext: MovementStateMechanicContext = {
        resolution,
        currentMovementStep: movementStep,
        currentSpeed: nextSpeed,
        resolveCurrentSpeed: (resolved, step) =>
          this.movementStateService.fromResolution(
            resolved as ReturnType<ActionOperationResolutionService['resolve']>,
            step,
          ),
      };
      const bindings = MechanicBindingList.fromRules(input.rules);
      const activeMechanics = mechanicEngine.resolveActive(bindings, input.mechanics, {
        extraRuleCodes: ['movement-state'],
      });
      mechanicEngine.runEvent('action_resolved', mechanicContext, activeMechanics);
      nextSpeed = mechanicContext.currentSpeed as CurrentSpeed;
    }
    await this.resolveGameApi().setCurrentSpeed(input.gameId, input.entityKey, nextSpeed);
    commandResult = await this.applyPostureAndStability(input, commandResult);
    if (input.chatId !== null) {
      await input.sendChat(
        formatAttackActionMessage({
          attackerKey: input.entityKey,
          attackerName: input.attackerName,
          action: input.action,
          attackerAp: input.actionPointCost,
          rules: input.rules,
          processRuleCode: input.processRuleCode ?? null,
          processStepName: input.processStepName ?? null,
        }),
        [],
        input.chatId,
        input.speaker,
      );
    }

    return { commandResult, effects: nextEffects, spent: input.actionPointCost, resolution };
  }

  private async applyPostureAndStability(
    input: {
      gameId: number;
      entityKey: CombatEntityKey;
      version: CharacterVersion;
      rule: Rule;
      action: CombatActionOption;
      rules: Rule[];
      operations?: ActionOperation[];
    },
    commandResult: GameAuthoritativeCommandResult,
  ): Promise<GameAuthoritativeCommandResult> {
    const version = input.version;
    let nextCommandResult = commandResult;
    if (postureStateService.shouldToggleLying(input.operations ?? input.action.operations)) {
      const next = postureStateService.nextAfterStandUp(version, input.rules);
      const removed = await removeStatesByCodes(
        this.resolveGameApi(),
        input.gameId,
        input.entityKey,
        version,
        input.rules,
        next.removeCodes,
      );
      if (removed) {
        nextCommandResult = removed;
      }
      if (next.addCode) {
        const added = await addFlagState(
          this.resolveGameApi(),
          input.gameId,
          input.entityKey,
          input.rules,
          next.addCode,
        );
        if (added) {
          nextCommandResult = added;
        }
      }
    }
    const unstableCode = attackDamageService.unstableRule(input.rules)?.code;
    if (postureStateService.isRecoverStability(input.rule) && unstableCode) {
      const removed = await removeStatesByCodes(
        this.resolveGameApi(),
        input.gameId,
        input.entityKey,
        version,
        input.rules,
        [unstableCode],
      );
      if (removed) nextCommandResult = removed;
    }

    return nextCommandResult;
  }
}
