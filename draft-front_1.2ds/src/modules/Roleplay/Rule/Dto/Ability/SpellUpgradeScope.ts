/** Область применимости улучшения каста. */
export interface SpellUpgradeScope {
  /** any — без родителя, parent — родитель из parent_ability_code, code — конкретное заклинание. */
  spell?: 'any' | 'parent' | 'code';
  /** Код заклинания при spell = code. */
  code?: string;
  /** own — свой или включённый путь экземпляра. */
  path?: 'any' | 'own';
  /** Обязательные признаки заклинания. */
  keywords?: string[];
}
