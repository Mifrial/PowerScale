<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DescriptionHtml from '@/modules/Core/UI/Component/DescriptionHtml.vue';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import {
  getCardGuidesAdminApi,
  cardGuideValidationService,
  cardGuideViewService,
} from '@/modules/Cards/CardRules/init';
import { RichTextEditor, richTextCompatibilityService } from '@/modules/Messages/Inline/init';

const props = defineProps<{
  ruleset: string;
  section: CardGuideSection | null;
}>();

const emit = defineEmits<{
  saved: [section: CardGuideSection];
  cancel: [];
  'dirty-change': [dirty: boolean];
}>();

const title = ref('');
const htmlDraft = ref('');
const mode = ref<'editor' | 'html'>('editor');
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const baseline = ref('');
const copied = ref(false);

const compatibilityTokens = computed(() => richTextCompatibilityService.detect(htmlDraft.value));
const dirty = computed(() => snapshot() !== baseline.value);
const anchorUrl = computed(() =>
  props.section ? cardGuideViewService.anchorUrl(props.ruleset, props.section.id) : '',
);
const formError = computed(() => errors.value.form ?? errors.value.ids ?? '');

function snapshot(): string {
  return JSON.stringify({ title: title.value, html: htmlDraft.value });
}

function loadFromSection(): void {
  title.value = props.section?.title ?? '';
  htmlDraft.value = props.section?.html ?? '';
  mode.value = richTextCompatibilityService.hasUnsupported(htmlDraft.value) ? 'html' : 'editor';
  errors.value = {};
  saving.value = false;
  copied.value = false;
  baseline.value = snapshot();
}

function setMode(value: string | number | null): void {
  const target: 'editor' | 'html' = value === 'html' ? 'html' : 'editor';
  if (target === mode.value) return;
  if (target === 'editor' && richTextCompatibilityService.hasUnsupported(htmlDraft.value)) {
    const tokens = richTextCompatibilityService.detect(htmlDraft.value);
    const confirmed = window.confirm(
      `Визуальный редактор не сохраняет разметку: ${tokens.join(', ')}. При переключении она будет потеряна. Продолжить?`,
    );
    if (!confirmed) return;
    htmlDraft.value = richTextCompatibilityService.stripUnsupported(htmlDraft.value);
  }
  mode.value = target;
  delete errors.value.html;
}

function onEditorHtml(value: string): void {
  htmlDraft.value = value;
  if (mode.value === 'editor') delete errors.value.html;
}

function clearError(field: string): void {
  delete errors.value[field];
}

async function save(): Promise<void> {
  errors.value = {};
  if (mode.value === 'editor' && richTextCompatibilityService.hasUnsupported(htmlDraft.value)) {
    const tokens = richTextCompatibilityService.detect(htmlDraft.value);
    const confirmed = window.confirm(
      `Визуальный редактор не сохранит разметку: ${tokens.join(', ')}. Сохранить без неё?`,
    );
    if (!confirmed) return;
    htmlDraft.value = richTextCompatibilityService.stripUnsupported(htmlDraft.value);
  }
  const result = cardGuideValidationService.validateSection(title.value, htmlDraft.value);
  if (!result.payload) {
    errors.value = result.errors;

    return;
  }
  saving.value = true;
  try {
    const saved = props.section
      ? await getCardGuidesAdminApi().update({
          id: props.section.id,
          title: result.payload.title,
          html: result.payload.html,
        })
      : await getCardGuidesAdminApi().create({
          ruleset: props.ruleset,
          title: result.payload.title,
          html: result.payload.html,
        });
    title.value = saved.title;
    htmlDraft.value = saved.html;
    baseline.value = snapshot();
    emit('saved', saved);
  } catch (caught) {
    errors.value = cardGuideValidationService.mapServerError(caught);
  } finally {
    saving.value = false;
  }
}

function reset(): void {
  try {
    const parsed = JSON.parse(baseline.value) as { title?: string; html?: string };
    title.value = typeof parsed.title === 'string' ? parsed.title : '';
    htmlDraft.value = typeof parsed.html === 'string' ? parsed.html : '';
  } catch {
    title.value = props.section?.title ?? '';
    htmlDraft.value = props.section?.html ?? '';
  }
  mode.value = richTextCompatibilityService.hasUnsupported(htmlDraft.value) ? 'html' : 'editor';
  errors.value = {};
}

function cancel(): void {
  if (dirty.value && !window.confirm('Есть несохранённые изменения. Закрыть редактор?')) return;
  emit('cancel');
}

async function copyAnchor(): Promise<void> {
  if (anchorUrl.value === '') return;
  try {
    await navigator.clipboard.writeText(anchorUrl.value);
    copied.value = true;
  } catch {
    copied.value = false;
  }
}

watch(
  () => [props.ruleset, props.section?.id] as const,
  () => loadFromSection(),
  { immediate: true },
);

watch(
  () => dirty.value,
  (value) => emit('dirty-change', value),
  { immediate: true },
);
</script>

<template>
  <v-card class="card-guide-editor pa-4">
    <div class="d-flex flex-wrap align-center ga-2 mb-3">
      <div class="text-h6">{{ props.section ? 'Раздел правил' : 'Новый раздел' }}</div>
      <v-spacer />
      <v-btn-toggle :model-value="mode" mandatory divided density="compact" @update:model-value="setMode">
        <v-btn value="editor" size="small">Редактор</v-btn>
        <v-btn value="html" size="small">HTML</v-btn>
      </v-btn-toggle>
    </div>

    <v-alert v-if="formError" type="error" class="mb-3">{{ formError }}</v-alert>
    <v-alert v-if="compatibilityTokens.length > 0" type="warning" class="mb-3">
      <template v-if="mode === 'html'">
        Разметка содержит {{ compatibilityTokens.join(', ') }} — открыт режим «HTML», чтобы не потерять её.
      </template>
      <template v-else>
        Визуальный редактор не сохраняет: {{ compatibilityTokens.join(', ') }}. При сохранении разметка будет потеряна.
      </template>
    </v-alert>

    <v-text-field
      v-model="title"
      label="Заголовок раздела"
      :maxlength="255"
      density="comfortable"
      :error-messages="errors.title"
      :disabled="saving"
      @update:model-value="clearError('title')"
    />

    <div class="mb-3">
      <div class="text-caption text-medium-emphasis mb-1">Текст раздела</div>
      <RichTextEditor
        v-if="mode === 'editor'"
        :model-value="htmlDraft"
        :allow-links="true"
        :disabled="saving"
        @update:model-value="onEditorHtml"
      />
      <v-textarea
        v-else
        v-model="htmlDraft"
        label="HTML раздела"
        rows="12"
        auto-grow
        density="comfortable"
        :disabled="saving"
        :error-messages="errors.html"
        @update:model-value="clearError('html')"
      />
      <div v-if="mode === 'editor' && errors.html" class="text-error text-caption mt-1">{{ errors.html }}</div>
    </div>

    <v-text-field
      v-if="anchorUrl"
      :model-value="anchorUrl"
      label="Ссылка на раздел"
      readonly
      density="compact"
      hide-details
      class="mb-3"
    >
      <template #append-inner>
        <v-btn
          icon="mdi-content-copy"
          size="small"
          variant="text"
          :title="copied ? 'Скопировано' : 'Копировать ссылку'"
          @click="copyAnchor"
        />
      </template>
    </v-text-field>

    <div class="card-guide-editor__preview mb-3">
      <div class="text-caption text-medium-emphasis mb-1">Предпросмотр</div>
      <DescriptionHtml :html="htmlDraft" />
    </div>

    <div class="d-flex flex-wrap align-center ga-2">
      <v-btn variant="text" :disabled="saving" @click="cancel">Отмена</v-btn>
      <v-btn variant="text" :disabled="saving || !dirty" @click="reset">Сброс</v-btn>
      <v-spacer />
      <span v-if="dirty" class="text-caption text-medium-emphasis">Есть несохранённые правки</span>
      <v-btn color="primary" :loading="saving" @click="save">
        {{ props.section ? 'Сохранить' : 'Создать раздел' }}
      </v-btn>
    </div>
  </v-card>
</template>

<style scoped>
.card-guide-editor__preview {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  padding: 12px;
}
</style>
