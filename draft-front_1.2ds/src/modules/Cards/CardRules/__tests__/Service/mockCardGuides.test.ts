import { describe, it, expect, beforeEach } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { mockCardGuidesApi } from '@/modules/Cards/CardRules/Mock/mockCardGuidesApi';
import { mockCardGuidesAdminApi } from '@/modules/Cards/CardRules/Mock/mockCardGuidesAdminApi';
import { resetMockCardGuides } from '@/modules/Cards/CardRules/Mock/cardGuideStore';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

beforeEach(() => {
  resetMockRulesets();
  resetMockCardGuides();
});

describe('mockCardGuidesApi и mockCardGuidesAdminApi на общем store', () => {
  it('публичный список: dki/duel, только active, сортировка position/id, ошибка системы', async () => {
    const dki = await mockCardGuidesApi.getSections('dki');
    expect(dki.map((section) => section.ruleset)).toEqual(['dki', 'dki', 'dki']);
    expect(dki.map((section) => section.position)).toEqual([1, 2, 3]);
    expect(dki.every((section) => section.active)).toBe(true);
    const duel = await mockCardGuidesApi.getSections('duel');
    expect(duel).toHaveLength(1);
    await expect(mockCardGuidesApi.getSections('missing')).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('structuredClone и общий store: админские правки видны публичному API', async () => {
    const first = await mockCardGuidesApi.getSections('dki');
    first[0]!.title = 'Порча';
    expect((await mockCardGuidesApi.getSections('dki'))[0]!.title).not.toBe('Порча');

    const adminList = await mockCardGuidesAdminApi.getList('dki');
    expect(adminList).toHaveLength(3);
    const deactivated = await mockCardGuidesAdminApi.setActive(adminList[1]!.id, false);
    expect(deactivated.active).toBe(false);
    expect((await mockCardGuidesApi.getSections('dki')).map((section) => section.position)).toEqual([1, 3]);
    expect((await mockCardGuidesAdminApi.getList('dki')).map((section) => section.active)).toEqual([true, false, true]);
    expect((await mockCardGuidesAdminApi.get(deactivated.id)).active).toBe(false);

    const updated = await mockCardGuidesAdminApi.update({
      id: adminList[0]!.id,
      title: '  Новый заголовок  ',
      html: '<p onclick="evil()">Текст</p><script>bad()</script>',
    });
    expect(updated.title).toBe('Новый заголовок');
    expect(updated.html).toBe('<p>Текст</p>');
    expect((await mockCardGuidesApi.getSections('dki'))[0]!.title).toBe('Новый заголовок');
  });

  it('create: авто-позиция с учётом inactive, sanitize, ошибки валидации и системы', async () => {
    const existing = await mockCardGuidesAdminApi.getList('dki');
    await mockCardGuidesAdminApi.setActive(existing[2]!.id, false);
    const created = await mockCardGuidesAdminApi.create({
      ruleset: 'dki',
      title: ' Новый ',
      html: '<p>Текст</p><iframe src="https://evil">Кадр</iframe><a href="javascript:x">X</a>',
    });
    expect(created.id).toBeGreaterThan(existing.length);
    expect(created.position).toBe(4);
    expect(created.title).toBe('Новый');
    expect(created.html).toContain('<p>Текст</p>');
    expect(created.html).not.toContain('<iframe');
    expect(created.html).not.toContain('javascript');
    expect(created.active).toBe(true);

    await expect(mockCardGuidesAdminApi.create({ ruleset: 'dki', title: '', html: '<p>x</p>' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'title' },
    });
    await expect(
      mockCardGuidesAdminApi.create({ ruleset: 'dki', title: 'Т', html: '<script>bad()</script>' }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'html' } });
    await expect(
      mockCardGuidesAdminApi.create({ ruleset: 'missing', title: 'Т', html: '<p>x</p>' }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('reorder: полная перестановка включая inactive и ошибки ids', async () => {
    const all = await mockCardGuidesAdminApi.getList('dki');
    const ids = all.map((section) => section.id);
    await mockCardGuidesAdminApi.setActive(ids[1]!, false);
    await mockCardGuidesAdminApi.reorder('dki', [ids[2]!, ids[0]!, ids[1]!]);
    const reordered = await mockCardGuidesAdminApi.getList('dki');
    expect(reordered.map((section) => section.id)).toEqual([ids[2], ids[0], ids[1]]);
    expect(reordered.map((section) => section.position)).toEqual([1, 2, 3]);

    for (const badIds of [
      [ids[0]!, ids[1]!],
      [ids[0]!, ids[0]!, ids[1]!],
      [ids[0]!, ids[1]!, 999],
    ]) {
      const error = await mockCardGuidesAdminApi.reorder('dki', badIds).catch((caught: unknown) => caught);
      expect(error).toBeInstanceOf(ActionFailure);
      expect((error as ActionFailure).code).toBe('CARD_INVALID');
      expect((error as ActionFailure).details).toEqual({ field: 'ids' });
    }
    expect((await mockCardGuidesAdminApi.getList('dki')).map((section) => section.id)).toEqual([
      ids[2],
      ids[0],
      ids[1],
    ]);
    await expect(mockCardGuidesAdminApi.reorder('missing', [])).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('get/update/setActive несуществующего id и reset возвращают исходные фикстуры', async () => {
    await expect(mockCardGuidesAdminApi.get(999)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(mockCardGuidesAdminApi.update({ id: 999, title: 'Т', html: '<p>x</p>' })).rejects.toMatchObject({
      code: 'CARD_NOT_FOUND',
    });
    await expect(mockCardGuidesAdminApi.setActive(999, false)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });

    await mockCardGuidesAdminApi.create({ ruleset: 'duel', title: 'Новый', html: '<p>Текст</p>' });
    expect(await mockCardGuidesApi.getSections('duel')).toHaveLength(2);
    resetMockCardGuides();
    expect(await mockCardGuidesApi.getSections('duel')).toHaveLength(1);
    await mockCardGuidesAdminApi.setActive(4, false);
    expect((await mockCardGuidesApi.getSections('duel')).length).toBe(0);
    expect(rulesetStore.getByCode('dki')?.code).toBe('dki');
  });
});
