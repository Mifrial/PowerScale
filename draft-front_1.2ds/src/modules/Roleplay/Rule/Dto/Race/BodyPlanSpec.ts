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

/** Шаблон тела (type='body_plan'). */
export interface BodyPlanSpec {
  items: BodyPlanItem[];
}

/** Поля шаблона тела у вида или расы. */
export interface BodyPlanAssignment {
  body_plan_code?: string | null;
  body_item_overrides?: BodyItemOverride[];
}
