import type { SceneEffectSheet } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheet';
import type { SceneEffectId } from '@/modules/Roleplay/Scene/Enum/SceneEffectId';
import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import type { SceneFxMode } from '@/modules/Roleplay/Scene/Enum/SceneFxMode';

/** Запечённый лист эффекта: URL картинки и его метаданные. */
export interface SceneEffectSheetEntry {
  image: string;
  sheet: SceneEffectSheet;
}

/** Ленивая загрузка листа: файлы эффекта лежат отдельным чанком. */
export type SceneEffectSheetLoader = () => Promise<SceneEffectSheetEntry>;

/**
 * Реестр эффектов сцены.
 *
 * Лист грузится лениво: PNG весит больше мегабайта, и держать его в стартовом
 * бандле незачем — эффект нужен только в бою. Список закрыт: добавить эффект
 * можно только вместе с листом в `Asset/Fx` или шейдером в `SCENE_FX_WAVES`,
 * а не строкой из данных.
 */
export const SCENE_FX_SHEETS: Record<SceneEffectSheetId, SceneEffectSheetLoader> = {
  'lightning-strike': async () => {
    const [image, sheet] = await Promise.all([
      import('@/modules/Roleplay/Scene/Asset/Fx/LightningStrike/lightning-strike.png'),
      import('@/modules/Roleplay/Scene/Asset/Fx/LightningStrike/lightning-strike.json'),
    ]);

    return { image: image.default, sheet: sheet.default };
  },
  'chain-arc': async () => {
    const [image, sheet] = await Promise.all([
      import('@/modules/Roleplay/Scene/Asset/Fx/ChainArc/chain-arc.png'),
      import('@/modules/Roleplay/Scene/Asset/Fx/ChainArc/chain-arc.json'),
    ]);

    return { image: image.default, sheet: sheet.default };
  },
  electrified: async () => {
    const [image, sheet] = await Promise.all([
      import('@/modules/Roleplay/Scene/Asset/Fx/Electrified/electrified.png'),
      import('@/modules/Roleplay/Scene/Asset/Fx/Electrified/electrified.json'),
    ]);

    return { image: image.default, sheet: sheet.default };
  },
  electrocharge: async () => {
    const [image, sheet] = await Promise.all([
      import('@/modules/Roleplay/Scene/Asset/Fx/Electrocharge/electrocharge.png'),
      import('@/modules/Roleplay/Scene/Asset/Fx/Electrocharge/electrocharge.json'),
    ]);

    return { image: image.default, sheet: sheet.default };
  },
  'fire-breath': async () => {
    const [image, sheet] = await Promise.all([
      import('@/modules/Roleplay/Scene/Asset/Fx/FireBreath/fire-breath.png'),
      import('@/modules/Roleplay/Scene/Asset/Fx/FireBreath/fire-breath.json'),
    ]);

    return { image: image.default, sheet: sheet.default };
  },
};

/**
 * Эффекты-связки: дуга идёт от предыдущей цели к новой.
 *
 * У такого листа удар приходится в pivot, а рисунок уходит влево от него.
 * Только для этих листов сцена считает поворот и длину по двум точкам.
 */
export const SCENE_FX_LINK_SHEETS: ReadonlySet<SceneEffectId> = new Set(['chain-arc']);

/**
 * Шейдерные эффекты: листа нет, сцену искажает фильтр.
 *
 * Это энергия, а не запечённые пиксели: волна растягивается на радиус взрыва
 * и гнёт картинку под собой. Список закрыт так же, как у листов.
 */
export const SCENE_FX_WAVES: ReadonlySet<SceneEffectId> = new Set(['magic-wave']);

/**
 * Листы, которые облекают фигуру: их масштаб считается по росту цели.
 *
 * Экранный минимум для них не работает: силуэт эффекта должен совпасть с
 * фигурой, а не занять половину холста на общем плане.
 */
export const SCENE_FX_ACTOR_SHEETS: ReadonlySet<SceneEffectId> = new Set(['electrified']);

/**
 * Зацикленные ауры состояния: лист живёт на фигуре, пока состояние не сняли.
 *
 * Это не одноразовый заказ сцене: аура следует за актором и перекладывается
 * между слоями «за фигурой» и «перед фигурой» по кадрам листа.
 */
export const SCENE_FX_AURAS: ReadonlySet<SceneEffectId> = new Set(['electrocharge']);

/**
 * Конусные листы: эффект растёт из вершины по оси и обрезан маской сектора.
 *
 * Его размер задаёт длина области, а не экран: лист поворачивается по оси
 * конуса и растягивается так, чтобы `reach` art-пикселей листа совпали с
 * длиной конуса в координатах мира.
 */
export const SCENE_FX_CONE_SHEETS: ReadonlySet<SceneEffectId> = new Set(['fire-breath']);

/** Параметры волны искажения: рост, полоса, смещение и перелив. */
export const SCENE_FX_WAVE = {
  /** Сколько живёт волна, секунды. */
  duration: 1.15,
  /** Полуширина полосы искажения в долях радиуса. */
  widthShare: 0.24,
  /** Минимальная полуширина полосы на экране, px. */
  minWidthPx: 18,
  /** Смещение картинки на гребне в долях радиуса. */
  strengthShare: 0.3,
  /** Нижняя граница смещения, px: маленький взрыв тоже должен гнуть. */
  strengthMinPx: 12,
  /** Верхняя граница смещения, px. */
  strengthMaxPx: 120,
  /** Расхождение цветовых каналов в долях смещения. */
  chromatic: 0.45,
  /** Полупрозрачный перелив на гребне, доля. */
  iridescence: 0.22,
  /** Сжатие по Y: волна лежит на изометрическом полу. */
  aspect: 0.62,
  /** Скорость перелива по времени, оборотов в секунду. */
  hueSpeed: 0.45,
  /** Радиус без данных сервера, единицы поля. */
  defaultRadiusUnits: 200,
} as const;

/** Параметры отрисовки листа по режиму. */
export interface SceneFxModeSpec {
  /** Размер art-пикселя в единицах сцены. */
  scale: number;
  /** Фильтрация текстуры при масштабировании: nearest сохраняет сетку, linear её размывает. */
  filter: 'nearest' | 'linear';
  /** Сила свечения-гало в art-пикселях; 0 — гало нет. */
  glow: number;
  /** Складывать цвет с фоном аддитивно: светится, а не перекрывает. */
  additive: boolean;
}

/**
 * Три взгляда на один и тот же лист.
 *
 * Размер эффекта одинаковый во всех режимах, различается только фильтрация:
 * `native` — эталон библиотеки, `soft` — пиксельная сетка растворяется
 * линейной фильтрацией и мипами, `glow` — ещё и аддитивное гало. Режимы
 * нужны, пока не выбран вид эффектов на нашей карте.
 */
export const SCENE_FX_MODES: Record<SceneFxMode, SceneFxModeSpec> = {
  native: { scale: 1, filter: 'nearest', glow: 0, additive: false },
  soft: { scale: 1, filter: 'linear', glow: 0, additive: false },
  glow: { scale: 1, filter: 'linear', glow: 5, additive: true },
};

/** Режим по умолчанию: мягкое свечение без видимой пиксельной сетки. */
export const SCENE_FX_DEFAULT_MODE: SceneFxMode = 'soft';

/**
 * Границы читаемого размера эффекта на экране.
 *
 * Лист задан в art-пикселях, а камера живёт в единицах поля. На большой карте
 * при общем плане масштаб 1.5 даёт десятки экранных пикселей — эффект теряется.
 * Поэтому снизу размер поднимается до читаемого, а сверху придерживается
 * долей высоты холста, чтобы болт не съедал панель на крупном плане.
 */
export const SCENE_FX_SCREEN = {
  /** Минимальная высота эффекта на экране, px. */
  minHeightPx: 150,
  /** Предел высоты эффекта в долях высоты холста. */
  maxHeightRatio: 0.75,
};

/** Геометрия листов, которые рисуются по фигуре, а не по экрану. */
export const SCENE_FX_ACTOR = {
  /** Рост эталонной фигуры в art-пикселях листа PixelFX. */
  bodyHeight: 38,
  /** Доля масштаба фигуры для шара электрозаряда. */
  auraScale: 0.55,
} as const;
