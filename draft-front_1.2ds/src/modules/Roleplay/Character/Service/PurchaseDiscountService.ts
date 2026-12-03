import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';

export type PurchaseDiscountGrant = Extract<Grant, { type: 'purchase_discount' }>;

export interface PurchaseDiscountResult {
  /** Итоговая цена после скидки (до доплаты механик). */
  cost: number;
  /** Величина скидки: base − cost. */
  discount: number;
  /** Применённая доля; 0 — подходящего гранта нет. */
  fraction: number;
}

/**
 * Скидка на покупку карточек групп: берётся максимальная доля среди подходящих грантов,
 * а не сумма. Округление — вниз (Math.trunc от base × fraction).
 */
export class PurchaseDiscountService {
  resolve(base: number, groupCode: string | null | undefined, grants: PurchaseDiscountGrant[]): PurchaseDiscountResult {
    const fraction = this.matchingFraction(base, groupCode, grants);
    if (fraction <= 0) return { cost: base, discount: 0, fraction: 0 };

    const discount = Math.trunc(base * fraction);

    return { cost: base - discount, discount, fraction };
  }

  /** Максимальная доля среди грантов, подходящих по группе и знаку цены. */
  matchingFraction(base: number, groupCode: string | null | undefined, grants: PurchaseDiscountGrant[]): number {
    if (!groupCode) return 0;
    let fraction = 0;
    for (const grant of grants) {
      if (!grant.group_codes.includes(groupCode)) continue;
      if (grant.positive_only && !(base > 0)) continue;
      if (!(grant.fraction > 0) || grant.fraction > 1) continue;
      if (grant.fraction > fraction) fraction = grant.fraction;
    }

    return fraction;
  }
}
