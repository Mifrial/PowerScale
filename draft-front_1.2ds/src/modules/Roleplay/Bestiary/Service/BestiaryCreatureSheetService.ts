import {
  characterBuildService,
  characterHttpSaveService,
  characterHttpViewService,
} from '@/modules/Roleplay/Character/init';
import { BESTIARY_CREATURE_LIMITS } from '@/modules/Roleplay/Bestiary/Constant/BestiaryCreatureLimits';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * Мост между листом персонажа/NPC и шаблоном существа.
 *
 * Существо использует тот же choices-документ и тот же движок листа, что NPC:
 * редактор работает с CharacterBuild, а bestiary.create/update принимают
 * плоский документ `documentOf()`. Метки мира/ревизии приходят из вариации пака.
 */
export class BestiaryCreatureSheetService {
  /** Ключ черновика, отдельный от персонажей и NPC. */
  draftKey(packId: number, variationId: number, creatureId?: number): string {
    return creatureId === undefined ? `bestiary:new:${packId}:${variationId}` : `bestiary:creature:${creatureId}`;
  }

  /** Пустой лист на мир/ревизию вариации. */
  emptyBuild(variation: BestiaryPackVariation): CharacterBuild {
    return {
      name: '',
      shortDescription: null,
      fullDescription: null,
      spaceId: variation.spaceId,
      spaceCode: variation.spaceCode,
      rulesRevision: variation.revision,
      raceRuleCode: null,
      characteristicPurchases: [],
      abilities: [],
      resources: [],
      inventory: [],
      states: [],
      money: 0,
      ageYears: null,
      olTotal: 0,
    };
  }

  /** Восстановление выборов из сохранённого листа существа. */
  buildFromCreature(creature: BestiaryCreature, rules: Rule[]): CharacterBuild {
    const version = characterHttpViewService.versionOf({
      name: creature.name,
      spaceCode: creature.version.spaceCode,
      rulesRevision: creature.version.rulesRevision,
      choices: creature.version.choices,
      sheet: creature.version.sheet,
    });

    return characterBuildService.fromVersion(version, creature.version.spaceId, rules);
  }

  /** Плоский choices-документ для bestiary.create/update. */
  choicesDocument(build: CharacterBuild): Record<string, unknown> {
    return characterHttpSaveService.documentOf(build, BESTIARY_CREATURE_LIMITS);
  }

  /** Метки тегов из combobox: чистим и убираем дубли без учёта регистра. */
  tagLabels(values: string[]): string[] {
    const seen = new Set<string>();
    const labels: string[] = [];
    for (const value of values) {
      const label = value.trim();
      const key = label.toLocaleLowerCase('ru');
      if (label === '' || seen.has(key)) continue;
      seen.add(key);
      labels.push(label);
    }

    return labels;
  }
}
