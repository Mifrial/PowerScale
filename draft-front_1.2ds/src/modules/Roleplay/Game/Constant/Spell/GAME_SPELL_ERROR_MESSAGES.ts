import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';

/**
 * Русские подписи причин, по которым сцена не дала дистанцию или площадь
 * заклинания. Сервер отвечает кодами, игрок видит эти строки.
 */
export const GAME_SPELL_ERROR_MESSAGES: Record<SceneStrikeDistanceReason, string> = {
  no_scene: 'Бой без сцены: дистанция вводится вручную',
  scene_mismatch: 'Сцена боя не загружена, дистанцию взять неоткуда',
  piece_not_found: 'Фигура не найдена на сцене',
  piece_not_placed: 'Фигура не размещена на сцене',
  no_root: 'Поле фигуры не входит в сцену',
  no_portal_path: 'Между полями нет перехода для расчёта дистанции',
  no_surface: 'Не удалось определить высоту поверхности',
  wall_blocked: 'Линию до цели перекрывает стена или закрытый проём',
};
