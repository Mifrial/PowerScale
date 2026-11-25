import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CheckAdvantageQuery } from '@/modules/Roleplay/Character/Dto/CheckAdvantageQuery';
import { itemModifierService, aggregateSourceDeltasService } from '@/modules/Roleplay/Rule/init';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';

export class ItemCheckAdvantagesService {
  constructor(
    private readonly itemModifiers = itemModifierService,
    private readonly aggregate = aggregateSourceDeltasService,
  ) {}
  /** Помехи экипированных предметов на проверку: источник — предмет, не производные характеристик. */
  checkAdvantageModifiersFromItems(
    version: Pick<CharacterVersion, 'inventory'> | null | undefined,
    rules: Rule[],
    query?: CheckAdvantageQuery,
    keywords: readonly Keyword[] = [],
  ): AdvantageModifier[] {
    if (!version) return [];
    const entries: AdvantageModifier[] = [];
    for (const item of version.inventory) {
      if (!item.equipped || item.ruleCode === null) continue;
      const rule = rules.find((entry) => entry.code === item.ruleCode);
      if (!rule || rule.type !== 'item') continue;
      const modifiers = (item.modifierRuleCodes ?? [])
        .map((id) => rules.find((entry) => entry.code === id))
        .filter((entry): entry is Rule => entry != null);
      const spec = this.itemModifiers.applyStack(
        rule.spec as ItemSpec,
        modifiers,
        this.itemModifiers.keywordCodes(rule, keywords),
      ).spec;
      for (const effect of spec.check_advantages ?? []) {
        if (effect.delta === 0 || !stateRuntimeEffectsService.matchesCheckScope(effect, query, rules)) continue;
        entries.push({
          source_code: item.ruleCode,
          source_label: rule.name,
          delta: effect.delta,
        });
      }
    }

    return this.aggregate.aggregateSourceDeltas(entries);
  }
}
