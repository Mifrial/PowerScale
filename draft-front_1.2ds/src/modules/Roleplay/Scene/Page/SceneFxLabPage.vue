<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import SceneCanvas from '@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneFxMode } from '@/modules/Roleplay/Scene/Enum/SceneFxMode';
import { SCENE_FX_DEFAULT_MODE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Стенд эффектов: сцена без бэкенда, два манекена и запечённые удары.
 *
 * Нужен, чтобы выбирать вид эффекта на нашей карте (фит-зум, крупный зум,
 * трава, камень, вода) без похода в бой. Страница живёт только в dev-сборке.
 */

const board: SceneBoard = {
  id: 1,
  name: 'Арена',
  sortOrder: 0,
  baseFile: null,
  boundWidth: 512,
  boundHeight: 512,
  occupancyCell: 16,
  zQuantum: 16,
  gridStep: 0,
};

const elements: SceneElement[] = [
  {
    id: 3,
    boardId: 1,
    kind: 'terrain',
    shape: { type: 'rect', x: 0, y: 0, w: 512, h: 512 },
    props: { kind: 'grass', label: 'Трава' },
    sortOrder: 0,
    targetBoardId: null,
    asset: null,
  },
  {
    id: 1,
    boardId: 1,
    kind: 'terrain',
    shape: { type: 'circle', cx: 410, cy: 250, r: 70 },
    props: { kind: 'stone', label: 'Камень' },
    sortOrder: 1,
    targetBoardId: null,
    asset: null,
  },
  {
    id: 2,
    boardId: 1,
    kind: 'terrain',
    shape: { type: 'rect', x: 40, y: 390, w: 90, h: 64 },
    props: { kind: 'water', label: 'Лужа' },
    sortOrder: 2,
    targetBoardId: null,
    asset: null,
  },
];

const model = computed<SceneRenderModel>(() => ({
  activeBoardId: board.id,
  resolution: 64,
  boards: [board],
  elements,
  enclosures: [],
  selection: [],
  mode: 'play',
}));

const style: SceneStyle = { lighting: 'day', weather: 'none' };

const dummy: SceneActor = {
  id: 1,
  boardId: board.id,
  x: 256,
  y: 300,
  facing: 90,
  radius: 0,
  tint: 0x8fb4ff,
  label: 'Манекен',
};

/** Вторая цель: на ней проверяем дугу от предыдущей цели к новой. */
const dummyB: SceneActor = {
  id: 2,
  boardId: board.id,
  x: 400,
  y: 300,
  facing: 270,
  radius: 0,
  tint: 0xffb48f,
  label: 'Манекен 2',
};

const actors = computed<SceneActor[]>(() => [dummy, dummyB]);

const MODE_OPTIONS: { value: SceneFxMode; title: string }[] = [
  { value: 'native', title: 'Нативный (nearest)' },
  { value: 'soft', title: 'Линейно (мягко)' },
  { value: 'glow', title: 'Линейно + гало' },
];

const mode = ref<SceneFxMode>(SCENE_FX_DEFAULT_MODE);
const scale = ref(1);
const strikeCount = ref(0);
const chainCount = ref(0);
const waveCount = ref(0);
const canvas = ref<InstanceType<typeof SceneCanvas> | null>(null);
const root = ref<HTMLElement | null>(null);
let observer: ResizeObserver | null = null;

/** Удар ровно в точку ног манекена: pivot листа — земля. */
async function strike(): Promise<void> {
  await canvas.value?.playEffect({
    id: 'lightning-strike',
    x: dummy.x,
    y: dummy.y,
    mode: mode.value,
    scale: scale.value,
    targetActorId: dummy.id,
  });
  strikeCount.value += 1;
}

/** Дуга от первого манекена ко второму: так прыжок цепи выглядит в бою. */
async function chainArc(): Promise<void> {
  await canvas.value?.playEffect({
    id: 'chain-arc',
    x: dummyB.x,
    y: dummyB.y,
    fromX: dummy.x,
    fromY: dummy.y,
    mode: mode.value,
    targetActorId: dummyB.id,
  });
  chainCount.value += 1;
}

/** Волна искажения от кастера: радиус задаёт ползунок масштаба. */
async function wave(): Promise<void> {
  await canvas.value?.playEffect({
    id: 'magic-wave',
    x: dummy.x,
    y: dummy.y,
    mode: mode.value,
    scale: scale.value,
  });
  waveCount.value += 1;
}

onMounted(() => {
  // Первый fit считает размер до того, как шелл разложит панели: повторяем
  // после кадра и на каждое изменение размера самого стенда (сайдбар шелла
  // меняет ширину без события resize окна).
  requestAnimationFrame(fitCanvas);
  observer = new ResizeObserver(() => fitCanvas());
  if (root.value !== null) {
    observer.observe(root.value);
  }
});

onBeforeUnmount(() => {
  observer?.disconnect();
  observer = null;
});

function fitCanvas(): void {
  canvas.value?.fit();
}

/** Крупный план: от фита поднимаем зум до примерно боёвoго. */
function zoomClose(): void {
  canvas.value?.fit();
  for (let step = 0; step < 13; step += 1) {
    canvas.value?.zoomBy(1.1);
  }
  canvas.value?.reveal(board.id, [dummy.x, dummy.y]);
}

/** Текущий масштаб камеры: по нему видно, применился ли fit. */
const zoomLabel = ref('—');

function onViewport(viewport: SceneViewport): void {
  zoomLabel.value = `${viewport.zoom.toFixed(2)}×`;
}
</script>

<template>
  <div ref="root" class="fx-lab">
    <SceneCanvas
      ref="canvas"
      class="fx-lab__canvas"
      :model="model"
      :board="board"
      :actors="actors"
      :scene-style="style"
      :interactive="false"
      :legend="false"
      @viewport="onViewport"
    />

    <div class="fx-lab__panel">
      <div class="fx-lab__title">FX-лаборатория</div>
      <v-select v-model="mode" :items="MODE_OPTIONS" density="compact" variant="outlined" hide-details />
      <div class="fx-lab__scale">
        <span>Масштаб</span>
        <v-slider v-model="scale" :min="0.6" :max="2" :step="0.1" density="compact" hide-details color="primary" />
        <span class="fx-lab__scale-value">{{ scale.toFixed(1) }}×</span>
      </div>
      <v-btn color="primary" density="compact" @click="strike">Ударить молнией</v-btn>
      <v-btn color="primary" density="compact" variant="tonal" @click="chainArc">Дуга цепи</v-btn>
      <v-btn color="primary" density="compact" variant="outlined" @click="wave">Волна искажения</v-btn>
      <div class="fx-lab__row">
        <v-btn size="small" variant="text" @click="canvas?.zoomBy(0.9)">−</v-btn>
        <v-btn size="small" variant="text" @click="canvas?.fit()">Вписать</v-btn>
        <v-btn size="small" variant="text" @click="zoomClose">Крупно</v-btn>
        <v-btn size="small" variant="text" @click="canvas?.zoomBy(1.1)">+</v-btn>
      </div>
      <div class="fx-lab__note">
        Ударов: {{ strikeCount }} · дуг: {{ chainCount }} · волн: {{ waveCount }} · зум {{ zoomLabel }}
      </div>
    </div>
  </div>
</template>

<style scoped>
.fx-lab {
  position: relative;
  width: 100%;
  height: calc(100vh - 120px);
  overflow: hidden;
  background: rgb(var(--v-theme-background));
}

.fx-lab__canvas {
  width: 100%;
  height: 100%;
}

.fx-lab__panel {
  position: absolute;
  right: 12px;
  bottom: 12px;
  z-index: 4;
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 208px;
  padding: 8px 10px;
  border: 1px solid rgb(var(--v-theme-border));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}

.fx-lab__title {
  font-weight: 600;
}

.fx-lab__row {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.fx-lab__note {
  color: rgb(var(--v-theme-on-surface) / 0.7);
  font-size: 12px;
}

.fx-lab__scale {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
}

.fx-lab__scale-value {
  min-width: 30px;
  text-align: right;
}
</style>
