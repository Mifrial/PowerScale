import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import type { CombatActionOption } from '@/modules/Roleplay/Game/Utils/combatActions';
import { asActionAbilitySpec, findRuleByRef } from '@/modules/Roleplay/Game/Utils/combatActions';

/** Опция действия по слоту долга: цена — весь объявленный объём, эффекты — из правила. */
export function committedActionOption(session: CommittedActionSession, rules: Rule[]): CombatActionOption {
  const rule = findRuleByRef(rules, session.actionRuleCode);
  if (!rule) throw new Error('Правило действия не найдено в текущей ревизии');
  const spec = asActionAbilitySpec(rule);

  return {
    ruleCode: rule.code,
    code: rule.code,
    name: rule.name,
    odCost: session.totalOd,
    effects: spec ? actionEffectService.effectsOf(rule) : [],
    operations: spec?.operations,
    isAttack: false,
  };
}
