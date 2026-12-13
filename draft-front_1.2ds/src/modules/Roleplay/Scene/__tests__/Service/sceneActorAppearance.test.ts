import { describe, expect, it } from 'vitest';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';
import type { ISceneStandeeCatalog } from '@/modules/Roleplay/Scene/Interface/ISceneStandeeCatalog';
import { SceneActorService } from '@/modules/Roleplay/Scene/Service/SceneActorService';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';

const actor = (overrides: Partial<SceneActor> = {}): SceneActor => ({
  id: 1,
  x: 10,
  y: 20,
  facing: 0,
  radius: 8,
  tint: 0x3b82f6,
  label: 'Тест',
  ...overrides,
});

const mannequin = (color: number): SceneActorAppearance => ({ variant: 'mannequin', color, packCode: null });
const pack = (code: string): SceneActorAppearance => ({ variant: 'pack', color: null, packCode: code });

describe('SceneActorService: внешность', () => {
  const service = new SceneActorService();

  it('красит манекен в выбранный цвет вместо цвета типа фигуры', () => {
    const painted = service.paint(actor({ appearance: mannequin(0xb91c1c) }), 64, 1);

    expect(painted.sprite.tint).toBe(0xb91c1c);
  });

  it('без внешности оставляет прежний тинт фигуры', () => {
    const painted = service.paint(actor(), 64, 1);

    expect(painted.sprite.tint).toBe(0x3b82f6);
  });

  it('пока кадры набора не загружены, рисует нейтральный манекен', () => {
    const painted = service.paint(actor({ appearance: pack('dragonborn') }), 64, 1);

    expect(painted.sprite.tint).toBe(0xffffff);
    expect(painted.figureKey.startsWith('mannequin')).toBe(true);
  });

  it('не переставляет кадр, когда меняется только цвет того же манекена', () => {
    const painted = service.paint(actor({ appearance: mannequin(0x112233) }), 64, 1);
    const key = painted.figureKey;
    service.update(painted, actor({ appearance: mannequin(0x112233) }), 1);

    expect(painted.figureKey).toBe(key);
    service.update(painted, actor({ appearance: mannequin(0x445566) }), 1);
    expect(painted.figureKey).not.toBe(key);
    expect(painted.sprite.tint).toBe(0x445566);
  });

  it('отражает манекен, когда взгляд уходит влево, и возвращает обратно', () => {
    const painted = service.paint(actor({ appearance: mannequin(0x112233), facing: 0 }), 64, 1);
    expect(painted.sprite.scale.x).toBeGreaterThan(0);

    service.update(painted, actor({ appearance: mannequin(0x112233), facing: 180 }), 1);
    expect(painted.sprite.scale.x).toBeLessThan(0);

    service.update(painted, actor({ appearance: mannequin(0x112233), facing: 0 }), 1);
    expect(painted.sprite.scale.x).toBeGreaterThan(0);
  });

  it('подписи висят над фигурой, а не над полем кадра', () => {
    const painted = service.paint(actor({ appearance: mannequin(0x112233) }), 64, 1);
    service.update(painted, actor({ appearance: mannequin(0x112233), caption: { text: '3 ОД' } }), 1);

    expect(painted.caption.position.y).toBeCloseTo(-painted.figureHeight - 12);
  });

  it('дёргает фигуру вспышкой белого силуэта и убирает её после удара', () => {
    const painted = service.paint(actor({ appearance: mannequin(0x112233) }), 64, 1);
    const pose = { pushX: 0, pushY: 0, shakeX: 0, shakeY: 0, squash: 0, flash: 0.8 };

    service.applyHitPose(painted, actor({ appearance: mannequin(0x112233) }), pose, 1);
    expect(painted.flash).not.toBeNull();
    expect(painted.flash?.visible).toBe(true);
    expect(painted.flash?.alpha).toBeCloseTo(0.8);

    service.resetHitPose(painted, actor({ appearance: mannequin(0x112233) }));
    expect(painted.flash?.visible).toBe(false);
  });
});

describe('SceneActorService: набор кадров', () => {
  it('берёт загруженный кадр, его якорь и масштаб по сектору', () => {
    const geometry: SceneStandeeGeometry = {
      canvasWidth: 208,
      canvasHeight: 200,
      anchorX: 104,
      anchorY: 192,
      designHeight: 180,
      offsetX: 0,
      offsetY: 0,
      scale: 1,
    };
    const dragonborn: SceneStandeePack = {
      code: 'dragonborn',
      revision: 'rev-1',
      geometry,
      views: {
        front: { publicId: 'front-id' },
        front34: { publicId: 'front34-id' },
        side: { publicId: 'side-id' },
        back34: { publicId: 'back34-id' },
        back: { publicId: 'back-id' },
      },
    };
    const catalog: ISceneStandeeCatalog = {
      pack: (code) => (code === dragonborn.code ? dragonborn : null),
      prepare: async (): Promise<void> => undefined,
    };
    const standees = new SceneStandeeService(catalog);
    // Подменяем кэш загрузки: тесту не нужен реальный Image.
    const texture = { width: 208, height: 200 } as never;
    (standees as unknown as { textures: Map<string, unknown> }).textures.set('dragonborn:front:front-id', texture);
    const service = new SceneActorService(standees);
    const painted = service.paint(actor({ appearance: pack('dragonborn'), facing: 90 }), 64, 1);

    expect(painted.sprite.texture).toBe(texture);
    expect(painted.sprite.tint).toBe(0xffffff);
    expect(painted.sprite.anchor.x).toBeCloseTo(0.5);
    expect(painted.sprite.anchor.y).toBeCloseTo(192 / 200);
    expect(painted.figureKey).toBe('pack:dragonborn:2:front-id:rev-1:16777215:0:7700:1:0:0');
  });
});
