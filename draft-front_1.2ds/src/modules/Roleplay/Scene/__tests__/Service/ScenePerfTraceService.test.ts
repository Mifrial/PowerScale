import { describe, expect, it } from 'vitest';
import { ScenePerfTraceService } from '@/modules/Roleplay/Scene/Service/ScenePerfTraceService';

describe('ScenePerfTraceService', () => {
  it('хранит последний замер, максимум и количество', () => {
    const service = new ScenePerfTraceService();
    service.record('route', 12.34, '2 поля');
    service.record('route', 250.6, '2 поля');

    expect(service.snapshot()).toEqual([{ code: 'route', lastMs: 250.6, maxMs: 250.6, count: 2, detail: '2 поля' }]);
  });

  it('сбрасывает историю', () => {
    const service = new ScenePerfTraceService();
    service.record('plan', 3);
    service.reset();

    expect(service.snapshot()).toEqual([]);
  });
});
