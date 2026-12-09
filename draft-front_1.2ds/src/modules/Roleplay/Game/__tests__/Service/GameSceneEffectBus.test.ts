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

  it('помнит каст и его прыжки: вкладка не сыграет их из чата второй раз', () => {
    const bus = new GameSceneEffectBus();
    bus.markOwned('cast-1');

    expect(bus.isOwned('cast-1')).toBe(true);
    expect(bus.isOwned('cast-1:hop:1')).toBe(true);
    expect(bus.isOwned('cast-1:hop:7')).toBe(true);
    expect(bus.isOwned('cast-10')).toBe(false);
    expect(bus.isOwned('cast-2')).toBe(false);
  });

  it('играет событие один раз, кто бы его ни прислал', () => {
    const bus = new GameSceneEffectBus();
    const handler = vi.fn();
    bus.register(handler);
    const payload = { ...request(), castKey: 'cast-1' };

    bus.play(payload);
    bus.play(payload);

    expect(handler).toHaveBeenCalledTimes(1);
    expect(bus.wasPlayed('cast-1')).toBe(true);
    expect(bus.wasPlayed('cast-1:hop:1')).toBe(false);
  });
});
