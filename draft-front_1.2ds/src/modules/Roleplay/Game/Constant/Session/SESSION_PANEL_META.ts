import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

/** Заголовок, иконка, стартовая ширина и видимость панелей игровой оболочки. */
export const SESSION_PANEL_META: Record<
  SessionPanelId,
  { title: string; icon: string; width: number; visible: boolean }
> = {
  initiative: { title: 'Инициатива', icon: 'mdi-account-group-outline', width: 340, visible: false },
  map: { title: 'Карта', icon: 'mdi-map-outline', width: 560, visible: false },
  chat: { title: 'Чат', icon: 'mdi-forum-outline', width: 420, visible: true },
  scene: { title: 'Сцена', icon: 'mdi-floor-plan', width: 0, visible: true },
};
