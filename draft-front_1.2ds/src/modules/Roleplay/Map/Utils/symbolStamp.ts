import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/**
 * Точки мазка между двумя положениями кисти.
 *
 * Шаг задан в мировых пикселях; первая точка отрезка уже поставлена, поэтому
 * отпечатки начинаются со следующего шага. Ограничение на число отпечатков
 * защищает от зависания при нулевом шаге и рывке указателя через всю карту.
 *
 * @param from Начало отрезка.
 * @param to Конец отрезка.
 * @param spacing Шаг между отпечатками, px.
 * @param limit Предел отпечатков на один отрезок.
 *
 * @returns Точки отпечатков в порядке движения.
 */
export function stampPointsAlong(from: MapPoint, to: MapPoint, spacing: number, limit = 1000): MapPoint[] {
  const step = Math.max(1, spacing);
  const points: MapPoint[] = [];
  let x = from[0];
  let y = from[1];
  let distance = Math.hypot(to[0] - x, to[1] - y);
  while (distance >= step && points.length < limit) {
    const ratio = step / distance;
    x += (to[0] - x) * ratio;
    y += (to[1] - y) * ratio;
    points.push([x, y]);
    distance = Math.hypot(to[0] - x, to[1] - y);
  }

  return points;
}
