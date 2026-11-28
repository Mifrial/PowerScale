import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';

/**
 * Дерево улучшений среди одиночных способностей: родитель из `parent_ability_code`.
 *
 * Групповые черты остаются плоскими: их участники рендерятся внутри группы.
 */
export class AbilityTreeService {
  /** Добавляет родителей найденных строк, чтобы улучшение не потеряло свою базовую черту. */
  withParents(rows: EditorAbility[], all: EditorAbility[]): EditorAbility[] {
    const byCode = new Map(all.map((ability) => [ability.ruleCode, ability]));
    const result: EditorAbility[] = [];
    const seen = new Set<string>();
    for (const row of rows) {
      if (seen.has(row.ruleCode)) continue;
      seen.add(row.ruleCode);
      result.push(row);
      let node = row.parentCode ? byCode.get(row.parentCode) : undefined;
      while (node) {
        if (seen.has(node.ruleCode)) break;
        seen.add(node.ruleCode);
        result.push(node);
        node = node.parentCode ? byCode.get(node.parentCode) : undefined;
      }
    }

    return result;
  }

  /** Дети по коду родителя; только видимые одиночные карточки. */
  childrenByParentKey(abilities: EditorAbility[]): Map<string, EditorAbility[]> {
    const byParent = new Map<string, EditorAbility[]>();
    const visibleIds = new Set(abilities.filter((ability) => !ability.groupCode).map((ability) => ability.ruleCode));
    for (const ability of abilities) {
      if (ability.groupCode || !ability.parentCode || !visibleIds.has(ability.parentCode)) continue;
      const list = byParent.get(ability.parentCode) ?? [];
      list.push(ability);
      byParent.set(ability.parentCode, list);
    }

    return byParent;
  }

  /** Корневые строки: одиночные способности, не ставшие чьим-то ребёнком. */
  roots(abilities: EditorAbility[]): EditorAbility[] {
    const nested = new Set([...this.childrenByParentKey(abilities).values()].flat().map((ability) => ability.ruleCode));

    return abilities.filter((ability) => !ability.groupCode && !nested.has(ability.ruleCode));
  }

  /** Коды родителей для найденных по имени способностей — чтобы раскрыть ветку. */
  parentCodesForSearch(abilities: EditorAbility[], query: string): string[] {
    const needle = query.trim().toLowerCase();
    if (!needle) return [];
    const byCode = new Map(abilities.map((ability) => [ability.ruleCode, ability]));
    const result = new Set<string>();
    for (const ability of abilities) {
      if (!ability.name.toLowerCase().includes(needle)) continue;
      let node = ability.parentCode ? byCode.get(ability.parentCode) : undefined;
      while (node) {
        result.add(node.ruleCode);
        node = node.parentCode ? byCode.get(node.parentCode) : undefined;
      }
    }

    return [...result];
  }
}
