import { computed, ref, type ComputedRef, type Ref } from 'vue';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';

/** Фильтр списка сцен: все или конкретная фаза. */
export type SceneStatusFilter = 'all' | GameScenePhase;

/** Действие смены фазы, доступное ведущему для сцены в текущем состоянии. */
export interface SceneStatusAction {
  phase: GameScenePhase;
  label: string;
}

export interface GameSceneFilterOption {
  value: SceneStatusFilter;
  label: string;
  count: number;
}

export interface GameSceneManagerInput {
  scenes: Ref<GameSceneSummary[]>;
  previewSceneId: Ref<number | null>;
  currentSceneId: ComputedRef<number | null>;
  canEdit: ComputedRef<boolean>;
}

/** Поиск, фильтр и допустимые действия списка сцен. */
export function useGameSceneManager(input: GameSceneManagerInput) {
  const query = ref('');
  const filter = ref<SceneStatusFilter>('all');

  const filtered = computed(() => {
    const needle = query.value.trim().toLocaleLowerCase();

    return input.scenes.value.filter((scene) => {
      if (filter.value !== 'all' && scene.status !== filter.value) return false;

      return needle === '' || scene.name.toLocaleLowerCase().includes(needle);
    });
  });

  const filterOptions = computed<GameSceneFilterOption[]>(() => {
    const phases: GameScenePhase[] = ['draft', 'preparing', 'active', 'finished'];
    const options: GameSceneFilterOption[] = [{ value: 'all', label: 'Все', count: input.scenes.value.length }];
    for (const phase of phases) {
      const count = input.scenes.value.filter((scene) => scene.status === phase).length;
      if (count === 0) continue;
      options.push({ value: phase, label: GAME_SCENE_PHASE_LABELS[phase], count });
    }

    return options;
  });

  function phaseLabel(scene: GameSceneSummary): string {
    return GAME_SCENE_PHASE_LABELS[scene.status];
  }

  function phaseColor(scene: GameSceneSummary): string {
    if (scene.status === 'active') return 'success';
    if (scene.status === 'preparing') return 'warning';
    if (scene.status === 'draft') return 'info';

    return 'secondary';
  }

  /** Статус меняется только по переходам, которые разрешает сервер. */
  function statusActions(scene: GameSceneSummary): SceneStatusAction[] {
    if (!input.canEdit.value) return [];
    if (scene.status === 'draft') return [{ phase: 'preparing', label: 'В расстановку' }];
    if (scene.status === 'preparing') return [{ phase: 'draft', label: 'В черновик' }];
    if (scene.status === 'active') return [{ phase: 'finished', label: 'Завершить' }];
    if (scene.status === 'finished') return [{ phase: 'preparing', label: 'Продолжить' }];

    return [];
  }

  /**
   * «Запустить» переводит черновик в расстановку и назначает сцену текущей.
   *
   * У текущей расстановки кнопки нет: игру начинает «Начать игру» в рейле,
   * а повторный «Запустить» ничего бы не изменил. Чужую расстановку запуск
   * возвращает на поле.
   */
  function canStart(scene: GameSceneSummary): boolean {
    if (!input.canEdit.value || !scene.isEnabled) return false;

    return scene.status === 'draft' || (scene.status === 'preparing' && !isCurrent(scene));
  }

  function isCurrent(scene: GameSceneSummary): boolean {
    return input.currentSceneId.value === scene.id || scene.isCurrent;
  }

  function isPreview(scene: GameSceneSummary): boolean {
    return input.previewSceneId.value === scene.id;
  }

  return {
    query,
    filter,
    filtered,
    filterOptions,
    phaseLabel,
    phaseColor,
    statusActions,
    canStart,
    isCurrent,
    isPreview,
  };
}
