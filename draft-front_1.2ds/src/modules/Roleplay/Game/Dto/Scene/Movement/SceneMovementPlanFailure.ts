/** Почему маршрут не удалось разложить на действия. */
export type SceneMovementPlanFailure =
  | 'no_route'
  | 'transition'
  | 'no_movement'
  | 'not_enough_od'
  | 'no_turn'
  | 'direction_blocked'
  | 'path_blocked'
  | 'no_change';
