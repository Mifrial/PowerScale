import type { SceneMovementPlanFailure } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanFailure';

/** Подписи причин, по которым маршрут не удалось разложить на действия. */
export const GAME_SCENE_MOVEMENT_PLAN_FAILURES: Record<SceneMovementPlanFailure, string> = {
  no_route: 'Путь не найден',
  transition: 'Переход между уровнями пока недоступен',
  no_movement: 'Нет доступных карточек движения',
  not_enough_od: 'Не хватает ОД на действие',
  no_turn: 'Нужна карточка поворота или движения вбок',
  direction_blocked: 'Этим действием туда не пройти',
  path_blocked: 'Дорогу перекрывает фигура',
  no_change: 'Взгляд уже выбран',
};
