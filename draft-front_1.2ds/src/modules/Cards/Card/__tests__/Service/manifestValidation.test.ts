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
    second.layout = second.layout.filter((block) => block.block !== 'body');
    expect(validator.validate(badLayout).length).toBeGreaterThan(0);

    const badCompat = duel();
    const field = badCompat.types[0]?.fields.find((entry) => entry.code === 'keywords');
    if (field) field.title = 'Другие признаки';
    expect(validator.validate(badCompat).some((error) => error.includes('Несовместимые'))).toBe(true);

    const badZone = duel();
    const zone = badZone.modes[0]?.zones.find((entry) => entry.code === 'board');
    if (zone) {
      zone.scope = 'table';
      zone.ownerOnly = true;
    }
    expect(validator.validate(badZone).length).toBeGreaterThan(0);
  });
});
