import type { PermissionAction } from '@/modules/Core/User/Interface/PermissionAction';
import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';

/**
 * Считает и собирает ключи прав по действиям категорий.
 */
export class PermissionKeyService {
  /**
   * Возвращает полный ключ права: override действия или `category.action`.
   *
   * @param category Категория реестра.
   * @param action Действие категории.
   */
  getPermissionKey(category: PermissionCategory, action: PermissionAction): string {
    return action.permissionKey ?? `${category.key}.${action.key}`;
  }

  /**
   * Собирает уникальные колонки матрицы по `action.key` в порядке первого появления.
   *
   * @param categories Категории реестра.
   */
  buildColumns(categories: PermissionCategory[]): PermissionAction[] {
    const columns = new Map<string, PermissionAction>();
    for (const category of categories) {
      for (const action of category.actions) {
        if (!columns.has(action.key)) columns.set(action.key, action);
      }
    }

    return [...columns.values()];
  }

  /**
   * Находит действие строки категории по ключу колонки.
   *
   * @param category Категория строки матрицы.
   * @param actionKey Ключ действия из колонки.
   */
  findAction(category: PermissionCategory, actionKey: string): PermissionAction | null {
    return category.actions.find((action) => action.key === actionKey) ?? null;
  }
}
