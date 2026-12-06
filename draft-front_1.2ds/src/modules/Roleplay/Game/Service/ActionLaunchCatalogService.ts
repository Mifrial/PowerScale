import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CombatActionOption } from '@/modules/Roleplay/Game/Utils/combatActions';
import {
  actionOdCost,
  turnResourceCode,
  actionUsesChosenCost,
  asActionAbilitySpec,
  asProcessAbilitySpec,
} from '@/modules/Roleplay/Game/Utils/combatActions';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { woundActionLaunchService } from '@/modules/Roleplay/Game/Service/Instance/woundActionLaunchService';
import { characterOverviewService } from '@/modules/Roleplay/Character/init';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Список действий диалога запуска: требования, владение и цена ОД. */
export class ActionLaunchCatalogService {
  listOptions(input: {
    rules: Rule[];
    currentSpeed: CurrentSpeed;
    actorVersion: CharacterVersion | null;
    woundOverlay: GameCombatOverlay | null;
    /** Проверяемая сцена: карточки движения идут с карты, а не из диалога. */
    hideMovement?: boolean;
  }): CombatActionOption[] {
    const overview = input.actorVersion ? characterOverviewService.build(input.actorVersion, input.rules) : null;
    const owned = new Set(overview?.abilities.map((ability) => ability.ruleCode) ?? []);

    return input.rules.flatMap((rule) => {
      const spec = asActionAbilitySpec(rule);
      const process = asProcessAbilitySpec(rule);
      const requirements =
        rule.spec && typeof rule.spec === 'object' && 'requirements' in rule.spec ? rule.spec.requirements : [];
      // 71 — «Рука»: безоружные удары идут своим путём, не через каталог действий.
      if (rule.keywordIds?.includes(71)) return [];
      if (!spec && !process) return [];
      if (input.hideMovement === true && this.isMovement(spec, process)) return [];
      if (spec && !this.requirementsSatisfied(spec.requirements, input.currentSpeed)) return [];
      if (process && !this.requirementsSatisfied(requirements, input.currentSpeed)) return [];
      if (
        !owned.has(rule.code) &&
        (!spec || !Object.values(spec.zones ?? {}).some((zone) => zone?.kind === 'automatic'))
      )
        return [];
      const odCost = woundActionLaunchService.isBandage(rule.code)
        ? woundActionLaunchService.bandageOd(input.actorVersion, input.woundOverlay)
        : spec
          ? actionOdCost(spec.action_components, 0, turnResourceCode(input.rules))
          : 0;
      const option: CombatActionOption = {
        ruleCode: rule.code,
        code: rule.code,
        name: rule.name,
        odCost,
        isVariableCost: spec ? actionUsesChosenCost(spec.action_components) : false,
        isConcomitant: spec?.concomitant === true,
        effects: spec ? actionEffectService.effectsOf(rule) : [],
        isAttack: false,
        isReaction: Boolean(spec?.reaction),
        isProcess: process !== null,
        process: process ?? undefined,
        operations: spec?.operations,
        combatAction: spec?.combat_action,
      };

      return [option];
    });
  }

  /** Карточка двигает или поворачивает фигуру: в проверяемой сцене её берут с карты. */
  private isMovement(
    spec: ReturnType<typeof asActionAbilitySpec>,
    process: ReturnType<typeof asProcessAbilitySpec>,
  ): boolean {
    if (spec?.operations?.some((operation) => operation.type === 'movement' || operation.type === 'turn') === true) {
      return true;
    }

    return (
      process?.steps.some((step) =>
        (step.operations ?? []).some((operation) => operation.type === 'movement' || operation.type === 'turn'),
      ) === true
    );
  }

  private requirementsSatisfied(
    entries: { level: number; requirements: Requirement[] }[],
    currentSpeed: CurrentSpeed,
  ): boolean {
    return entries.every((entry) =>
      entry.requirements.every((requirement) => {
        if (requirement.type === 'current_speed') {
          const component = currentSpeed[requirement.axis];

          return (
            component.direction === requirement.direction &&
            component.stepsPerActionPoint >= requirement.min_steps_per_action_point
          );
        }
        if (requirement.type === 'and')
          return this.requirementsSatisfied([{ level: 1, requirements: requirement.children }], currentSpeed);
        if (requirement.type === 'or')
          return requirement.children.some((child) =>
            this.requirementsSatisfied([{ level: 1, requirements: [child] }], currentSpeed),
          );

        return true;
      }),
    );
  }
}
