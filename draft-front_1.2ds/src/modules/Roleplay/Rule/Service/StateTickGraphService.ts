import type { ScalarCondition, ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/**
 * Общий граф тиков состояний: один топологический порядок для публикации и
 * рантайма. Рёбра дают целевые коды state_add, state_remove, state_raise и
 * state_check, а также чужие коды формул тиков; damage_over_time пишет HP
 * и в state-граф не входит. Тики по кодам выбора входят в тот же граф.
 */
export class StateTickGraphService {
  /**
   * Топологический порядок состояний. Коды без тиков, на которые ссылаются
   * другие, входят в порядок как узлы без работы.
   */
  order(specs: Record<string, StateSpec>): string[] {
    const edges = this.edges(specs);
    const nodes = Object.keys(edges).sort();
    const indegree = new Map<string, number>(nodes.map((code) => [code, 0]));

    for (const targets of Object.values(edges)) {
      for (const target of targets) {
        indegree.set(target, (indegree.get(target) ?? 0) + 1);
      }
    }

    const ready = nodes.filter((code) => indegree.get(code) === 0);
    const order: string[] = [];
    while (ready.length > 0) {
      ready.sort();
      const code = ready.shift() as string;
      order.push(code);
      for (const target of edges[code] ?? []) {
        const next = (indegree.get(target) ?? 0) - 1;
        indegree.set(target, next);
        if (next === 0) ready.push(target);
      }
    }

    if (order.length !== indegree.size) {
      throw new Error('State tick graph contains a cycle');
    }

    return order;
  }

  /** Рёбра графа: источник → цели тиков и чужие коды формул. */
  edges(specs: Record<string, StateSpec>): Record<string, string[]> {
    const edges: Record<string, string[]> = {};
    for (const code of Object.keys(specs)) edges[code] = [];

    for (const [code, spec] of Object.entries(specs)) {
      for (const tick of this.ticksOf(spec)) {
        if (
          tick.type === 'state_add' ||
          tick.type === 'state_remove' ||
          tick.type === 'state_raise' ||
          tick.type === 'state_check'
        ) {
          this.addEdge(edges, code, tick.target_state_code);
        }

        const formula =
          tick.type === 'state_add' || tick.type === 'state_remove' || tick.type === 'state_value_step'
            ? tick.amount
            : null;
        if (formula) {
          for (const reference of this.formulaCodes(formula)) {
            if (reference !== code) this.addEdge(edges, reference, code);
          }
        }
      }
    }

    return edges;
  }

  /** Все тики состояния: базовые и по кодам выбора. */
  private ticksOf(spec: StateSpec): NonNullable<StateSpec['ticks']> {
    const ticks = [...(spec.ticks ?? [])];
    for (const rows of Object.values(spec.ticks_by_code ?? {})) {
      ticks.push(...rows);
    }

    return ticks;
  }

  /** Добавляет ребро «раньше → позже». */
  private addEdge(edges: Record<string, string[]>, before: string, after: string): void {
    if (!edges[before]) edges[before] = [];
    if (!edges[after]) edges[after] = [];
    if (!edges[before].includes(after)) edges[before].push(after);
  }

  /** Коды состояний, которые читает скалярная формула. */
  private formulaCodes(formula: ScalarFormula): string[] {
    switch (formula.type) {
      case 'state_field':
        return formula.state_code ? [formula.state_code] : [];
      case 'state_total':
        return [formula.state_code];
      case 'add':
      case 'subtract':
      case 'multiply':
      case 'min':
      case 'max':
        return formula.items.flatMap((item) => this.formulaCodes(item));
      case 'floor_div':
        return [...this.formulaCodes(formula.dividend), ...this.formulaCodes(formula.divisor)];
      case 'clamp':
        return [
          ...this.formulaCodes(formula.value),
          ...(formula.min ? this.formulaCodes(formula.min) : []),
          ...(formula.max ? this.formulaCodes(formula.max) : []),
        ];
      case 'if':
        return [
          ...this.conditionCodes(formula.condition),
          ...this.formulaCodes(formula.then),
          ...this.formulaCodes(formula.else),
        ];
      default:
        return [];
    }
  }

  private conditionCodes(condition: ScalarCondition): string[] {
    if (condition.type === 'state_present') return [condition.state_code];
    if (condition.type === 'gte') {
      return [...this.formulaCodes(condition.left), ...this.formulaCodes(condition.right)];
    }

    return [];
  }
}
