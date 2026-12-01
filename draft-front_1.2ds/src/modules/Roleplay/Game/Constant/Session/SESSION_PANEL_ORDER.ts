import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

/**
 * Порядок панелей слева направо по умолчанию: инициатива, сцена, чат.
 *
 * Сцена — главный кусок оболочки, поэтому стоит в середине и забирает остаток
 * ширины. Порядок меняется перетаскиванием иконок панелей в рейле.
 */
export const SESSION_PANEL_ORDER: SessionPanelId[] = ['initiative', 'scene', 'chat'];
