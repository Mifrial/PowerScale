import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';

/**
 * Радиус размытия кромки террейна, px устройства.
 *
 * Ширина растушёвки задана в мире, а холст считает фильтр в пикселях
 * устройства. Поэтому радиус — это ширина, умноженная на зум и плотность
 * пикселей: так на 1×, 4× и 9× край тает на одну и ту же ширину мира и не
 * сжимается в резкую нитку на приближении.
 */
export function terrainFeatherPixels(scale: number, dpr: number): number {
  return MAP_TERRAIN_SEAM.feather * scale * dpr;
}
