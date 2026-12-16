import { describe, it, expect, beforeEach } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { mockCardSetApi, resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

beforeEach(() => {
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('mockCardSetApi', () => {
  it('публичные списки active-only, фильтры и пагинация', async () => {
    const page = await mockCardSetApi.findSets({});
    expect(page.total).toBe(2);
    expect(page.items.map((set) => set.ruleset)).toEqual(['dki', 'duel']);
    const filtered = await mockCardSetApi.findSets({ ruleset: 'dki', q: 'базовый' });
    expect(filtered.items).toHaveLength(1);
    const paged = await mockCardSetApi.findSets({ limit: 1, offset: 1 });
    expect(paged.items).toHaveLength(1);
    expect(paged.total).toBe(2);
  });

  it('владение: чужой набор нельзя править/выключать, свой можно; id не переиспользуется', async () => {
    await expect(mockCardSetApi.updateSet({ setId: 2, name: 'Чужой' })).rejects.toMatchObject({
      code: 'CARD_SET_DENIED',
    });
    await expect(mockCardSetApi.deactivateSet(2)).rejects.toMatchObject({ code: 'CARD_SET_DENIED' });
    const updated = await mockCardSetApi.updateSet({ setId: 1, name: 'Новое имя' });
    expect(updated.name).toBe('Новое имя');
    await mockCardSetApi.deactivateSet(1);
    await expect(mockCardSetApi.getSet(1)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    expect((await mockCardSetApi.findSets({})).total).toBe(1);
    const created = await mockCardSetApi.createSet({ ruleset: 'dki', name: 'Ещё' });
    expect(created.id).toBeGreaterThan(2);
    expect(created.ownerId).toBe(1);
    await expect(mockCardSetApi.createSet({ ruleset: 'missing', name: 'X' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
    });
  });

  it('карты: две системы, multi-types, валидация формы, soft-delete и id', async () => {
    const duelSet = await mockCardSetApi.createSet({ ruleset: 'duel', name: 'Дуэль' });
    const created = await mockCardSetApi.createCard({
      setId: duelSet.id,
      form: 'typed',
      types: ['fighter', 'scout'],
      name: 'Командир',
      fields: { might: 3, agility: 2, rules: '<p>Бой</p>', keywords: [' человек ', 'человек'] },
      imageId: null,
    });
    expect(created.ruleset).toBe('duel');
    expect(created.types).toEqual(['fighter', 'scout']);
    expect(created.fields.keywords).toEqual(['человек']);

    await expect(
      mockCardSetApi.createCard({
        setId: duelSet.id,
        form: 'image',
        types: [],
        name: 'Без картинки',
        fields: {},
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID' });

    await expect(
      mockCardSetApi.createCard({
        setId: duelSet.id,
        form: 'typed',
        types: ['fighter'],
        name: 'Лишнее',
        fields: { might: 3, rules: '<p>x</p>', nope: 1 },
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID' });

    const paged = await mockCardSetApi.findCards({ setId: duelSet.id, form: 'typed', q: 'Командир' });
    expect(paged.total).toBe(1);
    expect((await mockCardSetApi.findCards({ ruleset: 'dki' })).items.every((card) => card.ruleset === 'dki')).toBe(
      true,
    );

    const updated = await mockCardSetApi.updateCard({
      id: created.id,
      form: 'typed',
      types: ['fighter'],
      name: 'Командир 2',
      fields: { might: 4, rules: '<p>Бой</p>' },
      imageId: null,
    });
    expect(updated.name).toBe('Командир 2');
    expect(updated.fields.agility).toBe(2);

    await mockCardSetApi.deactivateCard(created.id);
    await expect(mockCardSetApi.getCard(created.id)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    const next = await mockCardSetApi.createCard({
      setId: duelSet.id,
      form: 'typed',
      types: ['fighter'],
      name: 'Новая',
      fields: { might: 3, rules: '<p>x</p>' },
      imageId: null,
    });
    expect(next.id).toBeGreaterThan(created.id);
  });

  it('картинки: сводка в ответе, очистка typed, запрет очистки image, URL только привязанного файла', async () => {
    expect(mockCardSetApi.getCardImageUrl(3)).not.toBe('');
    expect(mockCardSetApi.getCardImageUrl(999)).toBe('');
    const imageCard = await mockCardSetApi.getCard(8);
    expect(imageCard.imageId).toBe(3);
    expect(imageCard.image?.id).toBe(3);
    await expect(
      mockCardSetApi.createCard({
        setId: 1,
        form: 'image',
        types: [],
        name: 'Чужой файл',
        fields: {},
        imageId: 3,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'imageId' } });
    await expect(
      mockCardSetApi.createCard({
        setId: 1,
        form: 'image',
        types: [],
        name: 'Архивный файл',
        fields: {},
        imageId: 1,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'imageId' } });
    await expect(
      mockCardSetApi.createCard({
        setId: 1,
        form: 'image',
        types: [],
        name: 'Нет файла',
        fields: {},
        imageId: 999,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'imageId' } });
    const ownImage = await mockCardSetApi.createCard({
      setId: 1,
      form: 'image',
      types: [],
      name: 'Моя картинка',
      fields: {},
      imageId: 2,
    });
    await expect(
      mockCardSetApi.updateCard({
        id: ownImage.id,
        form: 'image',
        types: [],
        name: 'Без картинки',
        fields: {},
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID' });
    await expect(
      mockCardSetApi.updateCard({
        id: 8,
        form: 'image',
        types: [],
        name: 'Чужая',
        fields: {},
        imageId: 3,
      }),
    ).rejects.toMatchObject({ code: 'CARD_SET_DENIED' });
    const typed = await mockCardSetApi.createCard({
      setId: 1,
      form: 'typed',
      types: ['hero'],
      name: 'Герой',
      fields: {
        hp: 1,
        attack_base: 1,
        mana_max: 1,
        leadership_max: 1,
        abilities: '<p>a</p>',
        xp: '<p>x</p>',
      },
      imageId: 2,
    });
    expect(typed.image?.id).toBe(2);
    const cleared = await mockCardSetApi.updateCard({
      id: typed.id,
      form: 'typed',
      types: ['hero'],
      name: 'Герой 2',
      fields: typed.fields,
      imageId: null,
    });
    expect(cleared.imageId).toBeNull();
    expect(cleared.image).toBeNull();
    const failure = await mockCardSetApi.getCard(999).catch((caught: unknown) => caught);
    expect(failure).toBeInstanceOf(ActionFailure);
  });

  it('createCard запрещён при выключенной системе правил', async () => {
    const set = await mockCardSetApi.createSet({ ruleset: 'duel', name: 'Дуэль' });
    rulesetStore.mutate((records) =>
      records.map((record) => (record.code === 'duel' ? { ...record, active: false } : record)),
    );
    await expect(
      mockCardSetApi.createCard({
        setId: set.id,
        form: 'typed',
        types: ['fighter'],
        name: 'Нельзя',
        fields: { might: 3, rules: '<p>x</p>' },
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID' });
  });

  it('createCard проверяет владение файлами image-полей и сохраняет stale-поля при правке', async () => {
    const set = await mockCardSetApi.createSet({ ruleset: 'duel', name: 'Дуэль' });
    await expect(
      mockCardSetApi.createCard({
        setId: set.id,
        form: 'typed',
        types: ['fighter'],
        name: 'Чужой портрет',
        fields: { might: 3, rules: '<p>x</p>', portrait: 3 },
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'fields.portrait' } });

    const created = await mockCardSetApi.createCard({
      setId: set.id,
      form: 'typed',
      types: ['fighter'],
      name: 'Стойка',
      fields: { might: 3, rules: '<p>x</p>', stance: 'Старая стойка', portrait: 2 },
      imageId: null,
    });
    expect(created.files?.portrait?.id).toBe(2);

    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'duel') return record;
        const manifest = structuredClone(record.manifest);
        const fighter = manifest.types.find((type) => type.code === 'fighter');
        const stance = fighter?.fields.find((field) => field.code === 'stance');
        if (stance) stance.active = false;

        return { ...record, manifest };
      }),
    );
    const updated = await mockCardSetApi.updateCard({
      id: created.id,
      form: 'typed',
      types: ['fighter'],
      name: 'Стойка 2',
      fields: { might: 4, rules: '<p>x</p>', portrait: 2 },
      imageId: null,
    });
    expect(updated.fields.might).toBe(4);
    expect(updated.fields.stance).toBe('Старая стойка');
    expect(updated.fields.portrait).toBe(2);
    await expect(
      mockCardSetApi.updateCard({
        id: created.id,
        form: 'typed',
        types: ['fighter'],
        name: 'Плохой файл',
        fields: { might: 4, rules: '<p>x</p>', portrait: 1 },
        imageId: null,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'fields.portrait' } });
  });
});
