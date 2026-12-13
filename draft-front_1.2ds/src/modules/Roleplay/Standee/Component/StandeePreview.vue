<script setup lang="ts">
import { computed } from 'vue';
import type { CSSProperties } from 'vue';
import { getFileApi } from '@/modules/Core/File/init';
import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import {
  STANDEE_HUMANOID_BASE,
  STANDEE_PREVIEW_HEIGHT_IPARI,
} from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_BASE_PROFILES';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';

const props = withDefaults(
  defineProps<{
    pack: StandeePack;
    view: SceneStandeeView;
    base?: SceneBase;
    label?: string;
    /** Черновик геометрии из формы: превью должно двигаться до сохранения. */
    geometry?: SceneStandeeGeometry;
    /** Черновик поправок вида; null — значения вида или набора. */
    viewOverride?: { offsetX: number | null; offsetY: number | null; scale: number | null } | null;
  }>(),
  { base: () => STANDEE_HUMANOID_BASE, label: 'Имя', geometry: undefined, viewOverride: null },
);

const ZOOM = 2.2;
const BASE_Y = 208;

const frame = computed(() => props.pack.views[props.view]);
const frameUrl = computed(() => {
  const publicId = frame.value?.publicId;

  return publicId == null ? '' : getFileApi().getViewUrl(publicId);
});

const activeGeometry = computed(() => props.geometry ?? props.pack.geometry);
const scalePercent = computed(() => {
  const override = props.viewOverride;
  if (override !== null && override !== undefined) return override.scale ?? activeGeometry.value.scale;

  return frame.value?.scale ?? activeGeometry.value.scale;
});
const scale = computed(() => {
  const designHeight = Math.max(1, activeGeometry.value.designHeight);

  return ((STANDEE_PREVIEW_HEIGHT_IPARI * 64) / designHeight) * (scalePercent.value / 100) * ZOOM;
});

const offsetX = computed(() => {
  const override = props.viewOverride;
  const value =
    override !== null && override !== undefined
      ? (override.offsetX ?? activeGeometry.value.offsetX)
      : (frame.value?.offsetX ?? activeGeometry.value.offsetX);

  return value * scale.value;
});
const offsetY = computed(() => {
  const override = props.viewOverride;
  const value =
    override !== null && override !== undefined
      ? (override.offsetY ?? activeGeometry.value.offsetY)
      : (frame.value?.offsetY ?? activeGeometry.value.offsetY);

  return value * scale.value;
});

const imageStyle = computed<CSSProperties>(() => ({
  left: `calc(50% + ${offsetX.value - activeGeometry.value.anchorX * scale.value}px)`,
  top: `${BASE_Y + offsetY.value - activeGeometry.value.anchorY * scale.value}px`,
  width: `${activeGeometry.value.canvasWidth * scale.value}px`,
  height: `${activeGeometry.value.canvasHeight * scale.value}px`,
}));

const baseStyle = computed<CSSProperties>(() => {
  const base = props.base;
  if (base === null) return {};
  const width = Math.max(1, base.width) * ZOOM;
  const length = base.shape === 'capsule' ? Math.max(base.width, base.length ?? base.depth) * ZOOM : base.depth * ZOOM;
  const rotation = base.orientation === 'facing' ? -Math.PI / 2 : ((base.angle ?? 0) * Math.PI) / 180;

  return {
    left: `calc(50% - ${width / 2}px)`,
    top: `${BASE_Y - length / 2}px`,
    width: `${width}px`,
    height: `${length}px`,
    borderRadius: base.shape === 'capsule' ? '999px' : '50%',
    transform: `rotate(${rotation}rad)`,
  };
});

const figureHeight = computed(() => STANDEE_PREVIEW_HEIGHT_IPARI * 64 * ZOOM);
</script>

<template>
  <div class="standee-preview" data-testid="standee-preview">
    <div class="standee-preview__shadow" :style="{ top: `${BASE_Y - 14}px` }" />
    <div class="standee-preview__base" :style="baseStyle" />
    <div v-if="frameUrl" class="standee-preview__figure" :style="imageStyle">
      <img :src="frameUrl" :alt="`Кадр ${view}`" draggable="false" />
    </div>
    <div
      v-else
      class="standee-preview__silhouette"
      :style="{ top: `${BASE_Y - figureHeight}px`, height: `${figureHeight}px` }"
    >
      <div class="standee-preview__head" />
      <div class="standee-preview__body" />
    </div>
    <div class="standee-preview__label" :style="{ top: `${BASE_Y + 12}px` }">{{ label }}</div>
    <div class="standee-preview__hint">База {{ base?.shape === 'capsule' ? 'капсула' : 'эллипс' }}</div>
  </div>
</template>

<style scoped>
.standee-preview {
  position: relative;
  width: 100%;
  min-height: 280px;
  overflow: hidden;
  border-radius: 8px;
  background:
    linear-gradient(rgba(255, 255, 255, 0.05) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.05) 1px, transparent 1px),
    radial-gradient(circle at 50% 35%, #35404a, #1e252c 70%);
  background-size:
    16px 16px,
    16px 16px,
    cover;
}

.standee-preview__shadow {
  position: absolute;
  left: 50%;
  width: 120px;
  height: 20px;
  transform: translateX(-50%);
  border-radius: 50%;
  background: radial-gradient(ellipse, rgba(0, 0, 0, 0.55), transparent 70%);
}

.standee-preview__base {
  position: absolute;
  border: 2px solid rgba(110, 230, 160, 0.9);
  background: rgba(110, 230, 160, 0.12);
  box-shadow: 0 0 12px rgba(110, 230, 160, 0.25);
  pointer-events: none;
}

.standee-preview__figure {
  position: absolute;
}

.standee-preview__figure img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: fill;
  image-rendering: auto;
}

.standee-preview__silhouette {
  position: absolute;
  left: 50%;
  width: 40%;
  transform: translateX(-50%);
  opacity: 0.7;
}

.standee-preview__head {
  width: 18%;
  aspect-ratio: 1;
  margin: 0 auto;
  border-radius: 50%;
  background: #d7dde8;
}

.standee-preview__body {
  width: 64%;
  height: 82%;
  margin: 4% auto 0;
  border-radius: 45% 45% 12% 12%;
  background: #d7dde8;
}

.standee-preview__label {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
  color: #f4f7fa;
  font-size: 12px;
  text-shadow: 0 1px 2px #000;
  white-space: nowrap;
}

.standee-preview__hint {
  position: absolute;
  right: 8px;
  bottom: 6px;
  color: rgba(255, 255, 255, 0.5);
  font-size: 11px;
}
</style>
