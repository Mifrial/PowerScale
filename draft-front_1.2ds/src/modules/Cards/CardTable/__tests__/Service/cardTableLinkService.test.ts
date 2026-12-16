import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

function links(edges: [number, number, 'attach' | 'embed'][]): CardLinkView[] {
  return edges.map(([parentInstanceId, childInstanceId, kind], index) => ({
    id: index + 1,
    parentInstanceId,
    childInstanceId,
    kind,
    position: 0,
  }));
}

describe('CardTableLinkService', () => {
  it('wouldCreateCycle: циклы 2/3 узлов и смешанные виды, DAG допустим', () => {
    expect(cardTableLinkService.wouldCreateCycle([], 1, 1)).toBe(true);
    expect(cardTableLinkService.wouldCreateCycle(links([[1, 2, 'attach']]), 2, 1)).toBe(true);
    expect(
      cardTableLinkService.wouldCreateCycle(
        links([
          [1, 2, 'attach'],
          [2, 3, 'embed'],
        ]),
        3,
        1,
      ),
    ).toBe(true);
    expect(
      cardTableLinkService.wouldCreateCycle(
        links([
          [1, 2, 'attach'],
          [2, 3, 'embed'],
        ]),
        1,
        3,
      ),
    ).toBe(false);
    expect(
      cardTableLinkService.wouldCreateCycle(
        links([
          [1, 2, 'attach'],
          [3, 1, 'embed'],
          [4, 3, 'attach'],
        ]),
        2,
        4,
      ),
    ).toBe(true);
  });

  it('видимые связи, открепление и кандидаты без дублей/циклов/скрытых', async () => {
    const detail = await mockCardTableApi.getTable(1);
    expect(detail.links.map((link) => link.id)).toEqual([1, 2]);
    const ownLinks = cardTableLinkService.getVisibleLinksForCard(detail, 1);
    expect(ownLinks.map((link) => link.id)).toEqual([1, 2]);
    expect(cardTableLinkService.getKindLabel('attach')).toBe('Прикреплено');
    expect(cardTableLinkService.getKindLabel('embed')).toBe('Вложено');
    const attachLink = detail.links.find((link) => link.id === 1)!;
    expect(cardTableLinkService.canUnlink(detail, attachLink, 1)).toBe(true);
    const candidates = cardTableLinkService.getLinkTargets(detail, 1, 'attach', 1);
    expect(candidates.some((candidate) => candidate.id === 1)).toBe(false);
    expect(candidates.some((candidate) => candidate.id === 3)).toBe(false);
    expect(candidates.some((candidate) => candidate.id === 8)).toBe(false);
    const options = cardTableLinkService.getLinkTargetOptions(detail, 1, 'attach', 1);
    expect(options.every((option) => typeof option.title === 'string')).toBe(true);
    const hiddenLink: CardLinkView = {
      id: 99,
      parentInstanceId: 1,
      childInstanceId: 8,
      kind: 'attach',
      position: 2,
    };
    expect(cardTableLinkService.canUnlink(detail, hiddenLink, 1)).toBe(false);
    const visibleLink = detail.links.find((link) => link.id === 2)!;
    expect(cardTableLinkService.canUnlink(detail, visibleLink, 1)).toBe(true);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    expect(cardTableLinkService.canUnlink(finished, attachLink, 1)).toBe(false);
  });
});
