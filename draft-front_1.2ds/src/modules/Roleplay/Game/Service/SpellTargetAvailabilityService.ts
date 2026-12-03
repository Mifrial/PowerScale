import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { spellCastDifficultyService } from '@/modules/Roleplay/Game/Service/Instance/spellCastDifficultyService';
import { spellCastOptionsService } from '@/modules/Roleplay/Game/Service/Instance/spellCastOptionsService';

/** Кого выбирает заклинание: себя, другую фигуру или никого. */
export type SpellTargetKind = 'self' | 'entity';

/**
 * Тип цели заклинания и наличие подходящего заклинания у действующего лица.
 *
 * Сервис отвечает только на вопрос «показывать ли пункт и что фильтровать в
 * окне», а не «можно ли сотворить»: путь, характеристики и стоимость
 * проверяет окно сотворения. Кандидаты — изученные способности версии и
 * заклинания, записанные в предметах-носителях. Автоматические расовые
 * заклинания, которые есть только в обзоре листа, здесь не учитываются.
 */
export class SpellTargetAvailabilityService {
  /**
   * Кого требует заклинание.
   *
   * `none` и отсутствие `targeting` без попадания — заклинание без цели:
   * подставлять его в меню по фигуре нельзя. Касание (`hit_resolution.attack`)
   * цель требует всегда, даже если `targeting` не задан.
   */
  targetKindOf(rule: Rule | null | undefined): SpellTargetKind | null {
    const spec = spellCastDifficultyService.asSpellAbilitySpec(rule ?? undefined);
    if (spec === null) return null;
    const targeting = spec.spell.targeting ?? (spec.hit_resolution?.type === 'auto' ? 'entity' : 'none');
    if (targeting === 'self') return 'self';
    if (targeting === 'entity' || targeting === 'area' || spec.hit_resolution?.type === 'attack') return 'entity';

    return null;
  }

  /** Есть ли у действующего лица заклинание под выбранный тип цели. */
  hasSpellForTarget(version: CharacterVersion | null, rules: readonly Rule[], target: SpellTargetKind): boolean {
    if (version === null) return false;
    const codes = new Set<string>();
    for (const ability of version.abilities ?? []) codes.add(ability.ruleCode);
    for (const option of spellCastOptionsService.listRecordedSpells(version, [...rules])) codes.add(option.ruleCode);

    for (const code of codes) {
      if (this.targetKindOf(rules.find((row) => row.code === code)) === target) return true;
    }

    return false;
  }
}
