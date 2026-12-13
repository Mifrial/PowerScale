import { ColorMatrixFilter, Container, Graphics, Sprite, Text, Texture } from 'pixi.js';
import type { ColorMatrix } from 'pixi.js';
import type { SceneFxHitPose } from '@/modules/Roleplay/Scene/Dto/SceneFxHitPose';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';
import type { SceneEffectSheetTextures } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheetTextures';
import { SCENE_ACTOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ACTOR';
import { SCENE_FX_ACTOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';
import { sceneBodyHeight } from '@/modules/Roleplay/Scene/Service/SceneSight';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';

/** Зацикленная аура: спрайт на листе состояния и его фаза. */
export interface SceneActorAuraPaint {
  sprite: Sprite;
  sheet: SceneEffectSheetTextures;
  /** Время с начала цикла, секунды. */
  elapsed: number;
  /** Показанный кадр; -1 — ни одного. */
  frame: number;
  /** Спрайт в слое перед фигурой; null — ещё не выбран. */
  front: boolean | null;
  /** Масштаб, под который выставлен спрайт. */
  scale: number;
}

/** Нарисованный актор: группа для Y-сортировки и части для обновления. */
export interface SceneActorPaint {
  node: Container;
  /** Слой ауры за фигурой. */
  auraBack: Container;
  /** Слой ауры перед фигурой. */
  auraFront: Container;
  /** Аура состояния; null — не нарисована. */
  aura: SceneActorAuraPaint | null;
  ring: Graphics;
  arrow: Graphics;
  shadow: Sprite;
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
  /** Разрешение сцены, под которое нарисован актор. */
  resolution: number;
  /** Ключ текущей картинки, тона и отражения: меняется — переставляем кадр. */
  figureKey: string;
  /** Фигура отражается: кадр 3/4 нарисован влево, манекен — по прежнему правилу. */
  mirrored: boolean;
  /** Белый силуэт для вспышки попадания; создаётся при первом ударе. */
  flash: Sprite | null;
  /** Радиус описывающего круга в единицах сцены. */
  radius: number;
  /** База фигуры: эллипс или капсула; null — старый круг по `radius`. */
  base: SceneBase | null;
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
    const height = actor.height ?? sceneBodyHeight(base);
    const radius = actor.radius > 0 ? actor.radius : base * SCENE_ACTOR.radiusIpari;
    const node = new Container();
    node.position.set(actor.x, actor.y);

    const shadow = new Sprite(this.shadow());
    shadow.anchor.set(0.5, 0.5);
    shadow.width = height * SCENE_ACTOR.shadowWidth;
    shadow.height = height * SCENE_ACTOR.shadowHeight;
    shadow.alpha = SCENE_ACTOR.shadowAlpha;
    node.addChild(shadow);

    // Аура состояния живёт по обе стороны фигуры: шар электрозаряда уходит
    // за тело и возвращается перед ним, поэтому слоёв два.
    const auraBack = new Container();
    node.addChild(auraBack);

    const sprite = new Sprite(this.standee());
    node.addChild(sprite);

    const auraFront = new Container();
    node.addChild(auraFront);

    // Кольцо и стрелка рисуются поверх стендалки: иначе их верхняя половина
    // прячется за телом, и по фигуре не видно, куда она смотрит.
    const ring = new Graphics();
    node.addChild(ring);

    const arrow = new Graphics();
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
      auraBack,
      auraFront,
      aura: null,
      ring,
      arrow,
      shadow,
      sprite,
      label,
      labelValue: actor.label,
      caption,
      captionValue: actor.caption?.text ?? '',
      captionAlert: actor.caption?.alert === true,
      baseScaleX: 1,
      baseScaleY: 1,
      figureHeight: height,
      resolution: base,
      figureKey: '',
      mirrored: false,
      flash: null,
      radius,
      base: actor.base ?? null,
      zoom: -1,
      textResolution,
      selected: false,
      hovered: false,
      invalid: false,
      ghost: false,
      target: false,
    };
    this.applyFigure(painted, actor, height);
    this.syncShadow(painted);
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
    const bodyHeight = actor.height ?? sceneBodyHeight(painted.resolution);
    const radius = actor.radius > 0 ? actor.radius : painted.radius;
    const base = actor.base ?? null;
    const geometryChanged = radius !== painted.radius || !this.sameBase(painted.base, base);
    if (geometryChanged) {
      painted.radius = radius;
      painted.base = base;
    }
    // Высота могла измениться без базы: кадр и подписи пересчитываются всегда.
    this.applyFigure(painted, actor, bodyHeight);
    this.syncShadow(painted);
    // Начало стрелки зависит от fixed-базы и взгляда, поэтому пересчитывается всегда.
    this.drawArrow(painted, actor.facing);
    const selected = actor.selected === true;
    const hovered = actor.hovered === true;
    const invalid = actor.invalid === true;
    const ghost = actor.ghost === true;
    const target = actor.target === true;
    if (
      // Кольцо перерисовывается при заметной смене зума: на каждый тик колеса
      // геометрия окружности не нужна, на экране разница долей пикселя.
      geometryChanged ||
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
      this.drawRing(painted, zoom, actor.facing, { selected, hovered, invalid, target });
    }

    const underDeck = actor.underDeck === true;
    const alpha = ghost ? SCENE_ACTOR.ghostAlpha : underDeck ? SCENE_ACTOR.underDeckAlpha : 1;
    painted.sprite.alpha = alpha;
    painted.arrow.alpha = alpha;
    // Состояние сняли — аура уходит; состояние есть — подгоняем под фигуру.
    if (actor.aura === undefined) {
      this.removeAura(painted);
    } else {
      this.syncAuraStyle(painted, alpha);
    }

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
    const labelBottom = painted.sprite.position.y - painted.figureHeight - SCENE_ACTOR.labelOffset;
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
   * Вешает зацикленную ауру состояния на фигуру.
   *
   * Повторный вызов с тем же листом ничего не делает: `paintActors` зовёт его
   * на каждую пересборку модели, а текстуры листа общие.
   *
   * @param painted Нарисованный актор.
   * @param sheet Загруженный лист ауры.
   */
  setAura(painted: SceneActorPaint, sheet: SceneEffectSheetTextures): void {
    if (painted.aura?.sheet === sheet) {
      return;
    }
    this.removeAura(painted);

    const sprite = new Sprite(sheet.frames[0]);
    sprite.anchor.set(
      sheet.frame.w > 0 ? sheet.pivot.x / sheet.frame.w : 0.5,
      sheet.frame.h > 0 ? sheet.pivot.y / sheet.frame.h : 1,
    );
    painted.auraBack.addChild(sprite);
    painted.aura = {
      sprite,
      sheet,
      elapsed: 0,
      frame: -1,
      front: null,
      scale: 0,
    };
    this.syncAuraStyle(painted, painted.sprite.alpha);
    this.applyAuraFrame(painted, 0, sheet.orbitFront?.[0] ?? true);
  }

  /**
   * Двигает ауру по времени и перекладывает её между слоями.
   *
   * Шар идёт по орбите: кадры, где он движется вправо, рисуются перед
   * фигурой, остальные — за ней. Так вращение читается в плоской сцене.
   *
   * @param painted Нарисованный актор.
   * @param deltaSeconds Секунды с прошлого кадра.
   */
  updateAura(painted: SceneActorPaint, deltaSeconds: number): void {
    const aura = painted.aura;
    if (aura === null || aura.sheet.frames.length === 0) {
      return;
    }
    const fps = Math.max(1, aura.sheet.fps);
    const duration = aura.sheet.frames.length / fps;
    aura.elapsed = (aura.elapsed + Math.max(0, deltaSeconds)) % duration;
    const index = Math.min(aura.sheet.frames.length - 1, Math.floor(aura.elapsed * fps));
    const front = aura.sheet.orbitFront?.[index] ?? true;
    if (index !== aura.frame || front !== aura.front) {
      this.applyAuraFrame(painted, index, front);
    }
    this.syncAuraStyle(painted, painted.sprite.alpha);
  }

  /** Снимает ауру с фигуры: состояние закончилось или фигура ушла. */
  removeAura(painted: SceneActorPaint): void {
    const aura = painted.aura;
    if (aura === null) {
      return;
    }
    aura.sprite.removeFromParent();
    aura.sprite.destroy({ texture: false, textureSource: false });
    painted.aura = null;
  }

  /** Ставит кадр и выбирает слой — за фигурой или перед ней. */
  private applyAuraFrame(painted: SceneActorPaint, index: number, front: boolean): void {
    const aura = painted.aura;
    if (aura === null) {
      return;
    }
    aura.frame = index;
    aura.front = front;
    aura.sprite.texture = aura.sheet.frames[index] ?? aura.sheet.frames[0];
    const parent = front ? painted.auraFront : painted.auraBack;
    if (aura.sprite.parent !== parent) {
      parent.addChild(aura.sprite);
    }
  }

  /** Подгоняет ауру под рост фигуры и прозрачность актора. */
  private syncAuraStyle(painted: SceneActorPaint, alpha: number): void {
    const aura = painted.aura;
    if (aura === null) {
      return;
    }
    const scale = (painted.figureHeight / SCENE_FX_ACTOR.bodyHeight) * aura.sheet.orbitScale;
    if (Math.abs(aura.scale - scale) > 0.0001) {
      aura.scale = scale;
      aura.sprite.scale.set(scale);
    }
    aura.sprite.alpha = alpha;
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
    const visualHeight = frame === null ? height : height * frame.scale;
    const key = frame === null
      ? `mannequin:${tint}:${mirrored ? 1 : 0}:${Math.round(height * 100)}`
      : `pack:${appearance?.packCode ?? ''}:${sector}:${frame.publicId}:${frame.revision}:${tint}:${mirrored ? 1 : 0}:${Math.round(height * 100)}:${frame.scale}:${frame.offsetX}:${frame.offsetY}`;
    painted.figureHeight = visualHeight;
    if (painted.figureKey === key) {
      return;
    }
    painted.figureKey = key;
    painted.mirrored = mirrored;

    const texture = frame?.texture ?? this.standee();
    painted.sprite.texture = texture;
    if (frame !== null) {
      const geometry = frame.geometry;
      const scale = (height / geometry.designHeight) * frame.scale;
      const flip = mirrored ? -1 : 1;
      painted.sprite.anchor.set(
        geometry.anchorX / geometry.canvasWidth,
        geometry.anchorY / geometry.canvasHeight,
      );
      painted.sprite.scale.set(scale * flip, scale);
      painted.sprite.position.set(frame.offsetX * scale * flip, frame.offsetY * scale);
    } else {
      const width = height * (texture.width / Math.max(1, texture.height));
      painted.sprite.anchor.set(0.5, 1);
      painted.sprite.scale.set(
        (width / Math.max(1, texture.width)) * (mirrored ? -1 : 1),
        height / Math.max(1, texture.height),
      );
      painted.sprite.position.set(0, 0);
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

  /** Обновляет размер тени под текущую высоту фигуры. */
  private syncShadow(painted: SceneActorPaint): void {
    painted.shadow.width = painted.figureHeight * SCENE_ACTOR.shadowWidth;
    painted.shadow.height = painted.figureHeight * SCENE_ACTOR.shadowHeight;
  }

  /** Сравнивает базы без учёта ссылок и порядка полей. */
  private sameBase(left: SceneBase | null, right: SceneBase | null): boolean {
    if (left === null || right === null) {
      return left === right;
    }

    return left.shape === right.shape
      && left.width === right.width
      && left.depth === right.depth
      && left.length === right.length
      && left.orientation === right.orientation
      && left.angle === right.angle;
  }

  /**
   * Стрелка начинается на границе базы и смотрит по взгляду.
   *
   * Локальная ось стрелки — +X: в сцене facing отсчитывается от +X,
   * поэтому при rotation = facing стрелка смотрит ровно по взгляду.
   */
  private drawArrow(painted: SceneActorPaint, facing: number): void {
    painted.arrow.clear();
    const length = painted.resolution * SCENE_ACTOR.arrowIpari;
    const half = (painted.resolution * SCENE_ACTOR.arrowWidthIpari) / 2;
    const start = this.baseEdgeDistance(painted.base, painted.radius, facing);
    painted.arrow.poly([start, -half, start, half, start + length, 0]);
    painted.arrow.fill({ color: SCENE_ACTOR.arrowColor, alpha: SCENE_ACTOR.arrowAlpha });
  }

  /** Расстояние от центра до границы базы по направлению взгляда. */
  private baseEdgeDistance(base: SceneBase | null, radius: number, facing: number): number {
    if (base === null) {
      return radius;
    }

    const width = Math.max(1, base.width);
    const depth = Math.max(1, base.depth);
    const rotation = this.baseRotation(base, facing);
    const delta = ((facing * Math.PI) / 180) - rotation;
    const dx = Math.cos(delta);
    const dy = Math.sin(delta);
    if (base.shape === 'capsule') {
      return this.capsuleEdgeDistance(width, Math.max(width, base.length ?? depth), dx, dy);
    }

    const a = width / 2;
    const b = depth / 2;
    const denominator = Math.sqrt((dx / a) ** 2 + (dy / b) ** 2);
    if (denominator < 1e-9) {
      return Math.max(a, b);
    }

    return 1 / denominator;
  }

  /** Пересечение луча из центра капсулы с её границей. */
  private capsuleEdgeDistance(width: number, length: number, dx: number, dy: number): number {
    const radius = width / 2;
    const half = Math.max(0, length / 2 - radius);
    let distance = Number.POSITIVE_INFINITY;
    if (Math.abs(dx) > 1e-9) {
      const side = radius / Math.abs(dx);
      if (Math.abs(side * dy) <= half) {
        distance = Math.min(distance, side);
      }
    }

    const centerY = dy >= 0 ? half : -half;
    const projection = dy * centerY;
    const discriminant = projection * projection - (centerY * centerY - radius * radius);
    if (discriminant >= 0) {
      const cap = projection + Math.sqrt(discriminant);
      if (cap > 0) {
        distance = Math.min(distance, cap);
      }
    }

    return Number.isFinite(distance) ? distance : radius;
  }

  /** Поворот локальных осей базы: ширина по X, глубина по Y до поворота. */
  private baseRotation(base: SceneBase, facing: number): number {
    if (base.orientation === 'facing') {
      return ((facing * Math.PI) / 180) - Math.PI / 2;
    }

    return ((base.angle ?? 0) * Math.PI) / 180;
  }

  /** Кольцо footprint: база в сцене, толщина — постоянная на экране. */
  private drawRing(
    painted: SceneActorPaint,
    zoom: number,
    facing: number,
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
      this.traceBase(painted, facing);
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
    this.traceBase(painted, facing);
    painted.ring.stroke({ color, width, alpha });
  }

  /** Рисует контур базы в локальных координатах актора. */
  private traceBase(painted: SceneActorPaint, facing: number): void {
    const base = painted.base;
    if (base === null) {
      painted.ring.rotation = 0;
      painted.ring.circle(0, 0, painted.radius);

      return;
    }

    const width = Math.max(1, base.width);
    const depth = Math.max(1, base.depth);
    painted.ring.rotation = this.baseRotation(base, facing);
    if (base.shape === 'capsule') {
      const length = Math.max(width, base.length ?? depth);
      painted.ring.roundRect(-width / 2, -length / 2, width, length, width / 2);

      return;
    }

    painted.ring.ellipse(0, 0, width / 2, depth / 2);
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
