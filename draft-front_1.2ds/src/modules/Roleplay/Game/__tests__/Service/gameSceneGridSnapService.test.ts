import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import { GameSceneGridSnapService } from '@/modules/Roleplay/Game/Service/GameSceneGridSnapService';

const board = (overrides: Partial<SceneBoard> = {}): SceneBoard => ({
  id: 1,
  name: 'Поле',
  sortOrder: 0,
  baseFile: null,
  boundWidth: 4000,
  boundHeight: 4000,
  occupancyCell: 16,
  zQuantum: 16,
  gridStep: 64,
  ...overrides,
});

describe('GameSceneGridSnapService', () => {
  const service = new GameSceneGridSnapService();

  it('привязывает координаты к шагу сетки', () => {
    expect(service.snap(board(), true, [2750, 2365])).toEqual([2752, 2368]);
  });

  it('не меняет точку без сетки или с шагом ноль', () => {
    expect(service.snap(board(), false, [2750, 2365])).toEqual([2750, 2365]);
    expect(service.snap(board({ gridStep: 0 }), true, [2750, 2365])).toEqual([2750, 2365]);
    expect(service.snap(undefined, true, [2750, 2365])).toEqual([2750, 2365]);
  });

  it('не выводит точку за границы поля', () => {
    expect(service.snap(board(), true, [3999, 3999])).toEqual([3968, 3968]);
  });
});
