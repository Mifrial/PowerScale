import { beforeEach, describe, expect, it } from 'vitest';
import type { GameSceneMovementPendingRecord } from '@/modules/Roleplay/Game/Dto/Scene/Movement/GameSceneMovementPendingRecord';
import { GameSceneMovementPendingStore } from '@/modules/Roleplay/Game/Service/GameSceneMovementPendingStore';

function record(): GameSceneMovementPendingRecord {
  return {
    pending: {
      gameId: 1,
      battleId: 2,
      battleVersion: 7,
      sheetVersion: 8,
      actor: { type: 'npc', id: 6 },
      pieceVersion: 9,
      openProcess: { ruleCode: 'run', stepCode: 'run', repeatable: true },
      plan: {
        route: { points: [], segments: [], distance: 0, spatialDistance: 0, cost: 0 },
        pieceId: 5,
        steps: [],
        totalDistance: 0,
        totalOd: 0,
        turns: 1,
        currentOd: 1,
        odLimit: 3,
      },
    },
    target: { boardId: 1, x: 100, y: 200, surfaceLevel: 1, invalid: false },
  };
}

describe('GameSceneMovementPendingStore', () => {
  const store = new GameSceneMovementPendingStore();

  beforeEach(() => {
    sessionStorage.clear();
  });

  it('возвращает сохранённый остаток', () => {
    store.save(1, 2, record());

    expect(store.load(1, 2)).toEqual(record());
  });

  it('не путает сцены и игры', () => {
    store.save(1, 2, record());

    expect(store.load(1, 3)).toBeNull();
    expect(store.load(2, 2)).toBeNull();
  });

  it('выбрасывает битую запись', () => {
    sessionStorage.setItem('powerScale.sceneMovement.1.2', '{oops');

    expect(store.load(1, 2)).toBeNull();
    expect(sessionStorage.getItem('powerScale.sceneMovement.1.2')).toBeNull();
  });

  it('очищает запись', () => {
    store.save(1, 2, record());
    store.clear(1, 2);

    expect(store.load(1, 2)).toBeNull();
  });
});
