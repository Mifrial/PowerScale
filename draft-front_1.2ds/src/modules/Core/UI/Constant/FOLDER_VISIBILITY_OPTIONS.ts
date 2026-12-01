import type { FolderVisibility } from '@/modules/Core/UI/Dto/Folder/FolderVisibility';

/** Подписи видимости папки. */
export const FOLDER_VISIBILITY_OPTIONS: { value: FolderVisibility; title: string }[] = [
  { value: 'public', title: 'Публичная' },
  { value: 'private', title: 'Приватная' },
];
