import { describe, expect, it } from 'vitest';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacterOverview';
import type { DefenseLineOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DamageTypeHook } from '@/modules/Roleplay/Game/Dto/DamageTypeHook';
import { makeRule } from '@/modules/Roleplay/Game/__tests__/Utils/ruleFactory';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { stateSpecQueryService } from '@/modules/Roleplay/Rule/init';

import {
  buildAttackCalcPayload,
  formatAttackActionMessage,
  formatAttackResultMessage,
  formatAttackSrLabel,
  formatSpellCastBeginMessage,
  formatSpellCastOutcomeMessage,
  formatSpellEffectMessage,
  formatStrikeNarrativeMessage,
  formatTouchConnectMessage,
} from '@/modules/Roleplay/Game/Utils/attackDamageMessage';
import {
  DAMAGE_TYPE_HOOK_MECHANIC_BLUNT_KO,
  DAMAGE_TYPE_HOOK_MECHANIC_CUTTING_WOUNDS,
  DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_STUN,
  DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_SHOCK,
  DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_WOUND,
  DAMAGE_TYPE_HOOK_MECHANIC_PAY_SR,
  DAMAGE_TYPE_HOOK_VERSION_1,
} from '@/modules/Roleplay/Rule/Constant/Damage/DAMAGE_TYPE_HOOKS';

function hook(
  mechanicCode: string,
  phase: DamageTypeHook['phase'],
  extra: Partial<DamageTypeHook> = {},
): DamageTypeHook {
  return { ruleCode: mechanicCode, mechanicCode, version: DAMAGE_TYPE_HOOK_VERSION_1, phase, ...extra };
}

function line(
  partial: Partial<DefenseLineOverview> & Pick<DefenseLineOverview, 'kind' | 'value'>,
): DefenseLineOverview {
  return {
    valueLabel: String(partial.value),
    durability: 0,
    sourceCode: null,
    sourceLabel: null,
    damageTypeLabel: null,
    damageTypeDative: null,
    damageTypeCode: null,
    ...partial,
  };
}

describe('applyAttackDamage', () => {
  it('урон = (оружие − сопротивление) × оставшееся РУ', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 4, size: 0 },
      sr: 3,
      damageTypeCode: 'blunt',
      defense: {
        armor: [
          {
            itemRuleCode: 'a',
            itemName: 'Доспех',
            href: '',
            lines: [
              line({ kind: 'resistance', value: 1, damageTypeCode: 'blunt', durability: 1, sourceCode: 'armor' }),
            ],
            tiers: [],
          },
        ],
        constantDefense: 0,
        tiers: [],
        shield: null,
      },
      endurance: 3,
      hooks: [],
    });
    expect(result.hpDamage).toBe(9);
    expect(result.exhaustion).toBe(3);
    expect(result.dodgeSoak).toBe(0);
  });

  it('смягчение уклона вычитается после ×РУ', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 4, size: 0 },
      sr: 2,
      damageTypeCode: 'blunt',
      defense: { armor: [], constantDefense: 0, tiers: [], shield: null },
      endurance: 10,
      hooks: [],
      dodgeSoak: 3,
    });
    expect(result.raw).toBe(5);
    expect(result.dodgeSoak).toBe(3);
  });

  it('считает истощение в размерных единицах и сохраняет остаток повреждений', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 20, size: 0 },
      sr: 1,
      damageTypeCode: 'blunt',
      defense: null,
      endurance: { base: 4, size: 1 },
      hooks: [],
    });

    expect(result.exhaustion).toBe(2);
    expect(result.remainingHpDamage).toBe(4);
  });

  it('тик DOT: SR 1, сопротивление режет урон в ноль', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 3, size: 0 },
      sr: 1,
      damageTypeCode: 'fire',
      defense: {
        armor: [
          {
            itemRuleCode: 'a',
            itemName: 'Плащ',
            href: '',
            lines: [
              line({ kind: 'resistance', value: 10, durability: 5, damageTypeCode: 'fire', sourceCode: 'armor' }),
            ],
            tiers: [],
          },
        ],
        constantDefense: 0,
        tiers: [],
        shield: null,
      },
      endurance: 3,
      hooks: [],
    });
    expect(result.hpDamage).toBe(0);
    expect(result.exhaustion).toBe(0);
  });

  it('РУ атаки игнорирует слои с надёжностью ≤ РУ, РУ не тратятся', () => {
    const lines = [
      line({ kind: 'resistance', value: 5, durability: 2, sourceCode: 'armor', damageTypeCode: 'piercing' }),
      line({ kind: 'resistance', value: 1, durability: 3, sourceCode: 'mail', damageTypeCode: 'piercing' }),
    ];
    expect(attackDamageService.stackedResistance(lines, 'piercing', 0)).toBe(6);
    expect(attackDamageService.stackedResistance(lines, 'piercing', 4)).toBe(0);
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 4, size: 0 },
      sr: 4,
      damageTypeCode: 'piercing',
      defense: {
        armor: [{ itemRuleCode: 'a', itemName: 'A', href: '', lines, tiers: [] }],
        constantDefense: 0,
        tiers: [],
        shield: null,
      },
      endurance: 5,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_PAY_SR, 'attack')],
    });
    expect(result.remainingSr).toBe(4);
    expect(result.resistance).toBe(0);
    expect(result.hpDamage).toBe(16);
    expect(result.layers).toEqual([
      expect.objectContaining({ ignored: true, reason: 'sr', value: 5, durability: 2 }),
      expect.objectContaining({ ignored: true, reason: 'sr', value: 1, durability: 3 }),
    ]);
  });

  it('защита надёжности 6 игнорируется при 8 РУ колющего', () => {
    const lines = [line({ kind: 'defense', value: 3, durability: 6, sourceCode: 'armor' })];
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 1, size: 0 },
      sr: 8,
      damageTypeCode: 'piercing',
      defense: {
        armor: [{ itemRuleCode: 'quilted', itemName: 'Стёганый доспех', href: '', lines, tiers: [] }],
        constantDefense: 3,
        tiers: [],
        shield: null,
      },
      endurance: 4,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_PAY_SR, 'attack')],
    });
    expect(result.resistance).toBe(0);
    expect(result.hpDamage).toBe(8);
    expect(result.layers[0]).toMatchObject({
      itemName: 'Стёганый доспех',
      kind: 'defense',
      value: 3,
      durability: 6,
      ignored: true,
      reason: 'sr',
    });
  });

  it('слои одного источника не суммируются: сильнейший бонус', () => {
    const lines = [
      line({ kind: 'defense', value: 12, durability: 3, sourceCode: 'armor' }),
      line({ kind: 'defense', value: 3, durability: 6, sourceCode: 'armor' }),
    ];
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 5, size: 0 },
      sr: 2,
      damageTypeCode: 'piercing',
      defense: {
        armor: [{ itemRuleCode: 'plate', itemName: 'Латный доспех', href: '', lines, tiers: [] }],
        constantDefense: 12,
        tiers: [],
        shield: null,
      },
      endurance: 5,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_PAY_SR, 'attack')],
    });
    expect(result.resistance).toBe(12);
    expect(result.hpDamage).toBe(0);
    expect(result.layers).toEqual([
      expect.objectContaining({ value: 12, ignored: false, reason: 'kept' }),
      expect.objectContaining({ value: 3, ignored: true, reason: 'source' }),
    ]);
  });

  it('без хука атаки слои по РУ не режутся', () => {
    const lines = [line({ kind: 'resistance', value: 5, durability: 2, sourceCode: 'armor', damageTypeCode: 'blunt' })];
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 4,
      damageTypeCode: 'blunt',
      defense: {
        armor: [{ itemRuleCode: 'a', itemName: 'A', href: '', lines, tiers: [] }],
        constantDefense: 0,
        tiers: [],
        shield: null,
      },
      endurance: 5,
      hooks: [],
    });
    expect(result.remainingSr).toBe(4);
    expect(result.resistance).toBe(5);
    expect(result.hpDamage).toBe(4);
  });

  it('режущий пишет рану, не HP; дробящий KO при РУ≥6 и уроне не ниже стойкости', () => {
    const cutting = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 3, size: 0 },
      sr: 2,
      damageTypeCode: 'cutting',
      defense: null,
      endurance: 4,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_CUTTING_WOUNDS, 'apply', { stateCode: 'wound' })],
    });
    expect(cutting.hpDamage).toBe(0);
    expect(cutting.cuttingWound).toBe(6);

    const blunt = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 2, size: 0 },
      sr: 6,
      damageTypeCode: 'blunt',
      defense: null,
      endurance: 10,
      hooks: [
        hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_STUN, 'apply'),
        hook(DAMAGE_TYPE_HOOK_MECHANIC_BLUNT_KO, 'apply'),
      ],
    });
    expect(blunt.knockout).toBe(true);
    expect(blunt.hpDamage).toBe(12);

    const lowSr = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 2, size: 0 },
      sr: 5,
      damageTypeCode: 'blunt',
      defense: null,
      endurance: 4,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_BLUNT_KO, 'apply')],
    });
    expect(lowSr.knockout).toBe(false);

    const lowDamage = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 1, size: 0 },
      sr: 6,
      damageTypeCode: 'blunt',
      defense: null,
      endurance: 10,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_BLUNT_KO, 'apply')],
    });
    expect(lowDamage.knockout).toBe(false);
  });

  it('истощение → стан и рана × множитель', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 1,
      damageTypeCode: 'slashing',
      defense: null,
      endurance: 3,
      hooks: [
        hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_STUN, 'apply', { stateCode: 'stunned' }),
        hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_WOUND, 'apply', { woundMultiplier: 2, stateCode: 'wound' }),
      ],
    });
    expect(result.exhaustion).toBe(2);
    expect(result.stun).toBe(2);
    expect(result.wound).toBe(4);
    expect(result.stateWrites).toEqual([
      { stateCode: 'stunned', amount: 2 },
      { stateCode: 'wound', amount: 4 },
    ]);
  });

  it('без кода состояния apply-хук не пишет число', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 1,
      damageTypeCode: 'slashing',
      defense: null,
      endurance: 3,
      hooks: [
        hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_STUN, 'apply'),
        hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_WOUND, 'apply', { woundMultiplier: 2 }),
        hook(DAMAGE_TYPE_HOOK_MECHANIC_CUTTING_WOUNDS, 'apply'),
      ],
    });
    expect(result.stun).toBeNull();
    expect(result.wound).toBeNull();
    expect(result.cuttingWound).toBeNull();
    expect(result.hpDamage).toBe(0);
    expect(result.stateWrites).toEqual([]);
  });

  it('потолок множителя РУ режет повреждения, но не сам РУ', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 4, size: 0 },
      sr: 5,
      damageTypeCode: 'electricity',
      defense: null,
      endurance: 100,
      hooks: [],
      maxSuccessRating: 3,
    });
    expect(result.remainingSr).toBe(5);
    expect(result.appliedSr).toBe(3);
    expect(result.srCap).toBe(3);
    expect(result.raw).toBe(12);
  });

  it('разряд: 6 урона при 4 РУ и капе 3 даёт 18 повреждений', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 4,
      damageTypeCode: 'electricity',
      defense: null,
      endurance: 5,
      hooks: [],
      maxSuccessRating: 3,
    });
    expect(result.appliedSr).toBe(3);
    expect(result.srCap).toBe(3);
    expect(result.remainingSr).toBe(4);
    expect(result.raw).toBe(18);
  });

  it('истощение → шок', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 1,
      damageTypeCode: 'electricity',
      defense: null,
      endurance: 3,
      hooks: [hook(DAMAGE_TYPE_HOOK_MECHANIC_EXHAUSTION_SHOCK, 'apply', { stateCode: 'shock' })],
    });
    expect(result.exhaustion).toBe(2);
    expect(result.shock).toBe(2);
    expect(result.stun).toBeNull();
  });

  it('ОД защиты и списание ресурса', () => {
    expect(attackDamageService.spendActionPoints({ base: 5, size: 0 }, 3)).toEqual({ base: 2, size: 0 });
    expect(attackDamageService.spendActionPoints({ base: 1, size: 0 }, 3).base).toBe(0);
  });

  it('пустой source слота — предмет: один доспех схлопывается, два разных суммируются', () => {
    const slot = (value: number, itemRuleCode: string) => ({
      ...line({ kind: 'resistance' as const, value, durability: 1, damageTypeCode: 'piercing' }),
      itemRuleCode,
    });
    expect(attackDamageService.stackedResistance([slot(2, 'plate'), slot(6, 'plate')], 'piercing', 0)).toBe(6);
    expect(attackDamageService.stackedResistance([slot(2, 'plate'), slot(3, 'gambeson')], 'piercing', 0)).toBe(5);
  });

  it('слот без порога не снимается расходом успеха', () => {
    const absolute = line({ kind: 'resistance', value: 4, durability: null, damageTypeCode: 'piercing' });
    expect(attackDamageService.stackedResistance([absolute], 'piercing', 99)).toBe(4);
  });

  it('защита складывается в сопротивление, если тип не игнорирует защиту', () => {
    const lines = [
      line({ kind: 'defense', value: 2, durability: 1, sourceCode: 'armor' }),
      line({ kind: 'resistance', value: 1, durability: 1, sourceCode: 'mail', damageTypeCode: 'blunt' }),
    ];
    expect(attackDamageService.stackedResistance(lines, 'blunt', 0, true)).toBe(3);
    expect(attackDamageService.stackedResistance(lines, 'blunt', 0, false)).toBe(1);
    const withDefense = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 1,
      damageTypeCode: 'blunt',
      defense: {
        armor: [{ itemRuleCode: 'a', itemName: 'A', href: '', lines, tiers: [] }],
        constantDefense: 2,
        tiers: [],
        shield: null,
      },
      endurance: 4,
      hooks: [],
    });
    expect(withDefense.resistance).toBe(3);
    const ignored = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 6, size: 0 },
      sr: 1,
      damageTypeCode: 'blunt',
      defense: {
        armor: [{ itemRuleCode: 'a', itemName: 'A', href: '', lines, tiers: [] }],
        constantDefense: 2,
        tiers: [],
        shield: null,
      },
      endurance: 4,
      hooks: [],
      defenseIgnored: true,
    });
    expect(ignored.resistance).toBe(1);
  });

  it('пробитие снимает защиту, но не типированное сопротивление', () => {
    const leather = line({ kind: 'defense', value: 3, durability: 6, sourceCode: 'leather' });
    const mail = line({ kind: 'resistance', value: 1, durability: 4, sourceCode: 'mail', damageTypeCode: 'piercing' });
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 1, size: 0 },
      sr: 4,
      damageTypeCode: 'piercing',
      penetration: { base: 3, size: 0 },
      defense: {
        armor: [{ itemRuleCode: 'leather', itemName: 'Кожаный доспех', href: '', lines: [leather, mail], tiers: [] }],
        constantDefense: 3,
        tiers: [],
        shield: null,
      },
      endurance: { base: 4, size: 1 },
      hooks: [],
    });
    expect(result.penetration).toBe(3);
    expect(result.resistance).toBe(4);
    expect(result.hpDamage).toBe(0);
    expect(result.layers).toEqual([
      expect.objectContaining({ kind: 'defense', value: 3, ignored: false, reason: 'kept' }),
      expect.objectContaining({ kind: 'resistance', value: 1, ignored: false, reason: 'kept' }),
    ]);
  });

  it('пробитие 3 при уроне 1 и защите 3 пропускает весь урон', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 1, size: 0 },
      sr: 4,
      damageTypeCode: 'piercing',
      penetration: { base: 3, size: 0 },
      defense: {
        armor: [
          {
            itemRuleCode: 'leather',
            itemName: 'Кожаный доспех',
            href: '',
            lines: [line({ kind: 'defense', value: 3, durability: 6, sourceCode: 'leather' })],
            tiers: [],
          },
        ],
        constantDefense: 3,
        tiers: [],
        shield: null,
      },
      endurance: { base: 4, size: 1 },
      hooks: [],
    });
    expect(result.resistance).toBe(3);
    expect(result.raw).toBe(4);
    expect(result.hpDamage).toBe(4);
    expect(result.layers[0]).toMatchObject({ kind: 'defense', value: 3, ignored: false, reason: 'kept' });
  });

  it('частичное пробитие оставляет исходные защиту и сопротивление в отчёте', () => {
    const result = attackDamageService.applyAttackDamage({
      weaponDamage: { base: 1, size: 0 },
      sr: 2,
      damageTypeCode: 'piercing',
      penetration: { base: 2, size: 0 },
      defense: {
        armor: [
          {
            itemRuleCode: 'leather',
            itemName: 'Кожаный доспех',
            href: '',
            lines: [line({ kind: 'defense', value: 3, durability: 6, sourceCode: 'leather' })],
            tiers: [],
          },
        ],
        constantDefense: 3,
        tiers: [],
        shield: null,
      },
      endurance: { base: 4, size: 1 },
      hooks: [],
    });
    expect(result.penetration).toBe(2);
    expect(result.resistance).toBe(3);
    expect(result.raw).toBe(0);
    expect(result.layers[0]).toMatchObject({ kind: 'defense', value: 3, ignored: false, reason: 'kept' });
  });

  it('сообщения атаки и подпись РУ', () => {
    const action = {
      ruleCode: 'simple-melee-attack',
      code: 'simple-melee-attack',
      name: 'Простая атака (ближний бой)',
      odCost: 3,
    };
    expect(
      formatAttackActionMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        action,
        attackerAp: 3,
        rules: [
          {
            id: 900,
            code: 'simple-melee-attack',
            type: 'ability',
            name: 'Простая атака (ближний бой)',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
        ],
      }),
    ).toContain('совершает действие [[rule:simple-melee-attack]] за 3ОД');
    expect(
      formatAttackActionMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        action: {
          ruleCode: 'seriya-udarov',
          code: 'simple-melee-attack',
          name: 'Серия ударов · Первая часть',
          odCost: 3,
        },
        attackerAp: 3,
        rules: [
          {
            id: null,
            code: 'seriya-udarov',
            type: 'ability',
            name: 'Серия ударов',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: 900,
            code: 'simple-melee-attack',
            type: 'ability',
            name: 'Простая атака (ближний бой)',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
        ],
      }),
    ).toContain('совершает действие [[rule:seriya-udarov]] · Первая часть за 3ОД');
    expect(
      formatStrikeNarrativeMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        weaponRuleCode: 'scythe',
        weaponName: 'Боевая коса',
        damageTypeCode: 'slashing',
        reaction: 'dodge',
        reactionAction: { ruleCode: 'dodge', code: 'dodge', name: 'Уклонение', odCost: 1 },
        reactionAp: 1,
        rules: [
          {
            id: null,
            code: 'scythe',
            type: 'item',
            name: 'Боевая коса',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: null,
            code: 'slashing',
            type: 'damage_type',
            name: 'Рубящий',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: 902,
            code: 'dodge',
            type: 'ability',
            name: 'Уклонение',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
        ],
      }),
    ).toContain('наносит рубящий удар оружием [[rule:scythe]]');
    expect(
      formatStrikeNarrativeMessage({
        attackerKey: 'character:1',
        attackerName: 'Осведомитель',
        defenderKey: 'npc:2',
        defenderName: 'Старый Бородач',
        weaponRuleCode: 'two-hand-sword',
        weaponName: 'Двуручный меч',
        damageTypeCode: 'slashing',
        reaction: 'dodge',
        reactionAction: { ruleCode: 'dodge', code: 'dodge', name: 'Уклонение', odCost: 1 },
        reactionAp: 1,
        coverers: [
          {
            coveringKey: 'npc:3',
            coveringName: 'Капитан Ворон',
            blockItemRuleCode: 'classic-shield',
            coveringAp: 2,
          },
        ],
        rules: [
          {
            id: null,
            code: 'two-hand-sword',
            type: 'item',
            name: 'Двуручный меч',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: null,
            code: 'slashing',
            type: 'damage_type',
            name: 'Рубящий',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: 902,
            code: 'dodge',
            type: 'ability',
            name: 'Уклонение',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: null,
            code: 'classic-shield',
            type: 'item',
            name: 'Классический щит',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
        ],
      }),
    ).toContain('прикрывает [[rule:classic-shield]]');
    expect(
      formatStrikeNarrativeMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        weaponRuleCode: 'dagger',
        weaponName: 'Кинжал',
        damageTypeCode: 'piercing',
        profileType: 'throw',
        flank: true,
        turn: true,
        reaction: 'dodge',
        reactionAction: { ruleCode: 'dodge', code: 'dodge', name: 'Уклонение', odCost: 1 },
        reactionAp: 2,
        rules: [
          {
            id: null,
            code: 'dagger',
            type: 'item',
            name: 'Кинжал',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: null,
            code: 'piercing',
            type: 'damage_type',
            name: 'Колющий',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
          {
            id: 902,
            code: 'dodge',
            type: 'ability',
            name: 'Уклонение',
            description: '',
            spaceId: 1,
            keywordIds: [],
            mechanics: [],
            createdAt: 1767225600,
          },
        ],
      }),
    ).toBe(
      '[[character:1,Гарик]] наносит с фланга колющий бросок оружием [[rule:dagger]] по [[npc:2,Бородач]]. Тот пытается совершить [[rule:dodge]] с Поворотом за 2ОД!',
    );
    expect(
      formatAttackResultMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        remainingSr: 2,
        exhaustion: 4,
      }),
    ).toContain('попадает по [[npc:2,Бородач]] с 2 РУ и наносит 4 истощения');
    expect(
      formatAttackResultMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        remainingSr: 1,
        exhaustion: 0,
        knockbackIpari: { base: 3, size: -2 },
        unstableAmount: 3,
      }),
    ).toBe(
      '[[character:1,Гарик]] попадает по [[npc:2,Бородач]] с 1 РУ и наносит 0 истощения! Отбрасывает на 3↓² ипари. Неустойчивость +3.',
    );
    expect(
      formatAttackResultMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        remainingSr: 1,
        exhaustion: 0,
        knockbackIpari: { base: 8, size: -1 },
        unstableSkippedBecauseLying: true,
      }),
    ).toContain('Неустойчивости нет: цель лежит');
    expect(
      formatAttackResultMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        remainingSr: 2,
        exhaustion: 2,
        wound: 4,
      }),
    ).toContain('попадает по [[npc:2,Бородач]] с 2 РУ и наносит 2 истощения и 4 рану');
    expect(
      formatAttackResultMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        remainingSr: 0,
        exhaustion: 0,
      }),
    ).toContain('промахивается');
    expect(
      formatTouchConnectMessage({
        attackerKey: 'character:1',
        attackerName: 'Гарик',
        defenderKey: 'npc:2',
        defenderName: 'Бородач',
        passed: true,
      }),
    ).toBe('[[character:1,Гарик]] попадает по [[npc:2,Бородач]]!');
    expect(
      formatSpellCastBeginMessage({
        casterKey: 'character:1',
        casterName: 'Бородач',
        spellRuleCode: 'discharge',
        spellName: 'Разряд',
        spellOd: 4,
        touchActionCode: 'simple-touch',
        touchActionName: 'Простое касание',
        touchOd: 3,
        spentOd: 4,
        rules: [
          {
            id: null,
            code: 'discharge',
            type: 'ability',
            name: 'Разряд',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
          {
            id: null,
            code: 'simple-touch',
            type: 'ability',
            name: 'Простое касание',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe(
      '[[character:1,Бородач]] творит заклинание [[rule:discharge]] за 4ОД! Заклинание требует касания, выбрано действие: [[rule:simple-touch]] за 3ОД. Итого будет потрачено 4ОД!',
    );
    expect(
      formatSpellCastBeginMessage({
        casterKey: 'character:1',
        casterName: 'Бородач',
        spellRuleCode: 'lightning-strike',
        spellName: 'Удар молнии',
        spellOd: 4,
        touchActionCode: null,
        touchActionName: '',
        touchOd: 0,
        spentOd: 4,
        targetKey: 'character:2',
        targetName: 'Гарик из Тени',
        rules: [
          {
            id: null,
            code: 'lightning-strike',
            type: 'ability',
            name: 'Удар молнии',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe(
      '[[character:1,Бородач]] творит заклинание [[rule:lightning-strike]] за 4ОД! Цель: [[character:2,Гарик из Тени]].',
    );
    expect(
      formatSpellCastOutcomeMessage({
        milk: true,
        castFailed: false,
        casterKey: 'character:1',
        casterName: 'Бородач',
        spellRuleCode: 'lightning-generator',
        spellName: 'Генератор молний',
        spentOd: 4,
        rules: [
          {
            id: null,
            code: 'lightning-generator',
            type: 'ability',
            name: 'Генератор молний',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe('Эффект заклинания уходит в молоко.');
    expect(
      formatSpellCastOutcomeMessage({
        milk: false,
        castFailed: false,
        casterKey: 'character:1',
        casterName: 'Бородач',
        spellRuleCode: 'lightning-generator',
        spellName: 'Генератор молний',
        spentOd: 4,
        rules: [
          {
            id: null,
            code: 'lightning-generator',
            type: 'ability',
            name: 'Генератор молний',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe('[[character:1,Бородач]] успешно сотворил [[rule:lightning-generator]] за 4ОД!');
    expect(
      formatSpellCastOutcomeMessage({
        milk: false,
        castFailed: true,
        casterKey: 'character:1',
        casterName: 'Бородач',
        spellRuleCode: 'lightning-strike',
        spellName: 'Удар молнии',
        spentOd: 4,
        rules: [
          {
            id: null,
            code: 'lightning-strike',
            type: 'ability',
            name: 'Удар молнии',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe('[[character:1,Бородач]] не смог сотворить [[rule:lightning-strike]].');
    expect(formatAttackSrLabel(8)).toBe('8');
    const calc = buildAttackCalcPayload({
      weaponDamage: { base: 4, size: 1 },
      damageTypeCode: 'blunt',
      rules: [
        {
          id: null,
          code: 'blunt',
          type: 'damage_type',
          name: 'Дробящий',
          description: '',
          spaceId: 1,
          keywordIds: [],
          mechanics: [],
          createdAt: 1767225600,
        },
      ],
      sr: 4,
      endurance: { base: 4, size: 0 },
      defenseIgnored: false,
      result: {
        remainingSr: 4,
        appliedSr: 4,
        srCap: null,
        resistance: 0,
        penetration: 0,
        dodgeSoak: 0,
        durabilityShave: 0,
        raw: 16,
        hpDamage: 16,
        exhaustion: 4,
        remainingHpDamage: 0,
        stun: 4,
        shock: null,
        wound: null,
        knockout: false,
        stateWrites: [],
        cuttingWound: null,
        layers: [],
      },
    });
    expect(calc.damage).toEqual({ base: 4, size: 1 });
    expect(calc.damageTypeName).toBe('дробящий');
    expect(calc.raw).toBe(16);
    expect(calc.dodgeSoak).toEqual({ base: 0, size: 0 });
    expect(
      formatSpellEffectMessage({
        spellRuleCode: 'discharge',
        spellName: 'Разряд',
        defenderKey: 'character:2',
        defenderName: 'Гарик из Тени',
        exhaustion: 3,
        rules: [
          {
            id: null,
            code: 'discharge',
            type: 'ability',
            name: 'Разряд',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe('[[rule:discharge]] бьёт по [[character:2,Гарик из Тени]] и наносит 3 истощения!');
    expect(
      formatSpellEffectMessage({
        spellRuleCode: 'chain-lightning',
        spellName: 'Цепная молния',
        defenderKey: 'character:2',
        defenderName: 'Гарик из Тени',
        exhaustion: 0,
        raw: 2,
        rules: [
          {
            id: null,
            code: 'chain-lightning',
            type: 'ability',
            name: 'Цепная молния',
            description: '',
            spaceId: 1,
            mechanics: [],
            createdAt: 1,
          },
        ],
      }),
    ).toBe('[[rule:chain-lightning]] бьёт по [[character:2,Гарик из Тени]] и наносит 2 повреждения!');
  });

  it('единица повреждений берётся по флагу характеристики', () => {
    const named = makeRule({
      code: 'endurance',
      type: 'characteristic',
      spec: { type: 'characteristic' },
    });
    const flagged = makeRule({
      code: 'grit',
      type: 'characteristic',
      spec: { type: 'characteristic', damage_endurance: true },
    });

    expect(
      attackDamageService.enduranceValueOf(
        { characteristics: [{ ruleCode: 'endurance', value: { base: 3, size: 0 } }] } as CharacterOverview,
        [named],
      ),
    ).toEqual({ base: 1, size: 0 });
    expect(
      attackDamageService.enduranceValueOf(
        { characteristics: [{ ruleCode: 'grit', value: { base: 4, size: 1 } }] } as CharacterOverview,
        [flagged],
      ),
    ).toEqual({ base: 4, size: 1 });
  });

  it('остаток повреждений читается по флагу состояния', () => {
    const states: CharacterStateValue[] = [
      { stateRuleCode: 'accumulated-damage', dimensionalValue: { base: 1, size: 0 } },
      { stateRuleCode: 'bruise', dimensionalValue: { base: 2, size: 0 } },
    ];
    const named = makeRule({
      code: 'accumulated-damage',
      type: 'state',
      spec: { value_type: 'dimensional', aggregation: 'sum', effects: [] },
    });
    const flagged = makeRule({
      code: 'bruise',
      type: 'state',
      spec: { value_type: 'dimensional', aggregation: 'sum', damage_remainder: true, effects: [] },
    });

    expect(attackDamageService.accumulatedDamageOf(states, [named])).toEqual({ base: 0, size: 0 });
    expect(attackDamageService.accumulatedDamageOf(states, [flagged])).toEqual({ base: 2, size: 0 });
  });

  it('истощение от повреждений ищется по флагу состояния', () => {
    const named = makeRule({
      code: 'exhaustion',
      type: 'state',
      spec: { value_type: 'number', aggregation: 'sum', effects: [] },
    });
    const flagged = makeRule({
      code: 'fatigue',
      type: 'state',
      spec: { value_type: 'number', aggregation: 'sum', damage_exhaustion: true, effects: [] },
    });

    expect(attackDamageService.exhaustionRule([named])).toBeNull();
    expect(attackDamageService.exhaustionRule([flagged])?.code).toBe('fatigue');
  });

  it('воля ищется по флагу характеристики', () => {
    const named = makeRule({
      code: 'willpower',
      type: 'characteristic',
      spec: { type: 'characteristic' },
    });
    const flagged = makeRule({
      code: 'resolve',
      type: 'characteristic',
      spec: { type: 'characteristic', willpower: true },
    });

    expect(attackDamageService.willpowerRule([named])).toBeNull();
    expect(attackDamageService.willpowerRule([flagged])?.code).toBe('resolve');
  });

  it('ловкость неустойчивости ищется по флагу', () => {
    const named = makeRule({
      code: 'dexterity',
      type: 'characteristic',
      spec: { type: 'characteristic' },
    });
    const unstable = makeRule({
      code: 'agility',
      type: 'characteristic',
      spec: { type: 'characteristic', unstable_roll: true },
    });

    expect(attackDamageService.unstableRollRule([named])).toBeNull();
    expect(attackDamageService.unstableRollRule([unstable])?.code).toBe('agility');
  });

  it('увечье ищется по флагу состояния', () => {
    const named = makeRule({
      code: 'maim',
      type: 'state',
      spec: { value_type: 'number', aggregation: 'independent', effects: [] },
    });
    const flagged = makeRule({
      code: 'crippled',
      type: 'state',
      spec: { value_type: 'number', aggregation: 'independent', maim: true, effects: [] },
    });

    expect(attackDamageService.maimRule([named])).toBeNull();
    expect(attackDamageService.maimRule([flagged])?.code).toBe('crippled');
  });

  it('состояния с DOT ищутся по тику, а не по коду', () => {
    const plain = makeRule({
      code: 'blood-loss',
      type: 'state',
      spec: { value_type: 'number', aggregation: 'sum', effects: [] },
    });
    const dot = makeRule({
      code: 'burning',
      type: 'state',
      spec: {
        value_type: 'number',
        aggregation: 'sum',
        effects: [],
        ticks: [{ type: 'damage_over_time', damage: { kind: 'value' }, damage_type_code: 'fire' }],
      },
    });

    expect(stateSpecQueryService.dotStateCodes([plain])).toEqual([]);
    expect(stateSpecQueryService.dotStateCodes([dot])).toEqual(['burning']);
  });

  it('шаг процесса пишет действие внутри процесса', () => {
    const action = {
      ruleCode: 'proc-act',
      code: 'proc-act',
      name: 'Шаг',
      odCost: 2,
    };
    const message = formatAttackActionMessage({
      attackerKey: 'character:1',
      attackerName: 'Гарик',
      action,
      attackerAp: 2,
      processRuleCode: 'proc',
      rules: [
        {
          id: 1,
          code: 'proc',
          type: 'ability',
          name: 'Процесс',
          description: '',
          spaceId: 1,
          keywordIds: [],
          mechanics: [],
          createdAt: 1767225600,
        },
        {
          id: 2,
          code: 'proc-act',
          type: 'ability',
          name: 'Шаг',
          description: '',
          spaceId: 1,
          keywordIds: [],
          mechanics: [],
          createdAt: 1767225600,
        },
      ],
    });
    expect(message).toBe(
      '[[character:1,Гарик]] в рамках процесса [[rule:proc]] выполняет действие [[rule:proc-act]] за 2ОД.',
    );
  });
});
