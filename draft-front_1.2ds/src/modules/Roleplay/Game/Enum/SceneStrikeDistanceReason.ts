/** Причина, по которой дистанцию удара нельзя взять со сцены. */
export type SceneStrikeDistanceReason =
  | 'no_scene'
  | 'scene_mismatch'
  | 'piece_not_found'
  | 'piece_not_placed'
  | 'no_root'
  | 'no_portal_path'
  | 'no_surface'
  | 'wall_blocked';
