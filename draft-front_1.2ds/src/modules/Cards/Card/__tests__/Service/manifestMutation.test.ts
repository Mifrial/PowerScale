import { describe, it, expect } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { ManifestMutationService } from '@/modules/Cards/Card/Service/ManifestMutationService';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

function duel(): RuleSetManifest {
  const record = rulesetManifests.find((entry) => entry.code === 'duel');
  if (!record) throw new Error('missing duel');

  return structuredClone(record.manifest);
}

describe('ManifestMutationService', () => {
  const service = new ManifestMutationService();

  it('апдейтеры не мутируют вход и меняют только цель', () => {
    const original = duel();
    const snapshot = JSON.stringify(original);
    const active = service.setTokenTypeActive(original, 'poison', false);
    expect(JSON.stringify(original)).toBe(snapshot);
    expect(active.tokenTypes.find((token) => token.code === 'poison')?.active).toBe(false);

    const disabled = service.setFieldActive(original, 'fighter', 'elite', false);
    expect(disabled.types[0]?.fields.find((field) => field.code === 'elite')?.active).toBe(false);
    expect(service.setModeActive(original, 'arena', false).modes[0]?.active).toBe(false);
    expect(service.setTypeActive(original, 'scout', false).types[1]?.active).toBe(false);
    expect(service.updateType(original, 'fighter', 'Боец', true, 'mdi-sword').types[0]?.icon).toBe('mdi-sword');
    expect(service.updateType(original, 'fighter', 'Боец', true, '').types[0]?.icon).toBeNull();
    expect(service.setZoneActive(original, 'arena', 'hand', false).modes[0]?.zones[0]?.active).toBe(false);
  });

  it('добавляет новые коды и удаляет только несохранённые', () => {
    const original = duel();
    const withMode = service.addMode(original, { code: 'new-mode', title: 'Новый', active: true, zones: [] });
    expect(withMode.modes).toHaveLength(2);
    expect(service.removeMode(withMode, 'new-mode', ['arena']).modes).toHaveLength(1);
    expect(() => service.removeMode(original, 'arena', ['arena'])).toThrow();

    const withType = service.addType(original, {
      code: 'new-type',
      title: 'Новый',
      active: true,
      fields: [{ code: 'text', title: 'Текст', type: 'text', required: false, active: true }],
      layout: [{ slot: 'body', fields: ['text'] }],
    });
    expect(withType.types).toHaveLength(3);
    expect(service.removeType(withType, 'new-type', ['fighter', 'scout']).types).toHaveLength(2);
    expect(() => service.removeType(original, 'scout', ['fighter', 'scout'])).toThrow();

    const withField = service.addField(original, 'fighter', {
      code: 'new-field',
      title: 'Новое',
      type: 'text',
      required: false,
      active: true,
    });
    expect(withField.types[0]?.fields).toHaveLength(7);
    expect(service.removeField(withField, 'fighter', 'new-field', ['fighter:might']).types[0]?.fields).toHaveLength(6);
    expect(() => service.removeField(original, 'fighter', 'elite', ['fighter:elite'])).toThrow();

    const withToken = service.addTokenType(original, { code: 'burn', title: 'Горение', active: true });
    expect(withToken.tokenTypes).toHaveLength(3);
    expect(service.removeTokenType(withToken, 'burn', ['shield', 'poison']).tokenTypes).toHaveLength(2);
    expect(() => service.removeTokenType(original, 'poison', ['shield', 'poison'])).toThrow();
  });

  it('назначает поле в блок, переносит порядок и обновляет зону/старт', () => {
    const original = duel();
    const moved = service.assignFieldToSlot(original, 'fighter', 'stance', 'footer');
    expect(moved.types[0]?.layout.find((slot) => slot.slot === 'footer')?.fields).toEqual(['stance']);
    expect(moved.types[0]?.layout.find((slot) => slot.slot === 'headerRight')?.fields).toEqual([]);

    const fighter = original.types[0];
    if (!fighter) throw new Error('missing fighter');
    service.moveFieldInSlot(original, 'scout', 'body', 0, 0);
    const withTwoFields = service.addType(original, {
      code: 'two',
      title: 'Два',
      active: true,
      fields: [
        { code: 'a', title: 'A', type: 'text', required: false, active: true },
        { code: 'b', title: 'B', type: 'text', required: false, active: true },
      ],
      layout: [{ slot: 'body', fields: ['a', 'b'] }],
    });
    const reordered = service.moveFieldInSlot(withTwoFields, 'two', 'body', 0, 1);
    expect(reordered.types.find((type) => type.code === 'two')?.layout[0]?.fields).toEqual(['b', 'a']);

    const starting = service.updateStarting(original, 'arena', 'hand', { source: 'drawFromDeck', count: 5 });
    expect(starting.modes[0]?.zones[0]?.starting.count).toBe(5);
    expect(service.updateTitle(original, 'Новое имя').title).toBe('Новое имя');
    expect(fighter.fields).toHaveLength(6);
  });

  it('находит конфликты удаления режима, зоны, типа, поля и жетона', () => {
    const oldManifest = duel();
    const withoutMode = structuredClone(oldManifest);
    withoutMode.modes = [];
    expect(service.findPreservedConflict(oldManifest, withoutMode)).toEqual({ kind: 'mode', code: 'arena' });

    const withoutZone = structuredClone(oldManifest);
    withoutZone.modes[0]!.zones = withoutZone.modes[0]!.zones.filter((zone) => zone.code !== 'board');
    expect(service.findPreservedConflict(oldManifest, withoutZone)).toEqual({
      kind: 'zone',
      code: 'board',
      modeCode: 'arena',
    });

    const withoutType = structuredClone(oldManifest);
    withoutType.types = withoutType.types.filter((type) => type.code !== 'scout');
    expect(service.findPreservedConflict(oldManifest, withoutType)).toEqual({ kind: 'type', code: 'scout' });

    const withoutField = structuredClone(oldManifest);
    withoutField.types[0]!.fields = withoutField.types[0]!.fields.filter((field) => field.code !== 'elite');
    expect(service.findPreservedConflict(oldManifest, withoutField)).toEqual({
      kind: 'field',
      code: 'elite',
      typeCode: 'fighter',
    });

    const withoutToken = structuredClone(oldManifest);
    withoutToken.tokenTypes = withoutToken.tokenTypes.filter((token) => token.code !== 'poison');
    expect(service.findPreservedConflict(oldManifest, withoutToken)).toEqual({ kind: 'tokenType', code: 'poison' });
  });
});
