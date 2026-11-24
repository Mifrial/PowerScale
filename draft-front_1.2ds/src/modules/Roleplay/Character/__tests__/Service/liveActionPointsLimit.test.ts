import { describe, expect, it } from 'vitest';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { versions } from '@/modules/Roleplay/Character/Mock/mockCharacters';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';
import { liveActionPointsLimitService } from '@/modules/Roleplay/Character/Service/Instance/liveActionPointsLimitService';
import {
  DISABLED_STATE_CODE,
  MAIM_STATE_CODE,
  UNCONSCIOUS_STATE_CODE,
  WEAKNESS_STATE_CODE,
} from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';

const rules = ruleCatalog;

function withFlag(version: CharacterVersion, code: string): CharacterVersion {
  const rule = rules.find((item) => item.code === code && item.type === 'state');
  if (!rule) throw new Error(code);

  return { ...version, states: [...version.states, { stateRuleCode: rule.code }] };
}

function withMaim(version: CharacterVersion, strength: number): CharacterVersion {
  const rule = rules.find((item) => item.code === MAIM_STATE_CODE && item.type === 'state');
  if (!rule) throw new Error('maim');

  return { ...version, states: [...version.states, { stateRuleCode: rule.code, value: strength }] };
}

describe('liveActionPointsLimit', () => {
  const base = versions[1];

  it('Слабость даёт −1 к лимиту ОД', () => {
    const sheet = liveActionPointsLimitService.liveActionPointsLimit(
      base,
      rules,
      stateRuntimeEffectsService.effectiveCharacteristicValues(base, rules),
    );
    const weak = withFlag(base, WEAKNESS_STATE_CODE);
    const next = liveActionPointsLimitService.liveActionPointsLimit(
      weak,
      rules,
      stateRuntimeEffectsService.effectiveCharacteristicValues(weak, rules),
    );
    expect(sheet).not.toBeNull();
    expect(next).toBe((sheet ?? 0) - 1);
  });

  it('Потеря сознания ставит лимит ОД в 0', () => {
    const knocked = withFlag(base, UNCONSCIOUS_STATE_CODE);
    expect(
      liveActionPointsLimitService.liveActionPointsLimit(
        knocked,
        rules,
        stateRuntimeEffectsService.effectiveCharacteristicValues(knocked, rules),
      ),
    ).toBe(0);
  });

  it('Обессилен меняет вклад Восприятия/Силы в лимит ОД', () => {
    const sheet =
      liveActionPointsLimitService.liveActionPointsLimit(
        base,
        rules,
        stateRuntimeEffectsService.effectiveCharacteristicValues(base, rules),
      ) ?? 0;
    const disabled = withFlag(base, DISABLED_STATE_CODE);
    const next =
      liveActionPointsLimitService.liveActionPointsLimit(
        disabled,
        rules,
        stateRuntimeEffectsService.effectiveCharacteristicValues(disabled, rules),
      ) ?? 0;
    expect(next).not.toBe(sheet);
  });

  it('Не удваивает штраф состояния, уже материализованный в бонусах ресурса', () => {
    const clean: CharacterVersion = {
      ...base,
      states: [],
      stateFields: undefined,
      resources: base.resources.map((resource) =>
        resource.ruleCode === 'action-points' ? { ...resource, bonuses: [] } : resource,
      ),
    };
    const values = stateRuntimeEffectsService.effectiveCharacteristicValues(clean, rules);
    const cleanResource = clean.resources.find((resource) => resource.ruleCode === 'action-points');
    if (!cleanResource) throw new Error('action-points');
    const cleanLimit = liveActionPointsLimitService.liveAutoResourceLimit(
      cleanResource,
      clean,
      rules,
      values,
      'action-points',
    );

    const maimedResource = {
      ruleCode: 'action-points',
      current: { base: 1, size: 0 },
      base: { base: 5, size: 0 },
      bonuses: [{ sourceRuleCode: MAIM_STATE_CODE, sourceLabel: null, delta: -4 }],
    };
    const maimed: CharacterVersion = {
      ...clean,
      states: [{ stateRuleCode: MAIM_STATE_CODE, value: 4 }],
      stateFields: {
        [MAIM_STATE_CODE]: { rows: [{ stateRuleCode: MAIM_STATE_CODE, value: 4, parameters: {} }] },
      },
      resources: [maimedResource],
    };
    const view = liveActionPointsLimitService.liveAutoResourceView(maimed, rules, values, maimedResource);

    expect(
      liveActionPointsLimitService.liveAutoResourceLimit(maimedResource, maimed, rules, values, 'action-points'),
    ).toBe(cleanLimit - 4);
    expect(view?.limit).toBe(cleanLimit - 4);
    expect(view?.bonuses.filter((bonus) => bonus.delta === -4)).toHaveLength(1);
  });

  it('Берёт авторитетное значение характеристики из листа PHP', () => {
    // Без эффектов состояний: проверяем именно авторитетное значение листа,
    // а пересчёт производных под состояниями покрыт тестом «Обессилен».
    const clean = { ...base, states: [] };
    const sheet =
      liveActionPointsLimitService.liveActionPointsLimit(
        clean,
        rules,
        stateRuntimeEffectsService.effectiveCharacteristicValues(clean, rules),
      ) ?? 0;
    const stale = {
      ...clean,
      characteristics: clean.characteristics.map((row) =>
        row.ruleCode === 'perception' ? { ...row, modifiers: [], value: { base: 3, size: 2 } } : row,
      ),
    };
    const next =
      liveActionPointsLimitService.liveActionPointsLimit(
        stale,
        rules,
        stateRuntimeEffectsService.effectiveCharacteristicValues(stale, rules),
      ) ?? 0;
    expect(next).toBe(sheet + 2);
  });

  it('увечья одного источника дают сильнейшую помеху, а не сумму', () => {
    const one = withMaim(base, 2);
    const two = withMaim(one, 3);
    expect(stateRuntimeEffectsService.checkAdvantageFromStates(one, rules, { kind: 'hit' })).toBe(-2);
    expect(stateRuntimeEffectsService.checkAdvantageFromStates(two, rules, { kind: 'hit' })).toBe(-3);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(two, rules, { kind: 'characteristic', code: 'strength' }),
    ).toBe(-3);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(two, rules, { kind: 'characteristic', code: 'dexterity' }),
    ).toBe(-3);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(two, rules, { kind: 'characteristic', code: 'willpower' }),
    ).toBe(0);
    expect(stateRuntimeEffectsService.checkAdvantageFromStates(two, rules)).toBe(0);
  });

  it('два увечья одного источника режут лимит ОД на сильнейший штраф', () => {
    const clean: CharacterVersion = {
      ...base,
      states: [],
      stateFields: undefined,
      resources: base.resources.map((resource) =>
        resource.ruleCode === 'action-points' ? { ...resource, bonuses: [] } : resource,
      ),
    };
    const values = stateRuntimeEffectsService.effectiveCharacteristicValues(clean, rules);
    const cleanResource = clean.resources.find((resource) => resource.ruleCode === 'action-points');
    if (!cleanResource) throw new Error('action-points');
    const cleanLimit = liveActionPointsLimitService.liveAutoResourceLimit(
      cleanResource,
      clean,
      rules,
      values,
      'action-points',
    );
    const twoMaims = withMaim(withMaim(clean, 4), 1);
    const resource = { ...cleanResource, bonuses: [] };

    expect(liveActionPointsLimitService.liveAutoResourceLimit(resource, twoMaims, rules, values, 'action-points')).toBe(
      cleanLimit - 4,
    );
  });
});
