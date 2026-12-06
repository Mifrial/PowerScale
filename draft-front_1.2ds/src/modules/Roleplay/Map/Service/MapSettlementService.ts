import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MAP_SYMBOL_SCALE, mapSymbolSizeOf } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';

/**
 * Правила поселений-штампов: какие ассеты считать поселением и какой
 * `mdi`-значок соответствует типу.
 */
export class MapSettlementService {
  /** Ассет изображает поселение. */
  isSettlementAsset(meta: MapSymbolMeta | null | undefined): boolean {
    return String(meta?.kind ?? '') === 'settlement';
  }

  /** Ассеты-поселения из палитры. */
  settlementAssets(items: AssetItem[]): AssetItem[] {
    return items.filter((item) => this.isSettlementAsset(item.meta as MapSymbolMeta | null | undefined));
  }

  /** Первый городской спрайт: запасной вариант для инструмента «Поселение». */
  defaultAsset(items: AssetItem[]): AssetItem | null {
    const settlements = this.settlementAssets(items);
    const city = settlements.find((item) => String(item.meta?.code ?? '') === 'settle.city-01');

    return city ?? settlements[0] ?? null;
  }

  /** Масштаб штампа под заданную высоту в мире. */
  scaleOf(meta: MapSymbolMeta | null | undefined, height: number): number {
    const base = mapSymbolSizeOf(meta ?? {});
    if (base <= 0 || height <= 0) return 100;

    return Math.min(MAP_SYMBOL_SCALE.max, Math.max(MAP_SYMBOL_SCALE.min, Math.round((height / base) * 100)));
  }

  /** Поворот в допустимых градусах. */
  rotationOf(value: number): number {
    if (!Number.isFinite(value)) return 0;

    return Math.min(359, Math.max(0, Math.round(value)));
  }

  /** `mdi`-значок по коду спрайта: тип уже нарисован, но узел хранит его же. */
  iconOf(meta: MapSymbolMeta | null | undefined): string {
    const code = String(meta?.code ?? '');
    if (code.startsWith('settle.city')) return 'mdi-city';
    if (code.startsWith('settle.town')) return 'mdi-home-city-outline';
    if (code.startsWith('settle.village')) return 'mdi-home-group';
    if (code.startsWith('settle.fortress')) return 'mdi-shield-home';
    if (code.startsWith('settle.fort')) return 'mdi-castle';

    return 'mdi-map-marker';
  }
}
