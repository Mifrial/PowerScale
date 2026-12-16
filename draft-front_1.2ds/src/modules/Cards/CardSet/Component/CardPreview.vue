<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { CSSProperties } from 'vue';
import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardImageTransform } from '@/modules/Cards/CardSet/Dto/CardImageTransform';
import type { CardPreviewField } from '@/modules/Cards/CardSet/Dto/CardPreviewField';
import { cardDefinitionViewService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionViewService';
import { cardImageDisplayService } from '@/modules/Cards/CardSet/Service/Instance/cardImageDisplayService';
import CardFieldValue from '@/modules/Cards/CardSet/Component/CardFieldValue.vue';
import CardImagePreview from '@/modules/Cards/CardSet/Component/CardImagePreview.vue';

const props = withDefaults(
  defineProps<{
    definition: CardDefinition;
    manifest: RuleSetManifest;
    compact?: boolean;
    uploadedUrls?: Record<number, string>;
    imageEditable?: boolean;
  }>(),
  { compact: false, uploadedUrls: () => ({}), imageEditable: false },
);
const emit = defineEmits<{
  imageError: [fileId: number | null];
  imageTransformChange: [transform: CardImageTransform];
}>();

const model = computed(() => cardDefinitionViewService.build(props.definition, props.manifest));
const imageMode = computed(() => model.value.imageDisplay.mode);
const imageTransform = computed(() => model.value.imageDisplay.transforms[imageMode.value]);
const imageTransformStyle = computed(() => ({
  transform: `translate(${imageTransform.value.x * 100}%, ${imageTransform.value.y * 100}%) scale(${imageTransform.value.scale})`,
}));
const coverPreviewUrl = computed(() => previewUrlFor(model.value.imageId, model.value.image));
const artImageField = computed(
  () => model.value.slots.find((slot) => slot.slot === 'art')?.fields.find((field) => field.isImage) ?? null,
);
const primaryFileId = computed(() => {
  const field = artImageField.value;
  if (field) return field.fileId ?? field.summary?.id ?? null;

  return model.value.imageId ?? model.value.image?.id ?? null;
});
const primarySummary = computed(() => artImageField.value?.summary ?? model.value.image);
const primaryPreviewUrl = computed(() => {
  const field = artImageField.value;
  if (!field) return coverPreviewUrl.value;

  return previewUrlFor(field.fileId, field.summary);
});
const hasImage = computed(() => primaryFileId.value !== null || primarySummary.value !== null);
const headerRightFields = computed(() => fieldsForSlot('headerRight'));
const typeLineFields = computed(() => fieldsForSlot('typeLine'));
const bodyFields = computed(() => fieldsForSlot('body'));
const cornerFields = computed(() => fieldsForSlot('corner'));
const footerFields = computed(() => fieldsForSlot('footer'));
const typeLineText = computed(() => {
  const titles = new Map(props.manifest.types.map((type) => [type.code, type.title]));
  const typesText = model.value.types
    .map((code) => titles.get(code) ?? code)
    .filter((title) => title.trim() !== '')
    .join(' · ');
  const extras = typeLineFields.value
    .map((field) => formatInlineField(field))
    .filter((text) => text !== '')
    .join(', ');
  if (typesText !== '' && extras !== '') return `${typesText} — ${extras}`;

  return typesText || extras;
});
const bodyFitKey = computed(() =>
  JSON.stringify({
    name: model.value.name,
    types: model.value.types,
    compact: props.compact,
    fields: bodyFields.value.map((field) => ({
      code: field.code,
      title: field.title,
      type: field.type,
      text: field.text,
      html: field.html,
      tags: field.tags,
      fileId: field.fileId,
      summaryId: field.summary?.id ?? null,
      booleanValue: field.booleanValue,
    })),
  }),
);
const cardRef = ref<HTMLElement | null>(null);
const bodyRef = ref<HTMLElement | null>(null);
const dragging = ref(false);
let dragPointerId: number | null = null;
let dragStartX = 0;
let dragStartY = 0;
let dragWidth = 1;
let dragHeight = 1;
let dragStartTransform: CardImageTransform = { scale: 1, x: 0, y: 0 };
let bodyResizeObserver: ResizeObserver | null = null;

function previewUrlFor(fileId: number | null, summary: CardFileSummary | null): string {
  const imageId = fileId ?? summary?.id ?? null;
  if (imageId === null) return '';

  return props.uploadedUrls[imageId] ?? '';
}

function fieldsForSlot(slot: CardLayoutSlot): CardPreviewField[] {
  const fields = model.value.slots.find((entry) => entry.slot === slot)?.fields ?? [];

  return fields.filter(isDisplayValue);
}

function isDisplayValue(field: CardPreviewField): boolean {
  if (field.type === 'bool') return field.booleanValue === true;
  if (field.type === 'tags') return field.tags.length > 0;
  if (field.type === 'text') {
    const trimmed = field.text.trim();

    return trimmed !== '' && trimmed !== '—' && trimmed !== '-';
  }
  if (field.type === 'image') return field.fileId !== null || field.summary !== null;

  return true;
}

function formatInlineField(field: CardPreviewField): string {
  if (field.type === 'tags') return field.tags.join(', ');
  if (field.type === 'bool') return field.booleanValue === true ? field.title : '';
  if (field.type === 'text') {
    const trimmed = field.text.trim();

    return trimmed === '—' || trimmed === '-' ? '' : trimmed;
  }

  return field.text;
}

function showsBodyLabel(field: CardPreviewField): boolean {
  return bodyFields.value.length > 1 && field.type !== 'image';
}

function iconStyle(field: CardPreviewField): CSSProperties | undefined {
  return field.color ? { '--card-stat-color': field.color } : undefined;
}

function canDragImage(): boolean {
  return props.imageEditable && hasImage.value && model.value.form !== 'image';
}

function onPreviewPointerDown(event: PointerEvent): void {
  if (!canDragImage() || event.button !== 0) return;
  const target = event.currentTarget;
  if (!(target instanceof HTMLElement)) return;
  dragPointerId = event.pointerId;
  dragStartX = event.clientX;
  dragStartY = event.clientY;
  dragWidth = Math.max(1, target.clientWidth);
  dragHeight = Math.max(1, target.clientHeight);
  dragStartTransform = { ...imageTransform.value };
  dragging.value = true;
  target.setPointerCapture(event.pointerId);
  event.preventDefault();
}

function onPreviewPointerMove(event: PointerEvent): void {
  if (dragPointerId !== event.pointerId || !canDragImage()) return;
  const transform = cardImageDisplayService.clampTransform({
    scale: dragStartTransform.scale,
    x: dragStartTransform.x + (event.clientX - dragStartX) / dragWidth,
    y: dragStartTransform.y + (event.clientY - dragStartY) / dragHeight,
  });
  emit('imageTransformChange', transform);
}

function onPreviewPointerUp(event: PointerEvent): void {
  if (dragPointerId !== event.pointerId) return;
  const target = event.currentTarget;
  if (target instanceof HTMLElement && target.hasPointerCapture(event.pointerId)) {
    target.releasePointerCapture(event.pointerId);
  }
  dragPointerId = null;
  dragging.value = false;
}

function onPreviewWheel(event: WheelEvent): void {
  if (!canDragImage() || event.deltaY === 0) return;
  event.preventDefault();
  const factor = event.deltaY < 0 ? 1.08 : 1 / 1.08;
  const mode = imageMode.value;
  const next = cardImageDisplayService.withScale(model.value.imageDisplay, mode, imageTransform.value.scale * factor);
  emit('imageTransformChange', next.transforms[mode]);
}

function bodyFontBounds(): { min: number; max: number } | null {
  const width = cardRef.value?.clientWidth ?? 0;
  if (width <= 0) return null;

  return {
    min: Math.min(14, Math.max(8, width * 0.0315)),
    max: Math.min(18, Math.max(9, width * 0.039)),
  };
}

function bodyFits(body: HTMLElement, size: number): boolean {
  body.style.setProperty('--card-body-font-size', `${size}px`);

  return body.scrollHeight <= body.clientHeight + 0.5;
}

function fitBodyText(): void {
  const body = bodyRef.value;
  const bounds = bodyFontBounds();
  if (!body || !bounds) return;
  if (body.clientHeight <= 0) return;
  if (bodyFits(body, bounds.max)) return;
  if (!bodyFits(body, bounds.min)) return;
  let low = bounds.min;
  let high = bounds.max;
  while (high - low > 0.25) {
    const mid = (low + high) / 2;
    if (bodyFits(body, mid)) low = mid;
    else high = mid;
  }
  body.style.setProperty('--card-body-font-size', `${low}px`);
}

watch(
  bodyFitKey,
  async () => {
    await nextTick();
    fitBodyText();
  },
  { flush: 'post' },
);

onMounted(() => {
  if (typeof ResizeObserver !== 'undefined' && cardRef.value) {
    bodyResizeObserver = new ResizeObserver(() => fitBodyText());
    bodyResizeObserver.observe(cardRef.value);
  }
  void nextTick(fitBodyText);
});

onBeforeUnmount(() => {
  bodyResizeObserver?.disconnect();
  bodyResizeObserver = null;
});
</script>

<template>
  <article
    ref="cardRef"
    class="card-preview"
    :class="[
      `card-preview--${model.form}`,
      {
        'card-preview--compact': props.compact,
        'card-preview--image-full': model.form === 'typed' && hasImage && imageMode === 'full',
        'card-preview--image-art': model.form === 'typed' && hasImage && imageMode === 'art',
        'card-preview--image-editable': canDragImage(),
        'card-preview--dragging': dragging,
      },
    ]"
    :aria-label="model.name"
    @pointerdown="onPreviewPointerDown"
    @pointermove="onPreviewPointerMove"
    @pointerup="onPreviewPointerUp"
    @pointercancel="onPreviewPointerUp"
    @wheel="onPreviewWheel"
  >
    <div class="card-preview__frame">
      <template v-if="model.form === 'image'">
        <div class="card-preview__full-image">
          <CardImagePreview
            :file-id="model.imageId"
            :summary="model.image"
            :preview-url="coverPreviewUrl"
            :alt="model.name"
            fill
            fit="contain"
            @load-error="emit('imageError', $event)"
          />
        </div>
      </template>
      <template v-else>
        <div v-if="hasImage && imageMode === 'full'" class="card-preview__image-layer" aria-hidden="true">
          <div class="card-preview__image-transform" :style="imageTransformStyle">
            <CardImagePreview
              :file-id="primaryFileId"
              :summary="primarySummary"
              :preview-url="primaryPreviewUrl"
              :alt="model.name"
              fill
              fit="cover"
              @load-error="emit('imageError', $event)"
            />
          </div>
        </div>

        <header class="card-preview__header">
          <div class="card-preview__title" :title="model.name">{{ model.name }}</div>
          <div v-if="headerRightFields.length > 0" class="card-preview__header-right">
            <span
              v-for="field in headerRightFields"
              :key="field.code"
              class="card-preview__header-stat"
              :title="field.title"
            >
              <span v-if="field.icon" class="card-preview__stat-icon" :style="iconStyle(field)">
                <i class="mdi card-preview__icon" :class="field.icon" aria-hidden="true" />
              </span>
              <span v-else class="card-preview__header-label">{{ field.title }}</span>
              <span class="card-preview__header-value">
                <CardFieldValue
                  :field="field"
                  :preview-url="previewUrlFor(field.fileId, field.summary)"
                  @load-error="emit('imageError', $event)"
                />
              </span>
            </span>
          </div>
        </header>

        <div class="card-preview__art" :class="{ 'card-preview__art--overlay': hasImage && imageMode === 'full' }">
          <div v-if="hasImage && imageMode === 'art'" class="card-preview__image-layer">
            <div class="card-preview__image-transform" :style="imageTransformStyle">
              <CardImagePreview
                :file-id="primaryFileId"
                :summary="primarySummary"
                :preview-url="primaryPreviewUrl"
                :alt="model.name"
                fill
                fit="cover"
                @load-error="emit('imageError', $event)"
              />
            </div>
          </div>
          <CardImagePreview
            v-else-if="!hasImage"
            :file-id="null"
            :summary="null"
            :alt="model.name"
            fill
            fit="cover"
            @load-error="emit('imageError', $event)"
          />
        </div>

        <div v-if="typeLineText" class="card-preview__typebar" :title="typeLineText">{{ typeLineText }}</div>

        <div class="card-preview__panel">
          <div v-if="bodyFields.length > 0" ref="bodyRef" class="card-preview__body">
            <div v-for="field in bodyFields" :key="field.code" class="card-preview__body-field">
              <div v-if="showsBodyLabel(field)" class="card-preview__body-label">{{ field.title }}</div>
              <CardFieldValue
                :field="field"
                :preview-url="previewUrlFor(field.fileId, field.summary)"
                @load-error="emit('imageError', $event)"
              />
            </div>
          </div>

          <div v-if="footerFields.length > 0" class="card-preview__footer">
            <span v-for="field in footerFields" :key="field.code" class="card-preview__footer-field">
              <span class="card-preview__footer-label">{{ field.title }}</span>
              <CardFieldValue
                :field="field"
                :preview-url="previewUrlFor(field.fileId, field.summary)"
                @load-error="emit('imageError', $event)"
              />
            </span>
          </div>

          <div v-if="cornerFields.length > 0" class="card-preview__corner">
            <span
              v-for="field in cornerFields"
              :key="field.code"
              class="card-preview__corner-stat"
              :title="field.title"
            >
              <span v-if="field.icon" class="card-preview__stat-icon" :style="iconStyle(field)">
                <i class="mdi card-preview__icon" :class="field.icon" aria-hidden="true" />
              </span>
              <span v-else class="card-preview__corner-label">{{ field.title }}</span>
              <span class="card-preview__corner-value">
                <CardFieldValue
                  :field="field"
                  :preview-url="previewUrlFor(field.fileId, field.summary)"
                  @load-error="emit('imageError', $event)"
                />
              </span>
            </span>
          </div>
        </div>
      </template>
    </div>
  </article>
</template>

<style scoped>
.card-preview {
  --card-frame: #352c24;
  --card-frame-dark: #17130f;
  --card-gold: #c6a15b;
  --card-gold-soft: rgba(198, 161, 91, 0.55);
  --card-parchment: #f3e8cf;
  --card-parchment-dark: #dfd0ad;
  --card-ink: #241c14;
  --card-muted: #6d5a40;
  position: relative;
  width: 100%;
  max-width: 360px;
  margin-inline: auto;
  aspect-ratio: 63 / 88;
  container-type: inline-size;
  filter: drop-shadow(0 6px 14px rgba(0, 0, 0, 0.28));
}

.card-preview--compact {
  max-width: 220px;
}

.card-preview--image-editable {
  cursor: grab;
  touch-action: none;
  user-select: none;
}

.card-preview--dragging {
  cursor: grabbing;
}

.card-preview__frame {
  position: relative;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  gap: 0.9cqw;
  width: 100%;
  height: 100%;
  padding: 1.4cqw;
  overflow: hidden;
  border: 1px solid var(--card-gold-soft);
  border-radius: 4.5cqw;
  background:
    linear-gradient(145deg, rgba(255, 255, 255, 0.08), transparent 35%),
    linear-gradient(160deg, var(--card-frame), var(--card-frame-dark));
  box-shadow:
    inset 0 0 0 0.35cqw rgba(35, 29, 23, 0.7),
    inset 0 0 0 0.7cqw rgba(198, 161, 91, 0.25);
  isolation: isolate;
}

.card-preview__full-image {
  flex: 1;
  min-height: 0;
  overflow: hidden;
  border: 1px solid var(--card-gold-soft);
  border-radius: 3cqw;
  background: linear-gradient(180deg, #24201c, #12100e);
}

.card-preview__image-layer {
  position: absolute;
  inset: 0;
  z-index: 0;
  overflow: hidden;
  border-radius: 3.3cqw;
  pointer-events: none;
}

.card-preview__image-transform {
  position: absolute;
  inset: 0;
  transform-origin: center center;
  will-change: transform;
}

.card-preview__full-image :deep(.card-image-preview__placeholder),
.card-preview__art :deep(.card-image-preview__placeholder) {
  color: rgba(244, 232, 206, 0.38);
  background: rgba(244, 232, 206, 0.04);
}

.card-preview__header {
  position: relative;
  z-index: 1;
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 1cqw;
  padding: 1.2cqw 2cqw;
  border: 1px solid var(--card-gold-soft);
  border-radius: 2.4cqw;
  background: linear-gradient(180deg, rgba(70, 58, 45, 0.64), rgba(33, 26, 20, 0.64));
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
  backdrop-filter: blur(5px);
}

.card-preview__title {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  color: #f4e8ce;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: clamp(10px, 4.2cqw, 18px);
  font-weight: 700;
  max-height: 2.3em;
  overflow-wrap: anywhere;
}

.card-preview__header-right {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 0.9cqw;
  max-width: 50%;
}

.card-preview__header-stat,
.card-preview__corner-stat {
  display: inline-flex;
  align-items: center;
  gap: 0.45cqw;
  min-width: 0;
  white-space: nowrap;
}

.card-preview__header-stat {
  color: #f4e8ce;
}

.card-preview__stat-icon {
  --card-stat-color: #7a6648;
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  width: clamp(13px, 5.4cqw, 22px);
  height: clamp(13px, 5.4cqw, 22px);
  border: max(2px, 0.65cqw) solid var(--card-stat-color);
  border-radius: 50%;
  background: #fffaf0;
  background: color-mix(in srgb, var(--card-stat-color) 14%, #fffdf5);
  color: var(--card-stat-color);
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.18);
}

.card-preview__icon {
  display: inline-block;
  flex: 0 0 auto;
  font-size: clamp(9px, 3.2cqw, 14px);
}

.card-preview__header-label,
.card-preview__corner-label {
  font-size: clamp(8px, 2.5cqw, 11px);
  font-weight: 600;
}

.card-preview__header-label {
  color: rgba(244, 232, 206, 0.75);
}

.card-preview__header-value,
.card-preview__corner-value {
  font-size: clamp(11px, 3.8cqw, 16px);
  font-weight: 700;
}

.card-preview__header-value {
  color: #f4e8ce;
}

.card-preview__art {
  position: relative;
  z-index: 1;
  flex: 0 0 37%;
  min-height: 0;
  overflow: hidden;
  border: 1px solid var(--card-gold-soft);
  border-radius: 2.6cqw;
  background: linear-gradient(180deg, #24201c, #12100e);
}

.card-preview__art--overlay {
  border-color: transparent;
  background: transparent;
}

.card-preview__typebar {
  position: relative;
  z-index: 1;
  flex: 0 0 auto;
  padding: 0.65cqw 1.6cqw;
  overflow: hidden;
  border: 1px solid rgba(84, 63, 32, 0.35);
  border-radius: 2cqw;
  background: linear-gradient(180deg, rgba(243, 232, 207, 0.72), rgba(223, 208, 173, 0.72));
  color: var(--card-ink);
  font-family: Georgia, 'Times New Roman', serif;
  font-size: clamp(7px, 2.9cqw, 12px);
  font-weight: 700;
  text-align: left;
  text-overflow: ellipsis;
  white-space: nowrap;
  backdrop-filter: blur(5px);
}

.card-preview__panel {
  position: relative;
  z-index: 1;
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 0.8cqw;
  min-height: 0;
  padding: 1.4cqw 1.6cqw 1.1cqw;
  overflow: hidden;
  border: 1px solid rgba(84, 63, 32, 0.38);
  border-radius: 2.4cqw;
  background: linear-gradient(180deg, rgba(243, 232, 207, 0.72), rgba(223, 208, 173, 0.72));
  color: var(--card-ink);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.55);
  backdrop-filter: blur(6px);
}

.card-preview--image-full .card-preview__panel {
  background: linear-gradient(180deg, rgba(243, 232, 207, 0.68), rgba(223, 208, 173, 0.68));
}

.card-preview__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 0.7cqw;
  min-height: 0;
  overflow-y: auto;
  padding-right: 0.4cqw;
  overscroll-behavior: contain;
  scrollbar-color: rgba(84, 63, 32, 0.35) transparent;
  scrollbar-width: thin;
}

.card-preview__body-field:first-child {
  margin-top: auto;
}

.card-preview__body-field:last-child {
  margin-bottom: auto;
}

.card-preview__body-field + .card-preview__body-field {
  margin-top: 0.2cqw;
}

.card-preview__body-label {
  margin-bottom: 0.2cqw;
  color: var(--card-muted);
  font-size: clamp(6px, 2.2cqw, 10px);
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.card-preview__body-field :deep(.card-field-value__html),
.card-preview__body-field :deep(.card-field-value__text) {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: var(--card-body-font-size, clamp(9px, 3.9cqw, 18px));
}

.card-preview__footer {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  gap: 0.4cqw 1.2cqw;
  color: var(--card-muted);
  font-size: clamp(7px, 2.3cqw, 10px);
}

.card-preview__footer-field {
  display: inline-flex;
  align-items: baseline;
  gap: 0.4cqw;
}

.card-preview__footer-label {
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.card-preview__corner {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.8cqw 1.4cqw;
  color: var(--card-ink);
}

.card-preview__corner-label {
  color: var(--card-muted);
}

.card-preview__corner-value {
  color: var(--card-ink);
}

.card-preview--compact .card-preview__frame {
  gap: 0.7cqw;
  padding: 1.2cqw;
  border-radius: 4cqw;
}

.card-preview--compact .card-preview__header {
  padding: 0.9cqw 1.5cqw;
}

.card-preview--compact .card-preview__body {
  overflow: hidden;
}

.card-preview--compact .card-preview__body-label {
  display: none;
}
</style>
