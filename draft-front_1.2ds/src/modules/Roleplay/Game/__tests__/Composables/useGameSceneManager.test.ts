import { computed, ref } from 'vue';
import { describe, expect, it } from 'vitest';
import { useGameSceneManager } from '@/modules/Roleplay/Game/Composables/useGameSceneManager';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';

function scene(id: number, name: string, overrides: Partial<GameSceneSummary> = {}): GameSceneSummary {
  return {
    id,
    gameId: 5,
    sourceLocationId: null,
    sourceVersion: null,
    name,
    folderCode: '',
    description: '',
    resolution: 64,
    schemaVersion: 1,
    lighting: 'day',
    weather: 'none',
    allowBlockedPlacement: false,
    status: 'draft',
    battlegroundPolicy: 'freeform',
    isCurrent: false,
    isEnabled: true,
    showGrid: true,
    snapToGrid: true,
    geometryVersion: 1,
    stateVersion: 1,
    createdAt: 0,
    updatedAt: 0,
    ...overrides,
  };
}

const scenes = ref<GameSceneSummary[]>([
  scene(1, 'Пещера'),
  scene(2, 'Логово', { status: 'preparing', isCurrent: true }),
  scene(3, 'Зал', { status: 'active' }),
  scene(4, 'Мост', { status: 'finished' }),
]);
const previewSceneId = ref<number | null>(null);

function setup(canEdit = true) {
  return useGameSceneManager({
    scenes,
    previewSceneId,
    currentSceneId: computed(() => scenes.value.find((item) => item.isCurrent)?.id ?? null),
    canEdit: computed(() => canEdit),
  });
}

describe('useGameSceneManager', () => {
  it('ищет сцены по названию и фильтрует по фазе', () => {
    const manager = setup();
    expect(manager.filtered.value).toHaveLength(4);

    manager.query.value = 'лог';
    expect(manager.filtered.value.map((item) => item.id)).toEqual([2]);

    manager.query.value = '';
    manager.filter.value = 'finished';
    expect(manager.filtered.value.map((item) => item.id)).toEqual([4]);
  });

  it('считает сцены по фазам для фильтров', () => {
    const manager = setup();
    manager.filter.value = 'all';

    expect(manager.filterOptions.value.find((option) => option.value === 'all')?.count).toBe(4);
    expect(manager.filterOptions.value.find((option) => option.value === 'draft')?.count).toBe(1);
  });

  it('предлагает только допустимые сервером переходы фаз', () => {
    const manager = setup();
    const byId = (id: number) => scenes.value.find((item) => item.id === id)!;

    expect(manager.statusActions(byId(1)).map((action) => action.phase)).toEqual(['preparing']);
    expect(manager.statusActions(byId(2)).map((action) => action.phase)).toEqual(['draft']);
    expect(manager.statusActions(byId(3)).map((action) => action.phase)).toEqual(['finished']);
    expect(manager.statusActions(byId(4)).map((action) => action.phase)).toEqual(['preparing']);
  });

  it('не даёт игроку менять статусы и запускать сцены', () => {
    const manager = setup(false);

    expect(manager.statusActions(scenes.value[0]!)).toHaveLength(0);
    expect(manager.canStart(scenes.value[0]!)).toBe(false);
  });

  it('запуск есть у черновика и чужой расстановки, но не у текущей', () => {
    const manager = setup();
    const otherPreparing = scene(5, 'Другая расстановка', { status: 'preparing', isCurrent: false });

    expect(manager.canStart(scenes.value[0]!)).toBe(true);
    expect(manager.canStart(otherPreparing)).toBe(true);
    expect(manager.canStart(scenes.value[1]!)).toBe(false);
    expect(manager.canStart(scenes.value[2]!)).toBe(false);
    expect(manager.canStart(scenes.value[3]!)).toBe(false);
  });
});
