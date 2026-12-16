import { describe, expect, it } from 'vitest';
import { sceneEffectRequestOfPayload } from '@/modules/Roleplay/Game/Service/GameSceneEffectPayload';

/** Разбор вложения чата с эффектами сцены: чужая форма — пропуск, не исключение. */
describe('sceneEffectRequestOfPayload', () => {
  const valid = {
    trigger: 'cast',
    casterKey: 'npc:9',
    targetKeys: ['npc:6'],
    cues: [{ effectId: 'lightning-strike', on: 'cast', anchor: 'target', scale: null, delay: null }],
  };

  it('читает нормальное вложение', () => {
    expect(sceneEffectRequestOfPayload(valid)).toEqual({
      trigger: 'cast',
      casterKey: 'npc:9',
      targetKeys: ['npc:6'],
      cues: [{ effectId: 'lightning-strike', on: 'cast', anchor: 'target', scale: null, delay: null }],
    });
  });

  it('отбрасывает битые эффекты, но оставляет целые', () => {
    const request = sceneEffectRequestOfPayload({
      ...valid,
      cues: [
        { effectId: '', on: 'cast', anchor: 'target' },
        { effectId: 'lightning-strike', on: 'cast', anchor: 'куда-то' },
        { effectId: 'lightning-strike', on: 'hit', anchor: 'caster', scale: 2, delay: 0.5 },
      ],
    });

    expect(request?.cues).toEqual([
      { effectId: 'lightning-strike', on: 'hit', anchor: 'caster', scale: 2, delay: 0.5 },
    ]);
  });

  it('без ключа кастера или без эффектов отдаёт null', () => {
    expect(sceneEffectRequestOfPayload({ ...valid, casterKey: 'gm:1' })).toBeNull();
    expect(sceneEffectRequestOfPayload({ ...valid, cues: [] })).toBeNull();
    expect(sceneEffectRequestOfPayload(null)).toBeNull();
    expect(sceneEffectRequestOfPayload('строка')).toBeNull();
  });

  it('читает ключ каста, чтобы своя вкладка не сыграла эффект дважды', () => {
    expect(sceneEffectRequestOfPayload({ ...valid, castKey: 'cast-1' })?.castKey).toBe('cast-1');
    expect(sceneEffectRequestOfPayload({ ...valid, castKey: '' })?.castKey).toBeUndefined();
  });

  it('читает предыдущую цель для дуги цепи', () => {
    expect(sceneEffectRequestOfPayload({ ...valid, fromKey: 'npc:5' })?.fromKey).toBe('npc:5');
    expect(sceneEffectRequestOfPayload({ ...valid, fromKey: 'npc:5', castKey: 'c:hop:2' })).toMatchObject({
      fromKey: 'npc:5',
      castKey: 'c:hop:2',
    });
    expect(sceneEffectRequestOfPayload({ ...valid, fromKey: 'кто-то' })?.fromKey).toBeUndefined();
  });

  it('читает взрыв отклонения и его радиус', () => {
    const burst = sceneEffectRequestOfPayload({ ...valid, trigger: 'burst', radius: 320 });

    expect(burst?.trigger).toBe('burst');
    expect(burst?.radius).toBe(320);
    expect(sceneEffectRequestOfPayload({ ...valid, trigger: 'burst', radius: 0 })?.radius).toBeUndefined();
    expect(sceneEffectRequestOfPayload({ ...valid, trigger: 'burst', radius: -5 })?.radius).toBeUndefined();
  });

  it('чистит ключи целей и терпит пустой список', () => {
    expect(sceneEffectRequestOfPayload({ ...valid, targetKeys: ['npc:6', 'кто-то'] })?.targetKeys).toEqual(['npc:6']);
    expect(sceneEffectRequestOfPayload({ ...valid, targetKeys: undefined })?.targetKeys).toEqual([]);
  });

  it('читает геометрию площади: размер и ось конуса', () => {
    const withArea = sceneEffectRequestOfPayload({
      ...valid,
      area: { size: { base: 4, size: 0 }, direction: 45 },
    });
    expect(withArea?.area).toEqual({ size: { base: 4, size: 0 }, direction: 45 });

    const withoutDirection = sceneEffectRequestOfPayload({
      ...valid,
      area: { size: { base: 3, size: -1 } },
    });
    expect(withoutDirection?.area).toEqual({ size: { base: 3, size: -1 } });
  });

  it('отбрасывает битую геометрию площади', () => {
    expect(sceneEffectRequestOfPayload({ ...valid, area: null })?.area).toBeUndefined();
    expect(sceneEffectRequestOfPayload({ ...valid, area: { size: { base: '4', size: 0 } } })?.area).toBeUndefined();
    expect(sceneEffectRequestOfPayload({ ...valid, area: { size: { base: 4.5, size: 0 } } })?.area).toBeUndefined();
    expect(
      sceneEffectRequestOfPayload({ ...valid, area: { size: { base: 4, size: 0 }, direction: 400 } })?.area,
    ).toEqual({
      size: { base: 4, size: 0 },
    });
  });
});
