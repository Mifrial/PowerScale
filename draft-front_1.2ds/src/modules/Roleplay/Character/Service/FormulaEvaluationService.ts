import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import type { ScalarCondition, ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { FormulaContext, StateRowView } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/Constant/CHARACTERISTIC_BASE_RANGE';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';

/**
 * Оценка формул правил по значениям персонажа. Используется для производных величин
 * (урон/пробитие/точность атак), а не для пересчёта самой версии: версия хранит итоги.
 *
 * Значения характеристик — размерные числа. Модификатор формулы — в пунктах шкалы базы:
 * шаг размера = (max − min + 1) пунктов, поэтому «Сила − 3» (Сила 5 средних) даёт 5↓
 * (маленькие), а не 2.
 */
export class FormulaEvaluationService {
  evaluateScalar(formula: ScalarFormula, context: FormulaContext): number {
    switch (formula.type) {
      case 'fixed':
        return formula.value;
      case 'parameter':
        return this.parameterValue(context, formula.parameter_code) * formula.per_unit;
      case 'parameter_floor_div': {
        if (formula.divisor === 0) throw new Error('Делитель parameter_floor_div равен 0');

        return Math.floor(this.parameterValue(context, formula.parameter_code) / formula.divisor);
      }
      case 'ability_level': {
        const level = context.abilityLevels.get(formula.ability_code) ?? 0;

        return level * (formula.multiplier ?? 1) + (formula.offset ?? 0);
      }
      case 'to_scalar':
        return this.evaluateDimensionalValue(this.evaluateDimensional(formula.value, context));
      case 'characteristic_size':
        // Нет характеристики — размер 0: лимит ОД считается и без неё. Это не подмена неизвестного узла.
        return context.characteristicValues.get(formula.characteristic_code)?.size ?? 0;
      case 'characteristic_size_positive':
        return Math.max(0, context.characteristicValues.get(formula.characteristic_code)?.size ?? 0);
      case 'characteristic_size_gap': {
        const from = context.characteristicValues.get(formula.characteristic_code_from);
        const to = context.characteristicValues.get(formula.characteristic_code_to);
        if (!from || !to) return 0;
        const delta = CharacteristicNumber.from(from).modifyDiffTo(new DimensionalNumber(to));

        return Math.trunc(delta / 3) || 0;
      }
      case 'characteristic_floor_div': {
        const value = context.characteristicValues.get(formula.characteristic_code);
        if (!value) throw new Error(`Нет характеристики «${formula.characteristic_code}»`);
        if (formula.divisor <= 0) throw new Error('Делитель characteristic_floor_div не положительный');

        return Math.floor(new DimensionalNumber(value).toNumber() / formula.divisor);
      }
      case 'state_field':
        return this.fieldValue(this.stateField(context, formula.field, formula.state_code ?? null), 'state_field');
      case 'target_field':
        return this.fieldValue(this.targetField(context, formula.field), 'target_field');
      case 'state_total':
        return context.stateTotals?.get(formula.state_code) ?? 0;
      case 'item_mana':
        return Math.max(0, Math.floor(context.itemMana ?? 0));
      case 'add':
        return formula.items.reduce((sum, item) => sum + this.evaluateScalar(item, context), 0);
      case 'subtract': {
        const [first, ...rest] = formula.items;
        if (first === undefined) throw new Error('subtract без элементов');

        return rest.reduce(
          (total, item) => total - this.evaluateScalar(item, context),
          this.evaluateScalar(first, context),
        );
      }
      case 'multiply':
        return formula.items.reduce((total, item) => total * this.evaluateScalar(item, context), 1);
      case 'min':
        return Math.min(...formula.items.map((item) => this.evaluateScalar(item, context)));
      case 'max':
        return Math.max(...formula.items.map((item) => this.evaluateScalar(item, context)));
      case 'floor_div': {
        const divisor = this.evaluateScalar(formula.divisor, context);
        if (divisor === 0) throw new Error('floor_div: делитель равен нулю');

        return Math.floor(this.evaluateScalar(formula.dividend, context) / divisor);
      }
      case 'clamp': {
        const value = this.evaluateScalar(formula.value, context);
        const min = formula.min === undefined ? null : this.evaluateScalar(formula.min, context);
        const max = formula.max === undefined ? null : this.evaluateScalar(formula.max, context);
        if (min !== null && max !== null && min > max) throw new Error('clamp: нижняя граница больше верхней');

        return Math.min(max ?? Number.POSITIVE_INFINITY, Math.max(min ?? Number.NEGATIVE_INFINITY, value));
      }
      case 'if':
        return this.test(formula.condition, context)
          ? this.evaluateScalar(formula.then, context)
          : this.evaluateScalar(formula.else, context);
    }
  }

  /** Поле строки состояния. */
  private stateField(context: FormulaContext, field: string, stateCode: string | null): unknown {
    if (stateCode === null) {
      if (!context.stateRow) throw new Error('state_field без state_code вне контекста строки состояния');

      return this.rowField(context.stateRow, field);
    }

    const rows = context.stateRows?.get(stateCode) ?? [];
    if (rows.length > 1) {
      throw new Error(`state_field не адресует independent-состояние «${stateCode}»`);
    }

    return this.rowField(rows[0] ?? null, field);
  }

  /** Поле цели state_modify. */
  private targetField(context: FormulaContext, field: string): unknown {
    if (!context.targetState) throw new Error('target_field вне контекста state_modify');

    return this.rowField(context.targetState, field);
  }

  /** Поле строки или null/0, если строки нет. */
  private rowField(row: StateRowView | null, field: string): unknown {
    if (field === 'value') {
      if (!row) return 0;
      if (row.dimensionalValue) return new DimensionalNumber(row.dimensionalValue).toNumber();

      return row.value ?? 0;
    }

    const prefix = 'parameters.';
    if (field.startsWith(prefix) && field.length > prefix.length) {
      return row?.parameters?.[field.slice(prefix.length)] ?? null;
    }

    throw new Error(`state_field: поле «${field}» недопустимо`);
  }

  /** Целое значение поля. */
  private fieldValue(value: unknown, label: string): number {
    if (typeof value === 'number') return value;
    if (typeof value === 'boolean') throw new Error(`${label}: bool читается через is_true`);
    if (value && typeof value === 'object' && 'base' in value && 'size' in value) {
      return new DimensionalNumber(value as DimensionalNumberValue).toNumber();
    }

    throw new Error(`${label}: значение не скалярно`);
  }

  /** Проверяет условие ветвления. */
  private test(condition: ScalarCondition, context: FormulaContext): boolean {
    switch (condition.type) {
      case 'state_present':
        return this.statePresent(context, condition.state_code);
      case 'gte':
        return this.evaluateScalar(condition.left, context) >= this.evaluateScalar(condition.right, context);
      case 'is_set': {
        const value = this.parameterField(context, condition.field);

        return value !== null && value !== undefined;
      }
      case 'is_true': {
        const value = this.parameterField(context, condition.field);
        if (value === null || value === undefined) return false;
        if (typeof value !== 'boolean') throw new Error(`is_true: поле «${condition.field}» не bool`);

        return value;
      }
    }
  }

  /** Параметр для условий is_set/is_true. */
  private parameterField(context: FormulaContext, field: string): unknown {
    const prefix = 'parameters.';
    if (!field.startsWith(prefix) || field.length === prefix.length) {
      throw new Error(`Условие: поле «${field}» не parameters.<code>`);
    }

    const code = field.slice(prefix.length);
    if (context.stateRow) return context.stateRow.parameters?.[code] ?? null;
    if (!context.parameterValues) throw new Error('is_set вне контекста параметров');
    const value = context.parameterValues(code);

    return value === undefined ? null : value;
  }

  /** Есть stored/runtime-строка кода. */
  private statePresent(context: FormulaContext, stateCode: string): boolean {
    return (context.stateRows?.get(stateCode) ?? []).some((row) => !row.derived);
  }

  evaluateDimensional(formula: DimensionalFormula, context: FormulaContext): DimensionalNumberValue {
    switch (formula.type) {
      case 'fixed':
        return { base: formula.value, size: 0 };
      case 'dimensional':
        return { base: formula.base, size: formula.size };
      case 'literal':
        return formula.value;
      case 'from_scalar':
        return { base: this.evaluateScalar(formula.value, context), size: 0 };
      case 'characteristic': {
        const value = context.characteristicValues.get(formula.characteristic_code);
        if (!value) throw new Error(`Нет характеристики «${formula.characteristic_code}»`);

        return new DimensionalNumber(value).modify(formula.modifier, CHARACTERISTIC_BASE_RANGE).value;
      }
      case 'max':
      case 'min': {
        const [head, ...tail] = formula.items;
        if (!head) throw new Error(`${formula.type}: нужен непустой список items`);
        let best = this.evaluateDimensional(head, context);
        for (const item of tail) {
          const value = this.evaluateDimensional(item, context);
          const order = new DimensionalNumber(value).compare(new DimensionalNumber(best));
          if (formula.type === 'max' ? order > 0 : order < 0) best = value;
        }

        return best;
      }
      case 'actionCharacteristic': {
        const base =
          context.actionCharacteristicValue?.(formula.action, formula.characteristic) ??
          context.characteristicValues.get(formula.characteristic);
        if (!base) throw new Error(`Нет характеристики «${formula.characteristic}» для ${formula.action}`);
        const totalDelta = formula.modifier.reduce((sum, entry) => sum + entry.delta, 0);
        const modified = new DimensionalNumber(base).modify(totalDelta, CHARACTERISTIC_BASE_RANGE).value;
        if (!formula.multiplier) return modified;

        return { base: modified.base * formula.multiplier, size: modified.size };
      }
      default:
        throw new Error(`Неизвестный узел формулы «${formula.type}»`);
    }
  }

  /** Скалярная формула. Размерная формула сюда не приводится. */
  evaluate(formula: ScalarFormula, context: FormulaContext): number {
    return this.evaluateScalar(formula, context);
  }

  /** Узел читает значения характеристик. Пустой контекст проверки для него — ошибка вызывающего. */
  readsCharacteristics(formula: ScalarFormula): boolean {
    switch (formula.type) {
      case 'characteristic_size':
      case 'characteristic_size_positive':
      case 'characteristic_size_gap':
      case 'characteristic_floor_div':
      case 'to_scalar':
        return true;
      case 'add':
      case 'subtract':
      case 'multiply':
      case 'min':
      case 'max':
        return formula.items.some((item) => this.readsCharacteristics(item));
      case 'floor_div':
        return this.readsCharacteristics(formula.dividend) || this.readsCharacteristics(formula.divisor);
      case 'clamp':
        return (
          this.readsCharacteristics(formula.value) ||
          (formula.min !== undefined && this.readsCharacteristics(formula.min)) ||
          (formula.max !== undefined && this.readsCharacteristics(formula.max))
        );
      case 'if':
        return (
          this.conditionReadsCharacteristics(formula.condition) ||
          this.readsCharacteristics(formula.then) ||
          this.readsCharacteristics(formula.else)
        );
      default:
        return false;
    }
  }

  private conditionReadsCharacteristics(condition: ScalarCondition): boolean {
    return (
      condition.type === 'gte' &&
      (this.readsCharacteristics(condition.left) || this.readsCharacteristics(condition.right))
    );
  }

  evaluateDimensionalValue(value: DimensionalNumberValue): number {
    return new DimensionalNumber(value).toNumber();
  }

  private parameterValue(context: FormulaContext, code: string): number {
    const value = context.parameterValues?.(code);
    if (value === undefined) throw new Error(`Нет параметра «${code}»`);

    return value;
  }
}
