import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRampSlope } from '@/modules/Roleplay/Scene/Dto/SceneRampSlope';
import { SCENE_BRIDGE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_BRIDGE';
import { SCENE_FURNITURE_OPTIONS, sceneFurnitureKind } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FURNITURE';
import { SCENE_NAVIGATION } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_NAVIGATION';
import { SCENE_SURFACE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_SURFACE';
import {
  isSceneDeck,
  isSceneRamp,
  isWalkableRoof,
  sceneRampSlope,
  sceneSlopeElevation,
  sceneSurfaceElevation,
} from '@/modules/Roleplay/Scene/Service/SceneHeight';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
import { sceneRotation } from '@/modules/Roleplay/Scene/Service/SceneRotation';

/** Как попадают на поверхность. */
export type SceneSurfaceEntry = 'walk' | 'climb' | 'ramp' | 'portal';

/**
 * Ходимая верхушка элемента.
 *
 * Один spec на все случаи: мост, лестница, проходимая крыша и предмет, на
 * который можно забраться, — это поверхности с разным входом и телом под ней.
 * Никакого подтипа на каждый предмет: `climbable` просто включает верхушку,
 * а остальное выводится из высоты и свойств.
 */
export interface SceneSurfaceSpec {
  walkable: boolean;
  entry: SceneSurfaceEntry;
  /** Отметка ровной верхушки или высокого конца наклона. */
  elevation: number;
  /** Наклон: высота меняется вдоль длинной стороны. */
  slope: SceneRampSlope | null;
  /** Тело под верхушкой; null — тела нет. */
  body: { bottom: number; top: number } | null;
  /** Можно пройти под телом. */
  underPass: boolean;
  /** Скорость по верху: 100 — как по полу. */
  speed: number;
}

const WALKLESS: SceneSurfaceSpec = {
  walkable: false,
  entry: 'walk',
  elevation: 0,
  slope: null,
  body: null,
  underPass: false,
  speed: 0,
};

/** Скорость по верху мебели: мягкая дороже, у неё есть пресет по подтипу. */
function furnitureSpeed(kind: string | null): number {
  if (kind === null) return SCENE_SURFACE.speeds.furniture;

  return SCENE_FURNITURE_OPTIONS.find((option) => option.value === kind)?.navSpeed ?? SCENE_SURFACE.speeds.furniture;
}

/** Выводит spec из свойств элемента, а не из его подтипа. */
export function sceneSurfaceSpecOf(
  element: SceneElement,
  elements: readonly SceneElement[],
  resolution: number,
): SceneSurfaceSpec {
  const props = element.props;
  const base = Math.max(1, resolution);
  const step = base * SCENE_NAVIGATION.stepIpari;
  const climb = base * SCENE_NAVIGATION.climbIpari;
  const height = typeof props.height === 'number' && Number.isFinite(props.height) ? Math.max(0, props.height) : 0;

  if (element.kind === 'support') {
    if (!isSceneDeck(element)) return { ...WALKLESS };
    const elevation = sceneSurfaceElevation(element);
    const slope = isSceneRamp(element) ? sceneRampSlope(element, elements, resolution) : null;
    const thickness = height > 0 ? height : base * SCENE_BRIDGE.thicknessIpari;

    return {
      walkable: true,
      entry: slope === null ? 'walk' : 'ramp',
      elevation,
      slope,
      body: { bottom: elevation - thickness, top: elevation },
      underPass: true,
      speed: props.speed ?? 100,
    };
  }

  if (element.kind === 'obstacle' || element.kind === 'decor') {
    const furniture = sceneFurnitureKind(props.kind);
    const byPreset = furniture !== null && height > 0 && height <= climb;
    const walkable = props.climbable === undefined ? byPreset : props.climbable === true;
    if (!walkable || height <= 0) return { ...WALKLESS };

    const bottom = sceneSurfaceElevation(element);

    return {
      walkable: true,
      entry: height <= step ? 'walk' : 'climb',
      elevation: bottom + height,
      slope: null,
      body: { bottom, top: bottom + height },
      underPass: false,
      speed: props.speed ?? furnitureSpeed(furniture),
    };
  }

  return { ...WALKLESS };
}

/** Отметка верхушки в точке: у наклона она меняется вдоль марша. */
export function sceneSurfaceTopAt(spec: SceneSurfaceSpec, point: ScenePoint): number {
  return spec.slope === null ? spec.elevation : sceneSlopeElevation(spec.slope, point);
}

/**
 * Даёт ли поверхность под фигурой именно крыша.
 *
 * Смотрим только элементы своего поля: крыша чужого поля накрывает лестницу в
 * мировых координатах и может иметь ту же отметку. По одному совпадению отметки
 * фигуру на лестнице нельзя принимать за фигуру на крыше.
 */
export function surfaceIsRoofAt(
  elements: readonly SceneElement[],
  boardId: number,
  point: ScenePoint,
  elevation: number,
  resolution: number,
): boolean {
  const own = elements.filter((element) => element.boardId === boardId);
  const surfaces = own
    .map((element) => ({ element, spec: sceneSurfaceSpecOf(element, own, resolution) }))
    .filter(
      ({ element, spec }) =>
        spec.walkable &&
        spec.elevation === elevation &&
        sceneGeometryService.contains(element.shape, point, 1, sceneRotation(element)),
    );
  // Лестница или настил на той же отметке — фигура стоит на них.
  if (surfaces.some(({ element }) => !isWalkableRoof(element))) return false;

  return surfaces.some(({ element }) => isWalkableRoof(element));
}
