import { describe, expect, it } from 'vitest';
import { CharacterEditorService } from '@/modules/Roleplay/Character/Service/CharacterEditorService';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';
import { abilityCheckAdvantagesService } from '@/modules/Roleplay/Character/Service/Instance/abilityCheckAdvantagesService';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { keywords } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';
import { ATTRACTIVENESS_STATE_CODE } from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';
import { stateEffectiveFieldsService } from '@/modules/Roleplay/Character/Service/Instance/stateEffectiveFieldsService';

const config = { osTotal: 20, orTotal: 10, moneyBudget: 100 };
const service = new CharacterEditorService();

function makeBuild(overrides: Partial<CharacterBuild> = {}): CharacterBuild {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 5,
    spaceId: 1,
    raceRuleCode: '',
    characteristicPurchases: [],
    abilities: [],
    resources: [],
    inventory: [],
    states: [],
    money: 0,
    ageYears: null,
    olTotal: 0,
    ...overrides,
  };
}

function attractivenessTotal(version: ReturnType<CharacterEditorService['toVersion']>): number {
  const fields = stateEffectiveFieldsService.build({
    rules: ruleCatalog,
    version,
    context: { characteristicValues: new Map(), abilityLevels: new Map() },
  });

  return fields[ATTRACTIVENESS_STATE_CODE]?.total ?? 0;
}

describe('Привлекательность', () => {
  it('без черт внешности статус есть и равен 0, строки в states нет', () => {
    const version = service.toVersion(makeBuild(), ruleCatalog, config, keywords);
    expect(attractivenessTotal(version)).toBe(0);
    expect(version.states.some((entry) => entry.stateRuleCode === ATTRACTIVENESS_STATE_CODE)).toBe(false);
  });

  it('Восхитительная + Чудесный голос: значение 3; ±1 на убеждение, 3 на обольщение, 0 на запугивание', () => {
    const gorgeous = ruleCatalog.find((entry) => entry.code === 'gorgeous')!;
    const voice = ruleCatalog.find((entry) => entry.code === 'wondrous-voice')!;
    const version = service.toVersion(
      makeBuild({
        abilities: [
          { ruleCode: gorgeous.code, level: 1 },
          { ruleCode: voice.code, level: 1 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(attractivenessTotal(version)).toBe(3);

    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, ruleCatalog, {
        kind: 'check',
        code: 'persuasion',
      }),
    ).toBe(1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, ruleCatalog, {
        kind: 'check',
        code: 'seduction',
      }),
    ).toBe(3);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, ruleCatalog, {
        kind: 'check',
        code: 'intimidation',
      }),
    ).toBe(0);

    expect(
      abilityCheckAdvantagesService.checkAdvantageModifiersFromAbilities(version, ruleCatalog, {
        kind: 'check',
        code: 'voice-music',
      }),
    ).toEqual([expect.objectContaining({ delta: 1, source_label: 'Чудесный голос' })]);
  });

  it('Омерзительная: −1 на обман, −2 на обольщение', () => {
    const repulsive = ruleCatalog.find((entry) => entry.code === 'repulsive')!;
    const version = service.toVersion(
      makeBuild({ abilities: [{ ruleCode: repulsive.code, level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, ruleCatalog, { kind: 'check', code: 'deception' }),
    ).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, ruleCatalog, { kind: 'check', code: 'seduction' }),
    ).toBe(-2);
  });
});
