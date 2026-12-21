import type { PageThemeAssignment } from '@/modules/Core/UI/Dto/Theme/PageThemeAssignment';
import type { PageThemeGroup } from '@/modules/Core/UI/Enum/Theme/PageThemeGroup';

/** Группа назначений страниц с подписью для заголовка списка. */
export interface PageThemeAssignmentGroup {
  group: PageThemeGroup;
  title: string;
  assignments: PageThemeAssignment[];
}
