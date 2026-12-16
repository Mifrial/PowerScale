import { describe, it, expect, beforeEach } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { mockCardRulesetsAdminApi } from '@/modules/Cards/Card/Mock/mockCardRulesetsAdminApi';
import { mockCardRulesetsApi } from '@/modules/Cards/Card/Mock/mockCardRulesetsApi';
import { rulesetStore, resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';

function duel(): RuleSetManifest {
  const record = rulesetStore.getByCode('duel');
  if (!record) throw new Error('missing duel');

  return structuredClone(record.manifest);
}

beforeEach(() => {
  resetMockRulesets();
});

describe('mockCardRulesetsAdminApi и общий store', () => {
  it('общий store: правка видна публичному API, inactive скрыт из списка, но доступен по коду', async () => {
    const duelRecord = (await mockCardRulesetsAdminApi.getList()).find((entry) => entry.code === 'duel');
    if (!duelRecord) throw new Error('missing duel');
    const manifest = structuredClone(duelRecord.manifest);
    manifest.title = 'Дуэль изменённая';
    const updated = await mockCardRulesetsAdminApi.update(duelRecord.id, manifest);
    expect(updated.manifest.title).toBe('Дуэль изменённая');
    expect((await mockCardRulesetsApi.getRulesets()).find((entry) => entry.code === 'duel')?.manifest.title).toBe(
      'Дуэль изменённая',
    );

    await mockCardRulesetsAdminApi.setActive(duelRecord.id, false);
    expect((await mockCardRulesetsApi.getRulesets()).map((entry) => entry.code)).toEqual(['dki']);
    expect((await mockCardRulesetsApi.getRulesetByCode('duel')).active).toBe(false);
    expect((await mockCardRulesetsAdminApi.getList()).find((entry) => entry.code === 'duel')?.active).toBe(false);
    const first = await mockCardRulesetsAdminApi.getList();
    first[0]!.manifest.title = 'Порча';
    expect((await mockCardRulesetsAdminApi.getList())[0]!.manifest.title).not.toBe('Порча');
  });

  it('create/update/setActive: дубль кода, смена кода, валидация манифеста', async () => {
    const created = await mockCardRulesetsAdminApi.create({
      code: 'fresh',
      title: 'Новая',
      modes: duel().modes,
      types: duel().types,
      tokenTypes: duel().tokenTypes,
    });
    expect(created.id).toBeGreaterThan(2);
    await expect(mockCardRulesetsAdminApi.create(created.manifest)).rejects.toMatchObject({ code: 'CARD_INVALID' });
    const bad = structuredClone(created.manifest);
    bad.title = '';
    await expect(mockCardRulesetsAdminApi.update(created.id, bad)).rejects.toMatchObject({
      code: 'CARD_MANIFEST_INVALID',
    });
    const codeChanged = structuredClone(created.manifest);
    codeChanged.code = 'other';
    await expect(mockCardRulesetsAdminApi.update(created.id, codeChanged)).rejects.toMatchObject({
      code: 'CARD_MANIFEST_INVALID',
    });
    const toggled = await mockCardRulesetsAdminApi.setActive(created.id, false);
    expect(toggled.active).toBe(false);
  });

  it('запрещает удаление сохранённых кодов и пар «режим+зона»/«тип+поле» с деталями', async () => {
    const record = (await mockCardRulesetsAdminApi.getList()).find((entry) => entry.code === 'duel');
    if (!record) throw new Error('missing duel');
    const removedField = structuredClone(record.manifest);
    removedField.types[0]!.fields = removedField.types[0]!.fields.filter((field) => field.code !== 'elite');
    for (const block of removedField.types[0]!.layout) {
      block.fields = block.fields.filter((code) => code !== 'elite');
    }
    const fieldError = await mockCardRulesetsAdminApi
      .update(record.id, removedField)
      .catch((caught: unknown) => caught);
    expect(fieldError).toBeInstanceOf(ActionFailure);
    expect((fieldError as ActionFailure).code).toBe('CARD_RULESET_CONFLICT');
    expect((fieldError as ActionFailure).details).toEqual({ kind: 'field', code: 'elite', typeCode: 'fighter' });

    const movedZone = structuredClone(record.manifest);
    const board = movedZone.modes[0]!.zones.find((zone) => zone.code === 'board');
    movedZone.modes[0]!.zones = movedZone.modes[0]!.zones.filter((zone) => zone.code !== 'board');
    movedZone.modes.push({ code: 'other', title: 'Другой', active: true, zones: board ? [board] : [] });
    const zoneError = await mockCardRulesetsAdminApi.update(record.id, movedZone).catch((caught: unknown) => caught);
    expect((zoneError as ActionFailure).details).toEqual({ kind: 'zone', code: 'board', modeCode: 'arena' });

    const soft = structuredClone(record.manifest);
    soft.modes[0]!.active = false;
    soft.types[0]!.fields[0]!.active = false;
    soft.tokenTypes[0]!.active = false;
    const saved = await mockCardRulesetsAdminApi.update(record.id, soft);
    expect(saved.manifest.modes[0]?.active).toBe(false);
    expect(saved.manifest.types[0]?.fields[0]?.active).toBe(false);
    expect(saved.manifest.tokenTypes[0]?.active).toBe(false);
  });

  it('get несуществующей системы — CARD_NOT_FOUND', async () => {
    await expect(mockCardRulesetsAdminApi.get(999)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(mockCardRulesetsApi.getRulesetByCode('missing')).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });
});
