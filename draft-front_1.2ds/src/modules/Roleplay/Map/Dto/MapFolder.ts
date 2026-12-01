import type { Folder } from '@/modules/Core/UI/Dto/Folder/Folder';
import type { FolderVisibility } from '@/modules/Core/UI/Dto/Folder/FolderVisibility';

/** Папка библиотеки карт: общий узел Core/UI с обязательной видимостью. */
export interface MapFolder extends Folder {
  visibility: FolderVisibility;
}
