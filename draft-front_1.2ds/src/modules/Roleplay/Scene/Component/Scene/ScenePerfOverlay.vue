<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import type { SceneLongTaskSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneLongTask';
import type { ScenePerfTraceEntry } from '@/modules/Roleplay/Scene/Dto/ScenePerfTraceEntry';
import type { SceneRendererDiagnostics } from '@/modules/Roleplay/Scene/Dto/SceneRendererDiagnostics';

const props = defineProps<{
  snapshot: SceneRendererDiagnostics;
  traces: readonly ScenePerfTraceEntry[];
  longTasks: SceneLongTaskSnapshot;
}>();

const copyState = ref<'idle' | 'copied' | 'error'>('idle');
let copyTimer = 0;

/** Копирует снимок, трассы и long tasks одним JSON: с проблемной машины так проще. */
async function copySnapshot(): Promise<void> {
  const text = JSON.stringify({ ...props.snapshot, traces: props.traces, longTasks: props.longTasks }, null, 2);
  let copied = false;

  if (window.isSecureContext && navigator.clipboard !== undefined) {
    try {
      await navigator.clipboard.writeText(text);
      copied = true;
    } catch {
      copied = false;
    }
  }

  // Dev-сервер по LAN-адресу — не secure context: Clipboard API недоступен.
  if (!copied) {
    copied = copyByTextarea(text);
  }

  copyState.value = copied ? 'copied' : 'error';
  if (copyTimer !== 0) {
    window.clearTimeout(copyTimer);
  }
  copyTimer = window.setTimeout(() => {
    copyTimer = 0;
    copyState.value = 'idle';
  }, 1800);
}

/** Запасной путь для HTTP: скрытая textarea и `execCommand('copy')`. */
function copyByTextarea(text: string): boolean {
  const area = document.createElement('textarea');
  area.value = text;
  area.style.position = 'fixed';
  area.style.opacity = '0';
  document.body.appendChild(area);
  area.focus();
  area.select();
  let copied = false;
  try {
    copied = document.execCommand('copy');
  } catch {
    // Браузер может запретить копирование без жеста; тогда покажем ошибку.
  }
  area.remove();

  return copied;
}

function formatMs(value: number): string {
  return value > 0 ? `${value.toFixed(1)} ms` : '—';
}

/** Время long task в секундах от старта страницы: так видно место зависания. */
function formatAt(value: number): string {
  return `${(value / 1000).toFixed(1)} s`;
}

/** Подпись кода трассы: в панели нужен русский термин, а не имя метода. */
function traceLabel(code: string): string {
  if (code === 'route') return 'маршрут';
  if (code === 'route.find') return 'поиск пути';
  if (code === 'route.build') return 'сборка пути';
  if (code === 'route.smooth') return 'спрямление';
  if (code === 'route.measure') return 'обмер пути';
  if (code === 'plan') return 'план';
  if (code === 'navmesh') return 'навмеш';
  if (code === 'click') return 'клик';
  if (code === 'cards') return 'карточки';
  if (code === 'target') return 'точка';
  if (code === 'check') return 'проверка';

  return code;
}

onBeforeUnmount(() => {
  if (copyTimer !== 0) {
    window.clearTimeout(copyTimer);
  }
});
</script>

<template>
  <div class="scene-perf" @pointerdown.stop @wheel.stop>
    <div class="scene-perf__head">
      <span>Scene perf</span>
      <button type="button" class="scene-perf__copy" @click="copySnapshot">
        {{ copyState === 'copied' ? 'Скопировано' : copyState === 'error' ? 'Не удалось' : 'Копировать' }}
      </button>
    </div>

    <div v-if="props.snapshot.software" class="scene-perf__warn">Программный WebGL: сцену рисует CPU, а не GPU.</div>

    <dl class="scene-perf__grid">
      <dt>renderer</dt>
      <dd>{{ props.snapshot.rendererType }} · {{ props.snapshot.rendererName || '—' }}</dd>

      <dt>buffer</dt>
      <dd>
        {{ props.snapshot.cssWidth }}×{{ props.snapshot.cssHeight }} CSS → {{ props.snapshot.canvasWidth }}×{{
          props.snapshot.canvasHeight
        }}
        px
      </dd>

      <dt>dpr</dt>
      <dd>
        {{ props.snapshot.dpr.toFixed(2) }} · resolution {{ props.snapshot.resolution.toFixed(2) }} · refresh
        {{ Math.round(props.snapshot.refreshRate) }} Hz · cap {{ props.snapshot.maxFps || 'off' }}
      </dd>

      <dt>frame</dt>
      <dd>
        {{ props.snapshot.fps }} fps · p50 {{ formatMs(props.snapshot.frameP50Ms) }} · p95
        {{ formatMs(props.snapshot.frameP95Ms) }} · max {{ formatMs(props.snapshot.frameMaxMs) }}
      </dd>

      <dt>renders</dt>
      <dd>{{ props.snapshot.rendersPerSecond }}/s · всего {{ props.snapshot.renderCount }}</dd>

      <dt>render</dt>
      <dd>
        p50 {{ formatMs(props.snapshot.renderP50Ms) }} · p95 {{ formatMs(props.snapshot.renderP95Ms) }} · max
        {{ formatMs(props.snapshot.renderMaxMs) }}
      </dd>

      <dt>ticker</dt>
      <dd>
        {{ props.snapshot.tickerStarted ? 'on' : 'off' }} ·
        {{ props.snapshot.activeTickers.length ? props.snapshot.activeTickers.join(', ') : '—' }}
      </dd>

      <dt>scene</dt>
      <dd>
        {{ props.snapshot.sceneMode }} · полей {{ props.snapshot.sceneBoards }} · элементов
        {{ props.snapshot.sceneElements }} · вода {{ props.snapshot.waterNodes }}/{{ props.snapshot.waterlineNodes }} ·
        огонь {{ props.snapshot.fireNodes }}
      </dd>

      <dt>setScene</dt>
      <dd>
        {{ props.snapshot.sceneBuildCount }}× · last {{ formatMs(props.snapshot.sceneBuildLastMs) }} · p95
        {{ formatMs(props.snapshot.sceneBuildP95Ms) }}
      </dd>

      <dt>setActors</dt>
      <dd>
        {{ props.snapshot.actorsBuildCount }}× · last {{ formatMs(props.snapshot.actorsBuildLastMs) }} · p95
        {{ formatMs(props.snapshot.actorsBuildP95Ms) }}
      </dd>

      <dt>overlay</dt>
      <dd>
        {{ props.snapshot.overlayBuildCount }}× · last {{ formatMs(props.snapshot.overlayBuildLastMs) }} · p95
        {{ formatMs(props.snapshot.overlayBuildP95Ms) }}
      </dd>
    </dl>

    <dl v-if="props.traces.length" class="scene-perf__grid scene-perf__grid--traces">
      <template v-for="trace in props.traces" :key="trace.code">
        <dt>{{ traceLabel(trace.code) }}</dt>
        <dd>
          last {{ formatMs(trace.lastMs) }} · max {{ formatMs(trace.maxMs) }} · всего {{ formatMs(trace.totalMs) }} ·
          {{ trace.count }}× · {{ trace.detail }}
        </dd>
      </template>
    </dl>

    <dl v-if="props.longTasks.count > 0" class="scene-perf__grid scene-perf__grid--traces">
      <dt>long tasks</dt>
      <dd>
        {{ props.longTasks.count }}× · max {{ formatMs(props.longTasks.maxMs) }} · сумма
        {{ formatMs(props.longTasks.totalMs) }}
      </dd>
      <template v-for="(task, index) in props.longTasks.entries" :key="index">
        <dt>{{ formatAt(task.atMs) }}</dt>
        <dd>{{ formatMs(task.durationMs) }}</dd>
      </template>
    </dl>
  </div>
</template>

<style scoped>
.scene-perf {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 10;
  width: min(430px, calc(100% - 24px));
  max-height: 70%;
  overflow: auto;
  padding: 10px 12px;
  border: 1px solid rgba(var(--v-theme-on-surface-inverse), 0.25);
  border-radius: 8px;
  background: rgba(var(--v-theme-surface-inverse), 0.94);
  color: rgb(var(--v-theme-on-surface-inverse));
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.68rem;
  line-height: 1.35;
  box-shadow: 0 8px 20px rgba(var(--v-theme-scrim), 0.35);
}

.scene-perf__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 6px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.scene-perf__copy {
  padding: 3px 8px;
  border: 1px solid rgba(var(--v-theme-on-surface-inverse), 0.3);
  border-radius: 5px;
  background: transparent;
  color: inherit;
  font: inherit;
  text-transform: none;
  letter-spacing: 0;
  cursor: pointer;
}

.scene-perf__copy:hover {
  background: rgba(var(--v-theme-on-surface-inverse), 0.12);
}

.scene-perf__warn {
  margin-bottom: 6px;
  padding: 5px 7px;
  border-radius: 5px;
  background: rgb(var(--v-theme-warning-container));
  color: rgb(var(--v-theme-on-warning-container));
}

.scene-perf__grid {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 2px 10px;
  margin: 0;
}

.scene-perf__grid dt {
  color: rgba(var(--v-theme-on-surface-inverse), 0.7);
}

.scene-perf__grid dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.scene-perf__grid--traces {
  margin-top: 6px;
  padding-top: 6px;
  border-top: 1px solid rgba(var(--v-theme-on-surface-inverse), 0.2);
}
</style>
