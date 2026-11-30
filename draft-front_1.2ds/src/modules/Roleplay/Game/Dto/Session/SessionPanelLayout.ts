import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

/** Размещение панели: ширина в пикселях и признак «занимает остаток». */
export interface SessionPanelLayout {
  id: SessionPanelId;
  visible: boolean;
  width: number;
  /** Последняя видимая панель растягивается на свободное место. */
  grow: boolean;
}
