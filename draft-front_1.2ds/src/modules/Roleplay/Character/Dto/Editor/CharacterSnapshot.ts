import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Снимок персонажа для оценки требований способностей (Requirement). */
export interface CharacterSnapshot {
  /** Уровни способностей по кодам правил. */
  abilityLevels: Map<string, number>;
  /** Признаки (ключевые слова) каждой способности по её коду (для has_ability_keyword). */
  abilityKeywords: Map<string, Set<string>>;
  /** Уровни знаний по типам (fieldCode) для has_knowledge. */
  knowledgeLevels?: Map<string, number>;
  /**
   * Экземпляры множественных навыков по кодам правил (для домен-скоупированных has_ability).
   * Пусто, если экземпляров нет.
   */
  abilityInstances?: Map<string, { domain: string; domainCode: string | null; level: number }[]>;
  /**
   * Уровни владения оружием по семьям: код семьи → максимальный уровень владения.
   * Заполняется из «Владение оружием» (domain_ref 'weapon-family') для мин_weapon_mastery.
   */
  weaponProficiencyLevels?: Map<string, number>;
  /**
   * Лучшее мастерство боя по семьям оружия: код семьи → характеристика с уровнем владения.
   * Для min_weapon_mastery_value.
   */
  weaponMasteryValues?: Map<string, DimensionalNumberValue>;
  /** Тэги → семейства оружия с этим тэгом: «копьё» → Set{fam-kopyo, fam-metatelnoe-kopjo}. */
  weaponFamilyTags?: Map<string, Set<string>>;
  /** Значения характеристик по кодам. */
  characteristicValues: Map<string, DimensionalNumberValue>;
  /** Лимиты ресурсов по кодам (число или размерное). */
  resourceLimits: Map<string, number | DimensionalNumberValue>;
  /** Признаки (ключевые слова) персонажа по кодам. */
  keywordCodes: Set<string>;
  /** Коды активных строк состояний (для требования «состояние отсутствует»). */
  activeStateCodes?: Set<string>;
  /** Имена способностей по кодам (для человекочитаемых причин требований). */
  abilityNames?: Map<string, string>;
  /** Имена признаков по кодам. */
  keywordNames?: Map<string, string>;
  /** Имена характеристик по кодам. */
  characteristicNames?: Map<string, string>;
  /** Имена ресурсов по кодам. */
  resourceNames?: Map<string, string>;
  /** Имена путей волшебства по кодам. */
  magicPathNames?: Map<string, string>;
  /** Дарованные пути волшебства. */
  magicPaths?: Set<string>;
  /** Опыт пути: сумма каталожных стоимостей способностей этого пути. */
  magicPathExperience?: Map<string, number>;
  /**
   * Взятые способности с их признаками и ценой — для требования «опыт признаков».
   * Сумма цен строк, у которых есть все требуемые признаки.
   */
  keywordAbilities?: { keywords: string[]; cost: number }[];
  /**
   * Владелец пути → множество покрытых путей (сам + includes_path_codes, транзитивно).
   * Для шамана: {shaman, psionic}.
   */
  magicPathCovers?: Map<string, Set<string>>;
  /** Код или имя языка → письменности, которыми его пишут. Для грамотности и 3-го уровня владения. */
  languageScripts?: Map<string, Set<string>>;
  currentSpeed?: {
    horizontal: { stepsPerActionPoint: number; direction: string | null };
    vertical: { stepsPerActionPoint: number; direction: string | null };
  };
}
