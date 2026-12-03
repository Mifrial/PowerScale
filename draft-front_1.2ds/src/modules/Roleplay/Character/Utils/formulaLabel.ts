import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import type { ScalarCondition } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';

/**
 * Человекочитаемая формула правила: «Сила», «Сила − 1», «число 5», «уровень Владение мечом»,
 * «Сила × 3» (actionCharacteristic). Для actionCharacteristic можно добавить действие в скобках
 * («Сила − 4 (для strike)») — стиль карточки атак овевью.
 */
export function formulaLabel(
  formula: Formula,
  resolveName: (code: string) => string | null,
  withActionSuffix = false,
): string {
  switch (formula.type) {
    case 'fixed':
      return `число ${formula.value}`;
    case 'characteristic': {
      const name = resolveName(formula.characteristic_code) ?? formula.characteristic_code;
      if (formula.modifier === 0) return name;
      const sign = formula.modifier > 0 ? ' + ' : ' − ';

      return `${name}${sign}${Math.abs(formula.modifier)}`;
    }
    case 'ability_level': {
      const name = resolveName(formula.ability_code) ?? formula.ability_code;

      return `уровень ${name}`;
    }
    case 'dimensional':
      return `число ${new DimensionalNumber({ base: formula.base, size: formula.size }).toString()}`;
    case 'literal':
      return `число ${new DimensionalNumber(formula.value).toString()}`;
    case 'parameter':
      return `параметр «${formula.parameter_code}» × ${formula.per_unit}`;
    case 'parameter_floor_div':
      return `⌊параметр «${formula.parameter_code}» / ${formula.divisor}⌋`;
    case 'to_scalar':
      return `значение (${formulaLabel(formula.value, resolveName)})`;
    case 'from_scalar':
      return formulaLabel(formula.value, resolveName, withActionSuffix);
    case 'item_mana':
      return 'мана предмета';
    case 'characteristic_size':
      return resolveName(formula.characteristic_code) ?? formula.characteristic_code;
    case 'characteristic_size_positive': {
      const name = resolveName(formula.characteristic_code) ?? formula.characteristic_code;

      return `max(0, размер ${name})`;
    }
    case 'characteristic_size_gap': {
      const from = resolveName(formula.characteristic_code_from) ?? formula.characteristic_code_from;
      const to = resolveName(formula.characteristic_code_to) ?? formula.characteristic_code_to;

      return `${from} − ${to}`;
    }
    case 'characteristic_floor_div': {
      const name = resolveName(formula.characteristic_code) ?? formula.characteristic_code;

      return `⌊${name} / ${formula.divisor}⌋`;
    }
    case 'actionCharacteristic': {
      const name = resolveName(formula.characteristic) ?? formula.characteristic;
      const delta = formula.modifier.reduce((sum, entry) => sum + entry.delta, 0);
      const action = withActionSuffix ? ` (для ${formula.action})` : '';
      const base = delta === 0 ? `${name}${action}` : `${name} ${delta > 0 ? '+ ' : '− '}${Math.abs(delta)}${action}`;

      return formula.multiplier ? `${base} × ${formula.multiplier}` : base;
    }
    case 'steps':
      return `${formula.count} шагов`;
    case 'current_movement_step':
      return `шаг перемещения × ${formula.multiplier}`;
    case 'size_gap_times_step': {
      const from = resolveName(formula.characteristic_code_from) ?? formula.characteristic_code_from;
      const to = resolveName(formula.characteristic_code_to) ?? formula.characteristic_code_to;

      return `(${from} − ${to}) × ${formula.gap_multiplier} + ${formula.base_steps} шагов`;
    }
    case 'change_size': {
      const sign = formula.size_delta > 0 ? '+' : '−';

      return `${formulaLabel(formula.expression, resolveName, withActionSuffix)} ${sign}${Math.abs(formula.size_delta)} размера`;
    }
    case 'state_field': {
      const code = formula.state_code ? (resolveName(formula.state_code) ?? formula.state_code) : 'строка';
      const field = formula.field.startsWith('parameters.') ? formula.field.slice('parameters.'.length) : formula.field;

      return `${code}.${field}`;
    }
    case 'target_field':
      return `цель.${formula.field.startsWith('parameters.') ? formula.field.slice('parameters.'.length) : formula.field}`;
    case 'state_total': {
      const name = resolveName(formula.state_code) ?? formula.state_code;

      return `сумма ${name}`;
    }
    case 'subtract':
      return formula.items.map((entry) => formulaLabel(entry, resolveName, withActionSuffix)).join(' − ');
    case 'multiply':
      return formula.items.map((entry) => formulaLabel(entry, resolveName, withActionSuffix)).join(' × ');
    case 'floor_div':
      return `⌊${formulaLabel(formula.dividend, resolveName, withActionSuffix)} / ${formulaLabel(formula.divisor, resolveName, withActionSuffix)}⌋`;
    case 'min':
      return `наименьшее из (${itemsLabel(formula.items, resolveName, withActionSuffix)})`;
    case 'max':
      return `наибольшее из (${itemsLabel(formula.items, resolveName, withActionSuffix)})`;
    case 'clamp': {
      const bounds = [
        formula.min ? formulaLabel(formula.min, resolveName, withActionSuffix) : null,
        formula.max ? formulaLabel(formula.max, resolveName, withActionSuffix) : null,
      ].filter((entry): entry is string => entry !== null);

      return `clamp(${formulaLabel(formula.value, resolveName, withActionSuffix)}${bounds.length ? `, ${bounds.join(', ')}` : ''})`;
    }
    case 'if':
      return `if(${conditionLabel(formula.condition, resolveName)}, ${formulaLabel(formula.then, resolveName, withActionSuffix)}, ${formulaLabel(formula.else, resolveName, withActionSuffix)})`;
    case 'add':
      if ('items' in formula) {
        return formula.items.map((entry) => formulaLabel(entry, resolveName, withActionSuffix)).join(' + ');
      }

      return formula.expressions.map((entry) => formulaLabel(entry, resolveName, withActionSuffix)).join(' + ');
  }
}

function itemsLabel(
  items: readonly Formula[],
  resolveName: (code: string) => string | null,
  withActionSuffix: boolean,
): string {
  return items.map((entry) => formulaLabel(entry, resolveName, withActionSuffix)).join(', ');
}

function conditionLabel(condition: ScalarCondition, resolveName: (code: string) => string | null): string {
  switch (condition.type) {
    case 'state_present':
      return `есть ${resolveName(condition.state_code) ?? condition.state_code}`;
    case 'is_set':
      return `задан ${condition.field}`;
    case 'is_true':
      return condition.field;
    case 'gte':
      return `${formulaLabel(condition.left, resolveName)} >= ${formulaLabel(condition.right, resolveName)}`;
  }
}
