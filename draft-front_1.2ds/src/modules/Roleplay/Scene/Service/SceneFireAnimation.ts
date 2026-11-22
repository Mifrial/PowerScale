import { Graphics } from 'pixi.js';

/** Преобразование одного языка пламени в момент времени. */
export interface SceneFireFlamePose {
  scaleX: number;
  scaleY: number;
  alpha: number;
  rotation: number;
  offsetX: number;
}

/**
 * Поза языка пламени: три синуса с разными фазами, чтобы языки не качались
 * синхронно. Геометрия не участвует — меняется только transform узла.
 *
 * Амплитуды подобраны под тонкое мерцание: языки остаются в чаше, не вытяги-
 * ваются в «желе» и не мигают полностью. Время приходит секундами, шаг кадра
 * ограничивает рендерер (как у воды), поэтому после подвисания пламя не дёргается.
 */
export function fireFlamePose(elapsed: number, index: number): SceneFireFlamePose {
  const phase = index * 2.1;

  return {
    scaleX: 1 + 0.05 * Math.sin(elapsed * 5.1 + phase),
    scaleY: 0.96 + 0.16 * Math.sin(elapsed * 7.3 + phase * 1.3),
    alpha: 0.9 + 0.1 * Math.sin(elapsed * 9.1 + phase * 0.7),
    rotation: 0.045 * Math.sin(elapsed * 3.7 + phase * 1.7),
    offsetX: 0.22 * Math.sin(elapsed * 4.3 + phase * 1.1),
  };
}

/**
 * Язык пламени: обычная `Graphics`, у которой тикер меняет только transform.
 *
 * Положение узла — центр чаши; синусы сдвигают его на доли единицы сцены,
 * поэтому язык дрожит на месте, а не уезжает от огня. Базовый альфа задаёт
 * исходную яркость языка, а не число одновременно горящих огней.
 */
export class SceneFireFlame extends Graphics {
  private readonly flameIndex: number;

  private readonly baseAlpha: number;

  private readonly baseX: number;

  private readonly baseY: number;

  constructor(x: number, y: number, flameIndex: number, baseAlpha: number) {
    super();
    this.flameIndex = flameIndex;
    this.baseAlpha = baseAlpha;
    this.baseX = x;
    this.baseY = y;
    this.position.set(x, y);
    this.alpha = baseAlpha;
  }

  /** Применяет позу за этот момент времени; геометрию не трогает. */
  update(elapsed: number): void {
    const pose = fireFlamePose(elapsed, this.flameIndex);
    this.scale.set(pose.scaleX, pose.scaleY);
    this.alpha = this.baseAlpha * pose.alpha;
    this.rotation = pose.rotation;
    this.position.set(this.baseX + pose.offsetX, this.baseY);
  }
}
