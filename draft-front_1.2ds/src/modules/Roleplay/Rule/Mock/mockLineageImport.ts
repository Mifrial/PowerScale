import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * «Даргран Блют»: состояние-каталог, откат и активирующая способность.
 * Каталог эффектов живёт в `lineage.effects_by_code`; выбор кодов приходит
 * параметром `codes`, схема — тип `code` с `max_choices`.
 * Потолок `x` задаётся ссылкой расы на `dragon-blood`, а не отдельной обёрткой.
 */
export const mockLineageImport: Rule[] = [
  {
    id: 9910,
    code: 'lineage',
    type: 'state',
    name: 'Даргран Блют',
    description:
      'Сила драконьей крови: выбранные эффекты родословной. Длительность — N ходов, после — откат T ходов. ' +
      'Выбор ограничен способностью «Даргран Блют».',
    spaceId: 1,
    spec: {
      icon_code: 'mdi-dna',
      value_type: 'flag',
      aggregation: 'max',
      effects: [],
      effects_by_code: {
        'lineage-resistance': [
          {
            type: 'resistance',
            damage_type_code: 'magic-damage',
            value: { base: 3, size: 0 },
            source_code: 'lineage',
            protects_internal: false,
            per_unit: false,
          },
        ],
        'lineage-defense': [
          {
            type: 'defense_slot',
            target_item_code: 'skin',
            value: { base: 4, size: 0 },
            durability: 10,
            source_code: 'strengthening',
            protects_internal: false,
            per_unit: false,
          },
        ],
        'lineage-dexterity': [{ type: 'characteristic_modify', characteristic_code: 'dexterity', amount: 3 }],
        'lineage-perception': [{ type: 'characteristic_modify', characteristic_code: 'perception', amount: 3 }],
        'lineage-strength': [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
        'lineage-endurance': [{ type: 'characteristic_modify', characteristic_code: 'endurance', amount: 3 }],
        'lineage-magic': [{ type: 'characteristic_modify', characteristic_code: 'magic-power', amount: 3 }],
      },
      ticks_by_code: {
        'lineage-energy': [
          {
            type: 'state_remove',
            target_state_code: 'exhaustion',
            amount: { type: 'fixed', value: 1 },
            per_unit: false,
          },
        ],
      },
      parameters: [
        { code: 'codes', type: 'code', max_choices: 3, default: [] },
        { code: 'duration', type: 'duration', default: 2 },
      ],
      ticks: [
        {
          type: 'state_value_step',
          field: 'duration',
          amount: { type: 'fixed', value: -1 },
          remove_at_zero: false,
        },
      ],
    },
    keywordIds: [],
    mechanics: [],
    createdAt: 1796169600,
  },
  {
    id: 9911,
    code: 'lineage-cooldown',
    type: 'state',
    name: 'Откат Дарграна Блюта',
    description: 'Драконья кровь остывает: воззвать к родословной нельзя, пока откат не пройдёт.',
    spaceId: 1,
    spec: {
      icon_code: 'mdi-timer-sand',
      value_type: 'flag',
      aggregation: 'max',
      effects: [],
      parameters: [{ code: 'duration', type: 'duration', default: 6000 }],
      ticks: [
        {
          type: 'state_value_step',
          field: 'duration',
          amount: { type: 'fixed', value: -1 },
          remove_at_zero: false,
        },
      ],
    },
    keywordIds: [],
    mechanics: [],
    createdAt: 1796169600,
  },
  {
    id: 1216,
    code: 'dragon-blood',
    type: 'ability',
    name: 'Даргран Блют',
    description:
      'Воззвать к силе драконьей крови. Сопутствующее действие: прогресс копится за каждый потраченный ОД; ' +
      'по завершении выбирается X эффектов родословной на N ходов, затем откат T ходов.',
    spaceId: 1,
    spec: {
      type: 'action',
      concomitant: true,
      zones: {},
      requirements: [{ level: 1, requirements: [{ type: 'state_absent', state_code: 'lineage-cooldown' }] }],
      grants: [
        {
          level: 1,
          grants: [
            {
              type: 'lineage_access',
              codes: [
                'lineage-resistance',
                'lineage-defense',
                'lineage-dexterity',
                'lineage-perception',
                'lineage-strength',
                'lineage-endurance',
                'lineage-magic',
              ],
              permanent: true,
            },
          ],
        },
      ],
      parent_ability_code: null,
      parameters: [
        { code: 'x', label: 'X', kind: 'scalar', resolution: 'purchase', default: 1, min: 1, max: 3 },
        { code: 'n', label: 'N', kind: 'scalar', resolution: 'purchase', default: 2, min: 1 },
        { code: 't', label: 'T', kind: 'scalar', resolution: 'purchase', default: 6000, min: 0 },
      ],
      action_components: [{ type: 'resource', resource_code: 'action-points', amount: 2 }],
      action_effects: [
        {
          type: 'apply_state',
          state_code: 'lineage',
          parameter_map: { duration: 'n' },
          choices: { codes: 'x' },
        },
        { type: 'apply_state', state_code: 'lineage-cooldown', parameter_map: { duration: 't' } },
      ],
    },
    keywordIds: [31, 11],
    mechanics: [],
    createdAt: 1796169600,
  },
  {
    id: 9913,
    code: 'strengthening',
    type: 'source',
    name: 'Усиление',
    description: 'Источник временных модификаторов кожи и защиты.',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 1796169600,
  },
];
