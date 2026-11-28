import { describe, expect, it } from 'vitest';
import { AbilityTreeService } from '@/modules/Roleplay/Character/Service/AbilityTreeService';
import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';

const service = new AbilityTreeService();

function ability(over: Partial<EditorAbility>): EditorAbility {
  return {
    ruleCode: 'bark-skin',
    code: 'bark-skin',
    name: 'Одеревенелая кожа',
    type: 'trait',
    description: '',
    processSteps: [],
    keywordIds: [],
    zones: [],
    level: 1,
    levels: [],
    automatic: false,
    gifted: false,
    giftedLevel: 0,
    derived: false,
    racial: true,
    visible: true,
    characteristic: false,
    characteristicCode: null,
    groupCode: null,
    parentCode: null,
    parameters: [],
    multiple: false,
    domainRef: null,
    instances: [],
    domain: null,
    domainCode: null,
    domainOptions: [],
    ...over,
  };
}

describe('AbilityTreeService', () => {
  it('вкладывает улучшение в родителя и оставляет родителя корнем', () => {
    const parent = ability({});
    const child = ability({
      ruleCode: 'magic-skin',
      code: 'magic-skin',
      name: 'Волшебная кожа',
      parentCode: 'bark-skin',
    });

    expect(service.childrenByParentKey([parent, child]).get('bark-skin')).toEqual([child]);
    expect(service.roots([parent, child]).map((row) => row.ruleCode)).toEqual(['bark-skin']);
  });

  it('не вкладывает улучшение, если родитель скрыт фильтром', () => {
    const child = ability({
      ruleCode: 'magic-skin',
      name: 'Волшебная кожа',
      parentCode: 'bark-skin',
    });

    expect(service.childrenByParentKey([child]).size).toBe(0);
    expect(service.roots([child]).map((row) => row.ruleCode)).toEqual(['magic-skin']);
  });

  it('добавляет родителя к найденному улучшению', () => {
    const parent = ability({});
    const child = ability({
      ruleCode: 'magic-skin',
      name: 'Волшебная кожа',
      parentCode: 'bark-skin',
    });

    expect(service.withParents([child], [parent, child]).map((row) => row.ruleCode)).toEqual([
      'magic-skin',
      'bark-skin',
    ]);
  });

  it('раскрывает родителей найденной ветки', () => {
    const parent = ability({});
    const child = ability({
      ruleCode: 'magic-skin',
      name: 'Волшебная кожа',
      parentCode: 'bark-skin',
    });

    expect(service.parentCodesForSearch([parent, child], 'волшеб')).toEqual(['bark-skin']);
    expect(service.parentCodesForSearch([parent, child], '')).toEqual([]);
  });

  it('оставляет участника группы плоским', () => {
    const parent = ability({});
    const child = ability({
      ruleCode: 'magic-skin',
      name: 'Волшебная кожа',
      parentCode: 'bark-skin',
      groupCode: 'teron-traits',
    });

    expect(service.childrenByParentKey([parent, child]).size).toBe(0);
    expect(service.roots([parent, child]).map((row) => row.ruleCode)).toEqual(['bark-skin']);
  });
});
