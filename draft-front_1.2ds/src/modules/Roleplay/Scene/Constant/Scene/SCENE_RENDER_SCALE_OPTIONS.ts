import type { SceneRenderScale } from '@/modules/Roleplay/Scene/Enum/SceneRenderScale';

/**
 * Разрешение игровой карты: доля от плотности пикселей экрана.
 *
 * Снижение помогает слабой видеокарте: карта рисуется в меньшем буфере и
 * растягивается браузером, поэтому воды и травы на пиксель приходится меньше.
 */
export const SCENE_RENDER_SCALE_OPTIONS: readonly { value: SceneRenderScale; title: string }[] = [
  { value: 1, title: 'Полное (100 %)' },
  { value: 0.75, title: 'Сниженное (75 %)' },
  { value: 0.5, title: 'Экономное (50 %)' },
];
