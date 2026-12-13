import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { RaceCharacteristic } from '@/modules/Roleplay/Rule/Dto/Race/RaceCharacteristic';
import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';

/**
 * Импорт видов/рас из docs/rule/AI.html (Фаза 2, S6).
 * Структура: human — вид (species), расы-дети — race с parent 'human'.
 *
 * Маппинг характеристик (№1):
 * - «Выносливость» → endurance (Стойкость); Стойкость/Ловкость/Сила — напрямую;
 *   Восприятие = min(Внимательность, Реакция); Интеллект = min(Память, Мышление) (производные).
 * - Правило профиля: если характеристика в профиле не указана — она равна 3 средних (base 3, size 0).
 *   Профиль задаёт только те характеристики, что переопределены.
 * - Размерность: «5↓» = base 5, size −1 (меньше среднего); «3↑» = base 3, size +1.
 *
 * Способности: только существующие в каталоге (automatic: true = расовый automatic).
 * Параметрические (Сопротивление магии X, Сопротивление холоду X, ядро X) — с потолком/значением
 * параметра `x` из докла. Черты, которых нет в каталоге (Угольное тело, Долгожитель…) — отложены,
 * не ссылаемся (иначе падает валидация ссылок).
 */

let nextId = 116;

const dim = (base: number, size = 0) => ({ base, size });

/** Потолок/значение параметра «X» способности у расы. */
const x = (base: number, size = 0): Record<string, { base: number; size: number }> => ({ x: dim(base, size) });

/** Признаки вида/расы: гуманоид + вид (human) + собственная раса. */
const HUMAN_RACE_KEYWORDS: Record<string, number[]> = {
  alierets: [17, 21, 22],
  duariets: [17, 21, 23],
  aneit: [17, 21, 24],
  ahtar: [17, 21, 25],
  orf: [17, 21, 26],
  kogir: [17, 21, 27],
  acelatl: [17, 21, 28],
  ierit: [17, 21, 29],
  aeron: [17, 21, 30],
};

const S3 = (characteristic_code: string): RaceCharacteristic => ({
  characteristic_code,
  mode: 'fixed',
  base: dim(3),
});

const FIXED = (characteristic_code: string, base: number, size = 0): RaceCharacteristic => ({
  characteristic_code,
  mode: 'fixed',
  base: dim(base, size),
});

/** Базовые характеристики человека: все 3 средних (док: «если не указана — равна 3»). */
const baseHumanCharacteristics = (
  overrides: Record<string, { base: number; size?: number }> = {},
): RaceCharacteristic[] => {
  // Производные (Восприятие/Интеллект) не хранятся — вычисляются как min баз (см. формулы характеристик).
  const codes = ['strength', 'endurance', 'dexterity', 'attention', 'reaction', 'memory', 'reasoning'];
  const result = codes.map((code) => {
    const value = overrides[code];
    if (value) return FIXED(code, value.base, value.size ?? 0);

    return S3(code);
  });

  return result;
};

/** Раса-человек: parent human, cost_os, характеристики (база 3 + переопределения), способности. */
const humanRace = (
  code: string,
  name: string,
  description: string,
  cost_os: number,
  overrides: Record<string, { base: number; size?: number }> = {},
  abilities: RaceAbilityRef[] = [],
): Rule => {
  const spec: RaceSpec = {
    parent_race_code: 'human',
    cost_os,
    characteristics: baseHumanCharacteristics(overrides),
    abilities,
  };

  return {
    id: nextId++,
    code,
    type: 'race',
    name,
    description,
    spaceId: 1,
    spec,
    keywordIds: HUMAN_RACE_KEYWORDS[code] ?? [17, 21],
    mechanics: [],
    createdAt: 1786096800,
  };
};

/** Вид/подвид (species): узел дерева с одноимённым признаком. */
const speciesRule = (
  code: string,
  name: string,
  description: string,
  parent: string | null,
  keywordIds: number[],
  ageYears?: { age: string; ageStart: number; ageEnd: number }[],
  abilities: RaceAbilityRef[] = [],
  bodyPlanCode?: string | null,
  id?: number,
): Rule => ({
  id: id ?? nextId++,
  code,
  type: 'species',
  name,
  description,
  spaceId: 1,
  spec: {
    parent_race_code: parent,
    abilities,
    ...(ageYears ? { age_years: ageYears } : {}),
    ...(bodyPlanCode === undefined ? {} : { body_plan_code: bodyPlanCode }),
  },
  keywordIds,
  mechanics: [],
  createdAt: 1786096800,
});

/** Раса произвольного вида: база 3 + переопределения, признаки [гуманоид, вид, раса]. */
const raceRule = (
  code: string,
  name: string,
  description: string,
  parent: string,
  cost_os: number,
  overrides: Record<string, { base: number; size?: number }> = {},
  keywordIds: number[],
  abilities: RaceAbilityRef[] = [],
  catalogSection?: string,
  id?: number,
): Rule => {
  const spec: RaceSpec = {
    parent_race_code: parent,
    cost_os,
    characteristics: baseHumanCharacteristics(overrides),
    abilities,
  };

  return {
    id: id ?? nextId++,
    code,
    type: 'race',
    name,
    description,
    spaceId: 1,
    spec,
    keywordIds,
    mechanics: [],
    createdAt: 1786096800,
    ...(catalogSection ? { catalogSection } : {}),
  };
};

/** Диапазон роста в ипари: границы и среднее (1 ипари = 1,5 м). */
const heightRange = (min: number, avg: number, max: number): RaceHeight => ({
  min: { base: min, size: -3 },
  avg: { base: avg, size: -3 },
  max: { base: max, size: -3 },
});

/**
 * Рост по видам и исключениям.
 *
 * Люди (кроме когира) и эльфы — 7↓3…11↓3, среднее 9↓3; дракониды, орки,
 * когир — 8↓3…12↓3, среднее 10↓3; швач — 5↓3…7↓3, среднее 6↓3; дворфы —
 * 6↓3…8↓3, среднее 7↓3; яппи — 4↓3…6↓3, среднее 5↓3.
 */
const MOCK_RACE_HEIGHTS: Record<string, RaceHeight> = {
  human: heightRange(7, 9, 11),
  elves: heightRange(7, 9, 11),
  draconids: heightRange(8, 10, 12),
  orcs: heightRange(8, 10, 12),
  kogir: heightRange(8, 10, 12),
  'groghaar-shvach': heightRange(5, 6, 7),
  dwarves: heightRange(6, 7, 8),
  ptitselyud: heightRange(4, 5, 6),
};

/**
 * Расы Человека (профили основ из докла). Профиль задаёт только переопределённые характеристики;
 * остальные = 3 средних. «Магия 5» как Опция/Доступная — расовая доступность/характеристика (S9).
 */
export const mockRaceImport: Rule[] = [
  // Алиерц — 10 ОС, Выносливость 5, доступно ядро 5
  humanRace(
    'alierets',
    'Алиерц',
    'Вид человека с выдающимися генами: 10 ОС, Выносливость 5, доступно врождённое магическое ядро.',
    10,
    { endurance: { base: 5 } },
    [{ ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) }],
  ),
  // Дюариец — 0 ОС, Выносливость 5; бесплатно Сопротивление холоду; доступны Магия 4, Сопротивление магии 1-2
  humanRace(
    'duariets',
    'Дюариец',
    'Выносливый северянин: Выносливость 5, бесплатно Сопротивление холоду, доступны магическое ядро и Сопротивление магии.',
    0,
    { endurance: { base: 5 } },
    [
      { ability_code: 'cold-resistance', automatic: true, parameters: x(1) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(4) },
      { ability_code: 'magic-resistance', automatic: false, parameters: x(2) },
    ],
  ),
  // Анеит — 0 ОС, Выносливость 5, Сила 5↓; доступно ядро 5
  humanRace(
    'aneit',
    'Анеит',
    'Вид человека: Выносливость 5, Сила 5↓, доступно врождённое магическое ядро.',
    0,
    {
      endurance: { base: 5 },
      strength: { base: 5, size: -1 },
    },
    [{ ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) }],
  ),
  // Ахтар — 0 ОС, Выносливость 5; бесплатно Сопротивление магии 2; доступно ядро 5
  humanRace(
    'ahtar',
    'Ахтар',
    'Вид человека: Выносливость 5, бесплатно Сопротивление магии, доступно врождённое магическое ядро.',
    0,
    {
      endurance: { base: 5 },
    },
    [
      { ability_code: 'magic-resistance', automatic: true, parameters: x(2) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) },
    ],
  ),
  // Орф — 0 ОС, Выносливость 5; доступно ядро 5
  humanRace(
    'orf',
    'Орф',
    'Вид человека: Выносливость 5, доступно врождённое магическое ядро.',
    0,
    { endurance: { base: 5 } },
    [{ ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) }],
  ),
  // Когир — 0 ОС, Выносливость 5, Сила 4
  humanRace('kogir', 'Когир', 'Вид человека: Выносливость 5, Сила 4.', 0, {
    endurance: { base: 5 },
    strength: { base: 4 },
  }),
  // Ацелатль — 0 ОС, Выносливость 5, бесплатно «Быстроногий», доступно врождённое магическое ядро 4
  humanRace(
    'acelatl',
    'Ацелатль',
    'Вид человека: Выносливость 5, бесплатно Быстроногий, доступно врождённое магическое ядро.',
    0,
    { endurance: { base: 5 } },
    [
      { ability_code: 'fast-footed', automatic: true },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(4) },
    ],
  ),
  // Иерит — 0 ОС, Выносливость 5; доступно врождённое магическое ядро 5
  humanRace(
    'ierit',
    'Иерит',
    'Вид человека: Выносливость 5, доступно врождённое магическое ядро.',
    0,
    { endurance: { base: 5 } },
    [{ ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) }],
  ),
  // Аэрон — 12 ОС, Выносливость 4↓, Память 3↑, Реакция 3↓; бесплатно Сопротивление магии; доступно врождённое магическое ядро
  humanRace(
    'aeron',
    'Аэрон',
    'Вид человека с долгой жизнью: 12 ОС, Выносливость 4↓, Память 3↑, Реакция 3↓.',
    12,
    {
      endurance: { base: 4, size: -1 },
      memory: { base: 3, size: 1 },
      reaction: { base: 3, size: -1 },
    },
    [
      { ability_code: 'magic-resistance', automatic: true, parameters: x(2) },
      { ability_code: 'magic-resistance', automatic: false, parameters: x(5) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3) },
    ],
  ),

  // --- Эльфы (вид elves уже есть в ruleCatalog) ---
  // Фэадор — подвид лесных эльфов; его раса — Терон.
  speciesRule('feador', 'Фэадор', 'Вековые эльфы.', 'aedo', [17, 18, 6, 39], undefined, [
    { ability_code: 'magic-resistance', automatic: true, parameters: x(1) },
    { ability_code: 'magic-resistance', automatic: false, parameters: x(3) },
    { ability_code: 'poison-resistance', automatic: false, parameters: x(1) },
    { ability_code: 'elven-trance', automatic: true },
    { ability_code: 'woody-flesh', automatic: false },
  ]),
  raceRule(
    'teron',
    'Терон',
    'Эльфийский род Терон ведёт свою историю от великого древа Терондил, ' +
      'унаследовав от него стойкость и магические способности.',
    'feador',
    2,
    { endurance: { base: 4 } },
    [17, 18, 6, 39, 40],
    [{ ability_code: 'magic-core-capacity', automatic: false, parameters: x(4) }],
    'species-teron',
  ),

  // --- Дракониды: вид → подвид Грогхаар → три расы ---
  // Таблица возрастов живёт на корне и наследуется вниз; тело — гуманоид,
  // рога/хвост/крылья/пасть/когти — покупные черты, не части шаблона.
  speciesRule(
    'draconids',
    'Драконид',
    'Древний вид потомков бога-дракона. Вырождается из поколения в поколение, но сохраняет драконьи черты.',
    null,
    [17, 239],
    [
      { age: 'Младенец', ageStart: 0, ageEnd: 4 },
      { age: 'Малыш', ageStart: 4, ageEnd: 8 },
      { age: 'Ребёнок', ageStart: 8, ageEnd: 16 },
      { age: 'Подросток', ageStart: 16, ageEnd: 25 },
      { age: 'Молодой', ageStart: 25, ageEnd: 40 },
      { age: 'Взрослый', ageStart: 40, ageEnd: 70 },
      { age: 'Зрелый', ageStart: 70, ageEnd: 100 },
      { age: 'Пожилой', ageStart: 100, ageEnd: 150 },
    ],
    [
      { ability_code: 'dragon-blood', automatic: true, parameters: { x: dim(1), n: dim(2), t: dim(6000) } },
      { ability_code: 'natural-maw', automatic: false },
      { ability_code: 'dragon-maw', automatic: false },
      { ability_code: 'natural-claws', automatic: false },
      { ability_code: 'sharp-claws', automatic: false },
      { ability_code: 'hidden-claws', automatic: false },
      { ability_code: 'natural-tail', automatic: false },
      { ability_code: 'perfect-attention', automatic: false },
      { ability_code: 'full-blood', automatic: false },
      { ability_code: 'strong-blood', automatic: false },
      { ability_code: 'blood-recovery', automatic: false },
      { ability_code: 'blood-energy', automatic: false },
    ],
    'humanoid',
    140,
  ),
  speciesRule(
    'groghaar',
    'Грогхаар',
    'Господствующий драконидский клан: сила и защита, полёт и магия в крови. Швачи в нём — низшие, аргхаты — высшие.',
    'draconids',
    [17, 239, 240],
    undefined,
    [
      { ability_code: 'fire-breath', automatic: false },
      { ability_code: 'flexible-scales', automatic: false },
      { ability_code: 'dragon-armor', automatic: false },
      { ability_code: 'piercing-horns', automatic: false },
      { ability_code: 'dragon-horns', automatic: false },
      { ability_code: 'groghaar-horns-power', automatic: false },
      { ability_code: 'groghaar-horns-advantage', automatic: false },
      { ability_code: 'fire-resistance', automatic: false },
    ],
    undefined,
    141,
  ),
  // Швач — вырожденный, но не деградирующий эксперимент: слаб телом и умом, живёт меньше.
  raceRule(
    'groghaar-shvach',
    'Швач',
    'Кобольд в глазах других народов. Мал, слаб и глуп, но устойчив к проклятью вырождения; магия — единственный путь наверх.',
    'groghaar',
    -10,
    {
      strength: { base: 4, size: -1 },
      endurance: { base: 4, size: -1 },
      dexterity: { base: 4, size: -1 },
      memory: { base: 4, size: -1 },
      reasoning: { base: 4, size: -1 },
    },
    [17, 239, 240, 241],
    [
      { ability_code: 'magic-resistance', automatic: true, parameters: x(2) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3, 1) },
      { ability_code: 'small-base', automatic: true },
      { ability_code: 'natural-claws', automatic: true },
      { ability_code: 'natural-tail', automatic: true },
      { ability_code: 'dragon-visage', automatic: true },
      { ability_code: 'fire-resistance', automatic: true },
      { ability_code: 'natural-horns', automatic: true },
    ],
    undefined,
    142,
  ),
  // Дархат — обычный драконид: без бонусов к телу, с базовым сопротивлением магии.
  raceRule(
    'groghaar-darhat',
    'Дархат',
    'Обычный драконид клана: воин и охотник. Драконьи черты докупает сам — это и есть вырождение.',
    'groghaar',
    3,
    {
      strength: { base: 4 },
      endurance: { base: 4 },
      dexterity: { base: 4, size: -1 },
    },
    [17, 239, 240, 242],
    [
      { ability_code: 'magic-resistance', automatic: true, parameters: x(1) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3, 1) },
      { ability_code: 'natural-horns', automatic: true },
      { ability_code: 'dragon-visage', automatic: true },
      { ability_code: 'natural-wings', automatic: false },
      { ability_code: 'dragon-wings', automatic: false },
    ],
    undefined,
    143,
  ),
  // Аргхат — высший драконид: крепче, с вшитым ядром магии и полным набором тела.
  raceRule(
    'groghaar-arghat',
    'Аргхат',
    'Высший драконид: крупнее и крепче обычного, с вшитым магическим ядром и полным набором драконьих черт.',
    'groghaar',
    16,
    {
      strength: { base: 5 },
      endurance: { base: 5 },
      dexterity: { base: 4, size: -1 },
    },
    [17, 239, 240, 243],
    [
      { ability_code: 'magic-resistance', automatic: true, parameters: x(2) },
      { ability_code: 'magic-core-capacity', automatic: true, parameters: x(3) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(4, 1) },
      { ability_code: 'great-selection', automatic: true },
      { ability_code: 'natural-maw', automatic: true },
      { ability_code: 'natural-horns', automatic: true },
      { ability_code: 'natural-claws', automatic: true },
      { ability_code: 'hidden-claws', automatic: true },
      { ability_code: 'natural-tail', automatic: true },
      { ability_code: 'dragon-visage', automatic: true },
      { ability_code: 'fire-resistance', automatic: true },
      { ability_code: 'dragon-blood', automatic: true, parameters: x(2) },
      { ability_code: 'natural-wings', automatic: false },
      { ability_code: 'dragon-wings', automatic: false },
    ],
    undefined,
    144,
  ),

  // --- Дворфы (вид) ---
  speciesRule(
    'dwarves',
    'Дворфы',
    'Гуманоид, дворф.',
    null,
    [17, 32],
    [
      { age: 'Младенец', ageStart: 0, ageEnd: 4 },
      { age: 'Малыш', ageStart: 4, ageEnd: 7 },
      { age: 'Ребёнок', ageStart: 7, ageEnd: 14 },
      { age: 'Подросток', ageStart: 14, ageEnd: 20 },
      { age: 'Молодой', ageStart: 20, ageEnd: 40 },
      { age: 'Взрослый', ageStart: 40, ageEnd: 70 },
      { age: 'Зрелый', ageStart: 70, ageEnd: 90 },
      { age: 'Пожилой', ageStart: 90, ageEnd: 120 },
    ],
    [{ ability_code: 'humanoid-body', automatic: true }],
  ),
  raceRule(
    'turim',
    'Турим',
    'Дворф: Стойкость 4, Выносливость 5, бесплатно Пиворождённый/Маленький шаг/Ночное зрение, доступно врождённое магическое ядро.',
    'dwarves',
    0,
    { endurance: { base: 5 } },
    [17, 32, 34],
    [
      { ability_code: 'beerborn', automatic: true },
      { ability_code: 'small-step', automatic: true },
      { ability_code: 'dark-vision', automatic: true },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(5) },
    ],
  ),

  // --- Орки (вид) ---
  speciesRule(
    'orcs',
    'Орки',
    'Гуманоид, орк.',
    null,
    [17, 33],
    [
      { age: 'Младенец', ageStart: 0, ageEnd: 3 },
      { age: 'Малыш', ageStart: 3, ageEnd: 5 },
      { age: 'Ребёнок', ageStart: 5, ageEnd: 10 },
      { age: 'Подросток', ageStart: 10, ageEnd: 15 },
      { age: 'Молодой', ageStart: 15, ageEnd: 20 },
      { age: 'Взрослый', ageStart: 20, ageEnd: 30 },
      { age: 'Зрелый', ageStart: 30, ageEnd: 40 },
      { age: 'Пожилой', ageStart: 40, ageEnd: 50 },
    ],
    [{ ability_code: 'humanoid-body', automatic: true }],
  ),
  raceRule(
    'orgul',
    'Оргул',
    'Орк: Сила 3↑, Стойкость 3↑, Ловкость 3↓, Интеллект 5↓, бесплатно Бугай/Быстроногий/Сопротивление магии, доступно врождённое магическое ядро.',
    'orcs',
    2,
    {
      strength: { base: 3, size: 1 },
      endurance: { base: 3, size: 1 },
      dexterity: { base: 3, size: -1 },
      memory: { base: 5, size: -1 },
      reasoning: { base: 5, size: -1 },
    },
    [17, 33, 35],
    [
      { ability_code: 'big-build', automatic: true },
      { ability_code: 'fast-footed', automatic: true },
      { ability_code: 'magic-resistance', automatic: true, parameters: x(1) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3) },
      { ability_code: 'seeing', automatic: false },
      { ability_code: 'scenting', automatic: false },
    ],
  ),
  raceRule(
    'orhan',
    'Орхан',
    'Орк: Сила 4↑, Стойкость 4↑, Ловкость 3↓↓, Интеллект 5↓.',
    'orcs',
    2,
    {
      strength: { base: 4, size: 1 },
      endurance: { base: 4, size: 1 },
      dexterity: { base: 3, size: -2 },
      memory: { base: 5, size: -1 },
      reasoning: { base: 5, size: -1 },
    },
    [17, 33, 36],
    [
      { ability_code: 'big-build', automatic: true },
      { ability_code: 'magic-resistance', automatic: true, parameters: x(2) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3) },
      { ability_code: 'scenting', automatic: false },
    ],
  ),
  raceRule(
    'orzack',
    'Орзак',
    'Орк: Сила 3↑, Стойкость 3↑, Ловкость 4↓, Интеллект 5↓.',
    'orcs',
    2,
    {
      strength: { base: 3, size: 1 },
      endurance: { base: 3, size: 1 },
      dexterity: { base: 4, size: -1 },
      memory: { base: 5, size: -1 },
      reasoning: { base: 5, size: -1 },
    },
    [17, 33, 37],
    [
      { ability_code: 'big-build', automatic: true },
      { ability_code: 'magic-resistance', automatic: true, parameters: x(3) },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: x(3) },
    ],
  ),
  raceRule(
    'muukai',
    'Му’укай',
    'Орк: Сила 3↑, Стойкость 3↑, Ловкость 3↓.',
    'orcs',
    2,
    {
      strength: { base: 3, size: 1 },
      endurance: { base: 3, size: 1 },
      dexterity: { base: 3, size: -1 },
      magic: { base: 3 },
    },
    [17, 33, 38],
    [
      { ability_code: 'big-build', automatic: true },
      { ability_code: 'magic-resistance', automatic: true, parameters: x(1) },
    ],
  ),
]
  .map((rule) => ({
    ...rule,
    contentNote: rule.contentNote ?? 'Расовые карточки пока не перепроверены редакционно.',
  }))
  .map((rule) => {
    const height = MOCK_RACE_HEIGHTS[rule.code];
    if (!height || (rule.type !== 'race' && rule.type !== 'species')) return rule;

    const spec = rule.spec as RaceSpec | SpeciesSpec;

    return { ...rule, spec: { ...spec, height } } as Rule;
  });
