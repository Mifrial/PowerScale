import type { SceneStandeeSector } from '@/modules/Roleplay/Scene/Dto/SceneStandeeSector';

/**
 * Восемь секторов взгляда: пять обязательных кадров, три опциональных и зеркало.
 *
 * Порядок — от `facing = 0°` (вправо) по часовой стрелке шагом 45°, как считает
 * `atan2` в игровой логике. Кадр «профиль» нарисован смотрящим вправо, «3/4» —
 * влево-вперёд, поэтому для правых секторов он отражается. Если для такого
 * сектора загружен отдельный кадр (`mirrorView`), он берётся без отражения:
 * это сохраняет руки и асимметричную экипировку.
 */
export const SCENE_STANDEE_SECTORS: readonly SceneStandeeSector[] = [
  { view: 'side', mirrorView: null, mirrored: false },
  { view: 'front34', mirrorView: 'front34Mirror', mirrored: true },
  { view: 'front', mirrorView: null, mirrored: false },
  { view: 'front34', mirrorView: null, mirrored: false },
  { view: 'side', mirrorView: 'sideMirror', mirrored: true },
  { view: 'back34', mirrorView: 'back34Mirror', mirrored: true },
  { view: 'back', mirrorView: null, mirrored: false },
  { view: 'back34', mirrorView: null, mirrored: false },
];
