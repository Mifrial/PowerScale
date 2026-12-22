import dragonbornBack from '@/assets/standee/dragonborn/dragonborn_back.png';
import dragonbornBack34 from '@/assets/standee/dragonborn/dragonborn_back34.png';
import dragonbornFront from '@/assets/standee/dragonborn/dragonborn_front.png';
import dragonbornFront34 from '@/assets/standee/dragonborn/dragonborn_front34.png';
import dragonbornSide from '@/assets/standee/dragonborn/dragonborn_side.png';
import { mockFileViewUrls } from '@/modules/Core/File/Mock/mockFileViewUrls';
import type { SceneStandeeBaseView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeBaseView';
import type { StandeeFrame } from '@/modules/Roleplay/Standee/Dto/StandeeFrame';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';

const FRAME_PUBLIC_IDS: Record<SceneStandeeBaseView, string> = {
  front: 'f0a1b2c3d4e5f60718293a4b5c6d7e81',
  front34: 'f0a1b2c3d4e5f60718293a4b5c6d7e82',
  side: 'f0a1b2c3d4e5f60718293a4b5c6d7e83',
  back34: 'f0a1b2c3d4e5f60718293a4b5c6d7e84',
  back: 'f0a1b2c3d4e5f60718293a4b5c6d7e85',
};

const FRAME_URLS: Record<SceneStandeeBaseView, string> = {
  front: dragonbornFront,
  front34: dragonbornFront34,
  side: dragonbornSide,
  back34: dragonbornBack34,
  back: dragonbornBack,
};

for (const view of Object.keys(FRAME_PUBLIC_IDS) as SceneStandeeBaseView[]) {
  mockFileViewUrls.set(FRAME_PUBLIC_IDS[view], FRAME_URLS[view]);
}

/** Кадр мок-набора: файл есть, поправки вида не заданы. */
function frameOf(view: SceneStandeeBaseView): StandeeFrame {
  return {
    view,
    assetId: 1,
    publicId: FRAME_PUBLIC_IDS[view],
    previewPublicId: null,
    width: 208,
    height: 200,
    offsetX: null,
    offsetY: null,
    scale: null,
    meta: null,
  };
}

const views: Record<SceneStandeeBaseView, StandeeFrame> = {
  front: frameOf('front'),
  front34: frameOf('front34'),
  side: frameOf('side'),
  back34: frameOf('back34'),
  back: frameOf('back'),
};

/** Мок-набор моделек: те же нормализованные кадры, что были в статическом каталоге. */
export const mockStandeePacks: StandeePack[] = [
  {
    id: 1,
    code: 'dragonborn',
    title: 'Драконид',
    sortOrder: 0,
    isActive: true,
    isListed: true,
    geometry: {
      canvasWidth: 208,
      canvasHeight: 200,
      anchorX: 104,
      anchorY: 192,
      designHeight: 180,
      offsetX: 0,
      offsetY: 0,
      scale: 100,
    },
    views,
    previewPublicId: FRAME_PUBLIC_IDS.front,
    missingViews: [],
    isBroken: false,
    revision: 'mock:dragonborn:1',
  },
];
