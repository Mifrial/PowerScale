import type { AbilitySection } from '@/modules/Roleplay/RuleSpace/Dto/AbilitySection';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpaceMergeConflict } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeConflict';
import type { RuleSpaceMergePreview } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergePreview';
import type { RuleSpaceMergeSectionChoice } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeSectionChoice';
import type { RuleSpaceMergeSlice } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeContext';
import { ruleDiffService } from '@/modules/Roleplay/Rule/init';

/** Состояние правила на одной из трёх сторон. */
interface MergeSide {
  kind: 'absent' | 'tombstone' | 'active';
  rule: Rule | null;
}

/** Результат сравнения правил до применения выбора. */
interface RuleDiff {
  added: Rule[];
  changed: Rule[];
  removedCodes: string[];
  conflicts: RuleSpaceMergeConflict[];
}

/** Итог мерджа, готовый к записи в черновик. */
export interface RuleSpaceMergeResult {
  rules: Rule[];
  removedCodes: string[];
  sections: AbilitySection[];
}

/**
 * Трёхсторонний мердж по коду правила: база — M@merge_base_revision.
 */
export class RuleSpaceMergeService {
  prepare(base: RuleSpaceMergeSlice, source: RuleSpaceMergeSlice, target: RuleSpaceMergeSlice): RuleSpaceMergePreview {
    const diff = this.diffRules(base, source, target);
    const sectionChoices = this.diffSections(base.sections, source.sections, target.sections);
    const candidate = this.build(base, source, target, diff, sectionChoices, {}, {});

    return {
      ...diff,
      sectionChoices,
      candidateRules: candidate.rules,
      candidateSections: candidate.sections,
      targetRules: target.rules,
      targetSections: target.sections,
      baseSections: base.sections,
      sourceSections: source.sections,
    };
  }

  /** Пересобирает кандидат после выбора по конфликтам. */
  withChoices(
    preview: RuleSpaceMergePreview,
    ruleChoices: Record<string, 'source' | 'target'>,
    sectionChoices: Record<string, 'source' | 'target'> = {},
  ): RuleSpaceMergeResult {
    const base: RuleSpaceMergeSlice = { revision: 0, rules: [], sections: preview.baseSections };
    const source: RuleSpaceMergeSlice = { revision: 0, rules: [], sections: preview.sourceSections };
    const target: RuleSpaceMergeSlice = { revision: 0, rules: preview.targetRules, sections: preview.targetSections };
    const diff: RuleDiff = {
      added: preview.added,
      changed: preview.changed,
      removedCodes: preview.removedCodes,
      conflicts: preview.conflicts,
    };

    return this.build(base, source, target, diff, preview.sectionChoices, ruleChoices, sectionChoices);
  }

  private diffRules(base: RuleSpaceMergeSlice, source: RuleSpaceMergeSlice, target: RuleSpaceMergeSlice): RuleDiff {
    const baseRules = this.activeByCode(base.rules);
    const sourceRules = this.activeByCode(source.rules);
    const targetRules = this.activeByCode(target.rules);
    const baseTombstones = this.tombstoneCodes(base.rules);
    const sourceTombstones = this.tombstoneCodes(source.rules);
    const targetTombstones = this.tombstoneCodes(target.rules);
    const codes = new Set<string>([
      ...baseRules.keys(),
      ...sourceRules.keys(),
      ...targetRules.keys(),
      ...sourceTombstones,
      ...targetTombstones,
    ]);

    const added: Rule[] = [];
    const changed: Rule[] = [];
    const removedCodes: string[] = [];
    const conflicts: RuleSpaceMergeConflict[] = [];
    for (const code of codes) {
      this.classify(
        code,
        this.sideOf(baseRules, baseTombstones, code),
        this.sideOf(sourceRules, sourceTombstones, code),
        this.sideOf(targetRules, targetTombstones, code),
        added,
        changed,
        removedCodes,
        conflicts,
      );
    }

    return { added, changed, removedCodes, conflicts };
  }

  private classify(
    code: string,
    base: MergeSide,
    source: MergeSide,
    target: MergeSide,
    added: Rule[],
    changed: Rule[],
    removedCodes: string[],
    conflicts: RuleSpaceMergeConflict[],
  ): void {
    if (base.kind === 'absent') {
      if (source.rule && !target.rule) added.push(source.rule);
      else if (source.rule && target.rule && !this.sameBody(source.rule, target.rule)) {
        conflicts.push(this.conflict(code, 'added_both', source, target));
      }

      return;
    }

    if (source.kind === 'absent' || source.kind === 'tombstone') {
      if (target.kind === 'absent' || target.kind === 'tombstone') return;
      if (base.rule && this.sameBody(target.rule, base.rule)) removedCodes.push(code);
      else conflicts.push(this.conflict(code, 'removed_changed', source, target));

      return;
    }

    if (target.kind === 'absent' || target.kind === 'tombstone') {
      if (base.rule && source.rule && !this.sameBody(source.rule, base.rule)) {
        conflicts.push(this.conflict(code, 'changed_removed', source, target));
      }

      return;
    }

    if (!base.rule || !source.rule || !target.rule) return;

    if (this.sameBody(target.rule, base.rule)) {
      if (!this.sameBody(source.rule, base.rule)) changed.push(source.rule);

      return;
    }

    // Источник совпадает с базой: правилась только игра, её версия остаётся в кандидате.
    if (this.sameBody(source.rule, base.rule)) return;

    if (!this.sameBody(source.rule, target.rule)) conflicts.push(this.conflict(code, 'changed_both', source, target));
  }

  private build(
    base: RuleSpaceMergeSlice,
    source: RuleSpaceMergeSlice,
    target: RuleSpaceMergeSlice,
    diff: RuleDiff,
    sectionChoices: RuleSpaceMergeSectionChoice[],
    ruleChoices: Record<string, 'source' | 'target'>,
    chosenSections: Record<string, 'source' | 'target'>,
  ): RuleSpaceMergeResult {
    const rules = new Map(target.rules.filter((rule) => rule.active !== false).map((rule) => [rule.code, rule]));
    const removed = new Set(diff.removedCodes);
    for (const rule of [...diff.added, ...diff.changed]) rules.set(rule.code, rule);
    for (const conflict of diff.conflicts) {
      if ((ruleChoices[conflict.code] ?? conflict.chosen) !== 'source') continue;
      if (conflict.source) rules.set(conflict.code, conflict.source);
      else {
        rules.delete(conflict.code);
        removed.add(conflict.code);
      }
    }
    for (const code of removed) rules.delete(code);

    return {
      rules: [...rules.values()],
      removedCodes: [...removed],
      sections: this.buildSections(base.sections, source.sections, target.sections, sectionChoices, chosenSections),
    };
  }

  private buildSections(
    base: AbilitySection[],
    source: AbilitySection[],
    target: AbilitySection[],
    choices: RuleSpaceMergeSectionChoice[],
    chosenSections: Record<string, 'source' | 'target'>,
  ): AbilitySection[] {
    const sections = new Map(target.map((section) => [section.code, section]));
    for (const section of source) {
      const baseSection = base.find((item) => item.code === section.code) ?? null;
      const targetSection = target.find((item) => item.code === section.code) ?? null;
      if (targetSection && this.sameSection(targetSection, section)) continue;
      const conflict = choices.find((item) => item.code === section.code);
      if (conflict && (chosenSections[section.code] ?? conflict.chosen) === 'target') continue;
      if (baseSection && !this.sameSection(targetSection, baseSection) && !conflict) continue;
      sections.set(section.code, section);
    }
    for (const section of base) {
      if (source.some((item) => item.code === section.code)) continue;
      const targetSection = target.find((item) => item.code === section.code) ?? null;
      if (targetSection && this.sameSection(targetSection, section)) sections.delete(section.code);
    }

    return [...sections.values()];
  }

  private diffSections(
    base: AbilitySection[],
    source: AbilitySection[],
    target: AbilitySection[],
  ): RuleSpaceMergeSectionChoice[] {
    const choices: RuleSpaceMergeSectionChoice[] = [];
    const codes = new Set([...base, ...source, ...target].map((section) => section.code));
    for (const code of codes) {
      const baseSection = base.find((section) => section.code === code) ?? null;
      const sourceSection = source.find((section) => section.code === code) ?? null;
      const targetSection = target.find((section) => section.code === code) ?? null;
      if (this.sameSection(sourceSection, targetSection)) continue;
      if (baseSection && this.sameSection(sourceSection, baseSection)) continue;
      if (baseSection && this.sameSection(targetSection, baseSection)) continue;
      if (!sourceSection || !targetSection) continue;
      choices.push({
        code,
        name: targetSection.name || sourceSection.name,
        source: sourceSection,
        target: targetSection,
        chosen: 'target',
      });
    }

    return choices;
  }

  private activeByCode(rules: Rule[]): Map<string, Rule> {
    return new Map(rules.filter((rule) => rule.active !== false).map((rule) => [rule.code, rule]));
  }

  private tombstoneCodes(rules: Rule[]): Set<string> {
    return new Set(rules.filter((rule) => rule.active === false).map((rule) => rule.code));
  }

  private sideOf(rules: Map<string, Rule>, tombstones: Set<string>, code: string): MergeSide {
    const rule = rules.get(code) ?? null;

    return { kind: rule ? 'active' : tombstones.has(code) ? 'tombstone' : 'absent', rule };
  }

  private conflict(
    code: string,
    kind: RuleSpaceMergeConflict['kind'],
    source: MergeSide,
    target: MergeSide,
  ): RuleSpaceMergeConflict {
    const name = target.rule?.name ?? source.rule?.name ?? code;

    return { code, kind, name, source: source.rule, target: target.rule, chosen: 'target' };
  }

  private sameBody(left: Rule | null, right: Rule | null): boolean {
    if (left === null || right === null) return left === right;

    return ruleDiffService.samePayload(this.withoutPlacement(left), this.withoutPlacement(right));
  }

  private withoutPlacement(rule: Rule): Rule {
    return { ...rule, catalogSection: null, catalogSortOrder: undefined };
  }

  private sameSection(left: AbilitySection | null, right: AbilitySection | null): boolean {
    return JSON.stringify(left) === JSON.stringify(right);
  }
}
