import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CheckSpec } from '@/modules/Roleplay/Rule/Dto/Check/CheckSpec';
import {
  CHECK_SIMPLE_CODE,
  CHECK_HIT_CODE,
  CHECK_SPELL_CAST_CODE,
  CHECK_MAGIC_ANALYSIS_CODE,
  CHECK_INITIATIVE_CODE,
  CHECK_INJURY_CODE,
  CHECK_COMMUNICATION_CODE,
  CHECK_STEALTH_CODE,
  CHECK_ACROBATICS_CODE,
  CHECK_DEXTERITY_CODE,
  CHECK_FINE_MOTOR_CODE,
  CHECK_INSIGHT_CODE,
  CHECK_KNOWLEDGE_CODE,
  CHECK_SIMPLE_ATTACHED_RULE_CODES,
  CHECK_INJURY_ATTACHED_RULE_CODES,
  CHECK_VOICE_MUSIC_CODE,
} from '@/modules/Roleplay/Rule/Constant/Check/CHECK_CODES';

function checkRule(
  id: number,
  code: string,
  name: string,
  description: string,
  spec: CheckSpec,
  catalogSection?: string,
): Rule {
  return {
    id,
    code,
    type: 'check',
    name,
    description,
    spaceId: 1,
    spec,
    keywordIds: [],
    mechanics: [],
    createdAt: 1787400000,
    ...(catalogSection ? { catalogSection } : {}),
  };
}

const askBoth: Pick<CheckSpec, 'difficulty_input' | 'allowed_modes'> = {
  difficulty_input: { kind: 'ask' },
  allowed_modes: 'both',
};

const CONCENTRATION_TOKEN_CHARACTERISTICS = new Set([
  'perception',
  'attention',
  'reaction',
  'intellect',
  'memory',
  'reasoning',
]);

function characteristicCheck(idSuffix: number, characteristicCode: string, name: string): Rule {
  return checkRule(9000 + idSuffix, `check-${characteristicCode}`, `Проверка на ${name}`, `Проверка на ${name}.`, {
    type: 'check',
    parent_check_code: CHECK_SIMPLE_CODE,
    characteristic_code: characteristicCode,
    ...askBoth,
    ...(CONCENTRATION_TOKEN_CHARACTERISTICS.has(characteristicCode) ? { concentration_token: true } : {}),
    ...(characteristicCode === 'willpower' ? { willpower: true } : {}),
  });
}

/**
 * Каталог проверок (type check). Коды листьев общения совпадают со словарём communication-check.
 */
export const mockChecks: Rule[] = [
  checkRule(
    9001,
    CHECK_SIMPLE_CODE,
    'Простая проверка',
    'Корень обычных проверок. Правила броска (6 и 1, преимущества) наследуются потомкам.',
    {
      type: 'check',
      ...askBoth,
      ordinary_root: true,
      attached_rule_codes: CHECK_SIMPLE_ATTACHED_RULE_CODES,
    },
  ),
  checkRule(
    9002,
    CHECK_INJURY_CODE,
    'Проверка на увечье',
    'Отдельный корень: те же правила броска, что у простой проверки; сложность и сила — процедура увечья.',
    {
      type: 'check',
      difficulty_input: { kind: 'ask' },
      allowed_modes: 'solo',
      attached_rule_codes: CHECK_INJURY_ATTACHED_RULE_CODES,
      roll_pool: { dice_count: 4, size: 0 },
    },
  ),
  checkRule(
    9014,
    CHECK_SPELL_CAST_CODE,
    'Проверка на сотворение',
    'Стандартная проверка сотворения волшебства. Характеристику задаёт выбранный путь.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      allow_characteristic_override: true,
      ...askBoth,
    },
    'magic-rules-checks',
  ),
  checkRule(
    9042,
    CHECK_MAGIC_ANALYSIS_CODE,
    'Проверка анализа волшебства',
    'Проверка Интеллекта для занятия «Анализ магических структур». Сложность на первом этапе вводит мастер.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      characteristic_code: 'intellect',
      difficulty_input: { kind: 'ask' },
      allowed_modes: 'solo',
    },
    'magic-rules-checks',
  ),
  checkRule(
    9003,
    CHECK_HIT_CODE,
    'Проверка на попадание',
    'Обычно совместная. Эффективность атакующего — точность оружия. Процедура — карточки Удар / Бросок / Выстрел в ревизии.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      concentration_token: true,
      hit_check: true,
      ...askBoth,
    },
  ),
  checkRule(
    9004,
    'check-exhaustion',
    'Проверка на истощение',
    'Сила воли против Истощения. Пул — характеристика, сложность — значение состояния.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      characteristic_code: 'willpower',
      difficulty_input: { kind: 'from_state', state_code: 'exhaustion' },
      allowed_modes: 'solo',
      outcomes: [
        { rating: -1, state_rule_code: 'weakness', role: 'weakness' },
        { rating: -2, state_rule_code: 'disabled', role: 'disabled' },
        { max_rating: -3, state_rule_code: 'unconscious', role: 'unconscious' },
      ],
    },
  ),
  checkRule(9005, CHECK_INITIATIVE_CODE, 'Проверка на инициативу', 'Мастер задаёт пул и бросает за всех.', {
    type: 'check',
    parent_check_code: CHECK_SIMPLE_CODE,
    characteristic_code: 'perception',
    allow_characteristic_override: true,
    difficulty_input: { kind: 'none' },
    allowed_modes: 'solo',
    initiative: true,
  }),
  checkRule(
    9006,
    CHECK_COMMUNICATION_CODE,
    'Проверка на общение',
    'Пул по умолчанию — Красноречие; на запуске можно подменить характеристику.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      characteristic_code: 'communication',
      allow_characteristic_override: true,
      concentration_token: true,
      ...askBoth,
    },
  ),
  checkRule(9007, 'intimidation', 'Запугивание', 'Проверка на общение: запугивание.', {
    type: 'check',
    parent_check_code: CHECK_COMMUNICATION_CODE,
    ...askBoth,
  }),
  checkRule(9008, 'persuasion', 'Убеждение', 'Проверка на общение: убеждение.', {
    type: 'check',
    parent_check_code: CHECK_COMMUNICATION_CODE,
    ...askBoth,
  }),
  checkRule(9009, 'deception', 'Обман', 'Проверка на общение: обман.', {
    type: 'check',
    parent_check_code: CHECK_COMMUNICATION_CODE,
    ...askBoth,
  }),
  checkRule(9010, 'seduction', 'Обольщение', 'Проверка на общение: обольщение.', {
    type: 'check',
    parent_check_code: CHECK_COMMUNICATION_CODE,
    ...askBoth,
  }),
  checkRule(9011, 'trade', 'Торговля', 'Проверка на общение: торговля.', {
    type: 'check',
    parent_check_code: CHECK_COMMUNICATION_CODE,
    ...askBoth,
  }),
  checkRule(
    9015,
    CHECK_INSIGHT_CODE,
    'Проницательность',
    'Проверка на общение: распознать ложь, намерения, настроение.',
    {
      type: 'check',
      parent_check_code: CHECK_COMMUNICATION_CODE,
      ...askBoth,
    },
  ),
  checkRule(9012, CHECK_STEALTH_CODE, 'Проверка на скрытность', 'Проверка на скрытность.', {
    type: 'check',
    parent_check_code: CHECK_SIMPLE_CODE,
    characteristic_code: 'dexterity',
    ...askBoth,
  }),
  checkRule(9013, CHECK_ACROBATICS_CODE, 'Проверка на Акробатику', 'Проверка на Акробатику.', {
    type: 'check',
    parent_check_code: CHECK_SIMPLE_CODE,
    characteristic_code: 'dexterity',
    allow_characteristic_override: true,
    ...askBoth,
  }),
  characteristicCheck(20, 'strength', 'Силу'),
  checkRule(9021, CHECK_DEXTERITY_CODE, 'Проверка на Ловкость', 'Проверка на Ловкость.', {
    type: 'check',
    parent_check_code: CHECK_SIMPLE_CODE,
    characteristic_code: 'dexterity',
    unstable_check: true,
    ...askBoth,
  }),
  characteristicCheck(22, 'memory', 'Память'),
  characteristicCheck(23, 'reasoning', 'Мышление'),
  characteristicCheck(24, 'intellect', 'Интеллект'),
  characteristicCheck(25, 'endurance', 'Стойкость'),
  characteristicCheck(26, 'attention', 'Внимательность'),
  characteristicCheck(27, 'reaction', 'Реакция'),
  characteristicCheck(28, 'perception', 'Восприятие'),
  characteristicCheck(29, 'magic-power', 'Магическую мощь'),
  characteristicCheck(30, 'willpower', 'Силу воли'),
  characteristicCheck(31, 'melee-combat', 'Мастерство ближнего боя'),
  characteristicCheck(32, 'ranged-combat', 'Мастерство дальнего боя'),
  characteristicCheck(33, 'qi-control', 'Контроль Ци'),
  characteristicCheck(34, 'medicine', 'Медицину'),
  checkRule(
    9035,
    CHECK_FINE_MOTOR_CODE,
    'Проверка на мелкую моторику',
    'Наследник проверки на ловкость: медицина, воровство, фокусы и подобное. Характеристику на запуске можно подменить (например, Магией).',
    {
      type: 'check',
      parent_check_code: CHECK_DEXTERITY_CODE,
      characteristic_code: 'dexterity',
      allow_characteristic_override: true,
      ...askBoth,
    },
  ),
  characteristicCheck(36, 'music', 'Музицирование'),
  checkRule(
    9043,
    CHECK_VOICE_MUSIC_CODE,
    'Проверка на Музицирование голосом',
    'Проверка на музицирование голосом: вокал, пение, звуковые эффекты.',
    {
      type: 'check',
      parent_check_code: 'check-music',
      characteristic_code: 'music',
      ...askBoth,
    },
  ),
  characteristicCheck(37, 'weight', 'Вес'),
  characteristicCheck(38, 'spirituality', 'Духовность'),
  characteristicCheck(39, 'magic-control', 'Контроль магии'),
  checkRule(
    9040,
    CHECK_KNOWLEDGE_CODE,
    'Проверка знания',
    'Память против сложности факта. Полоса и слоты ситуации задаются на запуске; характеристику подменять нельзя.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      characteristic_code: 'memory',
      difficulty_input: { kind: 'ask' },
      allowed_modes: 'solo',
    },
  ),
  checkRule(
    9041,
    'check-blood-clotting',
    'Свёртывание крови',
    'Один куб против {0|0} в конце хода раненого. Не запускается из диалога проверки.',
    {
      type: 'check',
      parent_check_code: CHECK_SIMPLE_CODE,
      difficulty_input: { kind: 'none' },
      allowed_modes: 'solo',
      dialog_launch: false,
      roll_pool: { dice_count: 1, size: 0 },
    },
  ),
];
