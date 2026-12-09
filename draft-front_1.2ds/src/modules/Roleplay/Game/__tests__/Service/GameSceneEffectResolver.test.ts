import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import { GameSceneEffectResolver } from '@/modules/Roleplay/Game/Service/GameSceneEffectResolver';
import { GAME_SCENE_EFFECT } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_EFFECT';

function piece(overrides: Partial<GamePiece>): GamePiece {
  return {
    id: 1,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 10,
    rosterId: 100,
    objectTemplateId: null,
    label: '',
    boardId: 1,
    x: 100,
    y: 200,
    surfaceLevel: 0,
    facing: 0,
    radius: 1,
    height: null,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: null,
    version: 1,
    canMove: true,
    ...overrides,
  };
}

function cue(overrides: Partial<GamePhpSceneVfxCue>): GamePhpSceneVfxCue {
  return {
    effectId: 'lightning-strike',
    on: 'cast',
    anchor: 'target',
    scale: null,
    delay: null,
    ...overrides,
  };
}

function request(cues: GamePhpSceneVfxCue[], targetKeys: GameSceneEffectRequest['targetKeys']): GameSceneEffectRequest {
  return { trigger: 'cast', cues, casterKey: 'character:100', targetKeys };
}

/** Эффекты правила → заказы сцены: точки фигур знает только клиент. */
describe('GameSceneEffectResolver', () => {
  const resolver = new GameSceneEffectResolver();
  const caster = piece({ id: 11, x: 10, y: 20, rosterId: 100 });
  const target = piece({ id: 12, x: 300, y: 400, actorId: 7, rosterId: 200 });
  const npc = piece({ id: 13, pieceKind: 'npc', actorKind: 'npc', actorId: 7, rosterId: 7, x: 500, y: 600 });

  it('ставит эффект в точку цели и адресует реакцию фигуре', () => {
    const orders = resolver.resolve(request([cue({})], ['character:200']), [caster, target]);

    expect(orders).toHaveLength(1);
    expect(orders[0].cue).toMatchObject({
      id: 'lightning-strike',
      x: 300,
      y: 400,
      boardId: 1,
      targetActorId: 12,
      mode: GAME_SCENE_EFFECT.mode,
    });
    expect(orders[0].cue.scale).toBeCloseTo(GAME_SCENE_EFFECT.scale);
    expect(orders[0].delaySeconds).toBe(0);
  });

  it('anchor targets играет по всем целям по порядку', () => {
    const orders = resolver.resolve(request([cue({ anchor: 'targets' })], ['character:200', 'npc:7']), [
      caster,
      target,
      npc,
    ]);

    expect(orders.map((order) => order.cue.y)).toEqual([400, 600]);
  });

  it('anchor caster играет у кастера и не трясёт его реакцией', () => {
    const orders = resolver.resolve(request([cue({ anchor: 'caster' })], ['character:200']), [caster, target]);

    expect(orders).toHaveLength(1);
    expect(orders[0].cue).toMatchObject({ x: 10, y: 20, targetActorId: undefined });
  });

  it('масштаб правила множит размер игры, задержка переносится в заказ', () => {
    const orders = resolver.resolve(request([cue({ scale: 2, delay: 0.4 })], ['character:200']), [target]);

    expect(orders[0].cue.scale).toBeCloseTo(GAME_SCENE_EFFECT.scale * 2);
    expect(orders[0].delaySeconds).toBeCloseTo(0.4);
  });

  it('чужое событие, неизвестный эффект и фигура вне сцены пропускаются', () => {
    expect(resolver.resolve(request([cue({ on: 'hit' })], ['character:200']), [target])).toEqual([]);
    expect(resolver.resolve(request([cue({ effectId: 'fireball' })], ['character:200']), [target])).toEqual([]);
    expect(resolver.resolve(request([cue({})], ['character:999']), [target])).toEqual([]);
    expect(resolver.resolve(request([cue({})], ['character:200']), [piece({ ...target, isPlaced: false })])).toEqual(
      [],
    );
  });
});
