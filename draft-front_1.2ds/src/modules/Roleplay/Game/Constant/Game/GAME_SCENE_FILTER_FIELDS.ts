import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Фильтр списка сцен игры: фаза; текстовый поиск встроен в FilterBar. */
export const GAME_SCENE_FILTER_FIELDS: FilterField[] = [
  {
    key: 'phase',
    label: 'Фаза',
    type: 'select',
    options: (['draft', 'preparing', 'active', 'finished'] as const).map((value: GameScenePhase) => ({
      label: GAME_SCENE_PHASE_LABELS[value],
      value,
    })),
  },
];
