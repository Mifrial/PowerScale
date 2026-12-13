import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Часть тела в шаблоне: предмет и количество. */
export interface BodyPlanItem {
  item_code: string;
  quantity: number;
}

/** Отклонение расы или вида от шаблона тела. quantity 0 убирает предмет. */
export interface BodyItemOverride {
  item_code: string;
  quantity: number;
}

/** Форма базы тела. */
export type BodyBaseShape = 'ellipse' | 'capsule';

/** Ориентация базы: фиксированный угол или вместе со взглядом. */
export type BodyBaseOrientation = 'fixed' | 'facing';

/**
 * База тела в локальных осях: `width` — поперёк взгляда, `depth` — вдоль.
 *
 * Круг — эллипс с равными осями. Капсула задаётся полной длиной tip-to-tip,
 * для неё `depth` обязан совпадать с `width`, а `length >= depth`.
 */
export interface BodyBaseSpec {
  shape: BodyBaseShape;
  width: DimensionalNumberValue;
  depth: DimensionalNumberValue;
  length?: DimensionalNumberValue | null;
  orientation: BodyBaseOrientation;
  angle?: number | null;
}

/** Гуманоидная база по умолчанию: круг диаметром один ипари. */
export const HUMANOID_BODY_BASE: BodyBaseSpec = {
  shape: 'ellipse',
  width: { base: 1, size: 0 },
  depth: { base: 1, size: 0 },
  length: null,
  orientation: 'fixed',
  angle: 0,
};

/** Шаблон тела (type='body_plan'). */
export interface BodyPlanSpec {
  items: BodyPlanItem[];
  base?: BodyBaseSpec | null;
}

/** Поля шаблона тела у вида или расы. */
export interface BodyPlanAssignment {
  body_plan_code?: string | null;
  body_item_overrides?: BodyItemOverride[];
}
