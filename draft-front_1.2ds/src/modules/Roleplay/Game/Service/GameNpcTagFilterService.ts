import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcListQuery } from '@/modules/Roleplay/Game/Dto/GameNpcListQuery';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import { ALL_NPC_FOLDERS } from '@/modules/Roleplay/Game/Constant/NpcFolder/ALL_NPC_FOLDERS';
import { npcFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/npcFolderTreeService';

/** Работа с фильтрами списка НПС: теги, папки и подсказки. */
export class GameNpcTagFilterService {
  /** Добавляет или убирает код тега в наборе выбранных. */
  toggle(selected: readonly string[], code: string): string[] {
    return selected.includes(code) ? selected.filter((item) => item !== code) : [...selected, code];
  }

  /** Подсказки тегов из ответа сервера. */
  facetLabels(facets: { tags: GameNpcTag[] } | undefined): GameNpcTag[] {
    return facets?.tags ?? [];
  }

  /** Код тега выбран. */
  isSelected(selected: readonly string[], code: string): boolean {
    return selected.includes(code);
  }

  /** Стабильный ключ набора тегов для сравнения фильтров. */
  tagsKey(value: FilterValue | undefined): string {
    return Array.isArray(value) ? [...value].map(String).sort().join('\u0000') : '';
  }

  /** Активен ли текстовый поиск, теги или фильтр жизни: счётчики папок тогда считаются по фильтру. */
  hasTextOrTags(model: Record<string, FilterValue>): boolean {
    const tags = model.tags;
    const query = model.q;
    const lifeStatus = this.lifeStatusOf(model);

    return (
      (Array.isArray(tags) && tags.length > 0) ||
      (typeof query === 'string' && query.trim() !== '') ||
      lifeStatus !== undefined
    );
  }

  /** Фильтр жизни: all не передаётся серверу. */
  lifeStatusOf(model: Record<string, FilterValue>): 'alive' | 'dead' | undefined {
    const value = model.lifeStatus;

    return value === 'alive' || value === 'dead' ? value : undefined;
  }

  /** Выбранную папку поиск раскрывает до потомков; '' — только НПС без папки. */
  folderCodesOf(value: FilterValue | undefined, folders: readonly GameNpcFolder[]): string[] | undefined {
    if (typeof value !== 'string' || value === ALL_NPC_FOLDERS) return undefined;
    if (value === '') return [''];

    return npcFolderTreeService.descendantCodes(folders, value);
  }

  /** Мапит модель FilterBar в запрос списка НПС: `q` → подстрока, `tags` → коды (AND), `folder` → папки (OR). */
  toListQuery(
    gameId: number,
    model: Record<string, FilterValue>,
    cursor?: string,
    folders: readonly GameNpcFolder[] = [],
  ): GameNpcListQuery {
    const text = model.q;
    const codes = model.tags;
    const folderCodes = this.folderCodesOf(model.folder, folders);
    const lifeStatus = this.lifeStatusOf(model);

    return {
      gameId,
      query: typeof text === 'string' && text.trim() ? text.trim() : undefined,
      tags: Array.isArray(codes) ? [...codes] : undefined,
      ...(folderCodes === undefined ? {} : { folderCodes }),
      ...(lifeStatus === undefined ? {} : { lifeStatus }),
      cursor,
      limit: 50,
      withFacets: true,
    };
  }
}
