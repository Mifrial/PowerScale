import { describe, expect, it } from 'vitest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import { GameSceneSpellAimService } from '@/modules/Roleplay/Game/Service/GameSceneSpellAimService';
import { SceneConeService } from '@/modules/Roleplay/Game/Service/SceneConeService';

function preview(direction: number): SceneSpellAreaPreview {
  const cone = new SceneConeService();

  return {
    keys: direction === 45 ? (['character:2'] as CombatEntityKey[]) : [],
    reason: null,
    direction,
    facing: 0,
    halfAngle: 45,
    maxDeflection: 45,
    lengthUnits: 200,
    boardId: 1,
    casterPieceId: 1,
    apex: [0, 0],
    points: cone.outline([0, 0], direction, 200),
    guide: cone.guide([0, 0], 0, 200),
    targetPieceIds: direction === 45 ? [2] : [],
  };
}

describe('GameSceneSpellAimService', () => {
  it('наводит ось по курсору и прижимает к фронтальной арке', () => {
    const service = new GameSceneSpellAimService();
    const cone = new SceneConeService();
    service.open('character:1', preview(0), (direction) => preview(cone.clampDirection(0, direction)));

    service.hoverAt([0, 100], 1);
    expect(service.state.preview?.direction).toBe(45);
    expect(service.state.preview?.keys).toEqual(['character:2']);
    expect(service.state.locked).toBe(false);
  });

  it('фиксирует направление кликом и не уводит его курсором до нового клика', () => {
    const service = new GameSceneSpellAimService();
    const cone = new SceneConeService();
    service.open('character:1', preview(0), (direction) => preview(cone.clampDirection(0, direction)));

    service.hoverAt([100, 0], 1);
    expect(service.state.preview?.direction).toBe(0);
    service.lockAt([0, 100], 1);
    expect(service.state.locked).toBe(true);
    expect(service.state.preview?.direction).toBe(45);
    service.hoverAt([100, 0], 1);
    expect(service.state.preview?.direction).toBe(45);
    service.lockAt([100, 0], 1);
    expect(service.state.preview?.direction).toBe(0);
  });

  it('просит каст двойным кликом и кнопкой панели', () => {
    const service = new GameSceneSpellAimService();
    const cone = new SceneConeService();
    service.open('character:1', preview(0), (direction) => preview(cone.clampDirection(0, direction)));

    service.lockAt([0, 100], 1);
    const token = service.state.castToken;
    service.requestCast();
    expect(service.state.castToken).toBe(token + 1);
  });

  it('закрывается и больше не наводится', () => {
    const service = new GameSceneSpellAimService();
    service.open('character:1', preview(0), () => preview(0));

    service.close();
    service.hoverAt([0, 100], 1);
    service.lockAt([0, 100], 1);
    const token = service.state.castToken;
    service.requestCast();
    expect(service.state.active).toBe(false);
    expect(service.state.preview).toBeNull();
    expect(service.state.locked).toBe(false);
    expect(service.state.castToken).toBe(token);
  });
});
