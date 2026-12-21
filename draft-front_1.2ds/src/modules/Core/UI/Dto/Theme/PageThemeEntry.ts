import type { PageThemeGroup } from '@/modules/Core/UI/Enum/Theme/PageThemeGroup';

/** Именованная страница реестра: устойчивый ключ route.name, подпись, группа и путь. */
export interface PageThemeEntry {
  key: string;
  title: string;
  group: PageThemeGroup;
  path: string;
}
