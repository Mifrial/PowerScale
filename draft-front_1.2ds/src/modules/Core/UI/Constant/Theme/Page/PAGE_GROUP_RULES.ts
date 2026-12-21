import type { PageThemeGroup } from '@/modules/Core/UI/Enum/Theme/PageThemeGroup';

/**
 * Упорядоченные префикс-правила группировки по полному пути: первое совпадение
 * выигрывает, поэтому частный admin-префикс стоит раньше общего `/admin`.
 */
export const PAGE_GROUP_RULES: readonly { prefix: string; group: PageThemeGroup }[] = [
  { prefix: '/admin/card-rulesets', group: 'cards' },
  { prefix: '/admin/card-guide', group: 'cards' },
  { prefix: '/admin/notification-templates', group: 'messages' },
  { prefix: '/admin/groups', group: 'users' },
  { prefix: '/admin/keywords', group: 'rules' },
  { prefix: '/admin/mechanics', group: 'rules' },
  { prefix: '/admin/standees', group: 'standees' },
  { prefix: '/admin', group: 'admin' },
  { prefix: '/cards', group: 'cards' },
  { prefix: '/games', group: 'games' },
  { prefix: '/characters', group: 'characters' },
  { prefix: '/bestiary', group: 'bestiary' },
  { prefix: '/lore', group: 'lore' },
  { prefix: '/maps', group: 'maps' },
  { prefix: '/scenes-fx-lab', group: 'scenes' },
  { prefix: '/scenes', group: 'scenes' },
  { prefix: '/standees', group: 'standees' },
  { prefix: '/spaces', group: 'spaces' },
  { prefix: '/space', group: 'spaces' },
  { prefix: '/messenger', group: 'messages' },
  { prefix: '/notes', group: 'messages' },
  { prefix: '/notifications', group: 'messages' },
  { prefix: '/users', group: 'users' },
  { prefix: '/login', group: 'auth' },
  { prefix: '/register', group: 'auth' },
  { prefix: '/forgot-password', group: 'auth' },
  { prefix: '/reset-password', group: 'auth' },
  { prefix: '/404', group: 'system' },
  { prefix: '/', group: 'home' },
];
