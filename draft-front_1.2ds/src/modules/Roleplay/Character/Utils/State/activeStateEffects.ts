import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateParameterValues } from '@/modules/Roleplay/Rule/Dto/State/StateParameterValues';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/**
 * Активные эффекты состояния: базовые `effects` плюс эффекты выбранных кодов
 * из `effects_by_code`. Код выбирает параметр `code`; мусорные значения
 * (не строки, пустые, вне каталога) и повторы игнорируются.
 */
export function activeStateEffects(
  spec: StateSpec | null | undefined,
  parameters: StateParameterValues | null | undefined,
): StateEffect[] {
  const effects = [...(spec?.effects ?? [])];
  const catalog = spec?.effects_by_code;
  if (!catalog) return effects;
  const codeParameter = (spec?.parameters ?? []).find((parameter) => parameter.type === 'code');
  if (!codeParameter) return effects;
  const raw = parameters?.[codeParameter.code];
  if (!Array.isArray(raw)) return effects;

  const selected = [
    ...new Set(raw.filter((code): code is string => typeof code === 'string' && code.trim() !== '')),
  ].filter((code) => Array.isArray(catalog[code]));
  const limit = codeParameter.max_choices ?? selected.length;
  for (const code of selected.slice(0, Math.max(0, limit))) {
    effects.push(...catalog[code]);
  }

  return effects;
}
