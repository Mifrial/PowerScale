import { describe, it, expect } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { CardHtmlService } from '@/modules/Cards/CardSet/Service/CardHtmlService';
import { CardDefinitionFormService } from '@/modules/Cards/CardSet/Service/CardDefinitionFormService';

function manifest(code: string): RuleSetManifest {
  const record = rulesetManifests.find((entry) => entry.code === code);
  if (!record) throw new Error('missing manifest');

  return structuredClone(record.manifest);
}

const service = new CardDefinitionFormService(new CardHtmlService());

describe('CardDefinitionFormService', () => {
  it('form=image: required imageId, пустые types/fields объектом', () => {
    const result = service.validateCreate(manifest('duel'), {
      setId: 1,
      form: 'image',
      types: [],
      name: '  Картинка  ',
      fields: {},
      imageId: 3,
    });
    expect(result.errors).toEqual({});
    expect(result.payload?.name).toBe('Картинка');
    expect(result.payload?.fields).toEqual({});

    expect(
      service.validateCreate(manifest('duel'), {
        setId: 1,
        form: 'image',
        types: [],
        name: 'Картинка',
        fields: {},
        imageId: null,
      }).errors.imageId,
    ).toBeDefined();
    expect(
      service.validateCreate(manifest('duel'), {
        setId: 1,
        form: 'image',
        types: ['fighter'],
        name: 'Картинка',
        fields: {},
        imageId: 3,
      }).errors.types,
    ).toBeDefined();
    expect(
      service.validateCreate(manifest('duel'), {
        setId: 1,
        form: 'image',
        types: [],
        name: 'Картинка',
        fields: { might: 1 },
        imageId: 3,
      }).errors.fields,
    ).toBeDefined();
  });

  it('typed multi-types: все типы полей, required, tags, лимиты, unknown', () => {
    const duel = manifest('duel');
    const valid = service.validateCreate(duel, {
      setId: 1,
      form: 'typed',
      types: ['fighter', 'scout'],
      name: 'Разведчик',
      fields: {
        might: 3,
        agility: 2,
        stance: 'Стойка',
        trait: 'Черта',
        keywords: [' человек ', 'человек', 'воин', ''],
        elite: true,
        portrait: 3,
        rules: '<p>Бой</p>',
      },
      imageId: null,
    });
    expect(valid.errors).toEqual({});
    expect(valid.payload?.fields.keywords).toEqual(['человек', 'воин']);
    expect(valid.payload?.types).toEqual(['fighter', 'scout']);

    const missing = service.validateCreate(duel, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: { rules: '<p>x</p>' },
      imageId: null,
    });
    expect(missing.payload).toBeNull();
    expect(missing.errors['fields.might']).toBeDefined();

    const badTypes = service.validateCreate(duel, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: { might: '3', rules: '<p>x</p>', unknown: 1, elite: 'yes' },
      imageId: null,
    });
    expect(badTypes.errors['fields.might']).toBeDefined();
    expect(badTypes.errors['fields.unknown']).toBeDefined();
    expect(badTypes.errors['fields.elite']).toBeDefined();

    const tooLong = service.validateCreate(duel, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: { might: 3, rules: 'x'.repeat(20001) },
      imageId: null,
    });
    expect(tooLong.errors['fields.rules']).toBeDefined();

    const tooManyTags = service.validateCreate(duel, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: {
        might: 3,
        rules: '<p>x</p>',
        keywords: Array.from({ length: 129 }, (_, index) => `t${index}`),
      },
      imageId: null,
    });
    expect(tooManyTags.errors['fields.keywords']).toBeDefined();
  });

  it('tokens: список фишек нормализуется и защищён от дублей и лимитов', () => {
    const dki = manifest('dki');
    const heroFields = {
      hp: 10,
      attack_base: 1,
      mana_max: 2,
      leadership_max: 1,
      abilities: '<p>Умение</p>',
      xp: '<p>0</p>',
    };
    const valid = service.validateCreate(dki, {
      setId: 1,
      form: 'typed',
      types: ['hero'],
      name: 'Некромант',
      fields: {
        ...heroFields,
        tokens: [
          { definitionId: 2, count: 1, name: ' Скелет ' },
          { definitionId: 4, count: 2, name: 'Призрак' },
        ],
      },
      imageId: null,
    });
    expect(valid.errors).toEqual({});
    expect(valid.payload?.fields.tokens).toEqual([
      { definitionId: 2, count: 1, name: 'Скелет' },
      { definitionId: 4, count: 2, name: 'Призрак' },
    ]);

    const invalid = [
      'not a list',
      [{ definitionId: 2, count: 0, name: 'Скелет' }],
      [
        { definitionId: 2, count: 1, name: 'Скелет' },
        { definitionId: 2, count: 1, name: 'Дубль' },
      ],
      [{ definitionId: 2, count: 1, name: '  ' }],
      [{ definitionId: 2, count: 1, name: 'Скелет', extra: true }],
    ];
    for (const tokens of invalid) {
      expect(
        service.validateCreate(dki, {
          setId: 1,
          form: 'typed',
          types: ['hero'],
          name: 'Некромант',
          fields: { ...heroFields, tokens },
          imageId: null,
        }).errors[`fields.tokens`],
      ).toBeDefined();
    }
  });

  it('сохраняет общие значения при смене типов и разрешает прежний неактивный тип', () => {
    const duel = manifest('duel');
    const schema = getTypeSchemaService().resolve(duel, ['fighter']);
    const kept = service.keepSchemaFields({ might: 3, stance: 'Стойка', agility: 2, stale: 'keep' }, schema);
    expect(kept).toEqual({ might: 3, stance: 'Стойка' });

    const inactive = structuredClone(duel);
    const scout = inactive.types.find((type) => type.code === 'scout');
    if (!scout) throw new Error('missing scout');
    scout.active = false;
    const createFail = service.validateCreate(inactive, {
      setId: 1,
      form: 'typed',
      types: ['fighter', 'scout'],
      name: 'Нельзя',
      fields: { might: 3, agility: 2, rules: '<p>x</p>' },
      imageId: null,
    });
    expect(createFail.errors.types).toBeDefined();

    const updateOk = service.validateUpdate(
      inactive,
      {
        id: 10,
        form: 'typed',
        types: ['fighter', 'scout'],
        name: 'Можно',
        fields: { might: 3, agility: 2, rules: '<p>x</p>' },
        imageId: null,
      },
      ['fighter', 'scout'],
    );
    expect(updateOk.errors).toEqual({});
    expect(updateOk.payload?.types).toEqual(['fighter', 'scout']);
  });

  it('правила imageId: form=image нельзя очистить, typed можно; прежний id проходит', () => {
    const duel = manifest('duel');
    const imageClear = service.validateUpdate(
      duel,
      { id: 8, form: 'image', types: [], name: 'Картинка', fields: {}, imageId: null },
      [],
    );
    expect(imageClear.errors.imageId).toBeDefined();

    const typedClear = service.validateUpdate(
      duel,
      {
        id: 7,
        form: 'typed',
        types: ['fighter'],
        name: 'Боец',
        fields: { might: 3, rules: '<p>x</p>' },
        imageId: null,
      },
      ['fighter'],
    );
    expect(typedClear.errors).toEqual({});
    expect(typedClear.payload?.imageId).toBeNull();

    const sameOld = service.validateUpdate(
      duel,
      {
        id: 8,
        form: 'image',
        types: [],
        name: 'Картинка',
        fields: {},
        imageId: 3,
      },
      [],
    );
    expect(sameOld.errors).toEqual({});
  });

  it('имя: trim, пустое и слишком длинное', () => {
    const duel = manifest('duel');
    const base = {
      setId: 1,
      form: 'typed' as const,
      types: ['fighter'],
      fields: { might: 3, rules: '<p>x</p>' },
      imageId: null,
    };
    expect(service.validateCreate(duel, { ...base, name: '   ' }).errors.name).toBeDefined();
    expect(service.validateCreate(duel, { ...base, name: 'x'.repeat(256) }).errors.name).toBeDefined();
  });
});
