import { Texture } from 'pixi.js';
import { describe, expect, it } from 'vitest';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneEffectSheetTextures } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheetTextures';
import { SCENE_ACTOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ACTOR';
import { SceneActorService } from '@/modules/Roleplay/Scene/Service/SceneActorService';

/** Толщина обводки кольца из инструкций Pixi. */
const strokeWidth = (painted: ReturnType<SceneActorService['paint']>): number => {
  const instruction = painted.ring.context.instructions[0];

  return instruction.action === 'stroke' ? instruction.data.style.width : 0;
};

const ringStrokes = (painted: ReturnType<SceneActorService['paint']>) =>
  painted.ring.context.instructions
    .filter((instruction) => instruction.action === 'stroke')
    .map((instruction) => instruction.data.style);

const actor = (overrides: Partial<SceneActor> = {}): SceneActor => ({
  id: 1,
  x: 10,
  y: 20,
  facing: 0,
  radius: 8,
  tint: 0xffffff,
  label: 'Тест',
  ...overrides,
});

const auraSheet = (orbitFront: boolean[] = [false, true]): SceneEffectSheetTextures => ({
  frames: [Texture.WHITE, Texture.WHITE],
  fps: 2,
  frame: { x: 0, y: 0, w: 100, h: 100 },
  pivot: { x: 50, y: 100 },
  loop: true,
  orbitFront,
  orbitScale: 0.55,
  reach: 50,
});

describe('SceneActorService', () => {
  const service = new SceneActorService();

  it('собирает группу: тень, слои ауры, стендалка, кольцо, стрелка и подписи', () => {
    const painted = service.paint(actor(), 64, 1);

    expect(painted.node.children.length).toBe(8);
    expect(painted.node.position.x).toBe(10);
    expect(painted.node.position.y).toBe(20);
  });

  it('вешает ауру и перекладывает её между слоями по кадрам', () => {
    const painted = service.paint(actor({ aura: { id: 'electrocharge', strength: 1 } }), 64, 1);
    const sheet = auraSheet();

    service.setAura(painted, sheet);
    expect(painted.aura?.sprite.parent).toBe(painted.auraBack);
    expect(painted.aura?.sprite.scale.x).toBeCloseTo((painted.figureHeight / 38) * 0.55);

    service.updateAura(painted, 0.6);
    expect(painted.aura?.front).toBe(true);
    expect(painted.aura?.sprite.parent).toBe(painted.auraFront);

    service.updateAura(painted, 0.6);
    expect(painted.aura?.front).toBe(false);
    expect(painted.aura?.sprite.parent).toBe(painted.auraBack);

    service.update(painted, actor(), 1);
    expect(painted.aura).toBeNull();
  });

  it('кладёт кольцо под стендалку, а стрелку оставляет поверх', () => {
    const painted = service.paint(actor(), 64, 1);
    const children = painted.node.children;

    expect(children.indexOf(painted.ring)).toBeLessThan(children.indexOf(painted.sprite));
    expect(children.indexOf(painted.arrow)).toBeGreaterThan(children.indexOf(painted.sprite));
  });

  it('держит толщину кольца постоянной на экране', () => {
    const painted = service.paint(actor(), 64, 0.1);
    const thin = strokeWidth(painted);

    service.update(painted, actor(), 1);
    const thick = strokeWidth(painted);

    expect(thin).toBeCloseTo(20);
    expect(thick).toBeCloseTo(2);
  });

  it('поворачивает стрелку по facing', () => {
    const painted = service.paint(actor(), 64, 1);
    service.update(painted, actor({ facing: 90 }), 1);

    expect(painted.arrow.rotation).toBeCloseTo(Math.PI / 2);
  });

  it('рисует стрелку вдоль взгляда, а не поперёк', () => {
    const painted = service.paint(actor({ facing: 0 }), 64, 1);
    const bounds = painted.arrow.getBounds();

    expect(bounds.width).toBeGreaterThan(bounds.height);
    expect(bounds.x).toBeGreaterThanOrEqual(actor().x);
  });

  it('отражает стендалку, когда актор смотрит влево', () => {
    const painted = service.paint(actor(), 64, 1);
    service.update(painted, actor({ facing: 180 }), 1);

    expect(painted.sprite.scale.x).toBeLessThan(0);
    service.update(painted, actor({ facing: 0 }), 1);
    expect(painted.sprite.scale.x).toBeGreaterThan(0);
  });

  it('показывает подпись и обновляет её', () => {
    const painted = service.paint(actor({ label: 'Стражник' }), 64, 1);

    expect(painted.label.text).toBe('Стражник');
    service.update(painted, actor({ label: 'Капитан' }), 1);
    expect(painted.label.text).toBe('Капитан');
    service.update(painted, actor({ label: '' }), 1);
    expect(painted.label.visible).toBe(false);
  });

  it('держит вторую строку под именем и убирает её без статуса', () => {
    const painted = service.paint(actor({ label: 'Стражник', caption: { text: '3 ОД' } }), 64, 1);

    expect(painted.caption.text).toBe('3 ОД');
    expect(painted.caption.visible).toBe(true);
    expect(painted.caption.position.y).toBeGreaterThan(painted.label.position.y);

    service.update(painted, actor({ label: 'Стражник' }), 1);
    expect(painted.caption.visible).toBe(false);
    expect(painted.caption.position.y).toBeCloseTo(-painted.sprite.height - SCENE_ACTOR.labelOffset);
    expect(painted.label.position.y).toBeCloseTo(painted.caption.position.y);
  });

  it('пишет состояние вместо ОД и выделяет его цветом ошибки', () => {
    const painted = service.paint(actor({ label: 'Стражник', caption: { text: 'Без сознания', alert: true } }), 64, 1);

    expect(painted.caption.text).toBe('Без сознания');
    expect(painted.caption.style.fill).toBe(SCENE_ACTOR.captionAlertColor);

    service.update(painted, actor({ label: 'Стражник', caption: { text: '2 ОД' } }), 1);
    expect(painted.caption.text).toBe('2 ОД');
    expect(painted.caption.style.fill).toBe(SCENE_ACTOR.captionColor);
  });

  it('по-разному подсвечивает актора под курсором и выбранного', () => {
    const painted = service.paint(actor(), 64, 1);

    service.update(painted, actor({ hovered: true }), 1);
    const hovered = ringStrokes(painted);
    expect(hovered).toHaveLength(2);
    expect(hovered[0].width).toBeGreaterThan(hovered[1].width);
    expect(hovered[1].color).toBe(SCENE_ACTOR.hoverRingColor);

    service.update(painted, actor({ selected: true }), 1);
    const selected = ringStrokes(painted);
    expect(selected).toHaveLength(1);
    expect(selected[0].color).toBe(SCENE_ACTOR.selectedRingColor);
  });

  it('подсвечивает целевую точку отдельным кольцом', () => {
    const painted = service.paint(actor(), 64, 1);

    service.update(painted, actor({ target: true }), 1);
    const strokes = ringStrokes(painted);
    expect(strokes).toHaveLength(2);
    expect(strokes[1].color).toBe(SCENE_ACTOR.targetRingColor);
    expect(strokes[0].alpha).toBe(SCENE_ACTOR.targetGlowAlpha);
  });

  it('показывает недопустимую позицию красным поверх наведения', () => {
    const painted = service.paint(actor(), 64, 1);

    service.update(painted, actor({ hovered: true, invalid: true }), 1);
    const strokes = ringStrokes(painted);
    expect(strokes).toHaveLength(2);
    expect(strokes[1].color).toBe(SCENE_ACTOR.invalidRingColor);
    expect(strokes[0].alpha).toBe(SCENE_ACTOR.invalidGlowAlpha);
  });

  it('масштабирует фигуру и подпись по росту актора', () => {
    const painted = service.paint(actor({ height: 72 }), 64, 1);
    expect(painted.figureHeight).toBe(72);
    expect(painted.label.position.y).toBeCloseTo(-72 - SCENE_ACTOR.labelOffset);

    service.update(painted, actor({ height: 96 }), 1);
    expect(painted.figureHeight).toBe(96);
    expect(painted.label.position.y).toBeCloseTo(-96 - SCENE_ACTOR.labelOffset);
  });

  it('без роста берёт единый дефолт 1.2 ипари, а не 1.9', () => {
    const painted = service.paint(actor(), 64, 1);

    expect(painted.figureHeight).toBe(77);
  });

  it('без базы оставляет кольцо на радиусе, с эллипсом двигает стрелку на его край', () => {
    const round = service.paint(actor(), 64, 1);
    expect(round.arrow.getBounds().x).toBeCloseTo(actor().x + actor().radius);

    const ellipse = service.paint(
      actor({
        base: { shape: 'ellipse', width: 64, depth: 32, length: null, orientation: 'fixed', angle: 0 },
      }),
      64,
      1,
    );
    expect(ellipse.arrow.getBounds().x).toBeGreaterThan(round.arrow.getBounds().x);
    expect(ellipse.ring.rotation).toBe(0);
  });

  it('рисует капсулу по базе', () => {
    const painted = service.paint(
      actor({
        base: {
          shape: 'capsule',
          width: 32,
          depth: 32,
          length: 96,
          orientation: 'facing',
          angle: null,
        },
      }),
      64,
      1,
    );

    expect(painted.ring.rotation).toBeCloseTo(-Math.PI / 2);
  });

  it('пересчитывает кольцо и стрелку при смене базы', () => {
    const painted = service.paint(actor(), 64, 1);
    const before = painted.arrow.getBounds();

    service.update(
      painted,
      actor({ base: { shape: 'ellipse', width: 128, depth: 128, length: null, orientation: 'fixed', angle: 0 } }),
      1,
    );

    expect(painted.arrow.getBounds().x).toBeGreaterThan(before.x);
  });

  it('прячет актора за перекрытием чужого этажа', () => {
    const painted = service.paint(actor({ hidden: true }), 64, 1);

    expect(painted.node.visible).toBe(false);
    service.update(painted, actor(), 64);
    expect(painted.node.visible).toBe(true);
  });
});
