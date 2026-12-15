import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ActionComponent } from '@/modules/Roleplay/Rule/Dto/Ability/ActionComponent';
import type { ActionCostAmount } from '@/modules/Roleplay/Rule/Dto/Ability/ActionCostAmount';
import type { ActionOperation } from '@/modules/Roleplay/Rule/Dto/Ability/ActionOperation';
import type { MovementOperation } from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';
import type { ProcessSpec } from '@/modules/Roleplay/Rule/Dto/Ability/ProcessSpec';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementCatalogInput } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCatalogInput';
import type { SceneMovementCatalogResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCatalogResult';
import { characterOverviewService } from '@/modules/Roleplay/Character/init';
import { movementDistanceExpressionService } from '@/modules/Roleplay/Rule/init';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';
import {
  asActionAbilitySpec,
  asProcessAbilitySpec,
  isAutomaticAbility,
  turnResourceCode,
} from '@/modules/Roleplay/Game/Utils/combatActions';

/**
 * Собирает возможности движения из ревизии, а не из кодов карточек.
 *
 * Источники — действия с операцией `movement`/`turn` и шаги процессов.
 * Вертикальные компоненты и карточки без таких операций не попадают в
 * каталог; требования `current_speed` не отбрасывают карточку, а помечают
 * её как доступную только после разгона.
 */
export class GameSceneMovementCatalogService {
  collect(input: SceneMovementCatalogInput): SceneMovementCatalogResult {
    const resourceCode = input.resourceCode || turnResourceCode(input.rules);
    const overview = input.actorVersion ? characterOverviewService.build(input.actorVersion, input.rules) : null;
    const owned = new Set(overview?.abilities.map((ability) => ability.ruleCode) ?? []);
    const capabilities: SceneMovementCapability[] = [];

    for (const rule of input.rules) {
      const action = asActionAbilitySpec(rule);
      const process = asProcessAbilitySpec(rule);
      if (action) {
        if (!isAutomaticAbility(action) && !owned.has(rule.code)) continue;
        const requirement = this.requirementOf(action.requirements ?? []);
        const capability = this.fromOperations({
          key: rule.code,
          ruleCode: rule.code,
          name: rule.name,
          kind: 'action',
          operations: action.operations ?? [],
          odCost: this.actionCost(action.action_components, resourceCode),
          requirement,
          input,
          speed: input.currentSpeed,
        });
        if (capability !== null) capabilities.push(capability);
      } else if (process) {
        if (!isAutomaticAbility({ zones: rule.spec && 'zones' in rule.spec ? rule.spec.zones : {} })) {
          if (!owned.has(rule.code)) continue;
        }
        const requirement = this.requirementOf(
          rule.spec && typeof rule.spec === 'object' && 'requirements' in rule.spec ? rule.spec.requirements : [],
        );
        for (const capability of this.fromProcess(rule, process, resourceCode, requirement, input)) {
          capabilities.push(capability);
        }
      }
    }

    capabilities.sort((left, right) => {
      if (left.turnDegrees !== null || right.turnDegrees !== null) {
        return Number(left.turnDegrees === null) - Number(right.turnDegrees === null);
      }

      return this.maxUnits(right) - this.maxUnits(left);
    });

    return { capabilities, resourceCode };
  }

  /** Действия и повороты шагов процесса. */
  private fromProcess(
    rule: Rule,
    process: ProcessSpec,
    resourceCode: string,
    requirement: Requirement[],
    input: SceneMovementCatalogInput,
  ): SceneMovementCapability[] {
    const capabilities: SceneMovementCapability[] = [];
    const startCode = process.start_step_code || process.steps[0]?.code || '';
    for (const step of process.steps) {
      const capability = this.fromOperations({
        key: `${rule.code}:${step.code}`,
        ruleCode: rule.code,
        name: step.name,
        kind: 'process-step',
        processRuleCode: rule.code,
        processStepCode: step.code,
        processStart: step.code === startCode,
        processRepeatable: this.repeatable(process.transition, step.code),
        operations: step.operations ?? [],
        odCost: this.stepCost(step.costs, resourceCode),
        requirement,
        input,
        speed: input.currentSpeed,
      });
      if (capability !== null) capabilities.push(capability);
    }

    return capabilities;
  }

  /** Шаг можно выполнить повторно в открытом процессе. */
  private repeatable(transition: ProcessSpec['transition'], stepCode: string): boolean {
    if (transition.mode !== 'custom') return false;

    return transition.edges.some((edge) => edge.from === stepCode && edge.to === stepCode);
  }

  /** Одна возможность из операций карточки или шага. */
  private fromOperations(input: {
    key: string;
    ruleCode: string;
    name: string;
    kind: 'action' | 'process-step';
    processRuleCode?: string;
    processStepCode?: string;
    processStart?: boolean;
    processRepeatable?: boolean;
    operations: ActionOperation[];
    odCost: number;
    requirement: Requirement[];
    speed: CurrentSpeed;
    input: SceneMovementCatalogInput;
  }): SceneMovementCapability | null {
    const found = input.operations.filter((operation) => operation.type === 'movement' || operation.type === 'turn');
    // Сервер принимает ровно одну движущую операцию: смешанную карточку не планируем.
    if (found.length !== 1) return null;

    const operation = found[0];
    if (operation.type === 'turn') {
      return {
        key: input.key,
        ruleCode: input.ruleCode,
        name: input.name,
        kind: input.kind,
        processRuleCode: input.processRuleCode,
        processStepCode: input.processStepCode,
        processStart: input.processStart,
        processRepeatable: input.processRepeatable,
        odCost: input.odCost,
        directions: [],
        minDistance: { base: 0, size: 0 },
        maxDistance: { base: 0, size: 0 },
        maxStep: this.stepFallback(input.input),
        freeTurnDegrees: 0,
        clearanceShift: 0,
        turnDegrees: operation.maxDegrees,
        requiresPreviousSpeed: this.requiresSpeed(input.requirement),
        disabled: !this.requirementsSatisfied(input.requirement, input.speed),
      };
    }

    const movement = this.movement(operation, input.input);
    if (movement === null) return null;

    return {
      key: input.key,
      ruleCode: input.ruleCode,
      name: input.name,
      kind: input.kind,
      processRuleCode: input.processRuleCode,
      processStepCode: input.processStepCode,
      processStart: input.processStart,
      processRepeatable: input.processRepeatable,
      odCost: input.odCost,
      directions: movement.directions,
      minDistance: movement.min,
      maxDistance: movement.max,
      maxStep: movement.step,
      freeTurnDegrees: operation.freeTurn?.free === true ? operation.freeTurn.maxDegrees : 0,
      clearanceShift: operation.clearanceShift ?? 0,
      turnDegrees: null,
      requiresPreviousSpeed: this.requiresSpeed(input.requirement),
      disabled: !this.requirementsSatisfied(input.requirement, input.speed),
    };
  }

  /** Горизонтальная вилка движения; вертикаль и пустая вилка отбрасываются. */
  private movement(
    operation: MovementOperation,
    input: SceneMovementCatalogInput,
  ): {
    directions: MovementOperation['allowedDirections']['horizontal'];
    min: DimensionalNumberValue;
    max: DimensionalNumberValue;
    step: DimensionalNumberValue;
  } | null {
    if (operation.allowedDirections.vertical.length > 0 || operation.distance.vertical !== undefined) return null;
    const distance = operation.distance.horizontal;
    if (distance === undefined) return null;
    const directions = operation.allowedDirections.horizontal;
    if (directions.length === 0) return null;

    const context = {
      currentMovementStep: input.movementStep,
      characteristicValues: input.characteristics,
      height: input.height,
    };
    const min = movementDistanceExpressionService.evaluate(distance.min, context);
    const max = movementDistanceExpressionService.evaluate(distance.max, context);
    if (max.base * 2 ** max.size <= 0) return null;
    const step =
      operation.stepHeight === undefined
        ? this.stepFallback(input)
        : movementDistanceExpressionService.evaluate(operation.stepHeight, context);

    return { directions, min, max, step };
  }

  /** Предел шага без объявленного `stepHeight`: старая полоса `H/4`. */
  private stepFallback(input: SceneMovementCatalogInput): DimensionalNumberValue {
    return { base: input.height.base, size: input.height.size - 2 };
  }

  /** Стоимость действия в ОД. */
  private actionCost(components: ActionComponent[] | undefined, resourceCode: string): number {
    if (!resourceCode || components === undefined) return 0;

    let total = 0;
    for (const component of components) {
      if (component.type !== 'resource' || component.resource_code !== resourceCode) continue;
      total += this.amount(component.amount);
    }

    return total;
  }

  /** Стоимость шага процесса в ОД. */
  private stepCost(
    costs: { resource_code: string; amount: ActionCostAmount }[] | undefined,
    resourceCode: string,
  ): number {
    if (!resourceCode || costs === undefined) return 0;

    let total = 0;
    for (const cost of costs) {
      if (cost.resource_code === resourceCode) total += this.amount(cost.amount);
    }

    return total;
  }

  /** Плоская часть стоимости; выбранные и ходовые траты движению не нужны. */
  private amount(value: ActionCostAmount): number {
    if (typeof value === 'number') return value;
    if (typeof value === 'object' && value !== null && 'base' in value) return value.base;

    return 0;
  }

  /** Требования карточки плоским списком. */
  private requirementOf(entries: { level: number; requirements: Requirement[] }[]): Requirement[] {
    return entries.flatMap((entry) => entry.requirements);
  }

  /** Есть ли среди требований проверка скорости. */
  private requiresSpeed(requirements: Requirement[]): boolean {
    return requirements.some((requirement) => {
      if (requirement.type === 'current_speed') return true;
      if (requirement.type === 'and' || requirement.type === 'or') return this.requiresSpeed(requirement.children);

      return false;
    });
  }

  /** Требования выполнены; проверяется только скорость, как в каталоге действий. */
  private requirementsSatisfied(requirements: Requirement[], currentSpeed: CurrentSpeed): boolean {
    return requirements.every((requirement) => {
      if (requirement.type === 'current_speed') {
        const component = currentSpeed[requirement.axis];

        return (
          component.direction === requirement.direction &&
          component.stepsPerActionPoint >= requirement.min_steps_per_action_point
        );
      }
      if (requirement.type === 'and') return this.requirementsSatisfied(requirement.children, currentSpeed);
      if (requirement.type === 'or') {
        return requirement.children.some((child) => this.requirementsSatisfied([child], currentSpeed));
      }

      return true;
    });
  }

  /** Максимум в ипари для сортировки. */
  private maxUnits(capability: SceneMovementCapability): number {
    return capability.maxDistance.base * 2 ** capability.maxDistance.size;
  }

  /**
   * Цена смены уровня для поиска маршрута, единицы сцены.
   *
   * Маршрут ищется по длине, а ОД тратятся действиями: подъём на стол — это
   * отдельное осторожное действие, а не бесплатный крюк. Курс простой — одно
   * ОД ходьбы стоит одну ипари пути. Берём самую дешёвую стартуемую карточку,
   * которая правда может сделать перепад с места: у бега минимум — целая
   * ипари, короткий подъём им не пройти. Без такой карточки переход запрещён.
   */
  levelCost(capabilities: readonly SceneMovementCapability[], resolution: number): (delta: number) => number {
    const units = new SceneUnits();
    const base = Math.max(1, resolution);
    const cards = capabilities.filter(
      (capability) =>
        capability.turnDegrees === null &&
        !capability.disabled &&
        capability.processStart !== false &&
        units.fromIpari(capability.minDistance, base) <= 0,
    );

    return (delta: number): number => {
      const rise = Math.abs(delta);
      let best = Number.POSITIVE_INFINITY;
      for (const card of cards) {
        if (units.fromIpari(card.maxStep, base) < rise) continue;
        best = Math.min(best, Math.max(0, card.odCost) * base);
      }

      return best;
    };
  }
}
