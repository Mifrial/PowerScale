import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import {
  HUMANOID_BODY_BASE,
  type BodyBaseSpec,
  type BodyPlanSpec,
} from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';

export const DEFAULT_BODY_PLAN = 'humanoid';
export const BODY_PLAN_DONOR_PREFIX = 'body-plan:';
/** Доноры прежних авто-черт: их строки принимает шаблон. */
export const BODY_PLAN_LEGACY_DONORS = ['natural-skin', 'humanoid-body'];

export interface BodyPlanPart {
  itemCode: string;
  quantity: number;
}

export interface BodyPlanResolution {
  planCode: string | null;
  donor: string | null;
  items: BodyPlanPart[];
  base: BodyBaseSpec;
}

/**
 * Шаблон тела расы: цепочка вид → раса, отклонения и готовые части тела.
 *
 * Отсутствие ключа `body_plan_code` — наследование, `null` — шаблон отключён.
 */
export class BodyPlanService {
  resolve(raceCode: string | null, rules: readonly Rule[]): BodyPlanResolution {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const chain = this.chain(raceCode, byCode);
    if (chain.length === 0) return this.empty();

    const planCode = this.planCode(chain);
    if (planCode === null) return this.empty();

    const plan = byCode.get(planCode);
    const planSpec = plan?.type === 'body_plan' ? (plan.spec as BodyPlanSpec | undefined) : undefined;
    const donor = this.donor(planCode);
    if (!planSpec) return { planCode, donor, items: [], base: HUMANOID_BODY_BASE };

    const quantities = new Map<string, number>();
    for (const item of planSpec.items ?? []) {
      if (item.quantity > 0) quantities.set(item.item_code, item.quantity);
    }

    for (const rule of [...chain].reverse()) {
      const spec = this.raceSpec(rule);
      for (const override of spec?.body_item_overrides ?? []) {
        if (!override.item_code) continue;
        if (override.quantity <= 0) {
          quantities.delete(override.item_code);
          continue;
        }
        quantities.set(override.item_code, override.quantity);
      }
    }

    const items: BodyPlanPart[] = [];
    for (const [itemCode, quantity] of quantities) {
      const rule = byCode.get(itemCode);
      const spec = rule?.type === 'item' ? (rule.spec as ItemSpec | undefined) : undefined;
      if (!spec?.innate) continue;
      items.push({ itemCode, quantity });
    }

    return { planCode, donor, items, base: planSpec.base ?? HUMANOID_BODY_BASE };
  }

  donor(planCode: string): string {
    return `${BODY_PLAN_DONOR_PREFIX}${planCode}`;
  }

  isBodyDonor(donor: string): boolean {
    return donor.startsWith(BODY_PLAN_DONOR_PREFIX) || BODY_PLAN_LEGACY_DONORS.includes(donor);
  }

  /** Все коды частей тела, которые может выдать любой шаблон или отклонение. */
  managedItemCodes(rules: readonly Rule[]): Set<string> {
    const codes = new Set<string>();
    for (const rule of rules) {
      if (rule.type === 'body_plan') {
        const spec = rule.spec as BodyPlanSpec | undefined;
        for (const item of spec?.items ?? []) {
          if (item.item_code) codes.add(item.item_code);
        }
        continue;
      }
      if (rule.type !== 'race' && rule.type !== 'species') continue;
      const spec = this.raceSpec(rule);
      for (const override of spec?.body_item_overrides ?? []) {
        if (override.item_code) codes.add(override.item_code);
      }
    }

    return codes;
  }

  private empty(): BodyPlanResolution {
    return { planCode: null, donor: null, items: [], base: HUMANOID_BODY_BASE };
  }

  private planCode(chain: readonly Rule[]): string | null {
    for (const rule of chain) {
      const spec = this.raceSpec(rule);
      if (!spec || !('body_plan_code' in spec)) continue;

      return spec.body_plan_code ?? null;
    }

    return DEFAULT_BODY_PLAN;
  }

  private chain(raceCode: string | null, byCode: Map<string, Rule>): Rule[] {
    if (!raceCode) return [];
    const chain: Rule[] = [];
    const seen = new Set<string>();
    let code: string | null = raceCode;
    while (code && !seen.has(code)) {
      seen.add(code);
      const rule = byCode.get(code);
      if (!rule || (rule.type !== 'race' && rule.type !== 'species')) break;
      chain.push(rule);
      const spec = this.raceSpec(rule);
      code = spec?.parent_race_code ?? null;
    }

    return chain;
  }

  private raceSpec(rule: Rule): RaceSpec | SpeciesSpec | null {
    if (rule.type !== 'race' && rule.type !== 'species') return null;

    return (rule.spec as RaceSpec | SpeciesSpec | undefined) ?? null;
  }
}

export const bodyPlanService = new BodyPlanService();
