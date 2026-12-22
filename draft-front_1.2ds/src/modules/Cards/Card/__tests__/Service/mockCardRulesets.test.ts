import { describe, it, expect } from 'vitest';
import { mockCardRulesetsApi } from '@/modules/Cards/Card/Mock/mockCardRulesetsApi';
import { cardSetFixtures } from '@/modules/Cards/CardSet/Mock/cardSetFixtures';
import { cardDeckFixtures } from '@/modules/Cards/CardDeck/Mock/cardDeckFixtures';
import { cardTableFixtures } from '@/modules/Cards/CardTable/Mock/cardTableFixtures';
import { cardGuideFixtures } from '@/modules/Cards/CardRules/Mock/cardGuideFixtures';
import { CARD_FIELD_TYPES } from '@/modules/Cards/Card/Constant/Manifest/CARD_FIELD_TYPES';
import { CARD_LAYOUT_SLOTS } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_SLOTS';
import { ZONE_KINDS } from '@/modules/Cards/Card/Constant/Manifest/ZONE_KINDS';
import { ZONE_SCOPES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_SCOPES';
import { ZONE_VISIBILITIES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_VISIBILITIES';
import { STARTING_SOURCES } from '@/modules/Cards/Card/Constant/Manifest/STARTING_SOURCES';

describe('мок-фикстуры систем правил Cards', () => {
  it('возвращает две системы dki и duel и не портит эталон между вызовами', async () => {
    const first = await mockCardRulesetsApi.getRulesets();
    expect(first.map((record) => record.code)).toEqual(['dki', 'duel']);
    first[0]!.manifest.title = 'Изменено потребителем';
    const second = await mockCardRulesetsApi.getRulesets();
    expect(second[0]!.manifest.title).toBe('DKI 1.5');
  });

  it('DKI содержит 7 типов, 8 зон, 12 типов жетонов и объявленные поля/слоты', async () => {
    const records = await mockCardRulesetsApi.getRulesets();
    const dki = records.find((record) => record.code === 'dki');
    expect(dki).toBeDefined();
    const manifest = dki!.manifest;
    expect(manifest.modes).toHaveLength(2);
    const mode = manifest.modes[0]!;
    expect(mode.code).toBe('commander');
    expect(manifest.modes[1]!.code).toBe('instant');
    expect(manifest.modes[1]!.deck?.sections).toHaveLength(5);
    expect(mode.zones).toHaveLength(8);
    expect(mode.zones.some((zone) => zone.code === 'constructions')).toBe(false);
    const battlefield = mode.zones.find((zone) => zone.code === 'battlefield');
    expect(battlefield?.starting).toEqual({ source: 'manual', min: 0, max: 6 });
    expect(manifest.types.map((type) => type.code)).toEqual([
      'hero',
      'creature',
      'wall',
      'enchantment',
      'spell',
      'talent',
      'artifact',
    ]);
    expect(manifest.types.some((type) => type.code === 'construction' || type.code === 'token')).toBe(false);
    expect(manifest.tokenTypes).toHaveLength(13);
    expect(manifest.tokenTypes.map((token) => token.code)).toContain('+1/+1');
    for (const type of manifest.types) {
      expect(type.fields.some((field) => field.code === 'tokens')).toBe(true);
    }
    const fieldTypes = new Set(manifest.types.flatMap((type) => type.fields.map((field) => field.type)));
    const dkiFieldTypes = new Set(['text', 'number', 'tags', 'bool', 'html', 'tokens']);
    expect(fieldTypes).toEqual(dkiFieldTypes);
    for (const fieldType of fieldTypes) expect(CARD_FIELD_TYPES).toContain(fieldType);
    const slots = new Set(manifest.types.flatMap((type) => type.layout.map((slot) => slot.slot)));
    for (const slot of slots) expect(CARD_LAYOUT_SLOTS).toContain(slot);
    expect(slots).toEqual(new Set(['headerRight', 'art', 'typeLine', 'body', 'corner']));
    expect(ZONE_SCOPES).toEqual(['seat', 'table']);
    expect(ZONE_KINDS).toContain('storage');
    expect(ZONE_VISIBILITIES).toEqual(['public', 'private']);
    expect(STARTING_SOURCES).toEqual(['none', 'seatDeck', 'drawFromDeck', 'manual']);
  });

  it('duel отличается типами, полями, зонами и жетонами и поддерживает image-карту', async () => {
    const records = await mockCardRulesetsApi.getRulesets();
    const duel = records.find((record) => record.code === 'duel')!;
    const manifest = duel.manifest;
    expect(manifest.modes[0]!.code).toBe('arena');
    expect(manifest.modes[0]!.zones.map((zone) => zone.code)).toEqual(['hand', 'deck', 'discard', 'board', 'reserve']);
    expect(manifest.types.map((type) => type.code)).toEqual(['fighter', 'scout']);
    expect(manifest.types[0]!.fields.map((field) => field.type)).toContain('image');
    expect(manifest.tokenTypes.map((token) => token.code)).toEqual(['shield', 'poison']);
    expect(manifest.tokenTypes.map((token) => token.code)).not.toContain('reaction');
    const imageDefinitions = cardSetFixtures.definitions.filter(
      (definition) => definition.ruleset === 'duel' && definition.form === 'image',
    );
    expect(imageDefinitions).toHaveLength(1);
    expect(imageDefinitions[0]!.types).toEqual([]);
    expect(imageDefinitions[0]!.fields).toEqual({});
    expect(imageDefinitions[0]!.imageId).not.toBeNull();
  });

  it('фикстуры наборов, дек, столов и правил покрывают две системы и multi-types', () => {
    expect(cardSetFixtures.sets.map((set) => set.ruleset)).toEqual(['dki', 'duel']);
    const dkiDefinitions = cardSetFixtures.definitions.filter((definition) => definition.ruleset === 'dki');
    expect(dkiDefinitions.some((definition) => definition.types.join('+') === 'enchantment+wall')).toBe(true);
    expect(dkiDefinitions.some((definition) => definition.types.join('+') === 'artifact+creature')).toBe(true);
    const multiWall = dkiDefinitions.find((definition) => definition.types.join('+') === 'enchantment+wall');
    expect(multiWall?.fields.wall).toBe(2);
    expect(Array.isArray(multiWall?.fields.tags)).toBe(true);
    const duelDefinitions = cardSetFixtures.definitions.filter((definition) => definition.ruleset === 'duel');
    expect(duelDefinitions.some((definition) => definition.types.join('+') === 'fighter+scout')).toBe(true);

    expect(cardDeckFixtures.decks.map((deck) => `${deck.ruleset}/${deck.mode}`)).toEqual([
      'dki/commander',
      'duel/arena',
    ]);
    expect(cardDeckFixtures.entries.some((entry) => entry.count > 1)).toBe(true);
    expect(cardDeckFixtures.entries.some((entry) => entry.count === 1)).toBe(true);

    const dkiSetup = cardTableFixtures.tableSetups[0]!;
    expect(dkiSetup.seats[0]!.zones.some((zone) => zone.zoneCode === 'hero')).toBe(true);
    expect(dkiSetup.seats[0]!.zones.find((zone) => zone.zoneCode === 'battlefield')?.definitionIds).toHaveLength(2);
    const duelSetup = cardTableFixtures.tableSetups[1]!;
    expect(duelSetup.seats.every((seat) => seat.zones.every((zone) => zone.zoneCode !== 'hero'))).toBe(true);

    expect(cardTableFixtures.instances.some((instance) => instance.ownerSeatId === null)).toBe(true);
    expect(cardTableFixtures.instances.some((instance) => instance.controllerSeatId === null)).toBe(true);
    expect(cardTableFixtures.instances.some((instance) => !instance.faceUp)).toBe(true);
    expect(cardTableFixtures.instances.some((instance) => instance.rotated)).toBe(true);
    const token = cardTableFixtures.instances.find((instance) => instance.isToken);
    expect(token?.sourceInstanceId).not.toBeNull();
    const counterTypes = cardTableFixtures.counters.map((counter) => counter.type);
    expect(counterTypes).toContain('reaction');
    expect(counterTypes).toContain('shield');
    expect(cardTableFixtures.overrides.every((override) => override.value !== null)).toBe(true);
    expect(cardTableFixtures.versions.map((version) => version.tableId)).toEqual([1, 2]);
    expect(cardGuideFixtures.map((section) => section.ruleset)).toEqual(['dki', 'dki', 'dki', 'duel']);
    expect(cardGuideFixtures.every((section) => section.active)).toBe(true);
    expect(cardGuideFixtures.filter((section) => section.ruleset === 'dki').length).toBeGreaterThanOrEqual(2);
    expect(cardGuideFixtures.filter((section) => section.ruleset === 'duel').length).toBeGreaterThanOrEqual(1);
  });
});
