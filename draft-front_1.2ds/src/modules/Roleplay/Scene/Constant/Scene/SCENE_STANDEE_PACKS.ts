import dragonbornBack from '@/assets/standee/dragonborn/dragonborn_back.png';
import dragonbornBack34 from '@/assets/standee/dragonborn/dragonborn_back34.png';
import dragonbornFront from '@/assets/standee/dragonborn/dragonborn_front.png';
import dragonbornFront34 from '@/assets/standee/dragonborn/dragonborn_front34.png';
import dragonbornSide from '@/assets/standee/dragonborn/dragonborn_side.png';
import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';

/**
 * Каталог наборов кадров стендалки.
 *
 * Файлы собираются офлайн (исходники — в `var/review/standee-demo/sprites`),
 * кадры уже нормализованы: фиксированный холст, ступни на якоре, контур.
 */
export const SCENE_STANDEE_PACKS: Record<string, SceneStandeePack> = {
  dragonborn: {
    code: 'dragonborn',
    views: {
      front: dragonbornFront,
      front34: dragonbornFront34,
      side: dragonbornSide,
      back34: dragonbornBack34,
      back: dragonbornBack,
    },
  },
};
