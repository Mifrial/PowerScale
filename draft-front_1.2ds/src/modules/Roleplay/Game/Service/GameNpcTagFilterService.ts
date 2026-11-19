import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { GameNpcListQuery } from '@/modules/Roleplay/Game/Dto/GameNpcListQuery';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';

/** Работа с тегами-фильтрами и подсказками списка НПС. */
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

  /** Мапит модель FilterBar в запрос списка НПС: `q` → подстрока, `tags` → коды (AND). */
  toListQuery(gameId: number, model: Record<string, FilterValue>, cursor?: string): GameNpcListQuery {
    const text = model.q;
    const codes = model.tags;

    return {
      gameId,
      query: typeof text === 'string' && text.trim() ? text.trim() : undefined,
      tags: Array.isArray(codes) ? [...codes] : undefined,
      cursor,
      limit: 50,
      withFacets: true,
    };
  }
}
