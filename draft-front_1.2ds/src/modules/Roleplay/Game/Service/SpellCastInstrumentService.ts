import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import { grantedItemService } from '@/modules/Roleplay/Character/init';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { itemModifierService } from '@/modules/Roleplay/Rule/init';

/** Доступный магический инструмент кастера. */
export interface SpellCastInstrumentOption {
  inventoryId: number;
  ruleCode: string;
  name: string;
  effects: SpellCastEffect[];
}

/** Сборка списка инструментов и их эффектов без Vue. */
export class SpellCastInstrumentService {
  private readonly lastUsed = new Map<string, number>();

  list(caster: CharacterVersion | null, rules: Rule[], keywords: Keyword[] = []): SpellCastInstrumentOption[] {
    if (!caster) {
      return [];
    }

    const options: SpellCastInstrumentOption[] = [];
    for (const row of caster.inventory) {
      const option = this.optionOf(row, caster, rules, keywords);
      if (option) {
        options.push(option);
      }
    }

    return options;
  }

  /** Последний выбранный инструмент, иначе первый доступный, иначе null. */
  defaultId(casterKey: string, options: readonly SpellCastInstrumentOption[]): number | null {
    const remembered = this.lastUsed.get(casterKey);
    if (remembered !== undefined && options.some((option) => option.inventoryId === remembered)) {
      return remembered;
    }

    return options[0]?.inventoryId ?? null;
  }

  remember(casterKey: string, inventoryId: number | null): void {
    if (inventoryId === null) {
      this.lastUsed.delete(casterKey);

      return;
    }

    this.lastUsed.set(casterKey, inventoryId);
  }

  selected(
    options: readonly SpellCastInstrumentOption[],
    inventoryId: number | null,
  ): SpellCastInstrumentOption | null {
    return options.find((option) => option.inventoryId === inventoryId) ?? null;
  }

  actionPointDelta(option: SpellCastInstrumentOption | null): number {
    return this.effectsOf(option).reduce(
      (sum, effect) => (effect.type === 'action_points' ? sum + effect.value : sum),
      0,
    );
  }

  resistancePenetration(option: SpellCastInstrumentOption | null): number {
    return this.effectsOf(option).reduce(
      (sum, effect) => (effect.type === 'resistance_penetration' ? sum + effect.value : sum),
      0,
    );
  }

  advantageModifiers(option: SpellCastInstrumentOption | null): AdvantageModifier[] {
    if (!option) {
      return [];
    }

    return option.effects
      .filter(
        (effect): effect is Extract<SpellCastEffect, { type: 'check_advantage' }> => effect.type === 'check_advantage',
      )
      .filter((effect) => effect.value !== 0)
      .map((effect) => ({
        source_code: effect.source ?? option.ruleCode,
        source_label: option.name,
        delta: effect.value,
      }));
  }

  hasStatePermanence(option: SpellCastInstrumentOption | null): boolean {
    return this.effectsOf(option).some((effect) => effect.type === 'state_permanence');
  }

  /** Подпись эффектов для селектора и предпросмотра. */
  label(option: SpellCastInstrumentOption): string {
    const parts = option.effects.map((effect) => {
      switch (effect.type) {
        case 'action_points':
          return `${effect.value >= 0 ? '+' : ''}${effect.value} ОД`;
        case 'resistance_penetration':
          return `+${effect.value} пробития`;
        case 'check_advantage':
          return `${effect.value >= 0 ? '+' : ''}${effect.value} преимущества`;
        case 'state_permanence':
          return 'состояние постоянно';
        default:
          return '';
      }
    });

    return parts.filter((part) => part !== '').join(', ');
  }

  private effectsOf(option: SpellCastInstrumentOption | null): SpellCastEffect[] {
    return option?.effects ?? [];
  }

  private optionOf(
    row: InventoryItem,
    caster: CharacterVersion,
    rules: Rule[],
    keywords: Keyword[],
  ): SpellCastInstrumentOption | null {
    const code = row.ruleCode;
    if (!code) {
      return null;
    }

    const rule = rules.find((entry) => entry.code === code && entry.type === 'item');
    const spec = rule?.spec as ItemSpec | undefined;
    if (!rule || !spec) {
      return null;
    }
    if (!row.equipped && spec.innate !== true) {
      return null;
    }
    if (!this.hasInstrumentKeyword(rule, keywords)) {
      return null;
    }

    const effective = this.effectiveItem(row, rule, spec, caster, rules, keywords);
    if (!effective?.spell_effects?.length) {
      return null;
    }

    return {
      inventoryId: row.id,
      ruleCode: code,
      name: rule.name,
      effects: effective.spell_effects,
    };
  }

  private effectiveItem(
    row: InventoryItem,
    rule: Rule,
    spec: ItemSpec,
    caster: CharacterVersion,
    rules: Rule[],
    keywords: Keyword[],
  ): ItemSpec | null {
    const granted = grantedItemService.modifierCodes(
      { abilities: caster.abilities, raceRuleCode: caster.raceRuleCode },
      rule.code,
      rules,
    );
    const codes = [...new Set([...(row.modifierRuleCodes ?? []), ...granted])];
    const modifiers = codes
      .map((code) => rules.find((entry) => entry.code === code && entry.type === 'item_modifier'))
      .filter((entry): entry is Rule => entry !== undefined);
    const itemKeywordCodes = itemModifierService.keywordCodes(rule, keywords);

    return itemModifierService.applyStack(spec, modifiers, itemKeywordCodes).spec;
  }

  private hasInstrumentKeyword(rule: Rule, keywords: Keyword[]): boolean {
    const ids = new Set(keywords.filter((keyword) => keyword.code === 'spell-instrument').map((keyword) => keyword.id));

    return (rule.keywordIds ?? []).some((id) => ids.has(id));
  }
}

export const spellCastInstrumentService = new SpellCastInstrumentService();
