import { describe, expect, it, vi } from 'vitest';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import { GameSceneEffectBus } from '@/modules/Roleplay/Game/Service/GameSceneEffectBus';

function request(): GameSceneEffectRequest {
  return {
    trigger: 'cast',
    cues: [{ effectId: 'lightning-strike', on: 'cast', anchor: 'target', scale: null, delay: null }],
    casterKey: 'npc:9',
    targetKeys: ['npc:6'],
  };
}

/** Очередь эффектов сцены: подписка и передача заказа. */
describe('GameSceneEffectBus', () => {
  it('без подписчика молчит и не падает', () => {
    const bus = new GameSceneEffectBus();

    expect(() => bus.play(request())).not.toThrow();
  });

  it('передаёт заказ подписанной сцене', () => {
    const bus = new GameSceneEffectBus();
    const handler = vi.fn();
    bus.register(handler);
    const payload = request();
    bus.play(payload);

    expect(handler).toHaveBeenCalledWith(payload);
  });

  it('после отписки не вызывает прежний обработчик', () => {
    const bus = new GameSceneEffectBus();
    const handler = vi.fn();
    bus.register(handler);
    bus.register(null);
    bus.play(request());

    expect(handler).not.toHaveBeenCalled();
  });
});
