/** Детерминированное число 0..1 по зерну и индексу узла. */
export function hash01(seed: number, index: number): number {
  let value = (seed ^ Math.imul(index + 1, 374761393)) >>> 0;
  value = Math.imul(value ^ (value >>> 13), 1274126177) >>> 0;

  return ((value ^ (value >>> 16)) >>> 0) / 4294967296;
}

/**
 * Гладкая выборка шума 0..1 по дробной позиции.
 *
 * Соседние узлы склеены smoothstep: кромка гуляет волнами, а не скачками.
 * Одинаковое зерно и позиция дают одно и то же число — раскладку можно
 * кэшировать и не пересобирать на каждом кадре.
 */
export function valueNoise(seed: number, position: number): number {
  const index = Math.floor(position);
  const t = position - index;
  const start = hash01(seed, index);
  const end = hash01(seed, index + 1);
  const smooth = t * t * (3 - 2 * t);

  return start + (end - start) * smooth;
}

/** Детерминированное число 0..1 по зерну и паре индексов узла решётки. */
export function hash02(seed: number, x: number, y: number): number {
  let value = (seed ^ Math.imul(x | 0, 374761393) ^ Math.imul(y | 0, 668265263)) >>> 0;
  value = Math.imul(value ^ (value >>> 13), 1274126177) >>> 0;

  return ((value ^ (value >>> 16)) >>> 0) / 4294967296;
}

/**
 * Гладкий двумерный шум 0..1.
 *
 * Нужен фактуре кромки: крупные плавные изгибы считаются по решётке, соседние
 * узлы склеены smoothstep. Значение зависит только от точки мира, поэтому
 * рисунок не плывёт при панораме и не меняется от зума.
 */
export function valueNoise2(seed: number, x: number, y: number): number {
  const cellX = Math.floor(x);
  const cellY = Math.floor(y);
  const tx = x - cellX;
  const ty = y - cellY;
  const smoothX = tx * tx * (3 - 2 * tx);
  const smoothY = ty * ty * (3 - 2 * ty);
  const start = hash02(seed, cellX, cellY);
  const end = hash02(seed, cellX + 1, cellY);
  const lower = hash02(seed, cellX, cellY + 1);
  const upper = hash02(seed, cellX + 1, cellY + 1);
  const top = start + (end - start) * smoothX;
  const bottom = lower + (upper - lower) * smoothX;

  return top + (bottom - top) * smoothY;
}

/**
 * Периодический шум: позиция `cells` снова даёт значение нуля.
 *
 * Нужен замкнутым кромкам: периметр области не обязан делиться на длину
 * волны, и обычный `valueNoise` дал бы ступеньку в точке старта контура.
 */
export function loopNoise(seed: number, position: number, cells: number): number {
  const period = Math.max(1, Math.round(cells));
  const index = Math.floor(position);
  const t = position - index;
  const start = hash01(seed, modulo(index, period));
  const end = hash01(seed, modulo(index + 1, period));
  const smooth = t * t * (3 - 2 * t);

  return start + (end - start) * smooth;
}

/** Остаток по модулю для неотрицательных индексов. */
function modulo(value: number, period: number): number {
  return ((value % period) + period) % period;
}
