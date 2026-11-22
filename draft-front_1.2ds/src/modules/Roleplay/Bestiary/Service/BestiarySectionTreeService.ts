import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';

/** Локальные правки дерева разделов пака до `bestiary.savePackTree`. */
export class BestiarySectionTreeService {
  normalize(sections: BestiarySection[]): BestiarySection[] {
    return sections
      .map((section, index) => ({
        ...section,
        parentCode: section.parentCode ?? null,
        sortOrder: Number.isFinite(section.sortOrder) ? section.sortOrder : index,
      }))
      .sort((left, right) => left.sortOrder - right.sortOrder || left.code.localeCompare(right.code));
  }

  hasChildren(sections: BestiarySection[], code: string): boolean {
    return sections.some((section) => section.parentCode === code);
  }

  nextSortOrder(sections: BestiarySection[], parentCode: string | null): number {
    return (
      sections
        .filter((section) => section.parentCode === parentCode)
        .reduce((max, section) => Math.max(max, section.sortOrder), -1) + 1
    );
  }

  add(sections: BestiarySection[], section: BestiarySection): BestiarySection[] {
    if (sections.some((item) => item.code === section.code)) return this.normalize(sections);
    const parentCode = section.parentCode ?? null;
    const next = [
      ...this.normalize(sections),
      { ...section, parentCode, sortOrder: this.nextSortOrder(sections, parentCode) },
    ];

    return this.normalizeSiblings(next, parentCode);
  }

  update(sections: BestiarySection[], code: string, patch: Partial<BestiarySection>): BestiarySection[] {
    const normalized = this.normalize(sections);
    const target = normalized.find((section) => section.code === code);
    if (!target) return normalized;
    const oldParent = target.parentCode;
    const requestedParent = patch.parentCode === undefined ? oldParent : (patch.parentCode ?? null);
    const nextParent = this.descendantCodes(normalized, code).includes(requestedParent ?? '')
      ? oldParent
      : requestedParent;
    const next = normalized.map((section) =>
      section.code === code
        ? {
            ...section,
            ...patch,
            code,
            parentCode: nextParent,
          }
        : section,
    );
    const renumbered = this.normalizeSiblings(next, oldParent);

    return nextParent === oldParent ? renumbered : this.normalizeSiblings(renumbered, nextParent);
  }

  remove(sections: BestiarySection[], code: string): BestiarySection[] {
    if (this.hasChildren(sections, code)) return this.normalize(sections);
    const parentCode = sections.find((section) => section.code === code)?.parentCode ?? null;
    const next = sections.filter((section) => section.code !== code);

    return this.normalizeSiblings(next, parentCode);
  }

  drop(
    sections: BestiarySection[],
    sourceCode: string,
    targetCode: string,
    placement: TreeDropPlacement,
  ): BestiarySection[] {
    if (sourceCode === targetCode) return this.normalize(sections);
    const normalized = this.normalize(sections);
    const target = normalized.find((section) => section.code === targetCode);
    if (!target) return normalized;

    const parentCode = placement === 'child' ? targetCode : target.parentCode;
    if (this.descendantCodes(normalized, sourceCode).includes(parentCode ?? '')) return normalized;
    const siblings = normalized.filter((section) => section.parentCode === parentCode && section.code !== sourceCode);
    const targetIndex = siblings.findIndex((section) => section.code === targetCode);
    const insertIndex = placement === 'child' ? siblings.length : placement === 'after' ? targetIndex + 1 : targetIndex;

    return this.place(normalized, sourceCode, parentCode, Math.max(0, insertIndex));
  }

  descendantCodes(sections: BestiarySection[], code: string): string[] {
    const descendants = new Set<string>([code]);
    let changed = true;
    while (changed) {
      changed = false;
      for (const section of sections) {
        if (section.parentCode && descendants.has(section.parentCode) && !descendants.has(section.code)) {
          descendants.add(section.code);
          changed = true;
        }
      }
    }

    return [...descendants];
  }

  path(sections: BestiarySection[], code: string): string {
    const byCode = new Map(sections.map((section) => [section.code, section]));
    const parts: string[] = [];
    const visited = new Set<string>();
    let current = byCode.get(code) ?? null;
    while (current && !visited.has(current.code)) {
      visited.add(current.code);
      parts.unshift(current.name);
      current = current.parentCode === null ? null : (byCode.get(current.parentCode) ?? null);
    }

    return parts.join(' → ');
  }

  /** Ошибки, зеркалящие валидатор `bestiary.savePackTree`. */
  validate(sections: BestiarySection[]): string[] {
    const errors: string[] = [];
    if (sections.length > 500) {
      errors.push('Разделов больше 500');
    }
    const codes = new Set<string>();
    for (const section of sections) {
      if (!section.code.trim() || !section.name.trim()) {
        errors.push('У раздела должны быть код и название');
      }
      if (codes.has(section.code)) {
        errors.push(`Код раздела дублируется: ${section.code}`);
      }
      codes.add(section.code);
    }
    const byCode = new Map(sections.map((section) => [section.code, section]));
    for (const section of sections) {
      if (section.parentCode !== null && !byCode.has(section.parentCode)) {
        errors.push(`Родительский раздел не найден: ${section.parentCode}`);
      }
      let depth = 1;
      const seen = new Set<string>([section.code]);
      let parentCode = section.parentCode;
      while (parentCode !== null) {
        if (seen.has(parentCode)) {
          errors.push(`Цикл в дереве разделов: ${parentCode}`);
          break;
        }
        seen.add(parentCode);
        depth++;
        if (depth > 5) {
          errors.push('Дерево разделов глубже 5 уровней');
          break;
        }
        parentCode = byCode.get(parentCode)?.parentCode ?? null;
      }
    }

    return [...new Set(errors)];
  }

  private place(
    sections: BestiarySection[],
    code: string,
    parentCode: string | null,
    siblingIndex: number,
  ): BestiarySection[] {
    const target = sections.find((section) => section.code === code);
    if (!target) return this.normalize(sections);
    const oldParent = target.parentCode;
    target.parentCode = parentCode;
    const siblings = sections
      .filter((section) => section.parentCode === parentCode && section.code !== code)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.code.localeCompare(right.code));
    const index = Math.max(0, Math.min(siblingIndex, siblings.length));
    siblings.splice(index, 0, target);
    siblings.forEach((section, order) => {
      section.sortOrder = order;
    });

    return this.normalizeSiblings(this.normalizeSiblings(sections, oldParent), parentCode);
  }

  private normalizeSiblings(sections: BestiarySection[], parentCode: string | null): BestiarySection[] {
    const siblings = sections
      .filter((section) => section.parentCode === parentCode)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.code.localeCompare(right.code));
    siblings.forEach((section, index) => {
      section.sortOrder = index;
    });

    return this.normalize(sections);
  }
}
