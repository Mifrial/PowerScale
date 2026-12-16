import type { RouteRecordRaw } from 'vue-router';
import { routes as dashboardRoutes } from '@/modules/Roleplay/Home/routes';
import { routes as notFoundRoutes } from '@/modules/Core/UI/routes';
import { routes as chatRoutes } from '@/modules/Messages/Chat/routes';
import { routes as notesRoutes } from '@/modules/Messages/Notes/routes';
import {
  routes as notificationRoutes,
  adminChildren as notificationAdminChildren,
} from '@/modules/Messages/Notifications/routes';
import { routes as userRoutes, adminChildren as userAdminChildren } from '@/modules/Core/User/routes';
import { adminChildren as loggerAdminChildren } from '@/modules/Core/Logger/routes';
import { adminChildren as fileAdminChildren } from '@/modules/Core/File/routes';
import { roleplayRoutes, roleplayAdminChildren } from '@/modules/Roleplay/routes';
import { cardsRoutes, cardsAdminChildren } from '@/modules/Cards/routes';

const adminRoutes: RouteRecordRaw = {
  path: 'admin',
  meta: { crumb: () => [{ title: 'Администрирование', to: '/admin' }] },
  children: [
    ...userAdminChildren,
    ...loggerAdminChildren,
    ...fileAdminChildren,
    ...roleplayAdminChildren,
    ...cardsAdminChildren,
    ...notificationAdminChildren,
  ],
};

export const moduleChildren: RouteRecordRaw[] = [
  ...dashboardRoutes,
  ...chatRoutes,
  ...notesRoutes,
  ...notificationRoutes,
  ...userRoutes,
  ...roleplayRoutes,
  ...cardsRoutes,
  adminRoutes,
  ...notFoundRoutes,
];

function assertUniqueRoutes(records: RouteRecordRaw[], level: string): void {
  const paths = new Set<string>();
  const names = new Set<string>();
  for (const record of records) {
    if (record.name) {
      const name = String(record.name);
      if (names.has(name)) console.warn(`[router] duplicate name "${name}" at ${level}`);
      names.add(name);
    }
    if (paths.has(record.path)) console.warn(`[router] duplicate path "${record.path}" at ${level}`);
    paths.add(record.path);
    if (record.children) assertUniqueRoutes(record.children, `${level}/${record.path}`);
  }
}

if (import.meta.env.DEV) {
  assertUniqueRoutes(moduleChildren, '/');
}
