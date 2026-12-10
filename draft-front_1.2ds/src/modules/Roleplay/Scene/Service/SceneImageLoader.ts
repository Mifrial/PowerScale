import { Texture } from 'pixi.js';

/**
 * Загрузка картинки по URL в текстуру Pixi.
 *
 * `Image.decode()` в некоторых окружениях не разрешается вовсе, поэтому ждём
 * событие загрузки, а таймаут оставляет потребителя без картинки: сцена должна
 * открыться, а не зависнуть на ожидании.
 */
export class SceneImageLoader {
  private readonly timeoutMs: number;

  /** Создаёт загрузчик с общим таймаутом на одну картинку. */
  constructor(timeoutMs = 15000) {
    this.timeoutMs = timeoutMs;
  }

  /** Загружает картинку; отказ — исключение с адресом. */
  load(url: string): Promise<Texture> {
    return new Promise((resolve, reject) => {
      const image = new Image();
      const timer = window.setTimeout(() => reject(new Error(`timeout: ${url}`)), this.timeoutMs);
      image.crossOrigin = 'anonymous';
      image.onload = (): void => {
        window.clearTimeout(timer);
        resolve(Texture.from(image));
      };
      image.onerror = (): void => {
        window.clearTimeout(timer);
        reject(new Error(`failed: ${url}`));
      };
      image.src = url;
      if (image.complete && image.naturalWidth > 0) {
        window.clearTimeout(timer);
        resolve(Texture.from(image));
      }
    });
  }
}
