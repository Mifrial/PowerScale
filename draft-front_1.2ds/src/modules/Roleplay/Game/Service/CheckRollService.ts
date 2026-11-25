import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { DiceRng } from '@/modules/Roleplay/Game/Dto/DiceRng';
import type { DiceRollResult } from '@/modules/Roleplay/Game/Dto/DiceRollResult';
import type { DiceRollSpec } from '@/modules/Roleplay/Game/Dto/DiceRollSpec';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { checkResolutionService } from '@/modules/Roleplay/Rule/init';
import { checkSuccessRatingService } from '@/modules/Roleplay/Rule/init';
import { HIT_MIN_SUCCESS_SIZE } from '@/modules/Roleplay/Rule/Constant/Check/HIT_MIN_SUCCESS_SIZE';
import { aggregateSourceDeltasService } from '@/modules/Roleplay/Rule/init';
import { rollEngine } from '@/modules/Roleplay/Game/Service/Roll/Instance/rollEngine';
import { rollPoolDefaults } from '@/modules/Roleplay/Game/Utils/initiativeRoll';
import { rollScoreAdjustService } from '@/modules/Roleplay/Game/Service/Instance/rollScoreAdjustService';
import type { RollMechanicContext } from '@/modules/Roleplay/Game/Dto/RollMechanicContext';
import type { CheckRollPool } from '@/modules/Roleplay/Rule/Dto/Check/CheckSpec';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';

import type { JointCheckRoll } from '@/modules/Roleplay/Game/Dto/JointCheckRoll';
export class CheckRollService {
  successesOf(result: DiceRollResult): DimensionalNumberValue {
    return DimensionalNumber.from({ base: result.totalSuccesses, size: result.spec.dieSize || 0 }).foldNegativeBase()
      .value;
  }

  /** Пул именованной проверки: база характеристики, преимущества вручную. */
  namedCheckSpec(
    label: string,
    value: DimensionalNumberValue,
    adv: number,
    rules: Rule[],
    actorKey?: CombatEntityKey,
  ): DiceRollSpec {
    const defaults = rollPoolDefaults(rules);

    return {
      diceCount: Math.max(1, value.base),
      dieFaces: defaults.dieFaces,
      efficiency: defaults.efficiency,
      advantages: aggregateSourceDeltasService.advantageEntries(adv),
      dieSize: value.size,
      poolSize: value.size,
      efficiencySize: 0,
      label,
      actorKey,
    };
  }

  /** Пул серверной проверки из карточки: `roll_pool` только без характеристики. */
  rollPoolOf(rules: Rule[], checkCode: string): CheckRollPool | null {
    const rule = rules.find((candidate) => candidate.code === checkCode && candidate.type === 'check');
    const spec = checkResolutionService.asCheckSpec(rule);
    if (!spec || spec.roll_pool == null) return null;
    if (spec.characteristic_code != null && spec.characteristic_code !== '') return null;

    return spec.roll_pool;
  }

  /** Спецификация броска по объявленному пулу; без пула — ошибка карточки. */
  poolSpec(
    label: string,
    checkCode: string,
    rules: Rule[],
    actorKey?: CombatEntityKey,
    advantages: number | readonly AdvantageModifier[] = 0,
  ): DiceRollSpec {
    const pool = this.rollPoolOf(rules, checkCode);
    if (!pool) throw new Error(`Проверка «${checkCode}» не объявляет пул`);
    const defaults = rollPoolDefaults(rules);
    const size = pool.size ?? 0;

    return {
      diceCount: Math.max(1, pool.dice_count),
      dieFaces: pool.die_faces ?? defaults.dieFaces,
      efficiency: defaults.efficiency,
      advantages:
        typeof advantages === 'number' ? aggregateSourceDeltasService.advantageEntries(advantages) : [...advantages],
      dieSize: size,
      poolSize: size,
      efficiencySize: 0,
      label,
      actorKey,
    };
  }

  /** Навесить слой проверки (РУ) на уже посчитанный бросок. */
  withCheckOutcome(
    result: DiceRollResult,
    checkCode: string,
    difficulty: DimensionalNumberValue,
    checkName: string | undefined,
    rules: Rule[],
  ): DiceRollResult {
    const hitCheckCode = checkResolutionService.firstCheckCode(rules, 'hit_check');
    const minSize = hitCheckCode !== '' && checkCode === hitCheckCode ? HIT_MIN_SUCCESS_SIZE : undefined;
    const outcome = checkSuccessRatingService.checkSuccessRating(this.successesOf(result), difficulty, {
      minSize,
    });

    return {
      ...result,
      check: {
        check_code: checkCode,
        ...(checkName ? { check_name: checkName } : {}),
        difficulty,
        passed: outcome.passed,
        rating: outcome.rating,
        ...(minSize !== undefined ? { min_success_size: minSize } : {}),
      },
    };
  }

  /** Именованная проверка: механики с карточки check, сложность задана. */
  rollNamedCheck(
    spec: DiceRollSpec,
    checkCode: string,
    difficulty: DimensionalNumberValue,
    rng: DiceRng,
    rules: Rule[],
    mechanics: Mechanic[],
  ): DiceRollResult {
    const attachedRuleCodes = checkResolutionService.resolveCheckAttachedRuleCodes(checkCode, rules);
    const rolled = rollEngine.roll(spec, rng, rules, mechanics, attachedRuleCodes, []);
    const checkName = rules.find((rule) => rule.code === checkCode)?.name;

    return this.withCheckOutcome(rolled, checkCode, difficulty, checkName, rules);
  }

  applyScoreAdjust(result: DiceRollResult, oneDelta: number, faceDelta: number, rules: Rule[]): DiceRollResult {
    if (oneDelta === 0 && faceDelta === 0) return result;
    const context: RollMechanicContext = {
      diceCount: result.spec.diceCount,
      dieFaces: result.spec.dieFaces,
      efficiency: result.spec.efficiency,
      advantages: result.spec.advantages,
      poolSize: result.spec.diceCount,
      rolls: [...result.rolls],
      adjustedRolls: [...result.adjustedRolls],
      droppedRolls: [...result.droppedRolls],
      successes: [...result.successes],
      totalSuccesses: result.totalSuccesses,
      applied: [...(result.appliedMechanics ?? [])],
    };
    const changed = rollScoreAdjustService.apply(context, oneDelta, faceDelta, true);
    if (!changed) return result;
    context.totalSuccesses = context.successes.reduce((sum, value) => sum + value, 0);
    const next: DiceRollResult = {
      ...result,
      successes: context.successes,
      totalSuccesses: context.totalSuccesses,
      appliedMechanics: context.applied,
    };
    if (!result.check) return next;

    return this.withCheckOutcome(
      next,
      result.check.check_code,
      result.check.difficulty,
      result.check.check_name,
      rules,
    );
  }

  applyFaceRemap(
    result: DiceRollResult,
    pairs: readonly { from: number; to: number }[],
    rules: Rule[],
  ): DiceRollResult {
    if (pairs.length === 0) return result;
    const context: RollMechanicContext = {
      diceCount: result.spec.diceCount,
      dieFaces: result.spec.dieFaces,
      efficiency: result.spec.efficiency,
      advantages: result.spec.advantages,
      poolSize: result.spec.diceCount,
      rolls: [...result.rolls],
      adjustedRolls: [...result.adjustedRolls],
      droppedRolls: [...result.droppedRolls],
      successes: [...result.successes],
      totalSuccesses: result.totalSuccesses,
      applied: [...(result.appliedMechanics ?? [])],
    };
    const priorAdjustedRolls = [...result.adjustedRolls];
    const changed = rollScoreAdjustService.remap(context, pairs);
    if (!changed) return result;
    context.totalSuccesses = context.successes.reduce((sum, value) => sum + value, 0);
    const next: DiceRollResult = {
      ...result,
      adjustedRolls: context.adjustedRolls,
      successes: context.successes,
      totalSuccesses: context.totalSuccesses,
      appliedMechanics: context.applied,
      priorAdjustedRolls,
    };
    if (!result.check) return next;

    return this.withCheckOutcome(
      next,
      result.check.check_code,
      result.check.difficulty,
      result.check.check_name,
      rules,
    );
  }

  /**
   * Pairwise: чужой размерный итог = сложность стороны. Identity — один checkCode.
   */
  rollJointCheck(
    leftSpec: DiceRollSpec,
    rightSpec: DiceRollSpec,
    checkCode: string,
    rng: DiceRng,
    rules: Rule[],
    mechanics: Mechanic[],
  ): JointCheckRoll {
    const attachedRuleCodes = checkResolutionService.resolveCheckAttachedRuleCodes(checkCode, rules);
    const leftRolled = rollEngine.roll(leftSpec, rng, rules, mechanics, attachedRuleCodes, []);
    const rightRolled = rollEngine.roll(rightSpec, rng, rules, mechanics, attachedRuleCodes, []);

    const checkName = rules.find((rule) => rule.code === checkCode)?.name;

    return {
      left: this.withCheckOutcome(leftRolled, checkCode, this.successesOf(rightRolled), checkName, rules),
      right: this.withCheckOutcome(rightRolled, checkCode, this.successesOf(leftRolled), checkName, rules),
    };
  }
}
