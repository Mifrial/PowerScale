<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import type { Space } from '@/modules/Roleplay/RuleSpace/Dto/Space';
import type { RuleSpaceMergeContext } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeContext';
import type { RuleSpaceMergePreview } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergePreview';
import { getRuleSpaceApi } from '@/modules/Roleplay/RuleSpace/init';
import { ruleSpaceMergeService } from '@/modules/Roleplay/RuleSpace/init';
import { abilitySectionTreeService } from '@/modules/Roleplay/RuleSpace/init';
import { ruleDiffService, ruleValidationService, useRuleDrafts } from '@/modules/Roleplay/Rule/init';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { useSectionCatalogStore } from '@/modules/Roleplay/RuleSpace/Store/sectionCatalog';

const RuleSlider = defineAsyncComponent(() => import('@/modules/Roleplay/Rule/Component/RuleSlider.vue'));

type MergeSide = 'source' | 'target';

const props = defineProps<{
  modelValue: boolean;
  space: Space | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  applied: [payload: { sourceRevision: number; mergeBaseRevision: number }];
  error: [message: string];
}>();

const drafts = useRuleDrafts();
const sectionCatalog = useSectionCatalogStore();
const { keywords, error: keywordsError, fetchTags } = useKeywords();
const { signal } = useAbortable();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});

const loading = ref(false);
const loadError = ref<string | null>(null);
const mergeContext = ref<RuleSpaceMergeContext | null>(null);
const preview = ref<RuleSpaceMergePreview | null>(null);
const ruleChoices = ref<Record<string, 'source' | 'target'>>({});
const sectionChoices = ref<Record<string, 'source' | 'target'>>({});
const baselineMessages = ref<Set<string>>(new Set());
const previewSide = ref<MergeSide | null>(null);
const previewCode = ref<string | null>(null);
const rulePreviewOpen = ref(false);

const previewSlice = computed(() => {
  if (!mergeContext.value) return null;

  return previewSide.value === 'source' ? mergeContext.value.source : mergeContext.value.target;
});
const previewKey = computed(() => `${previewSide.value ?? ''}:${previewCode.value ?? ''}`);

function showRule(code: string, side: MergeSide): void {
  previewSide.value = side;
  previewCode.value = code;
  rulePreviewOpen.value = true;
}

const candidate = computed(() =>
  preview.value ? ruleSpaceMergeService.withChoices(preview.value, ruleChoices.value, sectionChoices.value) : null,
);

const messages = computed(() => {
  if (!candidate.value || keywords.value.length === 0) return [];
  const active = candidate.value.rules.filter((rule) => rule.active !== false);
  const result = ruleValidationService.validateCatalog(active, keywords.value);
  const inherited = baselineMessages.value;

  return result.items.filter((item) => !inherited.has(`${item.ruleCode}|${item.message}`));
});

const messagesByCode = computed(() => {
  const grouped = new Map<string, string[]>();
  for (const item of messages.value) {
    const list = grouped.get(item.ruleCode) ?? [];
    list.push(item.message);
    grouped.set(item.ruleCode, list);
  }

  return grouped;
});

function messageKey(item: { ruleCode: string; message: string }): string {
  return `${item.ruleCode}|${item.message}`;
}

async function load(): Promise<void> {
  const space = props.space;
  if (!space) return;
  loading.value = true;
  loadError.value = null;
  rulePreviewOpen.value = false;
  previewSide.value = null;
  previewCode.value = null;
  try {
    if (keywords.value.length === 0) await fetchTags(signal.value);
    if (keywordsError.value) throw new Error(keywordsError.value);
    mergeContext.value = await getRuleSpaceApi().getMergeContext(space.id, signal.value);
    preview.value = ruleSpaceMergeService.prepare(
      mergeContext.value.base,
      mergeContext.value.source,
      mergeContext.value.target,
    );
    ruleChoices.value = {};
    sectionChoices.value = {};
    const activeTarget = mergeContext.value.target.rules.filter((rule) => rule.active !== false);
    const before = ruleValidationService.validateCatalog(activeTarget, keywords.value);
    baselineMessages.value = new Set(before.items.map(messageKey));
  } catch (e) {
    loadError.value = e instanceof Error ? e.message : 'Не удалось загрузить обновление';
  } finally {
    loading.value = false;
  }
}

watch(
  () => props.modelValue,
  (value) => {
    if (value) void load();
  },
);

function apply(): void {
  const space = props.space;
  const contextValue = mergeContext.value;
  const result = candidate.value;
  if (!space || !contextValue || !result || messages.value.length > 0) return;

  const spaceId = space.id;
  const mergedRules = result.rules.map((rule) => ({ ...rule, spaceId }));
  const diff = ruleDiffService.classifyDraftDiff(contextValue.target.rules, mergedRules, result.removedCodes);
  drafts.saveRules(spaceId, [...diff.added, ...diff.changed]);
  drafts.setRemovedCodes(spaceId, [...new Set([...drafts.getRemovedCodes(spaceId), ...result.removedCodes])]);
  if (!abilitySectionTreeService.sameCatalog(result.sections, contextValue.target.sections)) {
    sectionCatalog.saveDraft(spaceId, result.sections);
  }
  emit('applied', {
    sourceRevision: contextValue.sourceRevision,
    mergeBaseRevision: contextValue.mergeBaseRevision,
  });
  open.value = false;
}
</script>

<template>
  <v-dialog :model-value="modelValue" max-width="760" @update:model-value="open = $event">
    <v-card>
      <v-card-title>Обновить из основного</v-card-title>
      <v-card-text>
        <v-alert v-if="loadError" type="error" variant="tonal" class="mb-3">
          {{ loadError }}
          <template #append>
            <v-btn size="small" variant="text" @click="load">Повторить</v-btn>
          </template>
        </v-alert>
        <div v-if="loading" class="d-flex align-center ga-2 py-4">
          <v-progress-circular indeterminate size="22" />
          <span>Загружаем срезы…</span>
        </div>
        <template v-else-if="preview">
          <div class="text-body-2 mb-2">
            Добавить: {{ preview.added.length }}. Изменить: {{ preview.changed.length }}. Удалить:
            {{ preview.removedCodes.length }}. Конфликты: {{ preview.conflicts.length }}.
          </div>
          <v-alert v-if="messages.length" type="error" variant="tonal" class="mb-3">
            Новые ошибки валидации ({{ messages.length }}) — сравните версии перед применением.
          </v-alert>
          <div v-for="conflict in preview.conflicts" :key="conflict.code" class="mb-4">
            <div class="text-subtitle-2">
              {{ conflict.name }} <span class="text-caption">({{ conflict.code }})</span>
            </div>
            <div class="text-caption text-medium-emphasis mb-2">{{ conflict.kind }}</div>
            <v-radio-group v-model="ruleChoices[conflict.code]" inline density="compact" hide-details>
              <div class="d-flex align-center">
                <v-radio label="Игровая версия" value="target" />
                <v-btn
                  v-if="conflict.target"
                  icon="mdi-eye"
                  size="x-small"
                  density="compact"
                  variant="text"
                  class="mx-2"
                  :title="`Показать игровую версию правила «${conflict.name}»`"
                  @click.stop="showRule(conflict.code, 'target')"
                />
              </div>
              <div class="d-flex align-center">
                <v-radio label="Основная версия" value="source" />
                <v-btn
                  v-if="conflict.source"
                  icon="mdi-eye"
                  size="x-small"
                  density="compact"
                  variant="text"
                  class="mx-2"
                  :title="`Показать основную версию правила «${conflict.name}»`"
                  @click.stop="showRule(conflict.code, 'source')"
                />
              </div>
            </v-radio-group>
            <div v-if="messagesByCode.get(conflict.code)" class="text-caption text-error">
              <div v-for="message in messagesByCode.get(conflict.code)" :key="message">{{ message }}</div>
            </div>
          </div>
          <div v-for="choice in preview.sectionChoices" :key="choice.code" class="mb-3">
            <div class="text-subtitle-2">Секция: {{ choice.name }}</div>
            <v-radio-group v-model="sectionChoices[choice.code]" inline density="compact" hide-details>
              <v-radio label="Игровая" value="target" />
              <v-radio label="Основная" value="source" />
            </v-radio-group>
            <div class="text-caption text-warning">Выбор целого дерева может потерять игровые секции.</div>
          </div>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" :disabled="!preview || loading || messages.length > 0" @click="apply">
          Применить в черновик
        </v-btn>
      </v-card-actions>
    </v-card>
    <RuleSlider
      :key="previewKey"
      v-model:open="rulePreviewOpen"
      :rule-code="previewCode"
      :rules="previewSlice?.rules ?? []"
      :keywords="keywords"
      :z-index="3000"
    />
  </v-dialog>
</template>
