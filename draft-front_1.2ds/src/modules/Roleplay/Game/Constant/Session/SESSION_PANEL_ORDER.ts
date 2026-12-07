import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

/**
 * Порядок панелей слева направо по умолчанию: инициатива, карта, сцена, чат.
 *
 * Сцена — главный кусок оболочки, поэтому стоит в середине и забирает остаток
 * ширины; карта — рядом с ней. Порядок меняется перетаскиванием иконок панелей
 * в рейле.
 */
export const SESSION_PANEL_ORDER: SessionPanelId[] = ['initiative', 'map', 'scene', 'chat'];
