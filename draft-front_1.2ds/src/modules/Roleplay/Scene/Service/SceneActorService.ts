import { Container, Graphics, Sprite, Text, Texture } from 'pixi.js';
import type { SceneFxHitPose } from '@/modules/Roleplay/Scene/Dto/SceneFxHitPose';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import { SCENE_ACTOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ACTOR';

/** Нарисованный актор: группа для Y-сортировки и части для обновления. */
export interface SceneActorPaint {
  node: Container;
  ring: Graphics;
  arrow: Graphics;
  sprite: Sprite;
  label: Text;
  labelValue: string;
  /** Вторая строка под именем: ОД или состояние. */
  caption: Text;
  captionValue: string;
  captionAlert: boolean;
  /** Базовый масштаб стендалки до реакции на удар и отражения по facing. */
  baseScaleX: number;
  baseScaleY: number;
  /** Радиус кольца в единицах сцены. */
  radius: number;
  /** Зум, под который нарисована толщина кольца. */
  zoom: number;
  /** Плотность экрана, под которую растрирована подпись. */
  textResolution: number;
  selected: boolean;
  hovered: boolean;
  invalid: boolean;
  ghost: boolean;
  target: boolean;
}

/**
 * Актор: стендалка, тень и кольцо footprint со стрелкой facing.
 *
 * Всё рисуется в локальных координатах вокруг точки под ногами, поэтому
 * группа целиком вставляется в слой `decor` по `y` и сортируется вместе с
 * деревьями и травой. Стендалка процедурная: заглушка до ассетов персонажей.
 */
export class SceneActorService {
  private shadowTexture: Texture | null = null;

  private standeeTexture: Texture | null = null;

  /** Собирает группу актора. */
  paint(actor: SceneActor, resolution: number, zoom: number, textResolution = 1): SceneActorPaint {
    const base = Math.max(1, resolution);
    const height = base * SCENE_ACTOR.heightIpari;
    const radius = actor.radius > 0 ? actor.radius : base * SCENE_ACTOR.radiusIpari;
    const node = new Container();
    node.position.set(actor.x, actor.y);

    const shadow = new Sprite(this.shadow());
    shadow.anchor.set(0.5, 0.5);
    shadow.width = height * SCENE_ACTOR.shadowWidth;
    shadow.height = height * SCENE_ACTOR.shadowHeight;
    shadow.alpha = SCENE_ACTOR.shadowAlpha;
    node.addChild(shadow);

    const standee = this.standee();
    const sprite = new Sprite(standee);
    sprite.anchor.set(0.5, 1);
    sprite.width = height * (standee.width / Math.max(1, standee.height));
    sprite.height = height;
    sprite.tint = actor.tint;
    node.addChild(sprite);

    // Кольцо и стрелка рисуются поверх стендалки: иначе их верхняя половина
    // прячется за телом, и по фигуре не видно, куда она смотрит.
    const ring = new Graphics();
    node.addChild(ring);

    const arrow = new Graphics();
    const length = base * SCENE_ACTOR.arrowIpari;
    const half = (base * SCENE_ACTOR.arrowWidthIpari) / 2;
    // Локальная ось стрелки — +X: в сцене facing отсчитывается от +X,
    // поэтому при rotation = facing стрелка смотрит ровно по взгляду.
    const tip = radius + length;
    arrow.poly([radius, -half, radius, half, tip, 0]);
    arrow.fill({ color: SCENE_ACTOR.arrowColor, alpha: SCENE_ACTOR.arrowAlpha });
    node.addChild(arrow);

    const label = new Text({
      text: actor.label,
      style: {
        fontFamily: 'Arial, sans-serif',
        fontSize: SCENE_ACTOR.labelFontSize,
        fill: SCENE_ACTOR.labelColor,
        stroke: { color: SCENE_ACTOR.labelStrokeColor, width: SCENE_ACTOR.labelStrokeWidth },
        align: 'center',
      },
      resolution: textResolution,
    });
    label.anchor.set(0.5, 1);
    node.addChild(label);

    const caption = new Text({
      text: actor.caption?.text ?? '',
      style: {
        fontFamily: 'Arial, sans-serif',
        fontSize: SCENE_ACTOR.captionFontSize,
        fill: actor.caption?.alert === true ? SCENE_ACTOR.captionAlertColor : SCENE_ACTOR.captionColor,
        stroke: { color: SCENE_ACTOR.labelStrokeColor, width: SCENE_ACTOR.captionStrokeWidth },
        align: 'center',
      },
      resolution: textResolution,
    });
    caption.anchor.set(0.5, 1);
    node.addChild(caption);

    const painted: SceneActorPaint = {
      node,
      ring,
      arrow,
      sprite,
      label,
      labelValue: actor.label,
      caption,
      captionValue: actor.caption?.text ?? '',
      captionAlert: actor.caption?.alert === true,
      baseScaleX: Math.abs(sprite.scale.x),
      baseScaleY: Math.abs(sprite.scale.y),
      radius,
      zoom: 0,
      textResolution,
      selected: false,
      hovered: false,
      invalid: false,
      ghost: false,
      target: false,
    };
    this.update(painted, actor, zoom, textResolution);

    return painted;
  }

  /** Обновляет позицию, поворот стрелки, кольцо под зум и отражение стендалки. */
  update(painted: SceneActorPaint, actor: SceneActor, zoom: number, textResolution = 1): void {
    painted.node.position.set(actor.x, actor.y);
    // Скрытый перекрытием чужого этажа актор не рисуется, но остаётся в
    // списке: панель акторов и выбор ведущего его не теряют.
    painted.node.visible = actor.hidden !== true;
    painted.arrow.rotation = (actor.facing * Math.PI) / 180;
    // Смотрит влево — отражаем стендалку; кольцо и стрелка показывают точный угол.
    const looksLeft = actor.facing > 90 && actor.facing < 270;
    painted.sprite.scale.x = Math.abs(painted.sprite.scale.x) * (looksLeft ? -1 : 1);
    const selected = actor.selected === true;
    const hovered = actor.hovered === true;
    const invalid = actor.invalid === true;
    const ghost = actor.ghost === true;
    const target = actor.target === true;
    if (
      // Кольцо перерисовывается при заметной смене зума: на каждый тик колеса
      // геометрия окружности не нужна, на экране разница долей пикселя.
      Math.abs(painted.zoom - zoom) > Math.max(0.0001, zoom * 0.02) ||
      painted.selected !== selected ||
      painted.hovered !== hovered ||
      painted.invalid !== invalid ||
      painted.ghost !== ghost ||
      painted.target !== target
    ) {
      painted.zoom = zoom;
      painted.selected = selected;
      painted.hovered = hovered;
      painted.invalid = invalid;
      painted.ghost = ghost;
      painted.target = target;
      this.drawRing(painted, zoom, { selected, hovered, invalid, target });
    }

    const underDeck = actor.underDeck === true;
    const alpha = ghost ? SCENE_ACTOR.ghostAlpha : underDeck ? SCENE_ACTOR.underDeckAlpha : 1;
    painted.sprite.alpha = alpha;
    painted.arrow.alpha = alpha;

    const label = actor.label ?? '';
    const caption = actor.caption ?? null;
    const captionText = caption?.text ?? '';
    const captionAlert = caption?.alert === true;
    if (painted.textResolution !== textResolution) {
      painted.textResolution = textResolution;
      painted.label.resolution = textResolution;
      painted.caption.resolution = textResolution;
    }
    if (painted.labelValue !== label) {
      painted.label.text = label;
      painted.labelValue = label;
    }
    if (painted.captionValue !== captionText) {
      painted.caption.text = captionText;
      painted.captionValue = captionText;
    }
    if (painted.captionAlert !== captionAlert) {
      painted.captionAlert = captionAlert;
      painted.caption.style.fill = captionAlert ? SCENE_ACTOR.captionAlertColor : SCENE_ACTOR.captionColor;
    }
    painted.label.visible = label !== '';
    painted.caption.visible = captionText !== '';
    // Размер подписей остаётся одинаковым на экране при любом зуме карты.
    const scale = 1 / Math.max(0.001, zoom);
    const labelBottom = -painted.sprite.height - SCENE_ACTOR.labelOffset;
    painted.caption.position.set(0, labelBottom);
    painted.caption.scale.set(scale);
    painted.caption.alpha = alpha;
    // Имя поднимается над второй строкой; без неё остаётся на прежнем месте.
    const captionLift = captionText === '' ? 0 : (SCENE_ACTOR.captionLineHeight + SCENE_ACTOR.captionGap) * scale;
    painted.label.position.set(0, labelBottom - captionLift);
    painted.label.scale.set(scale);
    painted.label.alpha = alpha;
  }

  /**
   * Поза попадания: дрожь, толчок, вспышка и сплющивание.
   *
   * Тряска задана в экранных пикселях, поэтому делится на зум: на крупном
   * плане фигура дрожит на те же пиксели, а не разъезжается.
   */
  applyHitPose(painted: SceneActorPaint, actor: SceneActor, pose: SceneFxHitPose, zoom: number): void {
    const flip = actor.facing > 90 && actor.facing < 270 ? -1 : 1;
    const scale = Math.max(0.001, zoom);
    painted.node.position.set(actor.x + pose.pushX + pose.shakeX / scale, actor.y + pose.pushY + pose.shakeY / scale);
    painted.sprite.scale.set(
      painted.baseScaleX * flip * (1 + pose.squash * 0.5),
      painted.baseScaleY * (1 - pose.squash),
    );
    painted.sprite.tint = this.mixTint(actor.tint, 0xffffff, pose.flash);
  }

  /** Возвращает фигуру в исходное состояние после реакции. */
  resetHitPose(painted: SceneActorPaint, actor: SceneActor): void {
    const flip = actor.facing > 90 && actor.facing < 270 ? -1 : 1;
    painted.node.position.set(actor.x, actor.y);
    painted.sprite.scale.set(painted.baseScaleX * flip, painted.baseScaleY);
    painted.sprite.tint = actor.tint;
  }

  /** Смешивает цвет фигуры с белым: доля 0 — исходный тон, 1 — чистый белый. */
  private mixTint(from: number, to: number, share: number): number {
    const k = Math.min(1, Math.max(0, share));
    const mix = (shift: number): number => {
      const a = (from >> shift) & 0xff;
      const b = (to >> shift) & 0xff;

      return Math.round(a + (b - a) * k);
    };

    return (mix(16) << 16) | (mix(8) << 8) | mix(0);
  }

  /** Кольцо footprint: радиус в сцене, толщина — постоянная на экране. */
  private drawRing(
    painted: SceneActorPaint,
    zoom: number,
    state: { selected: boolean; hovered: boolean; invalid: boolean; target: boolean },
  ): void {
    painted.ring.clear();
    const scale = Math.max(0.001, zoom);
    const width = SCENE_ACTOR.ringPixels / scale;
    const glow = state.invalid
      ? {
          color: SCENE_ACTOR.invalidGlowColor,
          pixels: SCENE_ACTOR.invalidGlowPixels,
          alpha: SCENE_ACTOR.invalidGlowAlpha,
        }
      : state.target
        ? {
            color: SCENE_ACTOR.targetGlowColor,
            pixels: SCENE_ACTOR.targetGlowPixels,
            alpha: SCENE_ACTOR.targetGlowAlpha,
          }
        : state.hovered
          ? {
              color: SCENE_ACTOR.hoverGlowColor,
              pixels: SCENE_ACTOR.hoverGlowPixels,
              alpha: SCENE_ACTOR.hoverGlowAlpha,
            }
          : null;
    if (glow !== null) {
      painted.ring.circle(0, 0, painted.radius);
      painted.ring.stroke({ color: glow.color, width: width + glow.pixels / scale, alpha: glow.alpha });
    }
    const color = state.invalid
      ? SCENE_ACTOR.invalidRingColor
      : state.target
        ? SCENE_ACTOR.targetRingColor
        : state.hovered
          ? SCENE_ACTOR.hoverRingColor
          : state.selected
            ? SCENE_ACTOR.selectedRingColor
            : SCENE_ACTOR.ringColor;
    const alpha = state.invalid
      ? SCENE_ACTOR.invalidRingAlpha
      : state.target
        ? SCENE_ACTOR.targetRingAlpha
        : state.hovered
          ? SCENE_ACTOR.hoverRingAlpha
          : state.selected
            ? SCENE_ACTOR.selectedRingAlpha
            : SCENE_ACTOR.ringAlpha;
    painted.ring.circle(0, 0, painted.radius);
    painted.ring.stroke({ color, width, alpha });
  }

  /** Мягкая тень под ногами. */
  private shadow(): Texture {
    if (this.shadowTexture !== null) {
      return this.shadowTexture;
    }

    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 64;
    const context = canvas.getContext('2d');
    if (context !== null) {
      const gradient = context.createRadialGradient(64, 32, 0, 64, 32, 64);
      gradient.addColorStop(0, 'rgba(0, 0, 0, 0.9)');
      gradient.addColorStop(1, 'rgba(0, 0, 0, 0)');
      context.fillStyle = gradient;
      context.fillRect(0, 0, 128, 64);
    }

    this.shadowTexture = Texture.from(canvas);

    return this.shadowTexture;
  }

  /** Процедурная заглушка стендалки: плащ, голова и пояс. */
  private standee(): Texture {
    if (this.standeeTexture !== null) {
      return this.standeeTexture;
    }

    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 256;
    const context = canvas.getContext('2d');
    if (context !== null) {
      // Плащ.
      context.fillStyle = '#d7dde8';
      context.beginPath();
      context.moveTo(38, 252);
      context.quadraticCurveTo(20, 168, 44, 120);
      context.quadraticCurveTo(64, 96, 84, 120);
      context.quadraticCurveTo(108, 168, 90, 252);
      context.closePath();
      context.fill();

      // Голова.
      context.fillStyle = '#e8eef7';
      context.beginPath();
      context.arc(64, 80, 24, 0, Math.PI * 2);
      context.fill();

      // Пояс и складки: объём без второго цвета.
      context.strokeStyle = 'rgba(92, 104, 120, 0.55)';
      context.lineWidth = 4;
      context.beginPath();
      context.moveTo(38, 180);
      context.lineTo(90, 180);
      context.stroke();
      context.strokeStyle = 'rgba(92, 104, 120, 0.3)';
      context.lineWidth = 3;
      context.beginPath();
      context.moveTo(64, 126);
      context.lineTo(64, 248);
      context.stroke();
    }

    const texture = Texture.from(canvas);
    texture.source.style.addressMode = 'clamp-to-edge';
    texture.source.style.mipmapFilter = 'linear';
    texture.source.style.maxAnisotropy = 4;
    texture.source.style.update();
    texture.source.autoGenerateMipmaps = true;
    this.standeeTexture = texture;

    return texture;
  }
}
