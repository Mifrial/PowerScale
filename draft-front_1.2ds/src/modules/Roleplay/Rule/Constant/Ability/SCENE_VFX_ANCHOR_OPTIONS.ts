import type { SceneVfxSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SceneVfxSpec';

/** Точка привязки эффекта сцены. */
export const SCENE_VFX_ANCHOR_OPTIONS: { value: SceneVfxSpec['anchor']; title: string }[] = [
  { value: 'target', title: 'Цель' },
  { value: 'targets', title: 'Цели по порядку' },
  { value: 'caster', title: 'Кастер' },
  { value: 'area', title: 'Площадь' },
];
