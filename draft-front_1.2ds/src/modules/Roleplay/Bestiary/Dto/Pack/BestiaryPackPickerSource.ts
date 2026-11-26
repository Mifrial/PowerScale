/** Подключённая к игре вариация набора — источник существ для пикера. */
export interface BestiaryPackPickerSource {
  /** Вариация, вхождения которой можно заспавнить. */
  variationId: number;
  /** Набор, в котором лежит дерево разделов; общее для вариаций набора. */
  packId: number;
  packName: string;
  spaceCode: string;
  revision: number;
}
