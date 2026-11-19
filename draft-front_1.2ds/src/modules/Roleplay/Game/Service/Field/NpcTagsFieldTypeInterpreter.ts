import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { MaybeFilterValue } from '@/modules/Core/UI/Dto/Filter/MaybeFilterValue';
import type { IFieldTypeInterpreter } from '@/modules/Core/UI/Interface/Field/IFieldTypeInterpreter';
import { BaseFieldTypeInterpreter } from '@/modules/Core/UI/Service/Field/BaseFieldTypeInterpreter';

/** Фильтр по тегам НПС: значение — массив кодов, подписи чипа берутся из options поля. */
export class NpcTagsFieldTypeInterpreter implements IFieldTypeInterpreter {
  private readonly fallback = new BaseFieldTypeInterpreter();

  isActive(_field: FilterField, value: MaybeFilterValue): boolean {
    return this.codesOf(value).length > 0;
  }

  predicate(_field: FilterField, value: MaybeFilterValue): (rowValue: unknown) => boolean {
    const codes = this.codesOf(value);
    if (codes.length === 0) return () => false;

    return (rowValue) => codes.includes(String(rowValue ?? ''));
  }

  compare(field: FilterField, a: unknown, b: unknown): number {
    return this.fallback.compare(field, a, b);
  }

  format(field: FilterField, value: MaybeFilterValue): string {
    const codes = this.codesOf(value);
    if (codes.length === 0) return field.label;

    const labels = codes.map((code) => this.labelOf(field, code));

    return `${field.label}: ${labels.join(', ')}`;
  }

  private codesOf(value: MaybeFilterValue): string[] {
    if (!Array.isArray(value)) return [];

    return value.filter((code): code is string => typeof code === 'string' && code !== '');
  }

  private labelOf(field: FilterField, code: string): string {
    return field.options?.find((option) => option.value === code)?.label ?? code;
  }
}
