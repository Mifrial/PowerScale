/** Форма базы фигуры. */
export type SceneBaseShape = 'ellipse' | 'capsule';

/** Ориентация базы: фиксированный угол или вместе со взглядом. */
export type SceneBaseOrientation = 'fixed' | 'facing';

/**
 * База фигуры в единицах сцены.
 *
 * `width` — поперёк взгляда, `depth` — вдоль. Круг — эллипс с равными осями.
 * Капсула задаётся полной длиной tip-to-tip.
 */
export interface SceneBase {
  shape: SceneBaseShape;
  width: number;
  depth: number;
  length: number | null;
  orientation: SceneBaseOrientation;
  angle: number | null;
}
