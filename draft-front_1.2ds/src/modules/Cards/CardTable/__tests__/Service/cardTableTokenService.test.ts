import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { cardTableTokenService } from '@/modules/Cards/CardTable/Service/Instance/cardTableTokenService';
import { destroyMarkerField } from '@/modules/Cards/CardTable/__tests__/Service/cardTableTestHelpers';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

function card(overrides: CardInstanceView['overrides'] = []): CardInstanceView {
  return {
    id: 1,
    zoneId: 10,
    position: 0,
    faceUp: true,
    rotated: false,
    isToken: false,
    ownerSeatId: null,
    controllerSeatId: null,
    hidden: false,
    sourceInstanceId: null,
    definitionId: 1,
    definition: null,
    counters: [],
    overrides,
  };
}

describe('CardTableTokenService', () => {
  it('XOR определения и исходника и маркер уничтожения', () => {
    expect(cardTableTokenService.validateSourceChoice(1, null)).toBeNull();
    expect(cardTableTokenService.validateSourceChoice(null, 2)).toBeNull();
    expect(cardTableTokenService.validateSourceChoice(null, null)).not.toBeNull();
    expect(cardTableTokenService.validateSourceChoice(1, 2)).not.toBeNull();
    expect(cardTableTokenService.isDestroyMarked(card())).toBe(false);
    expect(
      cardTableTokenService.isDestroyMarked(card([{ field: destroyMarkerField, value: true, until: 'end_of_turn' }])),
    ).toBe(true);
    expect(cardTableTokenService.buildDestroyOverride()).toEqual({
      field: destroyMarkerField,
      value: true,
      until: 'end_of_turn',
    });
  });

  it('зоны-цели без колоды и чужих скрытых, копии только доступных карт', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const zones = cardTableTokenService.getTargetZones(detail, 1);
    expect(zones.some((zone) => zone.kind === 'deck')).toBe(false);
    expect(zones.some((zone) => zone.seatId === 2 && zone.code === 'hand')).toBe(false);
    expect(zones.some((zone) => zone.seatId === 1 && zone.code === 'hand')).toBe(true);
    const sources = cardTableTokenService.getCopySources(detail, 1);
    expect(sources.some((entry) => entry.card.id === 8)).toBe(false);
    expect(sources.every((entry) => entry.card.definitionId !== null)).toBe(true);
  });
});
