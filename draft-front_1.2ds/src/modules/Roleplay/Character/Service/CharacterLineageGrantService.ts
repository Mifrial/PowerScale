import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { LineageGrantResolution } from '@/modules/Roleplay/Character/Dto/Lineage/LineageGrantResolution';
import { raceSpecService } from '@/modules/Roleplay/Rule/init';

/**
 * Резолвер родословной: собирает активные гранты `lineage_access`/`lineage_modify`
 * из выбранных способностей и автоматических расовых ссылок.
 *
 * Семантика активных грантов повторяет `forEachActiveGrant`: блок гранта не выше уровня
 * способности, непостоянный грант применяется только на уровне своего блока, уже выбранная
 * способность не задваивается расовой автоматикой. Механика читает только форму `spec`.
 */
export class CharacterLineageGrantService {
  /**
   * Эффективный доступ и правки параметров родословной для версии персонажа.
   * Порядок наложения — как в PHP-рантайме: выбранные способности, затем автоматические
   * расовые ссылки; при нескольких грантах действует последнее непустое значение.
   */
  resolve(rules: Rule[], version: CharacterVersion | null): LineageGrantResolution {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const accessCodes: string[] = [];
    let hasAccessGrant = false;
    let x: number | null = null;
    let n: number | null = null;
    let t: number | null = null;
    let xAdd: number | null = null;
    let nFactor: number | null = null;

    const collect = (grant: Grant): void => {
      if (grant.type === 'lineage_access') {
        hasAccessGrant = true;
        accessCodes.push(...grant.codes);

        return;
      }
      if (grant.type !== 'lineage_modify') return;
      if (grant.codes && grant.codes.length > 0) accessCodes.push(...grant.codes);
      if (grant.x !== undefined) x = grant.x;
      if (grant.n !== undefined) n = grant.n;
      if (grant.t !== undefined) t = grant.t;
      if (grant.x_add !== undefined) xAdd = (xAdd ?? 0) + grant.x_add;
      if (grant.n_factor !== undefined) nFactor = (nFactor ?? 1) * grant.n_factor;
    };

    if (version) {
      const chosenCodes = new Set(version.abilities.map((ability) => ability.ruleCode));
      for (const ability of version.abilities) {
        if (ability.level < 1) continue;
        this.forEachGrant(byCode, ability.ruleCode, ability.level, false, collect);
      }
      for (const ref of raceSpecService.referencedAbilities(version.raceRuleCode, byCode)) {
        if (!ref.automatic || chosenCodes.has(ref.ability_code)) continue;
        this.forEachGrant(byCode, ref.ability_code, 1, true, collect);
      }
    }

    return {
      codes: hasAccessGrant ? [...new Set(accessCodes)] : null,
      x,
      n,
      t,
      xAdd,
      nFactor,
    };
  }

  /** Обходит блоки грантов способности с фильтром уровня и постоянства гранта. */
  private forEachGrant(
    byCode: Map<string, Rule>,
    ruleCode: string,
    level: number,
    automatic: boolean,
    collect: (grant: Grant) => void,
  ): void {
    const rule = byCode.get(ruleCode);
    if (rule?.type !== 'ability') return;
    const spec = rule.spec as AbilitySpec | undefined;
    if (!spec || spec.type === 'group') return;

    for (const block of spec.grants ?? []) {
      if (!automatic && block.level > level) continue;
      for (const grant of block.grants) {
        const permanent = grant.permanent !== false;
        if (!permanent && block.level !== (automatic ? 1 : level)) continue;
        collect(grant);
      }
    }
  }
}
