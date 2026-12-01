import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';

/** Правка узла в черновике. */
export interface MapNodeEdit {
  name: string;
  shortInfo: string;
  publicInfo: string;
  gmInfo: string;
  linkedMapId: number | null;
  /** Цель для отображения до сохранения; сервер всё равно вернёт свою. */
  linkedMap?: MapLinkTarget | null;
  icon: string;
}
