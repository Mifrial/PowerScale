import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import type { ConcomitantRiderCodeLabel } from '@/modules/Roleplay/Game/Dto/ConcomitantRiderCodeLabel';
import type { ConcomitantRiderRow } from '@/modules/Roleplay/Game/Dto/ConcomitantRiderRow';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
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

  /** Счётчик прогресса; `required = 0` — цель неизвестна, показываем только набранное. */
  private progressLabel(rider: ConcomitantRider): string {
    if (rider.required <= 0) return `набрано ${rider.progress}`;

    return `${rider.progress} / ${rider.required}`;
  }

  /** Подпись кода: эффекты состояния, в каталоге которого он лежит; иначе сам код. */
  private codeLabel(code: string, rules: Rule[], nameByCode: (code: string) => string): ConcomitantRiderCodeLabel {
    for (const rule of rules) {
      if (rule.type !== 'state') continue;
      const catalog = stateSpecQueryService.stateSpec(rule)?.effects_by_code;
      const effects = catalog?.[code];
      if (!Array.isArray(effects)) continue;
      const labels = (effects as StateEffect[]).map((effect) =>
        formatStateEffectsService.stateEffectLabel(effect, nameByCode),
      );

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
