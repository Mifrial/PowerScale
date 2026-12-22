import { describe, it, expect } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { TypeSchemaService } from '@/modules/Cards/Card/Service/TypeSchemaService';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

function manifest(code: string): RuleSetManifest {
  const record = rulesetManifests.find((entry) => entry.code === code);
  if (!record) throw new Error('missing fixture');

  return record.manifest;
}

describe('TypeSchemaService', () => {
  const service = new TypeSchemaService();

  it('объединяет DKI artifact+creature и enchantment+wall как PHP', () => {
    const dki = manifest('dki');
    const artifactCreature = service.resolve(dki, ['artifact', 'creature']);
    expect(artifactCreature.fields.map((field) => field.code)).toEqual([
      'mana_cost',
      'tags',
      'unique',
      'description',
      'tokens',
      'leadership_cost',
      'attack',
      'health',
    ]);
    expect(artifactCreature.slots.map((slot) => slot.slot)).toEqual([
      'headerRight',
      'art',
      'typeLine',
      'body',
      'corner',
    ]);
    expect(artifactCreature.slots[0]?.fields).toEqual(['mana_cost', 'leadership_cost']);
    expect(artifactCreature.slots[4]?.fields).toEqual(['attack', 'health']);

    const enchantmentWall = service.resolve(dki, ['enchantment', 'wall']);
    expect(enchantmentWall.fields.map((field) => field.code)).toEqual([
      'mana_cost',
      'tags',
      'unique',
      'description',
      'tokens',
      'wall',
      'attack',
      'health',
    ]);
    expect(enchantmentWall.slots[4]?.fields).toEqual(['wall', 'attack', 'health']);
  });

  it('объединяет duel fighter+scout: заголовки, поля и required OR', () => {
    const duel = manifest('duel');
    const schema = service.resolve(duel, ['fighter', 'scout']);
    expect(schema.fields.map((field) => field.code)).toEqual([
      'might',
      'stance',
      'keywords',
      'elite',
      'portrait',
      'rules',
      'agility',
      'trait',
    ]);
    expect(schema.slots[0]?.fields).toEqual(['stance', 'trait']);
    expect(schema.slots[4]?.fields).toEqual(['might', 'elite', 'agility']);

    const first: ManifestType = {
      code: 'first',
      title: 'Первый',
      active: true,
      fields: [{ code: 'power', title: 'Сила', type: 'number', required: false, active: true }],
      layout: [{ slot: 'corner', fields: ['power'] }],
    };
    const second: ManifestType = {
      ...first,
      code: 'second',
      fields: [{ code: 'power', title: 'Сила', type: 'number', required: true, active: true }],
    };
    const custom: RuleSetManifest = {
      code: 'custom',
      title: 'Custom',
      modes: [],
      types: [first, second],
      tokenTypes: [],
    };
    expect(service.resolve(custom, ['first', 'second']).fields[0]?.required).toBe(true);
  });

  it('ошибки: пустой, дубль, неизвестный, неактивный и несовместимый типы', () => {
    const duel = manifest('duel');
    const failures = [
      () => service.resolve(duel, []),
      () => service.resolve(duel, ['fighter', 'fighter']),
      () => service.resolve(duel, ['missing']),
    ];
    for (const action of failures) {
      expect(action).toThrow(ActionFailure);
    }

    const inactive: RuleSetManifest = structuredClone(duel);
    const scout = inactive.types.find((type) => type.code === 'scout');
    if (!scout) throw new Error('missing scout');
    scout.active = false;
    expect(() => service.resolve(inactive, ['fighter', 'scout'])).toThrow(/выключен/);
    expect(service.resolve(inactive, ['fighter', 'scout'], ['scout']).fields.map((field) => field.code)).toContain(
      'agility',
    );
    expect(() => service.resolve(inactive, ['scout'], ['fighter'])).toThrow(ActionFailure);

    const incompatible: RuleSetManifest = structuredClone(duel);
    const fighter = incompatible.types.find((type) => type.code === 'fighter');
    const field = fighter?.fields.find((entry) => entry.code === 'keywords');
    if (field) field.title = 'Другое';
    expect(() => service.resolve(incompatible, ['fighter', 'scout'])).toThrow(/Несовместимое/);
  });

  it('неактивные поля скрыты из полей и блоков, required не учитывается', () => {
    const duel = structuredClone(manifest('duel'));
    const fighter = duel.types.find((type) => type.code === 'fighter');
    if (!fighter) throw new Error('missing fighter');
    const stance: ManifestField | undefined = fighter.fields.find((field) => field.code === 'stance');
    if (!stance) throw new Error('missing stance');
    stance.active = false;
    const schema = service.resolve(duel, ['fighter', 'scout']);
    expect(schema.fields.some((field) => field.code === 'stance')).toBe(false);
    expect(schema.slots[0]?.fields).toEqual(['trait']);
  });

  it('активные типы и поля helper-методы', () => {
    const duel = structuredClone(manifest('duel'));
    const fighter = duel.types[0];
    if (!fighter) throw new Error('missing fighter');
    const textField = fighter.fields.find((field) => field.code === 'stance');
    if (textField) textField.active = false;
    expect(service.getActiveTypes(duel).map((type) => type.code)).toEqual(['fighter', 'scout']);
    expect(service.getActiveFields(fighter).map((field) => field.code)).not.toContain('stance');
    expect(service.findFieldByCode(fighter, 'might')?.title).toBe('Сила');
  });
});
