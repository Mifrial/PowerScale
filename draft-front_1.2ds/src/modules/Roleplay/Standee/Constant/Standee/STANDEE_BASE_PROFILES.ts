import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';

/** Профиль базы для превью админки. */
export interface StandeeBaseProfile {
  code: string;
  title: string;
  base: SceneBase;
}

/** Разрешение превью: 1 ипари = 64 px, как на карте. */
export const STANDEE_PREVIEW_RESOLUTION = 64;

/** Высота среднего тела в ипари — единый дефолт сцены. */
export const STANDEE_PREVIEW_HEIGHT_IPARI = 1.2;

/** Стандартная гуманоидная база: 1 × 1 ипари, круг. */
export const STANDEE_HUMANOID_BASE: SceneBase = {
  shape: 'ellipse',
  width: 64,
  depth: 64,
  length: null,
  orientation: 'fixed',
  angle: 0,
};

/** Наборы баз, чтобы проверить превью на нестандартных существах. */
export const STANDEE_BASE_PROFILES: readonly StandeeBaseProfile[] = [
  {
    code: 'humanoid',
    title: 'Гуманоид',
    base: STANDEE_HUMANOID_BASE,
  },
  {
    code: 'small',
    title: 'Малая база',
    base: { shape: 'ellipse', width: 32, depth: 32, length: null, orientation: 'fixed', angle: 0 },
  },
  {
    code: 'spider',
    title: 'Паук',
    base: { shape: 'ellipse', width: 160, depth: 112, length: null, orientation: 'fixed', angle: 0 },
  },
  {
    code: 'wolf',
    title: 'Волк',
    base: { shape: 'capsule', width: 48, depth: 48, length: 128, orientation: 'facing', angle: null },
  },
];
