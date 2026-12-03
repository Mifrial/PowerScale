import { describe, it, expect } from 'vitest';
import { PurchaseDiscountService } from '@/modules/Roleplay/Character/Service/PurchaseDiscountService';
import type { PurchaseDiscountGrant } from '@/modules/Roleplay/Character/Service/PurchaseDiscountService';

const service = new PurchaseDiscountService();

const grant = (overrides: Partial<PurchaseDiscountGrant> = {}): PurchaseDiscountGrant => ({
  type: 'purchase_discount',
  group_codes: ['hearing'],
  positive_only: true,
  fraction: 0.5,
  ...overrides,
});

describe('PurchaseDiscountService', () => {
  it('даёт 50% на положительную карточку своей группы', () => {
    expect(service.resolve(4, 'hearing', [grant()])).toEqual({ cost: 2, discount: 2, fraction: 0.5 });
  });

  it('округляет скидку вниз', () => {
    expect(service.resolve(5, 'hearing', [grant()])).toEqual({ cost: 3, discount: 2, fraction: 0.5 });
  });

  it('positive_only не скидывает отрицательную карточку', () => {
    expect(service.resolve(-4, 'hearing', [grant()])).toEqual({ cost: -4, discount: 0, fraction: 0 });
  });

  it('без positive_only отрицательная цена не возвращает больше', () => {
    expect(service.resolve(-4, 'hearing', [grant({ positive_only: false })])).toEqual({
      cost: -2,
      discount: -2,
      fraction: 0.5,
    });
  });

  it('чужая группа не получает скидку', () => {
    expect(service.resolve(4, 'vision', [grant()])).toEqual({ cost: 4, discount: 0, fraction: 0 });
  });

  it('два одинаковых гранта не складываются: остаётся 50%', () => {
    expect(service.resolve(4, 'hearing', [grant(), grant()])).toEqual({ cost: 2, discount: 2, fraction: 0.5 });
  });

  it('несколько грантов — берётся максимальная доля', () => {
    expect(service.resolve(10, 'hearing', [grant({ fraction: 0.25 }), grant({ fraction: 0.5 })])).toEqual({
      cost: 5,
      discount: 5,
      fraction: 0.5,
    });
  });

  it('несколько групп в одном гранте', () => {
    const common = grant({ group_codes: ['hearing', 'vision', 'appearance'], fraction: 0.5 });
    expect(service.resolve(6, 'vision', [common]).cost).toBe(3);
    expect(service.resolve(6, 'appearance', [common]).cost).toBe(3);
  });

  it('нет группы или нет цены — стоимость не меняется', () => {
    expect(service.resolve(4, null, [grant()])).toEqual({ cost: 4, discount: 0, fraction: 0 });
    expect(service.resolve(0, 'hearing', [grant()])).toEqual({ cost: 0, discount: 0, fraction: 0 });
    expect(service.resolve(4, 'hearing', [])).toEqual({ cost: 4, discount: 0, fraction: 0 });
  });
});
