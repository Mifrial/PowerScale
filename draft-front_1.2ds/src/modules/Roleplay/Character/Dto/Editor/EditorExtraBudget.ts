import type { EditorBudget } from '@/modules/Roleplay/Character/Dto/Editor/EditorBudget';

/** Дополнительный бюджет (из `granted_budget` способности) в модели редактора. */
export interface EditorExtraBudget extends EditorBudget {
  /** Подпись зоны из points-правила — для заголовка шага и сообщений валидатора. */
  label: string;
  /** Коды активных правил, давших этот бюджет. */
  sources: string[];
  /** Коды способностей, доступных покупке из зоны. */
  access: string[];
}
