import { describe, it, expect } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import { ManifestTemplateService } from '@/modules/Cards/Card/Service/ManifestTemplateService';
import { ManifestValidationService } from '@/modules/Cards/Card/Service/ManifestValidationService';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

function duel(): RuleSetManifest {
  const record = rulesetManifests.find((entry) => entry.code === 'duel');
  if (!record) throw new Error('missing duel');

  return structuredClone(record.manifest);
}

describe('ManifestValidationService и шаблон', () => {
  const validator = new ManifestValidationService();

  it('шаблон новой системы проходит валидатор и не содержит DKI-кодов', () => {
    const template = new ManifestTemplateService().createNew('test-system', 'Тестовая система');
    expect(validator.validate(template)).toEqual([]);
    expect(template.code).toBe('test-system');
    expect(JSON.stringify(template)).not.toContain('dki');
    expect(template.types[0]?.fields.every((field) => field.active)).toBe(true);
  });

  it('DKI и duel валидны', () => {
    for (const record of rulesetManifests) {
      expect(validator.validate(record.manifest)).toEqual([]);
    }
  });

  it('проверяет секции колоды режима', () => {
    const withDeck = duel();
    const mode = withDeck.modes[0];
    if (!mode) throw new Error('missing mode');
    mode.deck = {
      uniqueField: 'elite',
      sections: [
        {
          code: 'hero_section',
          title: 'Лидер',
          min: 1,
          max: 1,
          cardTypes: ['fighter'],
          excludeCardTypes: [],
          fieldFilters: [{ field: 'might', value: 3 }],
          maxCopies: 1,
          targetZone: 'discard',
          shuffle: false,
          faceUp: true,
        },
      ],
    };
    expect(validator.validate(withDeck)).toEqual([]);
    const bad = duel();
    const badMode = bad.modes[0];
    if (!badMode) throw new Error('missing mode');
    badMode.deck = {
      uniqueField: 'Bad Field',
      sections: [
        {
          code: 'x',
          title: '',
          min: 2,
          max: 1,
          cardTypes: ['missing'],
          excludeCardTypes: [],
          fieldFilters: [],
          maxCopies: 0,
          targetZone: 'board',
          shuffle: false,
          faceUp: null,
        },
      ],
    };
    expect(validator.validate(bad).length).toBeGreaterThan(0);
  });

  it('drawFromDeck требует личную deck-зону, none отклоняет shuffle', () => {
    const tableDeck = duel();
    const deck = tableDeck.modes[0]?.zones.find((zone) => zone.code === 'deck');
    if (!deck) throw new Error('missing deck');
    deck.scope = 'table';
    deck.visibility = 'public';
    deck.ownerOnly = false;
    deck.kind = 'deck';
    deck.starting = { source: 'none' };
    expect(validator.validate(tableDeck).some((error) => error.includes('личной зоны колоды'))).toBe(true);

    const extraShuffle = duel();
    const reserve = extraShuffle.modes[0]?.zones.find((zone) => zone.code === 'reserve');
    if (!reserve) throw new Error('missing reserve');
    reserve.starting = { source: 'none', shuffle: true };
    expect(validator.validate(extraShuffle).some((error) => error.includes('лишние поля'))).toBe(true);
  });

  it('ловит нарушения кода, лимитов, раскладки и совместимости полей', () => {
    const badCode = duel();
    badCode.code = 'Bad Code';
    expect(validator.validate(badCode).length).toBeGreaterThan(0);

    const badField = duel();
    const fighter = badField.types[0];
    if (!fighter) throw new Error('missing fighter');
    fighter.fields[0]!.type = 'date' as unknown as CardFieldType;
    expect(validator.validate(badField).length).toBeGreaterThan(0);

    const badLayout = duel();
    const second = badLayout.types[1];
    if (!second) throw new Error('missing scout');
    const firstSlot = second.layout[0];
    if (!firstSlot) throw new Error('missing scout slot');
    second.layout.push(structuredClone(firstSlot));
    expect(validator.validate(badLayout).some((error) => error.includes('Дубль слота'))).toBe(true);

    const badCompat = duel();
    const field = badCompat.types[0]?.fields.find((entry) => entry.code === 'keywords');
    if (field) field.title = 'Другие признаки';
    expect(validator.validate(badCompat).some((error) => error.includes('Несовместимые'))).toBe(true);

    const withUnplaced = duel();
    withUnplaced.types[0]?.fields.push({
      code: 'secret',
      title: 'Скрытое',
      type: 'text',
      required: false,
      active: true,
    });
    expect(validator.validate(withUnplaced)).toEqual([]);

    const badIcon = duel();
    const iconField = badIcon.types[0]?.fields[0];
    if (iconField) iconField.icon = 'Bad Icon';
    expect(validator.validate(badIcon).some((error) => error.includes('иконка'))).toBe(true);

    const badColor = duel();
    const colorField = badColor.types[0]?.fields[0];
    if (colorField) colorField.color = 'red';
    expect(validator.validate(badColor).some((error) => error.includes('цвет'))).toBe(true);

    const badZone = duel();
    const zone = badZone.modes[0]?.zones.find((entry) => entry.code === 'board');
    if (zone) {
      zone.scope = 'table';
      zone.ownerOnly = true;
    }
    expect(validator.validate(badZone).length).toBeGreaterThan(0);
  });
});
