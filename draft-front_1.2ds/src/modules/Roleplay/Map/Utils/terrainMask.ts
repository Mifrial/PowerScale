import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { hash02, valueNoise2 } from '@/modules/Roleplay/Map/Utils/noise';

/** Зёрна полей: разные, чтобы крупный изгиб и фактура не совпадали. */
const SMOOTH_SEED = 0x2f6c8a1d;
const TUSSOCK_SEED = 0x6a09e667;
const LUMP_SEED = 0xbb67ae85;
/** Деформация поля кочек: два независимых сдвига по осям. */
const WARP_X_SEED = 0x3c6ef372;
const WARP_Y_SEED = 0x9e3779b9;
const WARP_FINE_X_SEED = 0x510e527f;
const WARP_FINE_Y_SEED = 0xa54ff53a;
/** Второе зерно точки внутри ячейки: пара чисел на узел решётки. */
const OFFSET_SEED = 0x5bf03635;

/**
 * Крупный плавный шум кромки: общие мягкие изгибы.
 *
 * Медленный, поэтому не даёт игл и отвесных ступеней — только широкие волны.
 */
export function terrainSmoothNoise(x: number, y: number): number {
  const cells = MAP_TERRAIN_SEAM.mask.smoothCells;

  return valueNoise2(SMOOTH_SEED, x / cells, y / cells);
}

/**
 * Плотная фактура кромки: пучки травы и кочки на стыке.
 *
 * Сумма двух решёток Вороного (Worley): мелкой и чуть крупнее. Каждая даёт
 * округлые бугры вокруг своих точек — это не волна, а именно комки, которые
 * прорастают в соседнюю текстуру. Поле нормировано, чтобы порог резал его
 * посередине, а не в хвосте распределения.
 */
export function terrainFineNoise(x: number, y: number, zoom = 1): number {
  const { fineCells, lumpCells, minCell, warp, warpCells, warpFine, warpFineCells } = MAP_TERRAIN_SEAM.mask;
  // На общем плане ячейка в мире сжимается до пары пикселей и читалась
  // сыпью. Поэтому мелкая решётка не мельче `minCell` пикселей кадра.
  const scale = Math.max(1, minCell / (fineCells * zoom));
  const fineScale = scale < 1 ? 1 : scale;
  // Поле кочек деформируется шумом двух частот: крупный сдвигает пятно целиком,
  // мелкий рвёт его край на выступы и заливы. Одиночный узел Вороного без
  // сдвига даёт ровный круг, а с наложенными комками — рваный островок.
  const warpX =
    (valueNoise2(WARP_X_SEED, x / warpCells, y / warpCells) - 0.5) * warp +
    (valueNoise2(WARP_FINE_X_SEED, x / (warpFineCells * fineScale), y / (warpFineCells * fineScale)) - 0.5) * warpFine;
  const warpY =
    (valueNoise2(WARP_Y_SEED, x / warpCells, y / warpCells) - 0.5) * warp +
    (valueNoise2(WARP_FINE_Y_SEED, x / (warpFineCells * fineScale), y / (warpFineCells * fineScale)) - 0.5) * warpFine;
  const warpedX = x + warpX;
  const warpedY = y + warpY;
  const tussock = tussockOf(TUSSOCK_SEED, warpedX / (fineCells * scale), warpedY / (fineCells * scale));
  const lump = tussockOf(LUMP_SEED, warpedX / (lumpCells * scale), warpedY / (lumpCells * scale));

  return smoothstep(0.33, 0.72, 0.62 * tussock + 0.38 * lump);
}

/**
 * Поле маски кромки: смесь крупной волны и плотной фактуры.
 *
 * Доли заданы в `MAP_TERRAIN_SEAM.mask`: крупной волны меньше половины, чтобы
 * переход читался стыком двух текстур, а не облаком. Значение зависит только
 * от точки мира, поэтому при панораме и зуме рисунок остаётся на месте.
 */
export function terrainMaskNoise(x: number, y: number, zoom = 1): number {
  const { smoothShare, fineShare } = MAP_TERRAIN_SEAM.mask;

  return smoothShare * terrainSmoothNoise(x, y) + fineShare * terrainFineNoise(x, y, zoom);
}

/**
 * Симметричная альфа кромки: контур полигона — 50 %-я линия.
 *
 * `cover` — покрытие из растушёвки (0.5 на контуре). Из него вычитается
 * половина, шум сдвигает результат в обе стороны, а узкая каёмка режет его
 * в плотные 0 и 1. Поэтому снаружи шум поднимает покрытие и кладёт на траву
 * островки биома, а внутри опускает и выгрызает в биоме островки травы.
 * Полупрозрачен только стык: ядра островков плотные, текстуры не
 * просвечивают друг сквозь друга.
 */
export function terrainBiomeAlpha(cover: number, noise: number, slope: number, amount: number, rim: number): number {
  const shifted = (cover - 0.5) * slope + (noise - 0.5) * amount;

  return smoothstep(-rim, rim, shifted);
}

/**
 * Ближайшая точка решётки Вороного, 1 в узле и 0 на стыке ячеек.
 *
 * Девять соседних ячеек: этого хватает, чтобы расстояние не «перескакивало»
 * через границу и поле оставалось непрерывным.
 */
function tussockOf(seed: number, x: number, y: number): number {
  const cellX = Math.floor(x);
  const cellY = Math.floor(y);
  let nearest = 1;
  for (let offsetY = -1; offsetY <= 1; offsetY += 1) {
    for (let offsetX = -1; offsetX <= 1; offsetX += 1) {
      const nodeX = cellX + offsetX;
      const nodeY = cellY + offsetY;
      const dx = nodeX + hash02(seed, nodeX, nodeY) - x;
      const dy = nodeY + hash02(seed ^ OFFSET_SEED, nodeX, nodeY) - y;
      const distance = Math.sqrt(dx * dx + dy * dy);
      if (distance < nearest) nearest = distance;
    }
  }

  return 1 - Math.min(1, nearest / 0.9);
}

function smoothstep(edge0: number, edge1: number, value: number): number {
  const t = Math.min(1, Math.max(0, (value - edge0) / (edge1 - edge0)));

  return t * t * (3 - 2 * t);
}
