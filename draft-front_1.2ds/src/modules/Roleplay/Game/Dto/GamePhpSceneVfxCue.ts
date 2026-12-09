/** Эффект сцены из спеки правила: что играть, к какой точке и по какому событию. */
export interface GamePhpSceneVfxCue {
  effectId: string;
  on: 'cast' | 'hit' | 'burst';
  anchor: 'target' | 'targets' | 'caster' | 'area';
  /** Множитель размера; null — размер по умолчанию. */
  scale: number | null;
  /** Задержка после события, секунды; null — сразу. */
  delay: number | null;
}
