import type { SceneVfxSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SceneVfxSpec';

/** Событие способности, к которому можно привязать эффект сцены. */
export const SCENE_VFX_TRIGGER_OPTIONS: { value: SceneVfxSpec['on']; title: string }[] = [
  { value: 'cast', title: 'Успешное сотворение' },
  { value: 'hit', title: 'Попадание' },
];
