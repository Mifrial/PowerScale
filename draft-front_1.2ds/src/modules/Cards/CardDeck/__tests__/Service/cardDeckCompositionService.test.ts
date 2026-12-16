import { describe, it, expect } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import { cardDeckViewService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckViewService';

const manifest: RuleSetManifest = {
  code: 'dki',
  title: 'DKI',
  modes: [{ code: 'commander', title: 'Командир', active: true, zones: [] }],
  types: [],
  tokenTypes: [],
};
const record: RuleSetRecord = { id: 1, code: 'dki', active: true, manifest };
const deck: CardDeck = {
  id: 1,
  ownerId: 1,
  ruleset: 'dki',
  mode: 'commander',
  name: 'Колода',
  active: true,
  createdAt: 1,
  updatedAt: 1,
};
const definition: CardDefinition = {
  id: 10,
  setId: 1,
  ruleset: 'dki',
  form: 'typed',
  types: ['hero'],
  name: 'Герой',
  fields: {},
  imageId: 7,
  active: true,
  createdAt: 1,
  updatedAt: 1,
  image: {
    id: 7,
    publicId: 'a'.repeat(32),
    width: 10,
    height: 10,
    contentBox: null,
  },
  files: {
    portrait: { id: 8, publicId: 'b'.repeat(32), width: 10, height: 10, contentBox: null },
  },
};
const activeEntry: CardDeckEntryView = {
  deckId: 1,
  definitionId: 10,
  count: 2,
  definition,
  setName: 'Набор',
  setActive: true,
};

describe('CardDeckCompositionService', () => {
  it('нормализует count и ограничивает его целым ≥ 1', () => {
    expect(cardDeckCompositionService.normalizeCount(1)).toBe(1);
    expect(cardDeckCompositionService.normalizeCount('2')).toBe(2);
    expect(cardDeckCompositionService.normalizeCount(2147483647)).toBe(2147483647);
    for (const value of [0, -1, 1.5, '1.5', '', 'abc', null, undefined, 2147483648]) {
      expect(cardDeckCompositionService.normalizeCount(value)).toBeNull();
    }
  });

  it('добавляет без дубля, меняет количество, удаляет и собирает payload', () => {
    let entries = cardDeckCompositionService.addEntry([], 1);
    expect(entries).toEqual([{ definitionId: 1, count: 1, sectionCode: null }]);
    entries = cardDeckCompositionService.addEntry(entries, 2, 3);
    entries = cardDeckCompositionService.addEntry(entries, 1, 5);
    expect(entries).toEqual([
      { definitionId: 1, count: 1, sectionCode: null },
      { definitionId: 2, count: 3, sectionCode: null },
    ]);
    entries = cardDeckCompositionService.updateCount(entries, 2, '4', []);
    expect(entries[1]?.count).toBe(4);
    entries = cardDeckCompositionService.updateCount(entries, 2, 0, []);
    expect(entries[1]?.count).toBe(4);
    entries = cardDeckCompositionService.removeEntry(entries, 1);
    expect(entries).toEqual([{ definitionId: 2, count: 4, sectionCode: null }]);
    expect(cardDeckCompositionService.buildUpdateRequest(9, entries)).toEqual({
      id: 9,
      entries: [{ definitionId: 2, count: 4, sectionCode: null }],
    });
  });

  it('сравнивает черновик без учёта порядка и превращает detail в черновик', () => {
    const saved = cardDeckCompositionService.toDraft([activeEntry]);
    expect(saved).toEqual([{ definitionId: 10, count: 2, sectionCode: null }]);
    expect(
      cardDeckCompositionService.isUnchanged(
        [
          { definitionId: 1, count: 1 },
          { definitionId: 2, count: 2 },
        ],
        [
          { definitionId: 2, count: 2 },
          { definitionId: 1, count: 1 },
        ],
      ),
    ).toBe(true);
    expect(
      cardDeckCompositionService.isUnchanged([{ definitionId: 1, count: 1 }], [{ definitionId: 1, count: 2 }]),
    ).toBe(false);
  });

  it('stale-запись блокирует count и теряет image/files в view-копии', () => {
    expect(cardDeckCompositionService.isStale(activeEntry)).toBe(false);
    expect(cardDeckCompositionService.canEditCount(activeEntry)).toBe(true);
    const activeView = cardDeckCompositionService.getPreviewDefinition(activeEntry);
    expect(activeView.image?.id).toBe(7);
    expect(activeView.files?.portrait?.id).toBe(8);

    const inactiveCard = { ...activeEntry, definition: { ...definition, active: false } };
    expect(cardDeckCompositionService.isStale(inactiveCard)).toBe(true);
    expect(cardDeckCompositionService.canEditCount(inactiveCard)).toBe(false);
    const inactiveCopy = cardDeckCompositionService.getPreviewDefinition(inactiveCard);
    expect('image' in inactiveCopy).toBe(false);
    expect('files' in inactiveCopy).toBe(false);

    const inactiveSet = { ...activeEntry, setActive: false };
    expect(cardDeckCompositionService.isStale(inactiveSet)).toBe(true);
    expect('image' in cardDeckCompositionService.getPreviewDefinition(inactiveSet)).toBe(false);

    const draft = [{ definitionId: 10, count: 2 }];
    expect(cardDeckCompositionService.updateCount(draft, 10, 5, [inactiveCard])).toEqual(draft);
    expect(cardDeckCompositionService.updateCount(draft, 10, 5, [inactiveSet])).toEqual(draft);
    expect(cardDeckCompositionService.updateCount(draft, 10, 5, [activeEntry])).toEqual([
      { definitionId: 10, count: 5 },
    ]);
  });

  it('view-сервис определяет выключенную систему/режим и владельца', () => {
    expect(cardDeckViewService.isTypeDisabled(record, deck)).toBe(false);
    expect(cardDeckViewService.getTypeLabel(record, deck)).toBe('DKI · Командир');
    expect(cardDeckViewService.isTypeDisabled({ ...record, active: false }, deck)).toBe(true);
    const modeOff = {
      ...record,
      manifest: { ...manifest, modes: [{ code: 'commander', title: 'Командир', active: false, zones: [] }] },
    };
    expect(cardDeckViewService.isTypeDisabled(modeOff, deck)).toBe(true);
    expect(cardDeckViewService.getTypeLabel(null, deck)).toBe('dki · commander');
    expect(cardDeckViewService.getOwnerLabel(deck, 1)).toBe('Моя колода');
    expect(cardDeckViewService.getOwnerLabel(deck, 2)).toBe('Владелец #1');
  });

  it('проверяет секции колоды, полноту и соответствие карты фильтру', () => {
    const decked: RuleSetManifest = {
      ...manifest,
      modes: [
        {
          code: 'instant',
          title: 'Instant',
          active: true,
          zones: [],
          deck: {
            uniqueField: 'unique',
            sections: [
              {
                code: 'hero',
                title: 'Герой',
                min: 1,
                max: 1,
                cardTypes: ['hero'],
                excludeCardTypes: [],
                fieldFilters: [],
                maxCopies: 1,
                targetZone: 'battlefield',
                shuffle: false,
                faceUp: null,
              },
              {
                code: 'talents1',
                title: 'Таланты I',
                min: 4,
                max: 4,
                cardTypes: ['talent'],
                excludeCardTypes: [],
                fieldFilters: [{ field: 'tier', value: 1 }],
                maxCopies: 1,
                targetZone: 'talents1',
                shuffle: true,
                faceUp: false,
              },
            ],
          },
        },
      ],
    };
    expect(cardDeckCompositionService.getDeckConfig(decked, 'instant')?.sections).toHaveLength(2);
    const heroCard: CardDefinition = {
      ...definition,
      id: 1,
      types: ['hero'],
      fields: {},
    };
    const talentCard: CardDefinition = {
      ...definition,
      id: 2,
      types: ['talent'],
      fields: { tier: 1 },
    };
    const section = decked.modes[0]!.deck!.sections[1]!;
    expect(cardDeckCompositionService.matchesSection(heroCard, section)).toBe(false);
    expect(cardDeckCompositionService.matchesSection(talentCard, section)).toBe(true);
    const entries = [{ definitionId: 1, count: 1, sectionCode: 'hero' }];
    expect(cardDeckCompositionService.isComplete(decked, 'instant', entries)).toBe(false);
    expect(
      cardDeckCompositionService.isComplete(decked, 'instant', [
        ...entries,
        { definitionId: 2, count: 4, sectionCode: 'talents1' },
      ]),
    ).toBe(true);
    const sectioned = cardDeckCompositionService.addEntry([], 2, 1, 'talents1');
    expect(sectioned).toEqual([{ definitionId: 2, count: 1, sectionCode: 'talents1' }]);
  });
});
