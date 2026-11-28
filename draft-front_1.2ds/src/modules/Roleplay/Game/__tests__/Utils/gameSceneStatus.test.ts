import { describe, expect, it } from 'vitest';
import { GAME_SCENE_FILTER_FIELDS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_FILTER_FIELDS';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import {
  GAME_SCENE_STATUS_LABELS,
  gameSceneStatusOf,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_STATUS_LABELS';

describe('Game scene: статус и фаза', () => {
  it('черновик — единственный неготовый статус', () => {
    expect(gameSceneStatusOf('draft')).toBe('draft');
    expect(GAME_SCENE_STATUS_LABELS.draft).toBe('Черновик');
  });

  it('остальные фазы считаются готовыми к игре', () => {
    expect(gameSceneStatusOf('preparing')).toBe('ready');
    expect(gameSceneStatusOf('active')).toBe('ready');
    expect(gameSceneStatusOf('finished')).toBe('ready');
    expect(GAME_SCENE_STATUS_LABELS.ready).toBe('Готово к игре');
  });

  it('фаза называется «Вне игры» вместо черновика', () => {
    expect(GAME_SCENE_PHASE_LABELS.draft).toBe('Вне игры');
    expect(GAME_SCENE_PHASE_LABELS.preparing).toBe('Расстановка');
    expect(GAME_SCENE_PHASE_LABELS.active).toBe('Идёт');
    expect(GAME_SCENE_PHASE_LABELS.finished).toBe('Завершена');
  });

  it('фильтр сцен использует подписи фаз', () => {
    const field = GAME_SCENE_FILTER_FIELDS.find((item) => item.key === 'phase');

    expect(field?.label).toBe('Фаза');
    expect(field?.options?.map((option) => option.label)).toEqual(['Вне игры', 'Расстановка', 'Идёт', 'Завершена']);
  });
});
