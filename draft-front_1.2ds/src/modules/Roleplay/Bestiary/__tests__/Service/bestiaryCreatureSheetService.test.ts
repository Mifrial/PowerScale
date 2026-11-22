import { describe, expect, it } from 'vitest';
import { BESTIARY_CREATURE_LIMITS } from '@/modules/Roleplay/Bestiary/Constant/BestiaryCreatureLimits';
import { bestiaryCreatureSheetService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryCreatureSheetService';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';

const variation: BestiaryPackVariation = {
  id: 10,
  packId: 1,
  packCode: 'bandits',
  packName: 'Разбойники',
  packScope: 'shared',
  packActive: true,
  spaceId: 3,
  spaceCode: 'SRD',
  spaceName: 'Мир правил',
  revision: 2,
  sourceVariationId: null,
  active: true,
  canWrite: true,
};

describe('bestiaryCreatureSheetService', () => {
  it('строит пустой лист на мир и ревизию вариации', () => {
    expect(bestiaryCreatureSheetService.emptyBuild(variation)).toMatchObject({
      name: '',
      spaceId: 3,
      spaceCode: 'SRD',
      rulesRevision: 2,
      abilities: [],
      characteristicPurchases: [],
      money: 0,
    });
  });

  it('не смешивает черновики новых и существующих существ', () => {
    expect(bestiaryCreatureSheetService.draftKey(1, 10)).toBe('bestiary:new:1:10');
    expect(bestiaryCreatureSheetService.draftKey(1, 10, 42)).toBe('bestiary:creature:42');
    expect(BESTIARY_CREATURE_LIMITS).toEqual({ osTotal: null, orTotal: null, moneyBudget: null });
  });

  it('переводит лист в плоский choices-документ без меток мира и ревизии', () => {
    const build = {
      ...bestiaryCreatureSheetService.emptyBuild(variation),
      name: 'Волк',
      raceRuleCode: 'wolf',
    };
    const choices = bestiaryCreatureSheetService.choicesDocument(build);

    expect(choices).toMatchObject({ name: 'Волк', raceCode: 'wolf', active: true });
    expect(choices).not.toHaveProperty('spaceId');
    expect(choices).not.toHaveProperty('revision');
    expect(choices).not.toHaveProperty('rulesRevision');
  });

  it('восстанавливает выборы из сохранённого листа существа', () => {
    const creature: BestiaryCreature = {
      id: 2,
      name: 'Волк-мутант',
      scope: 'shared',
      ownerId: null,
      gameId: null,
      baseRaceCode: 'wolf',
      sourceCreatureId: null,
      version: {
        choices: {
          name: 'Волк-мутант',
          raceCode: 'wolf',
          abilities: [],
          inventory: [],
          characteristicPurchases: [],
          customRules: [],
          limits: [],
          money: 0,
          active: true,
        },
        sheet: {},
        spaceId: 3,
        spaceCode: 'SRD',
        rulesRevision: 2,
      },
      actualVersion: 1,
      tags: [],
    };

    expect(bestiaryCreatureSheetService.buildFromCreature(creature, [])).toMatchObject({
      name: 'Волк-мутант',
      spaceId: 3,
      spaceCode: 'SRD',
      rulesRevision: 2,
      raceRuleCode: 'wolf',
    });
  });

  it('чистит и дедублирует метки тегов', () => {
    expect(bestiaryCreatureSheetService.tagLabels([' Хищник ', 'Мутант', 'хищник', ' ', ''])).toEqual([
      'Хищник',
      'Мутант',
    ]);
  });
});
