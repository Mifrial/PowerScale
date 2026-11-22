import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import { sceneFurnitureKind } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FURNITURE';

/** Минимум, который нужен повороту: вид, фигура и свойства. */
type RotatableElement = Pick<SceneElement, 'kind' | 'shape' | 'props'>;

/**
 * Геометрический поворот опоры в градусах.
 *
 * Поворачиваются прямоугольные опоры и препятствия: мост, съезд, настил,
 * мебель. У декора `rotation` — это поворот спрайта, у остальных элементов
 * геометрия осевая.
 * Угол нормализуется в 0–359, чтобы сравнения и кэши не зависели от знака.
 */
export function sceneRotation(element: RotatableElement): number {
  if ((element.kind !== 'support' && element.kind !== 'obstacle') || element.shape.type !== 'rect') {
    return 0;
  }

  const rotation = element.props.rotation;
  if (typeof rotation !== 'number' || !Number.isFinite(rotation)) {
    return 0;
  }

  return ((Math.round(rotation) % 360) + 360) % 360;
}

/** Показывать ручку поворота в редакторе: прямоугольные опоры и мебель. */
export function sceneCanRotate(element: RotatableElement): boolean {
  if (element.shape.type !== 'rect') {
    return false;
  }

  return element.kind === 'support' || (element.kind === 'obstacle' && sceneFurnitureKind(element.props.kind) !== null);
}
