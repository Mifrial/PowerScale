import { ColorMatrixFilter, Container, Graphics, Sprite, Text, Texture } from 'pixi.js';
import type { ColorMatrix } from 'pixi.js';
import type { SceneFxHitPose } from '@/modules/Roleplay/Scene/Dto/SceneFxHitPose';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import { SCENE_ACTOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ACTOR';
import { SCENE_STANDEE_GEOMETRY } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_GEOMETRY';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';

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
  /** Базовый масштаб фигуры по модулю: отражение по взгляду накладывается поверх. */
  baseScaleX: number;
  baseScaleY: number;
  /** Высота самой фигуры без полей кадра: по ней висят подписи. */
  figureHeight: number;
  /** Ключ текущей картинки, тона и отражения: меняется — переставляем кадр. */
  figureKey: string;
  /** Фигура отражается: кадр 3/4 нарисован влево, манекен — по прежнему правилу. */
  mirrored: boolean;
  /** Белый силуэт для вспышки попадания; создаётся при первом ударе. */
  flash: Sprite | null;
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

/** Фильтр белого силуэта: RGB в единицу, альфа исходная. */
const WHITE_SILHOUETTE_MATRIX: ColorMatrix = [0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0];

/**
 * Актор: стендалка, тень и кольцо footprint со стрелкой facing.
 *
 * Всё рисуется в локальных координатах вокруг точки под ногами, поэтому
 * группа целиком вставляется в слой `decor` по `y` и сортируется вместе с
 * деревьями и травой. Фигура — painted-кадр набора по сектору взгляда или
 * процедурный манекен, пока кадры не загрузились.
 */
export class SceneActorService {
  private readonly standees: SceneStandeeService;

  private shadowTexture: Texture | null = null;

  private standeeTexture: Texture | null = null;

  private flashFilter: ColorMatrixFilter | null = null;

  /** Создаёт сервис; кэш кадров наборов можно подменить в тестах. */
  constructor(standees: SceneStandeeService = new SceneStandeeService()) {
    this.standees = standees;
  }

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

    const sprite = new Sprite(this.standee());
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
      baseScaleX: 1,
      baseScaleY: 1,
      figureHeight: height,
      figureKey: '',
      mirrored: false,
      flash: null,
      radius,
      zoom: 0,
      textResolution,
      selected: false,
      hovered: false,
      invalid: false,
      ghost: false,
      target: false,
    };
    this.applyFigure(painted, actor, height);
    this.update(painted, actor, zoom, textResolution);

    return painted;
  }

  /** Обновляет позицию, поворот стрелки, кольцо под зум и кадр фигуры. */
  update(painted: SceneActorPaint, actor: SceneActor, zoom: number, textResolution = 1): void {
    painted.node.position.set(actor.x, actor.y);
    // Скрытый перекрытием чужого этажа актор не рисуется, но остаётся в
    // списке: панель акторов и выбор ведущего его не теряют.
    painted.node.visible = actor.hidden !== true;
    painted.arrow.rotation = (actor.facing * Math.PI) / 180;
    this.applyFigure(painted, actor, painted.figureHeight);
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
    const labelBottom = -painted.figureHeight - SCENE_ACTOR.labelOffset;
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
    const flip = painted.mirrored ? -1 : 1;
    const scale = Math.max(0.001, zoom);
    painted.node.position.set(actor.x + pose.pushX + pose.shakeX / scale, actor.y + pose.pushY + pose.shakeY / scale);
    painted.sprite.scale.set(
      painted.baseScaleX * flip * (1 + pose.squash * 0.5),
      painted.baseScaleY * (1 - pose.squash),
    );
    painted.sprite.tint = this.mixTint(this.baseTint(actor), 0xffffff, pose.flash);
    this.applyFlash(painted, pose.flash);
  }

  /** Возвращает фигуру в исходное состояние после реакции. */
  resetHitPose(painted: SceneActorPaint, actor: SceneActor): void {
    const flip = painted.mirrored ? -1 : 1;
    painted.node.position.set(actor.x, actor.y);
    painted.sprite.scale.set(painted.baseScaleX * flip, painted.baseScaleY);
    painted.sprite.tint = this.baseTint(actor);
    this.applyFlash(painted, 0);
  }

  /**
   * Ставит кадр, тон и отражение по внешности и взгляду.
   *
   * Пока кадры набора не загрузились, рисуется манекен: актор не исчезает и не
   * мигает при подгрузке — просто меняется картинка в том же боксе.
   */
  private applyFigure(painted: SceneActorPaint, actor: SceneActor, height: number): void {
    const appearance = actor.appearance;
    const sector = this.standees.sectorOf(actor.facing);
    const frame = this.standees.frameOf(appearance, actor.facing);
    const tint = this.tintOf(actor, frame !== null);
    const mirrored = frame !== null ? frame.mirrored : this.looksLeft(actor.facing);
    const key = `${frame === null ? 'mannequin' : `pack:${appearance?.packCode ?? ''}:${sector}`}:${tint}:${mirrored ? 1 : 0}:${Math.round(height * 100)}`;
    painted.figureHeight = height;
    if (painted.figureKey === key) {
      return;
    }
    painted.figureKey = key;
    painted.mirrored = mirrored;

    const texture = frame?.texture ?? this.standee();
    painted.sprite.texture = texture;
    if (frame !== null) {
      const scale = height / SCENE_STANDEE_GEOMETRY.designHeight;
      painted.sprite.anchor.set(
        SCENE_STANDEE_GEOMETRY.anchorX / SCENE_STANDEE_GEOMETRY.canvasWidth,
        SCENE_STANDEE_GEOMETRY.anchorY / SCENE_STANDEE_GEOMETRY.canvasHeight,
      );
      painted.sprite.scale.set(scale * (mirrored ? -1 : 1), scale);
    } else {
      const width = height * (texture.width / Math.max(1, texture.height));
      painted.sprite.anchor.set(0.5, 1);
      painted.sprite.scale.set(
        (width / Math.max(1, texture.width)) * (mirrored ? -1 : 1),
        height / Math.max(1, texture.height),
      );
    }
    painted.sprite.tint = tint;
    painted.baseScaleX = Math.abs(painted.sprite.scale.x);
    painted.baseScaleY = Math.abs(painted.sprite.scale.y);
    if (painted.flash !== null) {
      this.syncFlash(painted);
    }
  }

  /** Тон фигуры: у кадра он белый, у манекена — цвет выбора, иначе тип фигуры. */
  private tintOf(actor: SceneActor, hasFrame: boolean): number {
    if (hasFrame) {
      return 0xffffff;
    }
    const appearance = actor.appearance;
    if (appearance === undefined) {
      return actor.tint;
    }

    // Набор ещё грузится: показываем нейтральный манекен, а не цвет типа фигуры.
    return appearance.variant === 'mannequin' && appearance.color !== null ? appearance.color : 0xffffff;
  }

  /** Цвет, от которого считается вспышка: тот же, что у фигуры. */
  private baseTint(actor: SceneActor): number {
    return this.tintOf(actor, this.standees.frameOf(actor.appearance, actor.facing) !== null);
  }

  /** Манекен отражается, когда взгляд уходит в левую половину экрана. */
  private looksLeft(facing: number): boolean {
    const normalized = ((facing % 360) + 360) % 360;

    return normalized > 90 && normalized < 270;
  }

  /**
   * Вспышка попадания белым силуэтом.
   *
   * Тинт на многоцветном кадре не даёт вспышки (умножение на белый ничего не
   * меняет), поэтому поверх фигуры лежит её же копия, окрашенная в белый
   * фильтром и включённая только на время удара.
   */
  private applyFlash(painted: SceneActorPaint, strength: number): void {
    const alpha = Math.min(1, Math.max(0, strength));
    if (alpha <= 0.001) {
      if (painted.flash !== null) {
        painted.flash.visible = false;
      }

      return;
    }
    const flash = this.ensureFlash(painted);
    this.syncFlash(painted);
    flash.visible = true;
    flash.alpha = alpha;
  }

  private ensureFlash(painted: SceneActorPaint): Sprite {
    if (painted.flash !== null) {
      return painted.flash;
    }
    const flash = new Sprite(painted.sprite.texture);
    flash.tint = 0xffffff;
    flash.filters = [this.whiteFilter()];
    flash.visible = false;
    const at = painted.node.getChildIndex(painted.sprite) + 1;
    painted.node.addChildAt(flash, Math.min(at, painted.node.children.length));
    painted.flash = flash;

    return flash;
  }

  /** Копирует у вспышки кадр, якорь, масштаб и поворот основной фигуры. */
  private syncFlash(painted: SceneActorPaint): void {
    const flash = painted.flash;
    if (flash === null) {
      return;
    }
    flash.texture = painted.sprite.texture;
    flash.anchor.copyFrom(painted.sprite.anchor);
    flash.position.copyFrom(painted.sprite.position);
    flash.scale.copyFrom(painted.sprite.scale);
    flash.rotation = painted.sprite.rotation;
  }

  private whiteFilter(): ColorMatrixFilter {
    if (this.flashFilter === null) {
      const filter = new ColorMatrixFilter();
      filter.matrix = WHITE_SILHOUETTE_MATRIX;
      this.flashFilter = filter;
    }

    return this.flashFilter;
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

  /** Процедурный манекен: силуэт стоящей фигуры без пола и предметов. */
  private standee(): Texture {
    if (this.standeeTexture !== null) {
      return this.standeeTexture;
    }

    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 256;
    const context = canvas.getContext('2d');
    if (context !== null) {
      // Фигура занимает весь холст: рост спрайта равен росту актора.
      // Плащ: расширяется к полу, читается как фигура в рост.
      context.fillStyle = '#d7dde8';
      context.beginPath();
      context.moveTo(34, 256);
      context.quadraticCurveTo(20, 200, 32, 96);
      context.quadraticCurveTo(40, 72, 60, 66);
      context.lineTo(68, 66);
      context.quadraticCurveTo(88, 72, 96, 96);
      context.quadraticCurveTo(108, 200, 94, 256);
      context.closePath();
      context.fill();

      // Плечи и опущенные руки: силуэт не «столбик», а фигура.
      context.beginPath();
      context.moveTo(32, 96);
      context.quadraticCurveTo(24, 112, 26, 164);
      context.lineTo(34, 164);
      context.quadraticCurveTo(32, 116, 38, 100);
      context.closePath();
      context.fill();
      context.beginPath();
      context.moveTo(96, 96);
      context.quadraticCurveTo(104, 112, 102, 164);
      context.lineTo(94, 164);
      context.quadraticCurveTo(96, 116, 90, 100);
      context.closePath();
      context.fill();

      // Голова и шея: верх фигуры у края холста.
      context.fillStyle = '#e8eef7';
      context.fillRect(57, 52, 14, 18);
      context.beginPath();
      context.arc(64, 32, 25, 0, Math.PI * 2);
      context.fill();

      // Пояс и центральная складка: объём без второго цвета.
      context.strokeStyle = 'rgba(92, 104, 120, 0.55)';
      context.lineWidth = 4;
      context.beginPath();
      context.moveTo(38, 158);
      context.lineTo(90, 158);
      context.stroke();
      context.strokeStyle = 'rgba(92, 104, 120, 0.3)';
      context.lineWidth = 3;
      context.beginPath();
      context.moveTo(64, 96);
      context.lineTo(64, 250);
      context.stroke();

      // Ступни: якорь фигуры читается на кольце.
      context.fillStyle = '#b9c2d0';
      context.beginPath();
      context.ellipse(52, 250, 12, 6, 0, 0, Math.PI * 2);
      context.fill();
      context.beginPath();
      context.ellipse(76, 250, 12, 6, 0, 0, Math.PI * 2);
      context.fill();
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
