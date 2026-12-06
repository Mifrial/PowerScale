import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';
import type { SpellUpgrade } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgrade';
import type { SpellUpgradeScope } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgradeScope';
import type { SpellUpgradeSteps } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgradeSteps';

/** Нормализованный пакет улучшения: обе формы читаются одинаково. */
export interface NormalizedSpellUpgrade {
  activation: 'cast' | 'passive';
  effects: SpellCastEffect[];
  scope: Required<Pick<SpellUpgradeScope, 'spell' | 'path' | 'keywords'>> & { code?: string };
  steps: SpellUpgradeSteps | null;
}

/** Приводит ревизии ≤ 115 и новый пакет к одной форме по правилам PHP-адаптера. */
export class SpellUpgradeNormalizer {
  normalize(upgrade: SpellUpgrade, parentAbilityCode: string | null): NormalizedSpellUpgrade {
    if (upgrade.effects !== undefined) {
      return this.packageOf(upgrade, parentAbilityCode);
    }

    return this.legacyOf(upgrade, parentAbilityCode);
  }

  /** Первый эффект типа. */
  effectOf(upgrade: NormalizedSpellUpgrade, type: SpellCastEffect['type']): SpellCastEffect | undefined {
    return upgrade.effects.find((effect) => effect.type === type);
  }

  /** Есть пошаговый эффект. */
  hasPerStep(upgrade: NormalizedSpellUpgrade): boolean {
    return upgrade.effects.some(
      (effect) =>
        effect.type === 'range' ||
        effect.type === 'resource_spend' ||
        (effect.type === 'resistance_penetration' && effect.per_step === true),
    );
  }

  private packageOf(upgrade: SpellUpgrade, parentAbilityCode: string | null): NormalizedSpellUpgrade {
    const fallbackSpell = parentAbilityCode ? 'parent' : 'any';
    const scope = upgrade.scope ?? {};

    return {
      activation: upgrade.activation === 'passive' ? 'passive' : 'cast',
      effects: upgrade.effects ?? [],
      scope: {
        spell: scope.spell ?? fallbackSpell,
        code: scope.code,
        path: scope.path ?? 'own',
        keywords: scope.keywords ?? [],
      },
      steps: upgrade.steps ?? null,
    };
  }

  private legacyOf(upgrade: SpellUpgrade, parentAbilityCode: string | null): NormalizedSpellUpgrade {
    const effects: SpellCastEffect[] = [];
    if (upgrade.action_point_delta) {
      effects.push({ type: 'action_points', value: upgrade.action_point_delta });
    }
    if (upgrade.check_advantage) {
      effects.push({
        type: 'check_advantage',
        value: upgrade.check_advantage,
        ...(upgrade.check_advantage_source ? { source: upgrade.check_advantage_source } : {}),
      });
    }
    if (upgrade.resistance_penetration_per_step !== undefined) {
      effects.push({
        type: 'resistance_penetration',
        value: upgrade.resistance_penetration_per_step,
        per_step: true,
      });
    }
    if (upgrade.range) {
      effects.push({
        type: 'range',
        power_per_step: upgrade.range.power_per_step,
        control_base: upgrade.range.control_base,
      });
    }
    if (upgrade.resource_spend) {
      effects.push({ type: 'resource_spend', ...upgrade.resource_spend });
    }
    if (upgrade.chain) {
      effects.push({ type: 'chain', ...upgrade.chain });
    }
    if (upgrade.charge_cap) {
      effects.push({ type: 'charge_cap', ...upgrade.charge_cap });
    }
    if (upgrade.state_permanence === true) {
      effects.push({ type: 'state_permanence' });
    }

    const passive = effects.length === 1 && effects[0].type === 'charge_cap';
    const anySpell = upgrade.any_spell === true;

    return {
      activation: passive ? 'passive' : 'cast',
      effects,
      scope: {
        spell: anySpell ? 'any' : parentAbilityCode ? 'parent' : 'any',
        path: anySpell || upgrade.any_path === true ? 'any' : 'own',
        keywords: upgrade.keyword_codes ?? [],
      },
      steps: upgrade.resistance_penetration_per_step !== undefined ? { required_power_per_step: 1 } : null,
    };
  }
}

export const spellUpgradeNormalizer = new SpellUpgradeNormalizer();
