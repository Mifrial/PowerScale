import { describe, expect, it } from 'vitest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';
import { destroyMarkerField } from '@/modules/Cards/CardTable/__tests__/Service/cardTableTestHelpers';

const summary: CardFileSummary = {
  id: 2,
  publicId: 'b'.repeat(32),
  width: 512,
  height: 512,
  contentBox: null,
};

function typedDefinition(
  types: string[],
  fields: CardDefinition['fields'],
  files?: CardDefinition['files'],
): CardDefinition {
  return {
    id: 1,
    setId: 1,
    ruleset: 'dki',
    form: 'typed',
    types,
    name: 'Карта',
    fields,
    imageId: null,
    active: true,
    createdAt: 1,
    updatedAt: 1,
    image: null,
    files: files ?? {},
  };
}

function card(definition: CardDefinition, isToken = false): CardInstanceView {
  return {
    id: 10,
    zoneId: 1,
    position: 0,
    faceUp: true,
    rotated: false,
    isToken,
    ownerSeatId: 1,
    controllerSeatId: 1,
    hidden: false,
    sourceInstanceId: null,
    definitionId: definition.id,
    definition,
    counters: [],
    overrides: [],
  };
}

describe('CardTableOverrideService', () => {
  it('applyToDefinition клонирует, подставляет только совместимые типы и не мутирует исходник', () => {
    const manifest = rulesetStore.getByCode('dki')!.manifest;
    const definition = typedDefinition(['creature', 'wall'], {
      attack: '2',
      wall: 2,
      tags: ['нежить'],
      unique: false,
      description: '<p>Текст</p>',
    });
    const effective = cardTableOverrideService.applyToDefinition(
      definition,
      [
        { field: 'wall', value: 5, until: 'turn' },
        { field: 'attack', value: 3, until: 'round' },
        { field: 'tags', value: [' нежить ', 'стена', 'нежить', ''], until: 'turn' },
        { field: 'unique', value: true, until: 'permanent' },
        { field: 'description', value: '<p>Новое</p>', until: 'turn' },
        { field: 'unknown', value: 1, until: 'turn' },
      ],
      manifest,
    );
    expect(effective).not.toBeNull();
    expect(effective).not.toBe(definition);
    expect(effective!.fields.wall).toBe(5);
    expect(effective!.fields.attack).toBe('2');
    expect(effective!.fields.tags).toEqual(['нежить', 'стена']);
    expect(effective!.fields.unique).toBe(true);
    expect(effective!.fields.description).toBe('<p>Новое</p>');
    expect(definition.fields.wall).toBe(2);
    expect(definition.fields.tags).toEqual(['нежить']);
  });

  it('image-оверрайд переносит найденную сводку в files[field], без сводки — фолбэк', () => {
    const manifest = rulesetStore.getByCode('duel')!.manifest;
    const definition: CardDefinition = {
      ...typedDefinition(['fighter'], { stance: 'Стойка', portrait: null, rules: '<p>x</p>' }, { other: summary }),
      ruleset: 'duel',
      image: summary,
    };
    const applied = cardTableOverrideService.applyToDefinition(
      definition,
      [{ field: 'portrait', value: 2, until: 'turn' }],
      manifest,
    );
    expect(applied!.fields.portrait).toBe(2);
    expect(applied!.files?.portrait).toEqual(summary);
    expect(definition.files?.portrait).toBeUndefined();

    const missing = cardTableOverrideService.applyToDefinition(
      definition,
      [{ field: 'portrait', value: 99, until: 'turn' }],
      manifest,
    );
    expect(missing!.fields.portrait).toBe(99);
    expect(missing!.files?.portrait).toBeUndefined();
    const cardWithOverride: CardInstanceView = {
      ...card(definition),
      overrides: [{ field: 'portrait', value: 99, until: 'turn' }],
    };
    expect(cardTableOverrideService.getImageFallbacks(cardWithOverride, manifest)).toEqual([
      { field: 'portrait', fileId: 99 },
    ]);
    const withSummary: CardInstanceView = {
      ...card(definition),
      overrides: [{ field: 'portrait', value: 2, until: 'turn' }],
    };
    expect(cardTableOverrideService.getImageFallbacks(withSummary, manifest)).toEqual([]);
  });

  it('getFieldOptions отдаёт поля merged-схемы и маркер только токену', () => {
    const manifest = rulesetStore.getByCode('dki')!.manifest;
    const definition = typedDefinition(['creature', 'wall'], { attack: '2', wall: 2 });
    const options = cardTableOverrideService.getFieldOptions(card(definition, true), manifest);
    expect(options.map((option) => option.code)).toContain('attack');
    expect(options.map((option) => option.code)).toContain('wall');
    expect(options.find((option) => option.code === destroyMarkerField)?.isMarker).toBe(true);
    const plainOptions = cardTableOverrideService.getFieldOptions(card(definition, false), manifest);
    expect(plainOptions.some((option) => option.code === destroyMarkerField)).toBe(false);
  });

  it('подписи, сроки, совместимость и маркер уничтожения', () => {
    const manifest = rulesetStore.getByCode('dki')!.manifest;
    expect(cardTableOverrideService.getOverrideTitle('wall', manifest)).toBe('Стена X');
    expect(cardTableOverrideService.getOverrideTitle('unknown', manifest)).toBe('unknown');
    expect(cardTableOverrideService.getOverrideTitle(destroyMarkerField, manifest)).toBe('Уничтожить в конце хода');
    expect(cardTableOverrideService.getUntilLabel('turn')).toBe('до конца хода');
    expect(cardTableOverrideService.getUntilLabel('end_of_turn')).toBe('в конце хода');
    expect(cardTableOverrideService.getUntilLabel('custom')).toBe('custom');
    expect(cardTableOverrideService.formatValue({ a: 1 } as never)).toContain('a');
    const marked: CardInstanceView = {
      ...card(typedDefinition(['creature'], { attack: '2' }), true),
      overrides: [{ field: destroyMarkerField, value: true, until: 'end_of_turn' }],
    };
    expect(cardTableOverrideService.hasDestroyAtTurnEnd(marked)).toBe(true);
    expect(cardTableOverrideService.isCompatibleValue('bool', 'true')).toBe(false);
    expect(cardTableOverrideService.isCompatibleValue('number', true)).toBe(false);
  });

  it('редактор стартовых оверрайдов: нормализация по типам, срок и image-фолбэк', async () => {
    const dki = rulesetStore.getByCode('dki')!.manifest;
    const definition = typedDefinition(['creature', 'wall'], { attack: '2', wall: 2, tags: [], unique: false });
    expect(
      cardTableOverrideService.getFieldOptionsForDefinition(definition, dki).map((option) => option.code),
    ).toContain('wall');
    expect(
      cardTableOverrideService.getFieldOptionsForDefinition(definition, dki, true).some((option) => option.isMarker),
    ).toBe(true);
    expect(cardTableOverrideService.normalizeInputValue('text', ' abc ')).toBe(' abc ');
    expect(cardTableOverrideService.normalizeInputValue('text', 'x'.repeat(4001))).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('html', '<p>x</p>')).toBe('<p>x</p>');
    expect(cardTableOverrideService.normalizeInputValue('html', 'x'.repeat(20001))).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('number', '1.5')).toBe(1.5);
    expect(cardTableOverrideService.normalizeInputValue('number', '')).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('number', true)).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('number', 'Infinity')).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('bool', true)).toBe(true);
    expect(cardTableOverrideService.normalizeInputValue('bool', 'true')).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('tags', ' a, b , a, ')).toEqual(['a', 'b']);
    expect(cardTableOverrideService.normalizeInputValue('tags', 'x'.repeat(65))).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('image', '2')).toBe(2);
    expect(cardTableOverrideService.normalizeInputValue('image', 0)).toBeNull();
    expect(cardTableOverrideService.normalizeInputValue('image', '2.5')).toBeNull();
    expect(cardTableOverrideService.normalizeUntilInput(' turn ')).toBe('turn');
    expect(cardTableOverrideService.normalizeUntilInput('  ')).toBeNull();
    expect(cardTableOverrideService.normalizeUntilInput('x'.repeat(256))).toBeNull();

    const duel = rulesetStore.getByCode('duel')!.manifest;
    const duelDefinition: CardDefinition = {
      ...typedDefinition(['fighter'], { stance: 'Стойка', portrait: null, rules: '<p>x</p>' }, { other: summary }),
      ruleset: 'duel',
      image: summary,
    };
    const overrideCard: CardInstanceView = {
      ...card(duelDefinition),
      overrides: [{ field: 'portrait', value: 2, until: 'turn' }],
    };
    expect(cardTableOverrideService.findImageSummary(duelDefinition, 2)).toEqual(summary);
    expect(cardTableOverrideService.getImageFallbacks(overrideCard, duel)).toEqual([]);
    expect(cardTableOverrideService.getImageFallbacks(overrideCard, duel, [2])).toEqual([
      { field: 'portrait', fileId: 2 },
    ]);
    expect(cardTableOverrideService.getImageFallbackLabel(duelDefinition, { field: 'portrait', fileId: 2 })).toBe(
      'Изображение #2 (оверрайд)',
    );
    expect(cardTableOverrideService.getImageFallbackLabel(duelDefinition, { field: 'portrait', fileId: 99 })).toBe(
      'Изображение #99 (оверрайд, нет публичной сводки)',
    );
  });
});
