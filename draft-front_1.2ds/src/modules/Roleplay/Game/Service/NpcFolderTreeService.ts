import type { ExplorerFolder } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFolder';
import type { TreeNodeSource } from '@/modules/Core/UI/Dto/Tree/TreeNodeSource';
import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';

/** Дерево папок НПС: навигация, подписи, опции фильтра и правки структуры. */
export class NpcFolderTreeService {
  private readonly maxFolders = 500;

  private readonly maxDepth = 5;

  /** Приводит плоский список к устойчивому порядку ('' — корень). */
  normalize(folders: readonly GameNpcFolder[]): GameNpcFolder[] {
    return folders
      .map((folder) => ({ ...folder, parentCode: folder.parentCode ?? '' }))
      .sort((left, right) => left.sortOrder - right.sortOrder || left.code.localeCompare(right.code));
  }

  /** Коды прямых детей папки. */
  childCodes(folders: readonly GameNpcFolder[], parentCode: string): string[] {
    return this.normalize(folders)
      .filter((folder) => folder.parentCode === parentCode)
      .map((folder) => folder.code);
  }

  /** Код папки и всех её потомков. */
  descendantCodes(folders: readonly GameNpcFolder[], code: string): string[] {
    const descendants = new Set<string>([code]);
    let changed = true;
    while (changed) {
      changed = false;
      for (const folder of folders) {
        if (folder.parentCode && descendants.has(folder.parentCode) && !descendants.has(folder.code)) {
          descendants.add(folder.code);
          changed = true;
        }
      }
    }

    return [...descendants];
  }

  /** Путь папки от корня для подписи в селекте. */
  path(folders: readonly GameNpcFolder[], code: string): string {
    if (code === '') return 'Без папки';
    const byCode = new Map(folders.map((folder) => [folder.code, folder]));
    const parts: string[] = [];
    const visited = new Set<string>();
    let current = byCode.get(code) ?? null;
    while (current && !visited.has(current.code)) {
      visited.add(current.code);
      parts.unshift(current.name);
      current = current.parentCode === '' ? null : (byCode.get(current.parentCode) ?? null);
    }

    return parts.join(' → ');
  }

  /** Подпись с рекурсивным числом НПС в папке. */
  countLabel(folders: readonly GameNpcFolder[], counts: Readonly<Record<string, number>>, code: string): string {
    return `${this.path(folders, code)} (${this.subtreeTotal(folders, counts, code)})`;
  }

  /** Сумма прямых счётчиков папки и всех её потомков. */
  subtreeTotal(folders: readonly GameNpcFolder[], counts: Readonly<Record<string, number>>, code: string): number {
    return this.descendantCodes(folders, code).reduce((sum, item) => sum + (counts[item] ?? 0), 0);
  }

  /** Оставляет папки, в поддереве которых есть хотя бы один НПС по счётчикам. */
  withMatches(folders: readonly GameNpcFolder[], counts: Readonly<Record<string, number>>): GameNpcFolder[] {
    return this.normalize(folders).filter((folder) => this.subtreeTotal(folders, counts, folder.code) > 0);
  }

  /** Папки для conduct-а: корень остаётся '' — корневая крошка FileExplorer сравнивает с ним. */
  toExplorerFolders(folders: readonly GameNpcFolder[], counts: Readonly<Record<string, number>>): ExplorerFolder[] {
    return this.normalize(folders).map((folder) => ({
      code: folder.code,
      name: folder.name,
      parentCode: folder.parentCode,
      icon: folder.icon,
      sortOrder: folder.sortOrder,
      countLabel: this.countLabel(folders, counts, folder.code),
    }));
  }

  /** Опции селекта папок: «Все папки», «Без папки» и папки с путями. */
  selectOptions(
    folders: readonly GameNpcFolder[],
    counts?: Readonly<Record<string, number>>,
  ): { label: string; value: string }[] {
    const sorted = this.normalize(folders);
    const options = [{ label: 'Без папки', value: '' }];
    for (const folder of sorted) {
      options.push({
        label: counts ? this.countLabel(sorted, counts, folder.code) : this.path(sorted, folder.code),
        value: folder.code,
      });
    }

    return options;
  }

  /** Ошибки дерева, зеркалящие `game.saveNpcFolders`. */
  validate(folders: readonly GameNpcFolder[]): string[] {
    const errors: string[] = [];
    if (folders.length > this.maxFolders) errors.push('Папок больше 500');
    const codes = new Set<string>();
    for (const folder of folders) {
      if (!folder.code.trim() || !folder.name.trim()) errors.push('У папки должны быть код и название');
      if (codes.has(folder.code)) errors.push(`Код папки дублируется: ${folder.code}`);
      codes.add(folder.code);
    }
    for (const folder of folders) {
      if (folder.parentCode !== '' && !codes.has(folder.parentCode)) {
        errors.push(`Родительская папка не найдена: ${folder.parentCode}`);
      }
      let depth = 1;
      const seen = new Set<string>([folder.code]);
      let parentCode = folder.parentCode;
      while (parentCode !== '') {
        if (seen.has(parentCode)) {
          errors.push(`Цикл в дереве папок: ${parentCode}`);
          break;
        }
        seen.add(parentCode);
        depth++;
        if (depth > this.maxDepth) {
          errors.push('Дерево папок глубже 5 уровней');
          break;
        }
        parentCode = folders.find((item) => item.code === parentCode)?.parentCode ?? '';
      }
    }

    return [...new Set(errors)];
  }

  /** Папки в nodes для TreeEditor: корень '' превращается в null. */
  toNodes(folders: readonly GameNpcFolder[]): TreeNodeSource[] {
    return this.normalize(folders).map((folder) => ({
      id: folder.code,
      label: folder.name,
      parentId: folder.parentCode === '' ? null : folder.parentCode,
      sortOrder: folder.sortOrder,
    }));
  }

  /** Папки из nodes TreeEditor: корень null превращается в ''. */
  fromNodes(nodes: readonly TreeNodeSource[], previous: readonly GameNpcFolder[]): GameNpcFolder[] {
    const byCode = new Map(previous.map((folder) => [folder.code, folder]));

    return nodes.map((node, index) => {
      const existing = byCode.get(node.id);

      return {
        code: node.id,
        name: node.label,
        description: existing?.description ?? '',
        parentCode: node.parentId ?? '',
        sortOrder: node.sortOrder ?? index,
        icon: existing?.icon ?? '',
        ...(existing?.count === undefined ? {} : { count: existing.count }),
      };
    });
  }

  /** Добавляет папку с порядком после соседей. */
  add(folders: readonly GameNpcFolder[], folder: GameNpcFolder): GameNpcFolder[] {
    if (folders.some((item) => item.code === folder.code)) return this.normalize(folders);
    const parentCode = folder.parentCode ?? '';
    const sortOrder = this.childCodes(folders, parentCode).length;

    return this.normalize([...folders, { ...folder, parentCode, sortOrder }]);
  }

  /** Меняет поля папки, не давая ей стать потомком самой себя. */
  update(folders: readonly GameNpcFolder[], code: string, patch: Partial<GameNpcFolder>): GameNpcFolder[] {
    const normalized = this.normalize(folders);
    const target = normalized.find((folder) => folder.code === code);
    if (!target) return normalized;
    const requestedParent = patch.parentCode === undefined ? target.parentCode : (patch.parentCode ?? '');
    const parentCode = this.descendantCodes(normalized, code).includes(requestedParent)
      ? target.parentCode
      : requestedParent;

    return this.normalize(
      normalized.map((folder) => (folder.code === code ? { ...folder, ...patch, code, parentCode } : folder)),
    );
  }

  /** Удаляет папку без потомков. */
  remove(folders: readonly GameNpcFolder[], code: string): GameNpcFolder[] {
    if (this.childCodes(folders, code).length > 0) return this.normalize(folders);

    return this.normalize(folders.filter((folder) => folder.code !== code));
  }

  /** Перемещает узел в дереве по правилу TreeEditor. */
  drop(
    folders: readonly GameNpcFolder[],
    sourceCode: string,
    targetCode: string,
    placement: TreeDropPlacement,
  ): GameNpcFolder[] {
    if (sourceCode === targetCode) return this.normalize(folders);
    const normalized = this.normalize(folders);
    const target = normalized.find((folder) => folder.code === targetCode);
    if (!target) return normalized;
    const parentCode = placement === 'child' ? targetCode : target.parentCode;
    if (this.descendantCodes(normalized, sourceCode).includes(parentCode)) return normalized;

    return this.place(normalized, sourceCode, parentCode, placement, targetCode);
  }

  private place(
    folders: readonly GameNpcFolder[],
    code: string,
    parentCode: string,
    placement: TreeDropPlacement,
    targetCode: string,
  ): GameNpcFolder[] {
    const source = folders.find((folder) => folder.code === code);
    if (!source) return this.normalize(folders);
    const siblings = folders
      .filter((folder) => folder.parentCode === parentCode && folder.code !== code)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.code.localeCompare(right.code));
    const targetIndex = siblings.findIndex((folder) => folder.code === targetCode);
    const index = placement === 'child' ? siblings.length : placement === 'after' ? targetIndex + 1 : targetIndex;
    siblings.splice(Math.max(0, index), 0, { ...source, parentCode });
    const moved = new Map(siblings.map((folder, order) => [folder.code, { ...folder, sortOrder: order }]));

    return this.normalize(folders.map((folder) => moved.get(folder.code) ?? folder));
  }
}
