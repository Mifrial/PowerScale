import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';

/** Спрайт библиотеки, пригодный для засева области. */
export interface MapSpriteAsset {
  /** `asset_item.meta.code`, например `tree.broadleaf-01`. */
  code: string;
  /** Имя в библиотеке для палитры. */
  name: string;
  /** Адрес файла для загрузки картинки. */
  publicId: string;
  meta: MapSymbolMeta;
}
