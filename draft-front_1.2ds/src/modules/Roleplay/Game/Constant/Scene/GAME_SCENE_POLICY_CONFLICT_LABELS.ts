import type { GameScenePolicyConflict } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePolicyConflict';

/** Подписи конфликтов расстановки, мешающих проверяемой сцене. */
export const GAME_SCENE_POLICY_CONFLICT_LABELS: Record<GameScenePolicyConflict['code'], string> = {
  out_of_board: 'выходит за поле',
  no_surface: 'нет поверхности под фигурой',
  obstacle: 'стоит в препятствии',
  piece_overlap: 'пересекает другую фигуру',
  deploy_zone: 'вне зоны развёртывания',
};
