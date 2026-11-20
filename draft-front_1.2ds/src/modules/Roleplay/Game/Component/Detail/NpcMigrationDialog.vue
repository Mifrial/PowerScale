<script setup lang="ts">
import { useSpaceCatalog, useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { computed, ref, watch } from 'vue';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { useCharacterDraft } from '@/modules/Roleplay/Character/init';
import { characterBuildService } from '@/modules/Roleplay/Character/init';
import { characterHttpViewService } from '@/modules/Roleplay/Character/init';
import { characterMigrationService } from '@/modules/Roleplay/Character/init';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { CharacterSheetEditor } from '@/modules/Roleplay/Character/init';
import { MigrationReport } from '@/modules/Roleplay/Character/init';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { MigrationResult } from '@/modules/Roleplay/Character/Dto/MigrationResult';
import type { NpcTranslationPreview } from '@/modules/Roleplay/Game/Dto/NpcTranslationPreview';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { isEmptyMembershipDiff, membershipDiff } from '@/modules/Roleplay/Game/Utils/membershipDiff';
import type { MembershipDiff, MembershipDiffOptions } from '@/modules/Roleplay/Game/Utils/membershipDiff';
import MembershipDiffView from '@/modules/Roleplay/Game/Component/Detail/MembershipDiffView.vue';

const props = defineProps<{
  gameSpaceId: number;
  gameSpaceCode: string;
  gameRulesRevision: number;
  npc: GameNpc | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
  applied: [];
}>();

const spaceCatalog = useSpaceCatalog();
const spaceRevision = useSpaceRevision();
const draftStore = useCharacterDraft();
const { keywords, error: keywordsError, fetchTags } = useKeywords();
const { signal } = useAbortable();

const loading = ref(false);
const error = ref<string | null>(null);
const submitting = ref(false);
const result = ref<MigrationResult | null>(null);
const serverPreview = ref<NpcTranslationPreview | null>(null);
const previewError = ref<string | null>(null);
const phase = ref<'report' | 'editor'>('report');
const editorCompareOpen = ref(false);

const names = ref<Record<string, string>>({});
const targetRules = ref<Rule[]>([]);
const originalVersion = ref<CharacterVersion | null>(null);
const oldRules = ref<Rule[]>([]);

/** Имена правил обеих ревизий: удалённые правила тоже должны читаться в попапах. */
const diffNames = computed<Record<string, string>>(() => ({
  ...Object.fromEntries(oldRules.value.map((rule) => [rule.code, rule.name])),
  ...names.value,
}));

const npcLimits = computed<CharacterCreationConfig>(() => ({
  osTotal: null,
  orTotal: null,
  moneyBudget: null,
}));

const draftKey = computed(() => (props.npc ? `npc:${props.npc.id}:migrate` : null));

const sheetUnchanged = computed(() => {
  const source = props.npc?.version;
  const pending = result.value?.version;
  if (!source || !pending) return false;

  return isEmptyMembershipDiff(membershipDiff(source, pending));
});

function resolve(ruleCode: string): string {
  return diffNames.value[ruleCode] ?? ruleCode;
}

const serverVersions = computed(() => {
  const preview = serverPreview.value;
  if (!preview?.before || !preview.after) return null;

  return {
    before: characterHttpViewService.versionFromStored(preview.before),
    after: characterHttpViewService.versionFromStored(preview.after),
  };
});

const diffOptions: MembershipDiffOptions = { sections: ['characteristics', 'resources'] };
const serverDiff = computed<MembershipDiff | null>(() => {
  const versions = serverVersions.value;
  if (!versions?.before || !versions.after) return null;

  // Правила не передаём: лимит берётся из самого сохранённого документа, а не из «живого» авто-ресурса целевой ревизии.
  return membershipDiff(versions.before, versions.after, resolve, [], diffOptions);
});
const fullServerDiff = computed<MembershipDiff | null>(() => {
  const versions = serverVersions.value;
  if (!versions?.before || !versions.after) return null;

  return membershipDiff(versions.before, versions.after, resolve, [], {
    ...diffOptions,
    includeUnchanged: true,
  });
});

const hasServerChanges = computed(
  () =>
    (serverPreview.value?.changes.length ?? 0) > 0 ||
    (serverPreview.value?.problems.length ?? 0) > 0 ||
    (serverDiff.value?.sections.length ?? 0) > 0,
);

const compareResult = computed<MigrationResult | null>(() => {
  if (!editorCompareOpen.value) return result.value;
  if (phase.value === 'editor') {
    const original = originalVersion.value;
    const draft = draftKey.value ? draftStore.draftOf(draftKey.value) : undefined;
    if (!original || !draft?.build || targetRules.value.length === 0) return result.value;

    return characterMigrationService.compareCurrent(
      original,
      draft.build,
      oldRules.value,
      targetRules.value,
      npcLimits.value,
      keywords.value,
    );
  }

  return result.value;
});

async function applyVersion(version: CharacterVersion): Promise<void> {
  const npc = props.npc;
  if (!npc) return;
  await getGameApi().translateNpc(npc.id, {
    gameId: npc.gameId,
    name: version.name,
    shortDescription: version.shortDescription,
    fullDescription: version.fullDescription,
    tags: npc.tags.map((tag) => tag.label),
    visibility: npc.visibility,
    version,
    expectedNpcActualVersion: npc.actualVersion,
  });
  if (draftKey.value) draftStore.discard(draftKey.value);
  open.value = false;
  emit('applied');
}

async function run(): Promise<void> {
  const npc = props.npc;
  const source = npc?.version;
  if (!npc || !source) return;
  loading.value = true;
  error.value = null;
  try {
    const oldSpace = await spaceCatalog.fetchSpaceByCode(source.spaceCode, signal.value);
    const oldRevision = await spaceRevision.fetchRevision(oldSpace.id, source.rulesRevision, signal.value);
    originalVersion.value = source;
    oldRules.value = oldRevision.rules;
    const newRevision = await spaceRevision.fetchRevision(props.gameSpaceId, props.gameRulesRevision, signal.value);
    names.value = Object.fromEntries(newRevision.rules.map((rule) => [rule.code, rule.name]));
    targetRules.value = newRevision.rules;
    if (keywords.value.length === 0 || keywordsError.value) {
      await fetchTags(signal.value);
    }
    if (keywordsError.value) {
      error.value = keywordsError.value;

      return;
    }
    result.value = characterMigrationService.migrate({
      version: source,
      oldRules: oldRevision.rules,
      oldSpaceId: oldSpace.id,
      newRules: newRevision.rules,
      newSpaceId: props.gameSpaceId,
      newSpaceCode: props.gameSpaceCode,
      newRevision: props.gameRulesRevision,
      effectiveLimits: npcLimits.value,
      keywords: keywords.value,
    });
    try {
      serverPreview.value = await getGameApi().getNpcTranslationPreview(npc.id, signal.value);
      previewError.value = null;
    } catch (e) {
      serverPreview.value = null;
      previewError.value = e instanceof Error ? e.message : 'Не удалось получить предпросмотр перевода';
    }
    phase.value = 'report';
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось запустить миграцию';
  } finally {
    loading.value = false;
  }
}

function submit(): void {
  const migration = result.value;
  if (!migration) return;
  submitting.value = true;
  error.value = null;
  void (async () => {
    try {
      await applyVersion(migration.version);
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Не удалось применить перевод';
    } finally {
      submitting.value = false;
    }
  })();
}

function openEditor(): void {
  const migration = result.value;
  if (!migration || !props.npc || draftKey.value === null) return;
  const build = characterBuildService.fromVersion(migration.version, props.gameSpaceId, targetRules.value as never);
  draftStore.initDraft(draftKey.value, build, npcLimits.value);
  phase.value = 'editor';
}

async function handleEditorSave(version: CharacterVersion): Promise<void> {
  await applyVersion(version);
}

watch(open, (value) => {
  if (value) {
    result.value = null;
    serverPreview.value = null;
    previewError.value = null;
    phase.value = 'report';
    void run();
  }
});
</script>

<template>
  <SlidePanel v-model="open" width="760px">
    <template #header>
      <div class="d-flex align-center ga-2 w-100 migration-header">
        <div class="d-flex flex-column">
          <span class="font-weight-bold text-body-2">Перевод на новую ревизию — {{ npc?.name }}</span>
          <span class="text-caption text-medium-emphasis"
            >Всё, чего нет или чьим требованиям лист не соответствует, сбрасывается. Результат сразу в лист НПС.</span
          >
        </div>
        <v-spacer />
        <v-btn size="small" variant="text" prepend-icon="mdi-compare-horizontal" @click="editorCompareOpen = true">
          Сравнить до/после
        </v-btn>
      </div>
    </template>

    <div class="pa-4 d-flex flex-column ga-3">
      <v-alert v-if="error" type="error" variant="tonal" density="compact">{{ error }}</v-alert>
      <div v-if="loading" class="d-flex justify-center pa-4">
        <v-progress-circular indeterminate width="2" size="28" color="primary" />
      </div>

      <template v-if="result && phase === 'report'">
        <p class="text-body-2 text-medium-emphasis">
          {{
            sheetUnchanged
              ? 'Введённые данные НПС не меняются: расхождения — только в производном листе ниже.'
              : 'Лист НПС переводится на ревизию игры и сразу сохранится (без модерации).'
          }}
        </p>
        <v-alert v-if="previewError" type="warning" variant="tonal" density="compact">{{ previewError }}</v-alert>
        <div v-if="hasServerChanges" class="server-preview">
          <div class="text-caption font-weight-medium mb-1">Сохранённый лист → после перевода</div>
          <MembershipDiffView v-if="serverDiff" :diff="serverDiff" :names="diffNames" hide-legend />
          <div
            v-for="(problem, index) in serverPreview?.problems ?? []"
            :key="`problem-${index}`"
            class="text-caption text-error mt-1"
          >
            {{ problem.message ?? 'Проблема перевода' }}
          </div>
          <details v-if="(serverPreview?.changes.length ?? 0) > 0" class="mt-2">
            <summary class="text-caption text-medium-emphasis">Прочие отличия</summary>
            <div v-for="(change, index) in serverPreview?.changes ?? []" :key="`change-${index}`" class="text-caption">
              {{ change }}
            </div>
          </details>
        </div>
        <MigrationReport
          :result="result"
          :resolve="resolve"
          :ok-label="hasServerChanges ? 'Введённые данные без изменений' : undefined"
          :hide-empty-message="hasServerChanges"
        />
      </template>

      <template v-if="phase === 'editor' && draftKey">
        <div class="migration-editor">
          <CharacterSheetEditor
            :draft-key="draftKey"
            :require-race="false"
            actions-target="#npc-migration-editor-actions"
            :save="handleEditorSave"
          />
        </div>
      </template>
    </div>

    <template #footer>
      <div v-if="result && phase === 'report'" class="d-flex justify-end ga-2 pa-3">
        <template v-if="result.kind === 'conflicts'">
          <v-btn color="warning" variant="tonal" prepend-icon="mdi-account-wrench" @click="openEditor">
            Разрешить конфликт
          </v-btn>
        </template>
        <template v-else>
          <v-btn color="primary" variant="tonal" :loading="submitting" @click="submit">Применить</v-btn>
        </template>
      </div>
      <div
        v-if="phase === 'editor' && draftKey"
        id="npc-migration-editor-actions"
        class="d-flex justify-end ga-2 pa-3"
      ></div>
    </template>

    <v-dialog v-model="editorCompareOpen" max-width="720">
      <v-card v-if="result">
        <v-card-title class="text-subtitle-1">
          {{
            phase === 'report'
              ? 'Все характеристики и ресурсы: сохранённый лист → после перевода'
              : 'Сравнение до миграции и после'
          }}
        </v-card-title>
        <v-card-text>
          <template v-if="phase === 'report'">
            <MembershipDiffView v-if="fullServerDiff" :diff="fullServerDiff" :names="diffNames" show-column-headers />
            <div v-else class="text-body-2 text-medium-emphasis">Сервер не вернул структурированное сравнение.</div>
            <div
              v-for="(problem, index) in serverPreview?.problems ?? []"
              :key="`compare-problem-${index}`"
              class="text-body-2 text-error mt-2"
            >
              {{ problem.message ?? 'Проблема перевода' }}
            </div>
          </template>
          <MigrationReport v-else-if="compareResult" :result="compareResult" :resolve="resolve" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="editorCompareOpen = false">Закрыть</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </SlidePanel>
</template>

<style scoped>
.migration-header {
  padding: 10px 12px;
}
.server-preview {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 8px 12px;
}
</style>

<style>
.migration-editor .editor-stage-nav.editor-nav-bleed {
  margin: -16px -16px 8px;
}
</style>
