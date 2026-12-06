import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import { keywords } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';
import { mockItemImport } from '@/modules/Roleplay/Rule/Mock/mockItemImport';
import { mockModsImport } from '@/modules/Roleplay/Rule/Mock/mockModsImport';
import { mockRuleImport } from '@/modules/Roleplay/Rule/Mock/mockRuleImport';
import { SpellCastInstrumentService } from '@/modules/Roleplay/Game/Service/SpellCastInstrumentService';

const service = new SpellCastInstrumentService();
const rules = [...mockRuleImport, ...mockModsImport, ...mockItemImport];

function caster(abilityCode?: string): CharacterVersion {
  return {
    raceRuleCode: 'groghaar',
    abilities: abilityCode ? [{ ruleCode: abilityCode, level: 1, domainCode: 'magic' }] : [],
    inventory: [{ id: 5, ruleCode: 'horns', quantity: 1, equipped: false }],
  } as unknown as CharacterVersion;
}

describe('SpellCastInstrumentService', () => {
  it('купленная черта даёт рогам 4 пробития', () => {
    const options = service.list(caster('groghaar-horns-power'), rules, keywords);

    expect(options).toHaveLength(1);
    expect(options[0].effects).toEqual([{ type: 'resistance_penetration', value: 4 }]);
  });

  it('вторая черта даёт 2 преимущества', () => {
    const options = service.list(caster('groghaar-horns-advantage'), rules, keywords);

    expect(options[0].effects).toEqual([{ type: 'check_advantage', value: 2, source: 'groghaar-horns' }]);
  });

  it('без черты эффектов нет и инструмент не предлагается', () => {
    expect(service.list(caster(), rules, keywords)).toEqual([]);
  });

  it('последний выбранный инструмент запоминается', () => {
    const options = service.list(caster('groghaar-horns-power'), rules, keywords);
    service.remember('character:1', 5);

    expect(service.defaultId('character:1', options)).toBe(5);
  });
});
