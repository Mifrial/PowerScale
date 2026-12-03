/** Якорь спрайта: где у картинки находится видимое основание. */
export interface MapSpriteAnchor {
  /** Ширина картинки, px. */
  width: number;
  /** Высота картинки, px. */
  height: number;
  /** Прозрачные строки под нижней непрозрачной точкой. */
  bottomInset: number;
  /** X центра ствола в нижней полосе, px от левого края. */
  baseX: number;
}
