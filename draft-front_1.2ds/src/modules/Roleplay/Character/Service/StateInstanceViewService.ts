import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import { formatStateEffectsService } from '@/modules/Roleplay/Rule/init';

/** Выбранный код каталога состояния с готовой подписью. */
export interface StateSelectionView {
  code: string;
  label: string;
}

/**
 * Отображение параметров экземпляра состояния: срок и выбранные коды.
 *
 * Читает только схему `StateSpec.parameters` и каталоги `effects_by_code` /
 * `ticks_by_code`; коды правил в логике не участвуют.
 */
export class StateInstanceViewService {
  /** Срок жизни экземпляра в ходах. */
  duration(parameters?: Record<string, unknown>): number | null {
    const value = parameters?.duration;

    return typeof value === 'number' && Number.isFinite(value) ? Math.max(0, Math.trunc(value)) : null;
  }

  /** Срок жизни одной строкой. */
  durationLabel(parameters?: Record<string, unknown>): string | null {
    const duration = this.duration(parameters);
    if (duration === null) return null;

    return `${duration} ${this.plural(duration, 'ход', 'хода', 'ходов')}`;
  }

  /** Все выбранные коды каталога с подписями эффектов и тиков. */
  selections(
    spec: StateSpec | null,
    parameters: Record<string, unknown> | undefined,
    nameByCode: (code: string) => string,
    rules: Rule[] = [],
  ): StateSelectionView[] {
    if (!spec) return [];
    const result: StateSelectionView[] = [];
    const seen = new Set<string>();
    for (const parameter of spec.parameters ?? []) {
      if (parameter.type !== 'code') continue;
      const value = parameters?.[parameter.code];
      if (!Array.isArray(value)) continue;
      for (const code of value) {
        if (typeof code !== 'string' || code === '' || seen.has(code)) continue;
        seen.add(code);
        result.push({ code, label: this.codeLabel(spec, code, nameByCode, rules) });
      }
    }

    return result;
  }

  /** Подпись одного кода каталога. */
  codeLabel(spec: StateSpec, code: string, nameByCode: (code: string) => string, rules: Rule[] = []): string {
    const effects = (spec.effects_by_code?.[code] ?? []) as StateEffect[];
    const ticks = (spec.ticks_by_code?.[code] ?? []) as StateTickEffect[];
    const labels = [
      ...effects.map((effect) => formatStateEffectsService.stateEffectLabel(effect, nameByCode, rules)),
      ...ticks.map((tick) => formatStateEffectsService.stateTickLabel(tick, nameByCode)),
    ];

    return labels.length > 0 ? labels.join('; ') : code;
  }

  private plural(value: number, one: string, few: string, many: string): string {
    const mod10 = value % 10;
    const mod100 = value % 100;
    if (mod10 === 1 && mod100 !== 11) return one;
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 10 || mod100 >= 20)) return few;

    return many;
  }
}
