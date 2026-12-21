<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import type { Space } from '@/modules/Roleplay/RuleSpace/Dto/Space';
import { useSpaceRevisionStore } from '@/modules/Roleplay/RuleSpace/Store/spaceRevision';
import { useSectionCatalogStore } from '@/modules/Roleplay/RuleSpace/Store/sectionCatalog';
import { useSpaceDraftDiff } from '@/modules/Roleplay/RuleSpace/Composables/useSpaceDraftDiff';
import { useRuleDrafts } from '@/modules/Roleplay/Rule/init';
import { RULE_TYPE_LABELS } from '@/modules/Roleplay/Rule/Constant/RULE_TYPE_LABELS';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { publishService } from '@/modules/Roleplay/RuleSpace/Service/Instance/publishService';
import { abilityParameterSpecService } from '@/modules/Roleplay/Rule/init';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { PublishSummary } from '@/modules/Roleplay/RuleSpace/Dto/PublishSummary';

const props = defineProps<{
  modelValue: boolean;
  space: Space | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  published: [revision: number];
  error: [message: string];
}>();

const revisionStore = useSpaceRevisionStore();
const sectionCatalog = useSectionCatalogStore();
const drafts = useRuleDrafts();
const { draftDiff } = useSpaceDraftDiff(() => props.space?.id ?? null);
const { keywords, error: keywordsError, fetchTags } = useKeywords();
const { signal } = useAbortable();

const open = computed({
  get: () => props.modelValue,
  set: (v: boolean) => emit('update:modelValue', v),
});

const publishing = ref(false);
const preparing = ref(false);
const summary = ref<PublishSummary | null>(null);
const publishError = ref<string | null>(null);
const publishConflict = ref(false);

const baseRevision = computed(() => {
  const space = props.space;
  if (!space) return 0;
  const context = revisionStore.activeContext;
  if (context.spaceId === space.id && context.revision !== null) return context.revision;

  return space.revision;
});

const publishAdded = computed(() => summary.value?.added ?? []);
const publishChanged = computed(() => summary.value?.changed ?? []);
const publishRemoved = computed(() => summary.value?.removed ?? []);
const publishProblems = computed(() => summary.value?.problems ?? []);
const publishSpaceErrors = computed(() => summary.value?.spaceErrors ?? []);

const hasPublishProblems = computed(() => publishProblems.value.length > 0 || publishSpaceErrors.value.length > 0);
const hasParameterBoundProblems = computed(() =>
  publishProblems.value.some((entry) =>
    entry.messages.some((message) => message.includes('kind scalar') || message.includes('kind dimensional')),
  ),
);
const publishCount = computed(
  () =>
    publishAdded.value.length +
    publishChanged.value.length +
    publishRemoved.value.length +
    (summary.value?.catalogDirty ? 1 : 0),
);

watch(
  () => props.modelValue,
  (openNow) => {
    if (openNow && props.space) void prepare();
  },
);

async function prepare() {
  const space = props.space;
  if (!space) return;
  preparing.value = true;
  summary.value = null;
  publishError.value = null;
  publishConflict.value = false;
  try {
    if (keywords.value.length === 0) {
      await fetchTags(signal.value);
    }
    if (keywordsError.value) return;
    const spaceId = space.id;
    const catalogDirty = sectionCatalog.isDirty(spaceId, revisionStore.activeRevision?.sections ?? []);
    summary.value = publishService.prepareFromDiff(
      draftDiff.value,
      revisionStore.effectiveRules,
      keywords.value,
      catalogDirty,
    );
  } finally {
    preparing.value = false;
  }
}

async function reloadBase() {
  const space = props.space;
  if (!space) return;
  await revisionStore.syncFromContext(space.id, 'draft', undefined, signal.value);
  await prepare();
}

function coerceParameterBounds(): void {
  const space = props.space;
  if (!space) return;
  const changed = abilityParameterSpecService.coerceMismatchedOnRules(revisionStore.effectiveRules);
  if (changed.length === 0) return;
  drafts.saveRules(space.id, changed);
  void prepare();
}

async function publishDraft() {
  const space = props.space;
  if (!space || hasPublishProblems.value) return;
  publishing.value = true;
  publishError.value = null;
  publishConflict.value = false;
  try {
    const rules = [...draftDiff.value.added, ...draftDiff.value.changed];
    const catalogDirty = sectionCatalog.isDirty(space.id, revisionStore.activeRevision?.sections ?? []);
    const sections = catalogDirty ? (sectionCatalog.getDraftSections(space.id) ?? []) : undefined;
    const result = await revisionStore.commitDraft(
      space.id,
      rules,
      baseRevision.value,
      undefined,
      drafts.getRemovedCodes(space.id),
      sections,
    );
    drafts.discardDraft(space.id);
    emit('update:modelValue', false);
    emit('published', result.revision);
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    publishConflict.value = e instanceof ActionFailure && e.code === 'RULESPACE_CONFLICT';
    if (e instanceof ActionFailure && summary.value) {
      summary.value = publishService.mergeServerProblems(summary.value, e.details);
    }
    const message = e instanceof Error ? e.message : 'Ошибка публикации';
    publishError.value = message;
    emit('error', message);
  } finally {
    publishing.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640">
    <v-card>
      <v-card-title>Публикация черновика</v-card-title>
      <v-card-text>
        <div v-if="preparing" class="d-flex justify-center pa-6">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>
        <v-alert v-else-if="keywordsError" type="error" class="mb-4">
          {{ keywordsError }}
          <template #append>
            <v-btn size="small" variant="tonal" @click="prepare">Повторить</v-btn>
          </template>
        </v-alert>
        <template v-else>
          <div class="text-body-2 mb-4">
            Будут опубликованы {{ publishCount }} изменений поверх версии {{ baseRevision }}.
          </div>

          <div v-if="summary?.catalogDirty" class="mb-3 text-body-2">Изменено дерево секций каталога.</div>

          <div v-if="publishChanged.length > 0" class="mb-3">
            <div class="text-subtitle-2 font-weight-medium mb-1">Изменённые ({{ publishChanged.length }})</div>
            <div
              v-for="rule in publishChanged"
              :key="rule.code"
              class="d-flex align-center pa-2 mb-1 bg-surface-variant rounded"
            >
              <span class="text-body-2">{{ rule.name }}</span>
              <v-chip size="x-small" class="ml-2" variant="tonal">{{ RULE_TYPE_LABELS[rule.type] }}</v-chip>
            </div>
          </div>

          <div v-if="publishAdded.length > 0" class="mb-3">
            <div class="text-subtitle-2 font-weight-medium mb-1">Новые ({{ publishAdded.length }})</div>
            <div
              v-for="rule in publishAdded"
              :key="rule.code"
              class="d-flex align-center pa-2 mb-1 bg-surface-variant rounded"
            >
              <span class="text-body-2">{{ rule.name }}</span>
              <v-chip size="x-small" class="ml-2" variant="tonal">{{ RULE_TYPE_LABELS[rule.type] }}</v-chip>
            </div>
          </div>

          <div v-if="publishRemoved.length > 0" class="mb-3">
            <div class="text-subtitle-2 font-weight-medium mb-1">Удаляемые ({{ publishRemoved.length }})</div>
            <div
              v-for="rule in publishRemoved"
              :key="rule.code"
              class="d-flex align-center pa-2 mb-1 bg-surface-variant rounded"
            >
              <span class="text-body-2">{{ rule.name }}</span>
              <v-chip size="x-small" class="ml-2" variant="tonal">{{ RULE_TYPE_LABELS[rule.type] }}</v-chip>
            </div>
          </div>

          <v-alert v-if="publishError" type="error" class="mb-4" closable @click:close="publishError = null">
            {{ publishError }}
            <template v-if="publishConflict" #append>
              <v-btn size="small" variant="tonal" @click="reloadBase">Перечитать срез</v-btn>
            </template>
          </v-alert>

          <div v-if="hasPublishProblems">
            <div class="text-subtitle-2 font-weight-medium text-error mb-1">
              Проблемные ({{ publishProblems.length + publishSpaceErrors.length }})
            </div>
            <div class="text-body-2 text-error mb-2">
              В черновике есть правила с ошибками. Исправьте их перед публикацией.
            </div>
            <v-btn
              v-if="hasParameterBoundProblems"
              class="mb-3"
              size="small"
              variant="tonal"
              color="warning"
              @click="coerceParameterBounds"
            >
              Привести границы параметров к kind
            </v-btn>
            <div v-for="entry in publishProblems" :key="entry.ruleCode" class="publish-problem pa-2 mb-1 rounded">
              <div class="text-body-2 font-weight-medium">{{ entry.ruleName }}</div>
              <div v-for="(msg, i) in entry.messages" :key="i" class="text-body-2 text-error pa-1">
                {{ msg }}
              </div>
            </div>
            <div v-for="(msg, i) in publishSpaceErrors" :key="'s' + i" class="text-body-2 text-error pa-1">
              {{ msg }}
            </div>
          </div>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn
          color="primary"
          variant="tonal"
          :loading="publishing"
          :disabled="preparing || !!keywordsError || hasPublishProblems || publishCount === 0"
          @click="publishDraft"
        >
          Подтвердить публикацию
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.publish-problem {
  background: rgba(var(--v-theme-error), 0.1);
}
</style>
