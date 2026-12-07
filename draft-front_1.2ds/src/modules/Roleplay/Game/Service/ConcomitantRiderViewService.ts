import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import type { ConcomitantRiderCodeLabel } from '@/modules/Roleplay/Game/Dto/ConcomitantRiderCodeLabel';
import type { ConcomitantRiderRow } from '@/modules/Roleplay/Game/Dto/ConcomitantRiderRow';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import { formatStateEffectsService, stateSpecQueryService } from '@/modules/Roleplay/Rule/init';

/**
 * Готовит строки секции «Сопутствующие действия»: имя карточки, счётчик прогресса
 * и подписи выбранных кодов из каталога `effects_by_code` их состояний.
 */
export class ConcomitantRiderViewService {
  rows(riders: ConcomitantRider[], rules: Rule[]): ConcomitantRiderRow[] {
    const nameByCode = this.nameByCode(rules);

    return riders.map((rider) => {
      const codes = rider.codes.map((code) => this.codeLabel(code, rules, nameByCode));

      return {
        actionCode: rider.actionCode,
        actionName: nameByCode(rider.actionCode),
        progressLabel: this.progressLabel(rider),
        codesLabel: codes.map((entry) => entry.label).join(', '),
        codes,
      };
    });
  }

  /** Счётчик прогресса в ОД; `required = 0` — цель неизвестна, показываем только набранное. */
  private progressLabel(rider: ConcomitantRider): string {
    if (rider.required <= 0) return `набрано ${rider.progress} ОД`;

    return `${rider.progress} / ${rider.required} ОД`;
  }

  /** Подпись кода: эффекты или тики состояния, в каталоге которого он лежит; иначе сам код. */
  private codeLabel(code: string, rules: Rule[], nameByCode: (code: string) => string): ConcomitantRiderCodeLabel {
    for (const rule of rules) {
      if (rule.type !== 'state') continue;
      const spec = stateSpecQueryService.stateSpec(rule);
      const effects = spec?.effects_by_code?.[code];
      const ticks = spec?.ticks_by_code?.[code];
      if (!Array.isArray(effects) && !Array.isArray(ticks)) continue;
      const labels = [
        ...((effects as StateEffect[] | undefined) ?? []).map((effect) =>
          formatStateEffectsService.stateEffectLabel(effect, nameByCode, rules),
        ),
        ...((ticks as StateTickEffect[] | undefined) ?? []).map((tick) =>
          formatStateEffectsService.stateTickLabel(tick, nameByCode),
        ),
      ];

      return { code, label: labels.length > 0 ? labels.join('; ') : code };
    }

    return { code, label: code };
  }

  /** Имя правила по коду для подписей; неизвестный код остаётся кодом. */
  private nameByCode(rules: Rule[]): (code: string) => string {
    const byCode = new Map(rules.map((rule) => [rule.code, rule.name]));

    return (code) => byCode.get(code) ?? code;
  }
}
