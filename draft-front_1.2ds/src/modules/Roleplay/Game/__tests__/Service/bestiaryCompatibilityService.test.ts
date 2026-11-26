import { describe, expect, it } from 'vitest';
import { BestiaryCompatibilityService } from '@/modules/Roleplay/Game/Service/BestiaryCompatibilityService';

describe('BestiaryCompatibilityService', () => {
  const service = new BestiaryCompatibilityService();

  it('метки отличаются только когда обе стороны известны', () => {
    expect(service.labelsDiffer({ spaceId: 3, rulesRevision: 2 }, { spaceId: 3, revision: 2 })).toBe(false);
    expect(service.labelsDiffer({ spaceId: 3, rulesRevision: 2 }, { spaceId: 3, revision: 1 })).toBe(true);
    expect(service.labelsDiffer({ spaceId: 4, rulesRevision: 2 }, { spaceId: 3, revision: 2 })).toBe(true);
    expect(service.labelsDiffer({ spaceId: null, rulesRevision: null }, { spaceId: 3, revision: 1 })).toBe(false);
  });

  it('потеря — это изменения или отказы сборки', () => {
    expect(service.hasLosses(undefined, undefined)).toBe(false);
    expect(service.hasLosses([], [])).toBe(false);
    expect(service.hasLosses(['Способность снята'], [])).toBe(true);
    expect(service.hasLosses([], ['Нет расы'])).toBe(true);
  });
});
