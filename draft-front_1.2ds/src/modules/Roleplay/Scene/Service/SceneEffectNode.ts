import { BlurFilter, Container, Sprite } from 'pixi.js';
import type { Texture } from 'pixi.js';
import type { SceneEffectCue } from '@/modules/Roleplay/Scene/Dto/SceneEffectCue';
import type { SceneEffectSheetTextures } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheetTextures';
import { SCENE_FX_DEFAULT_MODE, SCENE_FX_MODES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Проигрываемый запечённый эффект.
 *
 * Узел живёт в координатах поля: pivot листа посажен в точку удара, а кадры
 * меняются по времени, которое приходит от тикера сцены. Спрайт один (или
 * два в режиме гало) — геометрию сцены не трогаем, поэтому эффект не
 * пересобирает поле.
 */
export class SceneEffectNode {
  private readonly node = new Container();

  private readonly sprites: Sprite[] = [];

  private readonly frames: Texture[];

  private readonly fps: number;

  private readonly lastIndex: number;

  private elapsed = 0;

  private shown = -1;

  constructor(cue: SceneEffectCue, sheet: SceneEffectSheetTextures) {
    const spec = SCENE_FX_MODES[cue.mode ?? SCENE_FX_DEFAULT_MODE];
    // Итоговый масштаб уже посчитан рендерером под зум и режим: узел его не
    // пересчитывает, иначе поправка на читаемый размер применилась бы дважды.
    const scale = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;
    this.frames = sheet.frames;
    this.fps = sheet.fps;
    this.lastIndex = Math.max(0, sheet.frames.length - 1);
    this.node.position.set(cue.x, cue.y);
    // Удар направленного листа приходится в pivot, дуга уходит влево: поворот
    // вокруг pivot разворачивает её к предыдущей цели.
    this.node.rotation = cue.angle ?? 0;

    const anchorX = sheet.frame.w > 0 ? sheet.pivot.x / sheet.frame.w : 0.5;
    const anchorY = sheet.frame.h > 0 ? sheet.pivot.y / sheet.frame.h : 1;

    if (spec.glow > 0) {
      const halo = new Sprite();
      halo.anchor.set(anchorX, anchorY);
      halo.scale.set(scale);
      halo.alpha = 0.85;
      halo.blendMode = 'add';
      halo.filters = [new BlurFilter({ strength: spec.glow, quality: 2 })];
      this.sprites.push(halo);
      this.node.addChild(halo);
    }

    const body = new Sprite();
    body.anchor.set(anchorX, anchorY);
    body.scale.set(scale);
    body.blendMode = spec.additive ? 'add' : 'normal';
    this.sprites.push(body);
    this.node.addChild(body);
  }

  /** Группа для слоя эффектов. */
  get container(): Container {
    return this.node;
  }

  /**
   * Сдвигает время и меняет кадр.
   *
   * @returns `false`, когда лист кончился и узел пора снимать.
   */
  update(deltaSeconds: number): boolean {
    this.elapsed += Math.max(0, deltaSeconds);
    const index = Math.min(this.lastIndex, Math.max(0, Math.floor(this.elapsed * this.fps)));
    if (index !== this.shown) {
      this.shown = index;
      const texture = this.frames[index];
      for (const sprite of this.sprites) {
        sprite.texture = texture;
      }
    }

    return this.elapsed * this.fps < this.frames.length;
  }

  /** Снимает узел и его спрайты; текстуры листа общие и не уничтожаются. */
  destroy(): void {
    this.node.removeFromParent();
    this.node.destroy({ children: true, texture: false, textureSource: false });
    this.sprites.length = 0;
  }
}
