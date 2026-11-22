import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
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

/**
 * Ручка поворота: 24 экранных пикселя над верхней гранью прямоугольника.
 *
 * `zoom` — экранный масштаб локальных координат поля. Рендер и хит-тест
 * считают точку одной функцией, поэтому ручка рисуется ровно там, куда кликает
 * пользователь, в том числе на вложенных полях с масштабом меньше единицы.
 */
export function sceneRotateGrip(
  shape: { x: number; y: number; w: number; h: number },
  rotation: number,
  zoom: number,
): ScenePoint {
  const center: ScenePoint = [shape.x + shape.w / 2, shape.y + shape.h / 2];
  const top: ScenePoint = [center[0], shape.y - 24 / Math.max(0.001, zoom)];

  if (rotation === 0) {
    return top;
  }

  const radians = (rotation * Math.PI) / 180;
  const dx = top[0] - center[0];
  const dy = top[1] - center[1];

  return [
    center[0] + dx * Math.cos(radians) - dy * Math.sin(radians),
    center[1] + dx * Math.sin(radians) + dy * Math.cos(radians),
  ];
}
