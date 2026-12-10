import type { SceneStandeeSector } from '@/modules/Roleplay/Scene/Dto/SceneStandeeSector';

/**
 * Восемь секторов взгляда: пять базовых кадров плюс зеркало.
 *
 * Порядок — от `facing = 0°` (вправо) по часовой стрелке шагом 45°, как считает
 * `atan2` в игровой логике. Кадр «профиль» нарисован смотрящим вправо, «3/4» —
 * влево-вперёд, поэтому для правых секторов он отражается.
 */
export const SCENE_STANDEE_SECTORS: readonly SceneStandeeSector[] = [
  { view: 'side', mirrored: false },
  { view: 'front34', mirrored: true },
  { view: 'front', mirrored: false },
  { view: 'front34', mirrored: false },
  { view: 'side', mirrored: true },
  { view: 'back34', mirrored: true },
  { view: 'back', mirrored: false },
  { view: 'back34', mirrored: false },
];
