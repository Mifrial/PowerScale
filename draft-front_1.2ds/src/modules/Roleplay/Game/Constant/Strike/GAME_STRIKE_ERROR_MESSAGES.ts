import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';

/**
 * Русские подписи причин, по которым дистанция удара недоступна.
 *
 * Сервер отвечает кодами причин; игрок видит эти строки, а не технический
 * текст ответа.
 */
export const GAME_STRIKE_ERROR_MESSAGES: Record<SceneStrikeDistanceReason, string> = {
  no_scene: 'Бой без сцены: дистанция вводится вручную',
  scene_mismatch: 'Сцена боя не загружена, дистанцию взять неоткуда',
  piece_not_found: 'Фигура удара не найдена на сцене',
  piece_not_placed: 'Фигура не размещена на сцене',
  no_root: 'Поле фигуры не входит в сцену',
  no_portal_path: 'Между полями нет перехода для расчёта дистанции',
  no_surface: 'Не удалось определить высоту поверхности',
  wall_blocked: 'Линию удара перекрывает стена или закрытый проём',
};
