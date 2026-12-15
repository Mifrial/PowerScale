import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { DiceRollResult } from '@/modules/Roleplay/Game/Dto/DiceRollResult';
import type { StateTickDamage } from '@/modules/Roleplay/Game/Dto/StateTickDamage';
import type { ApplyEndOfTurnDotsArgs } from '@/modules/Roleplay/Game/Dto/ApplyEndOfTurnDotsArgs';
import { ROLL_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ATTACHMENT_TYPE';
import {
  characterOverviewService,
  abilityCheckAdvantagesService,
  stateRuntimeEffectsService,
} from '@/modules/Roleplay/Character/init';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { checkResolutionService } from '@/modules/Roleplay/Rule/init';
import { checkRollService } from '@/modules/Roleplay/Game/Service/Instance/checkRollService';
import { damageTypeHooksService } from '@/modules/Roleplay/Game/Service/Instance/damageTypeHooksService';
import { exhaustionCheckService } from '@/modules/Roleplay/Game/Service/Instance/exhaustionCheckService';
import { injuryRollService } from '@/modules/Roleplay/Game/Service/Instance/injuryRollService';
import { stateTickMathService } from '@/modules/Roleplay/Game/Service/Instance/stateTickMathService';
import { formatDotTickMessage, buildDotTickAttachment } from '@/modules/Roleplay/Game/Utils/dotTickMessage';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import { damageTypeSpecService } from '@/modules/Roleplay/Rule/init';

/**
 * Конец хода: тики состояний, периодический урон и проверки прироста.
 *
 * Конвейер один: `StateTickMathService` гоняет `state_add`/`state_raise`/
 * `state_value_step`/`parameter_check`/`state_check` по рабочей копии, затем
 * `damage_over_time`; этот сервис проводит урон через боевой конвейер и
 * записывает итоговый лист.
 */
export class EndOfTurnDotsService {
  constructor(private readonly resolveGameApi: () => IGameApi) {}

  async applyEndOfTurnTicks(args: ApplyEndOfTurnDotsArgs): Promise<GameCombatOverlay | null> {
    const version = args.version;
    const rolls: DiceRollResult[] = [];
    const rng = args.rng ?? Math.random;
    const context = {
      characteristicValues: stateRuntimeEffectsService.effectiveCharacteristicValues(version, args.rules),
      abilityLevels: new Map(version.abilities.map((ability) => [ability.ruleCode, ability.level] as const)),
    };
    const plan = stateTickMathService.plan({
      version,
      rules: args.rules,
      context,
      resolveCheck: (checkCode, difficulty, fields) => {
        const label = args.rules.find((rule) => rule.code === checkCode && rule.type === 'check')?.name ?? checkCode;
        const characteristicCode =
          checkResolutionService.resolveCheckCharacteristicCode(checkCode, args.rules) ?? undefined;
        const query =
          characteristicCode === undefined
            ? ({ kind: 'check', code: checkCode } as const)
            : ({ kind: 'check', code: checkCode, characteristicCode } as const);
        const advantages = [
          ...stateRuntimeEffectsService.checkAdvantageModifiers(args.version, args.rules, query, fields),
          ...abilityCheckAdvantagesService.checkAdvantageModifiersFromAbilities(args.version, args.rules, query),
        ];
        const rolled = checkRollService.rollNamedCheck(
          checkRollService.poolSpec(label, checkCode, args.rules, args.targetKey, advantages),
          checkCode,
          { base: difficulty, size: 0 },
          rng,
          args.rules,
          args.mechanics,
        );
        rolls.push(rolled);

        return { rating: rolled.check?.rating ?? 0, success: rolled.check?.passed === true, label, difficulty };
      },
      applyDamage: (damage, working) => this.applyDotDamage(args, working, damage, rolls),
      maimSidecar: (strength, flags) => injuryRollService.maimSidecar(strength, flags, rng),
    });

    let overlay = args.overlay ?? null;
    await this.syncStates(args, version, plan.version);
    for (const rolled of rolls) {
      await this.sendRoll(args, rolled);
    }
    for (const increase of plan.increase) {
      if (!increase.checkCode) continue;
      const checked = await exhaustionCheckService.applyExhaustionCheck({
        version: plan.version,
        rng,
        rules: args.rules,
        mechanics: args.mechanics,
        gameId: args.gameId,
        targetKey: args.targetKey,
        targetName: args.targetName,
        chatId: args.chatId,
        speaker: args.speaker,
        change: 'increase',
        sendMessage: args.sendMessage,
        askTokenSpend: args.askTokenSpend,
        overlay,
      });
      if (checked.overlay) overlay = checked.overlay;
    }

    return overlay;
  }

  /** Урон DOT через боевой конвейер и запись остатка/истощения/хуков в копию. */
  private applyDotDamage(
    args: ApplyEndOfTurnDotsArgs,
    version: CharacterVersion,
    damage: StateTickDamage,
    rolls: DiceRollResult[],
  ): CharacterVersion {
    const overview = characterOverviewService.build(version, args.rules);
    const typeRule = args.rules.find((rule) => rule.code === damage.damageTypeCode && rule.type === 'damage_type');
    const hooks = damageTypeHooksService.resolveDamageTypeHooks(damage.damageTypeCode, args.rules, args.mechanics);
    const typeSpec = damageTypeSpecService.asDamageTypeSpec(typeRule);
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: damage.amount,
      sr: 1,
      damageTypeCode: damage.damageTypeCode,
      defense: overview.defense ?? null,
      endurance: overview.characteristics.length
        ? attackDamageService.enduranceValueOf(overview, args.rules)
        : { base: Math.max(1, args.endurance), size: 0 },
      accumulatedDamage: attackDamageService.accumulatedDamageOf(version.states, args.rules),
      hooks,
      defenseIgnored: typeSpec?.defense_ignored === true,
      maxSuccessRating: typeSpec?.max_success_rating ?? null,
    });
    if (args.chatId !== null) {
      void args.sendMessage(
        formatDotTickMessage(
          args.targetName,
          args.targetKey,
          damage.damageTypeCode,
          result.hpDamage,
          result.exhaustion,
          args.rules,
        ),
        [
          buildDotTickAttachment(
            damage.label,
            damage.amount,
            damage.damageTypeCode,
            result,
            args.rules,
            typeSpec?.defense_ignored === true,
          ),
        ],
        args.chatId,
        args.speaker,
      );
    }
    let next = this.writeAccumulatedDamage(version, result.remainingHpDamage, args.rules);
    const exhaustionCode = attackDamageService.exhaustionRule(args.rules)?.code;
    if (exhaustionCode) next = this.addNumeric(next, args.rules, exhaustionCode, result.exhaustion);
    for (const write of result.stateWrites) next = this.addNumeric(next, args.rules, write.stateCode, write.amount);
    void rolls;

    return next;
  }

  private writeAccumulatedDamage(
    version: CharacterVersion,
    amount: number,
    rules: ApplyEndOfTurnDotsArgs['rules'],
  ): CharacterVersion {
    const rule = attackDamageService.accumulatedDamageRule(rules);
    if (!rule) return version;
    const index = version.states.findIndex((state) => state.stateRuleCode === rule.code);
    const states = [...version.states];
    if (amount <= 0) {
      if (index < 0) return version;
      states.splice(index, 1);

      return { ...version, states };
    }
    const state: CharacterStateValue = { stateRuleCode: rule.code, dimensionalValue: { base: amount, size: 0 } };
    if (index >= 0) states[index] = state;
    else states.push(state);

    return { ...version, states };
  }

  private addNumeric(
    version: CharacterVersion,
    rules: ApplyEndOfTurnDotsArgs['rules'],
    code: string,
    amount: number,
  ): CharacterVersion {
    if (amount <= 0) return version;
    const rule = rules.find((candidate) => candidate.code === code && candidate.type === 'state');
    if (!rule) return version;
    const index = version.states.findIndex((state) => state.stateRuleCode === code);
    const states = [...version.states];
    if (index >= 0 && typeof states[index]?.value === 'number') {
      states[index] = { ...(states[index] as CharacterStateValue), value: (states[index]?.value ?? 0) + amount };

      return { ...version, states };
    }
    states.push({ stateRuleCode: code, value: amount });

    return { ...version, states };
  }

  private async syncStates(
    args: ApplyEndOfTurnDotsArgs,
    before: CharacterVersion,
    after: CharacterVersion,
  ): Promise<void> {
    const api = this.resolveGameApi();
    const storedBefore = before.states.filter((state) => state.runtime !== true);
    const storedAfter = after.states.filter((state) => state.runtime !== true);
    for (let index = storedBefore.length - 1; index >= 0; index -= 1) {
      await api.removeCombatState(args.gameId, args.targetKey, index);
    }
    for (const state of storedAfter) {
      await api.addCombatState(args.gameId, args.targetKey, state);
    }
  }

  private async sendRoll(args: ApplyEndOfTurnDotsArgs, rolled: DiceRollResult): Promise<void> {
    if (args.chatId === null) return;
    const sent = await args.sendMessage(
      '',
      [{ type: ROLL_ATTACHMENT_TYPE, payload: rolled }],
      args.chatId,
      args.speaker,
    );
    if (!sent) throw new Error('Не удалось отправить бросок тика');
  }
}
