import { Graphics } from 'pixi.js';
import type { SceneWeatherPreset } from '@/modules/Roleplay/Scene/Dto/SceneWeatherPreset';

/** Капля дождя в долях экрана. */
interface RainDrop {
  /** Положение по горизонтали, 0…1. */
  x: number;
  /** Положение по вертикали, 0…1. */
  y: number;
  /** Множитель скорости падения. */
  speed: number;
}

/**
 * Слой дождя поверх сцены.
 *
 * Капли живут в координатах экрана, а не мира: зум и камера их не растягивают.
 * Набор детерминирован, поэтому при перерисовке кадр не мерцает случайными
 * вспышками, а буфер переиспользуется без аллокаций на кадр.
 */
export class SceneRainService {
  private readonly graphics = new Graphics();

  private preset: SceneWeatherPreset | null = null;

  private drops: RainDrop[] = [];

  /** Доля яркости слоя: ночью капли почти растворяются в темноте. */
  private opacity = 1;

  /** Слой для `app.stage`: поверх мира, но под DOM-интерфейсом. */
  get view(): Graphics {
    return this.graphics;
  }

  /** Включает или выключает дождь по пресету погоды. */
  setPreset(preset: SceneWeatherPreset): void {
    if (this.preset?.dropCount !== preset.dropCount) {
      this.drops = Array.from({ length: preset.dropCount }, (_, index) => this.createDrop(index));
    }

    this.preset = preset;
    this.graphics.visible = preset.dropCount > 0;
    this.graphics.alpha = this.opacity;
  }

  /** Доля яркости капель от пресета освещения. */
  setOpacity(share: number): void {
    this.opacity = Math.max(0, Math.min(1, share));
    this.graphics.alpha = this.opacity;
  }

  /** Двигает капли и перерисовывает слой. */
  update(deltaSeconds: number, width: number, height: number): void {
    const preset = this.preset;
    if (preset === null || preset.dropCount === 0 || width <= 0 || height <= 0) {
      return;
    }

    for (const drop of this.drops) {
      drop.y += preset.dropSpeed * drop.speed * deltaSeconds;
      drop.x += preset.dropSlant * drop.speed * deltaSeconds;
      if (drop.y > 1) {
        drop.y -= 1;
      }
      if (drop.x > 1) {
        drop.x -= 1;
      } else if (drop.x < 0) {
        drop.x += 1;
      }
    }

    this.paint(width, height, preset);
  }

  /** Освобождает графику слоя. */
  destroy(): void {
    this.drops = [];
    this.preset = null;
    this.graphics.destroy();
  }

  /** Детерминированная капля по номеру. */
  private createDrop(index: number): RainDrop {
    return {
      x: this.hash(index * 3.1 + 0.7),
      y: this.hash(index * 7.7 + 2.3),
      speed: 0.75 + this.hash(index * 11.3 + 5.9) * 0.5,
    };
  }

  /** Рисует все капли одной кистью. */
  private paint(width: number, height: number, preset: SceneWeatherPreset): void {
    const graphics = this.graphics;
    graphics.clear();
    const dx = preset.dropSlant * preset.dropLength;
    for (const drop of this.drops) {
      const x = drop.x * width;
      const y = drop.y * height;
      graphics.moveTo(x, y).lineTo(x + dx, y + preset.dropLength);
    }

    graphics.stroke({ color: 0xcfe4ff, width: 1, alpha: preset.dropAlpha });
  }

  /** Псевдослучайное число 0…1 из номера капли. */
  private hash(value: number): number {
    const raw = Math.sin(value * 127.1 + 311.7) * 43758.5453;

    return raw - Math.floor(raw);
  }
}
