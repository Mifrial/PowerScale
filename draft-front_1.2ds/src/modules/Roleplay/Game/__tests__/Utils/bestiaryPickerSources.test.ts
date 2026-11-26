import { describe, expect, it } from 'vitest';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import { bestiaryPickerSources } from '@/modules/Roleplay/Game/Utils/bestiaryPickerSources';

function attachment(overrides: Partial<BestiaryPackAttachment> = {}): BestiaryPackAttachment {
  return {
    gameId: 7,
    id: 10,
    packId: 1,
    packCode: 'bandits',
    packName: 'Разбойники',
    packScope: 'shared',
    packActive: true,
    spaceId: 3,
    spaceCode: 'SRD',
    revision: 2,
    sourceVariationId: null,
    active: true,
    canWrite: true,
    ...overrides,
  };
}

describe('bestiaryPickerSources', () => {
  it('отдаёт активные вариации с данными набора и метками ревизии', () => {
    expect(bestiaryPickerSources([attachment(), attachment({ id: 20, packId: 2, packName: 'Стражники' })])).toEqual([
      { variationId: 10, packId: 1, packName: 'Разбойники', spaceCode: 'SRD', revision: 2 },
      { variationId: 20, packId: 2, packName: 'Стражники', spaceCode: 'SRD', revision: 2 },
    ]);
  });

  it('пропускает отключённые вариации и наборы', () => {
    expect(
      bestiaryPickerSources([
        attachment({ active: false }),
        attachment({ id: 11, packActive: false }),
        attachment({ id: 12, revision: 3 }),
      ]),
    ).toEqual([{ variationId: 12, packId: 1, packName: 'Разбойники', spaceCode: 'SRD', revision: 3 }]);
  });
});
