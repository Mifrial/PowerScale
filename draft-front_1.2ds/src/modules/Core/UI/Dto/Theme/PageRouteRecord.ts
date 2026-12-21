/**
 * Минимальная форма записи маршрута для реестра страниц: структурно совместима
 * с RouteRecordNormalized, но не требует vue-router.
 */
export interface PageRouteRecord {
  name?: string | symbol | null;
  path: string;
  meta?: { title?: unknown };
  redirect?: unknown;
}
