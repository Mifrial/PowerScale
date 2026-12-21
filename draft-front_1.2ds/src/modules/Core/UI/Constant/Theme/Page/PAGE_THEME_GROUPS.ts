import type { PageThemeGroup } from '@/modules/Core/UI/Enum/Theme/PageThemeGroup';

/** Порядок отображения и подписи групп страниц в списках назначений. */
export const PAGE_THEME_GROUPS: readonly { group: PageThemeGroup; title: string }[] = [
  { group: 'home', title: 'Главная' },
  { group: 'auth', title: 'Вход и регистрация' },
  { group: 'games', title: 'Игры' },
  { group: 'characters', title: 'Персонажи' },
  { group: 'bestiary', title: 'Бестиарий' },
  { group: 'lore', title: 'Кодекс' },
  { group: 'maps', title: 'Карты мира' },
  { group: 'scenes', title: 'Локации' },
  { group: 'standees', title: 'Модельки' },
  { group: 'rules', title: 'Правила' },
  { group: 'spaces', title: 'Пространства правил' },
  { group: 'cards', title: 'Карты' },
  { group: 'messages', title: 'Сообщения' },
  { group: 'users', title: 'Пользователи' },
  { group: 'admin', title: 'Администрирование' },
  { group: 'system', title: 'Служебные страницы' },
  { group: 'other', title: 'Прочее' },
  { group: 'unknown', title: 'Страницы вне реестра' },
];
