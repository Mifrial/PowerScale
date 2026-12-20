<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { CardTableArrow } from '@/modules/Cards/CardTable/Dto/Board/CardTableArrow';

const props = withDefaults(
  defineProps<{
    arrows: CardTableArrow[];
    pendingSourceId?: number | null;
  }>(),
  { pendingSourceId: null },
);

const emit = defineEmits<{ remove: [id: number] }>();

interface Point {
  x: number;
  y: number;
}

interface Box {
  x: number;
  y: number;
  width: number;
  height: number;
}

interface ArrowSegment {
  id: number;
  from: Point;
  to: Point;
}

const host = ref<SVGSVGElement | null>(null);
const segments = ref<ArrowSegment[]>([]);
const pending = ref<{ from: Point; to: Point } | null>(null);
const cursor = ref<Point | null>(null);
let scheduled = false;

function cardElement(cardId: number): HTMLElement | null {
  const nodes = Array.from(document.querySelectorAll<HTMLElement>(`[data-card-id="${cardId}"]`));
  const direct = nodes.find((node) => node.getClientRects().length > 0) ?? nodes[0];
  if (direct) return direct;
  const groupNodes = Array.from(document.querySelectorAll<HTMLElement>(`[data-group-members~="${cardId}"]`));

  return groupNodes.find((node) => node.getClientRects().length > 0) ?? groupNodes[0] ?? null;
}

function toLocal(rect: DOMRect, hostRect: DOMRect): Box {
  return {
    x: rect.left - hostRect.left,
    y: rect.top - hostRect.top,
    width: rect.width,
    height: rect.height,
  };
}

function center(box: Box): Point {
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

/**
 * Точка на границе прямоугольника по направлению к цели: линия не залезает
 * под саму карту и не прячет её центр.
 */
function edge(box: Box, towards: Point): Point {
  const origin = center(box);
  const dx = towards.x - origin.x;
  const dy = towards.y - origin.y;
  if (dx === 0 && dy === 0) return origin;
  const scaleX = dx === 0 ? Number.POSITIVE_INFINITY : box.width / 2 / Math.abs(dx);
  const scaleY = dy === 0 ? Number.POSITIVE_INFINITY : box.height / 2 / Math.abs(dy);
  const scale = Math.min(scaleX, scaleY);

  return { x: origin.x + dx * scale, y: origin.y + dy * scale };
}

function segmentPath(from: Point, to: Point): string {
  return `M${from.x} ${from.y} L${to.x} ${to.y}`;
}

function measure(): void {
  const hostElement = host.value;
  if (!hostElement) return;
  const hostRect = hostElement.getBoundingClientRect();
  const next: ArrowSegment[] = [];
  for (const arrow of props.arrows) {
    const fromElement = cardElement(arrow.fromCardId);
    const toElement = cardElement(arrow.toCardId);
    if (!fromElement || !toElement) continue;
    const fromBox = toLocal(fromElement.getBoundingClientRect(), hostRect);
    const toBox = toLocal(toElement.getBoundingClientRect(), hostRect);
    const fromCenter = center(fromBox);
    const toCenter = center(toBox);
    next.push({ id: arrow.id, from: edge(fromBox, toCenter), to: edge(toBox, fromCenter) });
  }
  segments.value = next;

  if (props.pendingSourceId !== null && cursor.value !== null) {
    const sourceElement = cardElement(props.pendingSourceId);
    if (sourceElement) {
      const sourceBox = toLocal(sourceElement.getBoundingClientRect(), hostRect);
      pending.value = { from: edge(sourceBox, cursor.value), to: cursor.value };
    } else {
      pending.value = null;
    }
  } else {
    pending.value = null;
  }
}

function schedule(): void {
  if (scheduled) return;
  scheduled = true;
  queueMicrotask(() => {
    scheduled = false;
    measure();
  });
}

function onPointerMove(event: MouseEvent): void {
  if (props.pendingSourceId === null) return;
  const hostElement = host.value;
  if (!hostElement) return;
  const hostRect = hostElement.getBoundingClientRect();
  cursor.value = { x: event.clientX - hostRect.left, y: event.clientY - hostRect.top };
  schedule();
}

watch(() => [props.arrows, props.pendingSourceId], schedule, { deep: true });

onMounted(() => {
  window.addEventListener('resize', schedule);
  window.addEventListener('mousemove', onPointerMove);
  window.addEventListener('scroll', schedule, true);
  schedule();
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', schedule);
  window.removeEventListener('mousemove', onPointerMove);
  window.removeEventListener('scroll', schedule, true);
});
</script>

<template>
  <svg ref="host" class="arrow-layer" aria-hidden="true">
    <defs>
      <marker
        id="card-table-arrowhead"
        markerWidth="6"
        markerHeight="6"
        refX="5"
        refY="3"
        orient="auto"
        markerUnits="strokeWidth"
      >
        <path d="M0,0 L6,3 L0,6 z" fill="#ff9e80" />
      </marker>
    </defs>
    <g v-for="segment in segments" :key="segment.id">
      <path class="arrow-layer__hit" :d="segmentPath(segment.from, segment.to)" @click="emit('remove', segment.id)" />
      <path
        class="arrow-layer__stroke"
        :d="segmentPath(segment.from, segment.to)"
        marker-end="url(#card-table-arrowhead)"
      />
    </g>
    <path v-if="pending" class="arrow-layer__pending" :d="segmentPath(pending.from, pending.to)" />
  </svg>
</template>

<style scoped>
.arrow-layer {
  position: absolute;
  inset: 0;
  z-index: 3;
  width: 100%;
  height: 100%;
  overflow: visible;
  pointer-events: none;
}

.arrow-layer__stroke {
  fill: none;
  stroke: #ff9e80;
  stroke-width: 2.5;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.6));
}

.arrow-layer__hit {
  fill: none;
  stroke: transparent;
  stroke-width: 14;
  pointer-events: stroke;
  cursor: pointer;
}

.arrow-layer__pending {
  fill: none;
  stroke: rgba(255, 158, 128, 0.8);
  stroke-width: 2;
  stroke-dasharray: 6 5;
}
</style>
