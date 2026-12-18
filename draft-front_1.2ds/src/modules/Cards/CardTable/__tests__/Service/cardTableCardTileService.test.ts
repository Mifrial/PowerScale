import { describe, expect, it } from 'vitest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import { cardTableCardTileService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCardTileService';

function manifestFor(code: string): RuleSetManifest {
  const record = rulesetManifests.find((entry) => entry.code === code);
  if (!record) throw new Error(`Нет манифеста ${code}`);

  return record.manifest;
}

function summary(id: number): CardFileSummary {
  return { id, publicId: `file-${id}`, width: 512, height: 512, contentBox: null };
}

function makeDefinition(overrides: Partial<CardDefinition> = {}): CardDefinition {
  return {
    id: 10,
    setId: 1,
    ruleset: 'dki',
    form: 'typed',
    types: ['creature'],
    name: 'Скелет',
    fields: {},
    imageId: null,
    active: true,
    createdAt: 0,
    updatedAt: 0,
    ...overrides,
  };
}

function makeZone(overrides: Partial<CardTableZone> = {}): CardTableZone {
  return {
    id: 1,
    seatId: 1,
    code: 'field',
    title: 'Поле',
    scope: 'seat',
    kind: 'battlefield',
    visibility: 'public',
    ownerOnly: true,
    active: true,
    publicFace: false,
    position: 0,
    count: 0,
    hidden: false,
    counters: [],
    cards: [],
    ...overrides,
  };
}

function makeCard(
  zoneId: number,
  definition: CardDefinition | null,
  overrides: Partial<CardInstanceView> = {},
): CardInstanceView {
  return {
    id: 1,
    zoneId,
    definitionId: definition?.id ?? null,
    sourceInstanceId: null,
    ownerSeatId: 1,
    controllerSeatId: 1,
    faceUp: true,
    rotated: false,
    isToken: false,
    position: 0,
    hidden: false,
    definition,
    counters: [],
    overrides: [],
    ...overrides,
  };
}

function makeDetail(manifest: RuleSetManifest, zone: CardTableZone): CardTableDetail {
  return {
    table: {
      id: 1,
      hostId: 1,
      ruleset: manifest.code,
      mode: manifest.modes[0]?.code ?? 'mode',
      hotSeat: false,
      name: 'Стол',
      status: 'running',
      version: 1,
      chatId: null,
      turnSeatId: 1,
      round: 1,
      phase: '',
      createdAt: 0,
      updatedAt: 0,
      counters: [],
    },
    manifest,
    seats: [],
    setup: null,
    mySeatId: 1,
    access: 'host',
    zones: [zone],
    links: [],
  };
}

describe('CardTableCardTileService: статблок из слота corner', () => {
  it('DKI creature: только corner-поля, без headerRight и body', () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const definition = makeDefinition({
      fields: { attack: '2', health: '3', mana_cost: '5', description: '<p>Текст</p>' },
    });
    const detail = makeDetail(manifest, zone);
    const model = cardTableCardTileService.getTileModelForZone(detail, zone, makeCard(zone.id, definition));
    expect(model.faceVisible).toBe(true);
    expect(model.name).toBe('Скелет');
    expect(model.statblock.map((field) => field.code)).toEqual(['attack', 'health']);
    expect(model.statblock.map((field) => field.text)).toEqual(['2', '3']);
    expect(model.statblock.map((field) => field.title)).toEqual(['Атака', 'Здоровье']);
    expect(model.statblock.map((field) => field.icon)).toEqual(['mdi-sword', 'mdi-heart-outline']);
    expect(model.statblock.map((field) => field.color)).toEqual(['#b5483b', '#4c8a58']);
  });

  it('DKI hero и wall: свои corner-поля, HP героя уходит в жетоны', () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const detail = makeDetail(manifest, zone);
    const hero = makeDefinition({
      types: ['hero'],
      fields: { hp: 18, attack_base: 2, mana_max: 6, leadership_max: 5, abilities: '<p>Умение</p>' },
    });
    const heroModel = cardTableCardTileService.getTileModelForZone(detail, zone, makeCard(zone.id, hero));
    expect(heroModel.statblock.map((f) => f.code)).toEqual(['attack_base', 'mana_max', 'leadership_max']);
    expect(heroModel.counterStats.map((f) => f.code)).toEqual(['hp']);
    expect(heroModel.counterStats[0]?.text).toBe('18');
    expect(heroModel.typeIcons).toEqual(['mdi-shield-crown-outline']);
    const wall = makeDefinition({ types: ['wall'], fields: { wall: 4, attack: '1', health: '8', mana_cost: '2' } });
    expect(
      cardTableCardTileService.getTileModelForZone(detail, zone, makeCard(zone.id, wall)).statblock.map((f) => f.code),
    ).toEqual(['wall', 'attack', 'health']);
  });

  it('duel fighter: corner без stance; merged fighter+scout объединяет corner', () => {
    const manifest = manifestFor('duel');
    const zone = makeZone();
    const detail = makeDetail(manifest, zone);
    const fighter = makeDefinition({
      ruleset: 'duel',
      types: ['fighter'],
      fields: { might: 3, stance: 'Стойка', elite: true, rules: '<p>Правило</p>' },
    });
    const model = cardTableCardTileService.getTileModelForZone(detail, zone, makeCard(zone.id, fighter));
    expect(model.statblock.map((field) => field.code)).toEqual(['might', 'elite']);
    expect(model.statblock[1]?.text).toBe('✓');
    expect(model.statblock[1]?.title).toBe('Элита');
    const merged = makeDefinition({
      ruleset: 'duel',
      types: ['fighter', 'scout'],
      fields: { might: 2, agility: 4, elite: false, rules: '<p>Правило</p>' },
    });
    expect(
      cardTableCardTileService
        .getTileModelForZone(detail, zone, makeCard(zone.id, merged))
        .statblock.map((field) => field.code),
    ).toEqual(['might', 'agility']);
  });

  it('эффективное определение: числовой оверрайд меняет значение статблока', () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const definition = makeDefinition({ fields: { attack: '2', health: '3' } });
    const card = makeCard(zone.id, definition, { overrides: [{ field: 'attack', value: '9', until: 'turn' }] });
    const model = cardTableCardTileService.getTileModelForZone(makeDetail(manifest, zone), zone, card);
    expect(model.statblock.map((field) => field.text)).toEqual(['9', '3']);
    expect(model.overrideCount).toBe(1);
  });
});

describe('CardTableCardTileService: изображение', () => {
  it('art-слот приоритетнее обложки', () => {
    const manifest = manifestFor('duel');
    const zone = makeZone();
    const definition = makeDefinition({
      ruleset: 'duel',
      types: ['fighter'],
      fields: { might: 1, portrait: 2, rules: '<p>Правило</p>' },
      imageId: 1,
      image: summary(1),
      files: { portrait: summary(2) },
    });
    const model = cardTableCardTileService.getTileModelForZone(
      makeDetail(manifest, zone),
      zone,
      makeCard(zone.id, definition),
    );
    expect(model.image?.fileId).toBe(2);
    expect(model.image?.summary?.id).toBe(2);
    expect(model.image?.isFallback).toBe(false);
  });

  it('image-оверрайд с публичной сводкой: картинка берётся из эффективного определения', () => {
    const manifest = manifestFor('duel');
    const zone = makeZone();
    const definition = makeDefinition({
      ruleset: 'duel',
      types: ['fighter'],
      fields: { might: 1, portrait: 5, rules: '<p>Правило</p>' },
      files: { portrait: summary(5) },
    });
    const card = makeCard(zone.id, definition, { overrides: [{ field: 'portrait', value: 5, until: 'turn' }] });
    const model = cardTableCardTileService.getTileModelForZone(makeDetail(manifest, zone), zone, card);
    expect(model.image?.fileId).toBe(5);
    expect(model.image?.summary?.id).toBe(5);
    expect(model.image?.isFallback).toBe(false);
  });

  it('image-оверрайд без публичной сводки: файл есть, сводки нет, флаг fallback', () => {
    const manifest = manifestFor('duel');
    const zone = makeZone();
    const definition = makeDefinition({
      ruleset: 'duel',
      types: ['fighter'],
      fields: { might: 1, rules: '<p>Правило</p>' },
    });
    const card = makeCard(zone.id, definition, { overrides: [{ field: 'portrait', value: 999, until: 'turn' }] });
    const model = cardTableCardTileService.getTileModelForZone(makeDetail(manifest, zone), zone, card);
    expect(model.image).toEqual({ fileId: 999, summary: null, isFallback: true });
  });

  it('неудачно загруженный файл помечается fallback', () => {
    const manifest = manifestFor('duel');
    const zone = makeZone();
    const definition = makeDefinition({
      ruleset: 'duel',
      types: ['fighter'],
      fields: { might: 1, portrait: 2, rules: '<p>Правило</p>' },
      files: { portrait: summary(2) },
    });
    const model = cardTableCardTileService.getTileModelForZone(
      makeDetail(manifest, zone),
      zone,
      makeCard(zone.id, definition),
      [2],
    );
    expect(model.image?.isFallback).toBe(true);
  });

  it("form='image': имя и картинка, статблока нет", () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const definition = makeDefinition({ form: 'image', imageId: 3, image: summary(3), fields: { attack: 5 } });
    const model = cardTableCardTileService.getTileModelForZone(
      makeDetail(manifest, zone),
      zone,
      makeCard(zone.id, definition),
    );
    expect(model.form).toBe('image');
    expect(model.name).toBe('Скелет');
    expect(model.image?.fileId).toBe(3);
    expect(model.statblock).toEqual([]);
  });

  it('typed без изображения: картинки нет, имя и статблок на месте', () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const definition = makeDefinition({ fields: { attack: '2', health: '1' } });
    const model = cardTableCardTileService.getTileModelForZone(
      makeDetail(manifest, zone),
      zone,
      makeCard(zone.id, definition),
    );
    expect(model.image).toBeNull();
    expect(model.name).toBe('Скелет');
    expect(model.statblock).toHaveLength(2);
  });
});

describe('CardTableCardTileService: рубашка и приватность', () => {
  it.each([
    ['зона скрыта', makeZone({ hidden: true }), {}],
    ['карта скрыта', makeZone(), { hidden: true }],
    ['лицом вниз', makeZone(), { faceUp: false }],
    ['нет определения', makeZone(), { definition: null }],
  ])('%s: только модель рубашки без имени и статблока', (_title, zone, rawOverrides) => {
    const manifest = manifestFor('dki');
    const cardOverrides = rawOverrides as Partial<CardInstanceView>;
    const definition = makeDefinition({ fields: { attack: 2, health: 3 } });
    const card = makeCard(zone.id, definition, {
      ...cardOverrides,
      ...('definition' in cardOverrides && cardOverrides.definition === null ? { definitionId: null } : {}),
    });
    const model = cardTableCardTileService.getTileModelForZone(makeDetail(manifest, zone), zone, card);
    expect(model.faceVisible).toBe(false);
    expect(model.name).toBe('');
    expect(model.image).toBeNull();
    expect(model.statblock).toEqual([]);
    expect(cardTableCardTileService.hasCornerStatblock(makeDetail(manifest, zone), card)).toBe(false);
  });

  it('своя карта лицом вниз не раскрывается, даже если definition пришёл', () => {
    const manifest = manifestFor('dki');
    const zone = makeZone();
    const card = makeCard(zone.id, makeDefinition({ fields: { attack: 2, health: 3 } }), { faceUp: false });
    const model = cardTableCardTileService.getTileModelForZone(makeDetail(manifest, zone), zone, card);
    expect(model.faceVisible).toBe(false);
    expect(model.statblock).toEqual([]);
  });
});
