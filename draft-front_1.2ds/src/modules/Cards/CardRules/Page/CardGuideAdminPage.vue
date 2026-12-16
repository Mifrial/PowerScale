<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardRulesetsApi } from '@/modules/Cards/Card/init';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import { getCardGuidesAdminApi, cardGuideViewService } from '@/modules/Cards/CardRules/init';
import CardGuideSectionEditor from '@/modules/Cards/CardRules/Component/CardGuideSectionEditor.vue';

const route = useRoute();
const router = useRouter();
const activeRulesets = ref<RuleSetRecord[]>([]);
const rulesetsLoading = ref(false);
const rulesetsError = ref<string | null>(null);
const rulesetsLoaded = ref(false);
const sections = ref<CardGuideSection[]>([]);
const listLoading = ref(false);
const listError = ref<string | null>(null);
const inactiveSystem = ref(false);
const inactiveRuleset = ref<RuleSetRecord | null>(null);
const selectedId = ref<number | null>(null);
const creating = ref(false);
const editorDirty = ref(false);
const actionError = ref<string | null>(null);
const retryAction = ref<(() => void) | null>(null);
const reorderError = ref<string | null>(null);
const lastReorder = ref<{ ruleset: string; ids: number[] } | null>(null);
const reordering = ref(false);
const togglingId = ref<number | null>(null);
let listRequestId = 0;
let pendingConfirmedNavigation = false;

const queryRuleset = computed(() => (typeof route.query.ruleset === 'string' ? route.query.ruleset.trim() : ''));
const effectiveRuleset = computed(() => queryRuleset.value || activeRulesets.value[0]?.code || '');
const rulesetOptions = computed(() =>
  cardGuideViewService.rulesetOptions(activeRulesets.value, inactiveRuleset.value, effectiveRuleset.value),
);
const selectedSection = computed(() =>
  selectedId.value === null ? null : (sections.value.find((section) => section.id === selectedId.value) ?? null),
);

function errorMessage(caught: unknown, fallback: string): string {
  return caught instanceof ActionFailure ? caught.message : fallback;
}

function resetSelection(): void {
  selectedId.value = null;
  creating.value = false;
  editorDirty.value = false;
  actionError.value = null;
  reorderError.value = null;
  retryAction.value = null;
}

async function loadRulesets(): Promise<void> {
  rulesetsLoading.value = true;
  rulesetsError.value = null;
  try {
    const list = await getCardRulesetsApi().getRulesets();
    activeRulesets.value = list;
    rulesetsLoaded.value = true;
    const first = list[0];
    if (queryRuleset.value === '' && first) {
      await router.replace({ query: { ...route.query, ruleset: first.code }, hash: '' });

      return;
    }
    await loadSections();
  } catch (caught) {
    activeRulesets.value = [];
    rulesetsError.value = errorMessage(caught, 'Не удалось загрузить системы правил');
    rulesetsLoaded.value = true;
    if (queryRuleset.value !== '') await loadSections();
  } finally {
    rulesetsLoading.value = false;
  }
}

async function loadSections(): Promise<void> {
  const current = ++listRequestId;
  const code = effectiveRuleset.value;
  if (code === '') {
    sections.value = [];
    listError.value = null;
    listLoading.value = false;
    inactiveSystem.value = false;
    inactiveRuleset.value = null;

    return;
  }

  listLoading.value = true;
  listError.value = null;
  inactiveRuleset.value = null;
  try {
    if (!activeRulesets.value.some((record) => record.code === code)) {
      const record = await getCardRulesetsApi().getRulesetByCode(code);
      if (current !== listRequestId) return;
      inactiveRuleset.value = record;
      inactiveSystem.value = true;
    } else {
      inactiveSystem.value = false;
    }
    const list = await getCardGuidesAdminApi().getList(code);
    if (current !== listRequestId) return;
    sections.value = list;
    if (selectedId.value !== null && !list.some((section) => section.id === selectedId.value)) {
      selectedId.value = null;
      creating.value = false;
    }
  } catch (caught) {
    if (current !== listRequestId) return;
    listError.value = errorMessage(caught, 'Не удалось загрузить разделы правил');
  } finally {
    if (current === listRequestId) listLoading.value = false;
  }
}

function askDiscard(): boolean {
  return !editorDirty.value || window.confirm('Есть несохранённые изменения. Продолжить без сохранения?');
}

function confirmRouteChange(): boolean {
  if (!editorDirty.value) return true;
  if (!askDiscard()) return false;
  pendingConfirmedNavigation = true;

  return true;
}

function onSelectRuleset(code: string | null): void {
  if (!code || code === queryRuleset.value) return;
  void router.replace({ query: { ...route.query, ruleset: code }, hash: '' });
}

function startCreate(): void {
  if (effectiveRuleset.value === '') return;
  if (!askDiscard()) return;
  selectedId.value = null;
  creating.value = true;
  actionError.value = null;
  reorderError.value = null;
}

function selectSection(section: CardGuideSection): void {
  if (selectedId.value === section.id && !creating.value) return;
  if (!askDiscard()) return;
  creating.value = false;
  selectedId.value = section.id;
  actionError.value = null;
  reorderError.value = null;
}

function cancelEditor(): void {
  creating.value = false;
  selectedId.value = null;
  editorDirty.value = false;
}

async function onSaved(saved: CardGuideSection): Promise<void> {
  creating.value = false;
  selectedId.value = saved.id;
  editorDirty.value = false;
  await loadSections();
}

async function performToggle(id: number, active: boolean): Promise<void> {
  togglingId.value = id;
  actionError.value = null;
  retryAction.value = null;
  try {
    await getCardGuidesAdminApi().setActive(id, active);
    await loadSections();
  } catch (caught) {
    actionError.value = errorMessage(caught, 'Не удалось изменить активность раздела');
    retryAction.value = () => {
      void performToggle(id, active);
    };
  } finally {
    togglingId.value = null;
  }
}

async function toggleActive(section: CardGuideSection): Promise<void> {
  await performToggle(section.id, !section.active);
}

async function performReorder(ruleset: string, ids: number[]): Promise<void> {
  lastReorder.value = { ruleset, ids };
  reorderError.value = null;
  reordering.value = true;
  try {
    await getCardGuidesAdminApi().reorder(ruleset, ids);
    await loadSections();
  } catch (caught) {
    reorderError.value = errorMessage(caught, 'Не удалось изменить порядок разделов');
  } finally {
    reordering.value = false;
  }
}

function moveSection(index: number, delta: number): void {
  if (reordering.value || listLoading.value) return;
  const targetIndex = index + delta;
  if (targetIndex < 0 || targetIndex >= sections.value.length) return;
  const ids = sections.value.map((section) => section.id);
  const moved = ids[index];
  const swapped = ids[targetIndex];
  if (moved === undefined || swapped === undefined) return;
  ids[index] = swapped;
  ids[targetIndex] = moved;
  void performReorder(effectiveRuleset.value, ids);
}

function retryReorder(): void {
  const last = lastReorder.value;
  if (last && !reordering.value) void performReorder(last.ruleset, last.ids);
}

function runRetry(): void {
  retryAction.value?.();
}

function onDirtyChange(value: boolean): void {
  editorDirty.value = value;
}

onBeforeRouteLeave(() => confirmRouteChange());

onBeforeRouteUpdate((to, from) => {
  if (to.query.ruleset === from.query.ruleset) return true;

  return confirmRouteChange();
});

watch(
  () => route.query.ruleset,
  (value, previous) => {
    if (!rulesetsLoaded.value || value === previous) return;
    const approvedByGuard = pendingConfirmedNavigation;
    pendingConfirmedNavigation = false;
    if (!approvedByGuard && !askDiscard()) return;
    resetSelection();
    void loadSections();
  },
);

onMounted(() => {
  void loadRulesets();
});
</script>

<template>
  <v-container class="card-guide-admin-page">
    <Teleport to="#editor-actions" defer>
      <v-btn
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        :disabled="!effectiveRuleset || listLoading"
        @click="startCreate"
      >
        Новый раздел
      </v-btn>
    </Teleport>

    <div class="d-flex flex-wrap ga-3 align-center mb-4">
      <v-select
        :model-value="effectiveRuleset || null"
        :items="rulesetOptions"
        item-title="title"
        item-value="value"
        label="Система правил"
        density="compact"
        hide-details
        class="card-guide-admin-page__select"
        :loading="rulesetsLoading"
        :disabled="rulesetsLoading || rulesetOptions.length === 0"
        @update:model-value="onSelectRuleset"
      />
      <v-btn v-if="rulesetsError" size="small" variant="tonal" @click="loadRulesets">Повторить</v-btn>
    </div>

    <v-progress-linear v-if="rulesetsLoading" indeterminate class="mb-4" />
    <v-alert v-if="rulesetsError" type="error" class="mb-4">{{ rulesetsError }}</v-alert>
    <v-alert v-if="inactiveSystem" type="warning" class="mb-4">
      Система правил «{{ effectiveRuleset }}» выключена
    </v-alert>
    <v-alert
      v-if="!rulesetsLoading && !rulesetsError && activeRulesets.length === 0 && queryRuleset === ''"
      type="info"
      class="mb-4"
    >
      Нет активных систем правил
    </v-alert>

    <v-row>
      <v-col cols="12" md="5">
        <v-card variant="outlined">
          <v-card-title class="text-subtitle-1">Разделы правил</v-card-title>
          <v-progress-linear v-if="listLoading" indeterminate />
          <v-alert v-if="listError" type="error" class="ma-3">
            {{ listError }}
            <template #append>
              <v-btn size="small" variant="tonal" @click="loadSections">Повторить</v-btn>
            </template>
          </v-alert>
          <v-alert v-if="actionError" type="error" class="ma-3">
            {{ actionError }}
            <template v-if="retryAction" #append>
              <v-btn size="small" variant="tonal" @click="runRetry">Повторить</v-btn>
            </template>
          </v-alert>
          <v-alert v-if="reorderError" type="error" class="ma-3">
            {{ reorderError }}
            <template #append>
              <v-btn size="small" variant="tonal" @click="retryReorder">Повторить</v-btn>
            </template>
          </v-alert>
          <v-list v-if="sections.length > 0">
            <v-list-item
              v-for="(section, index) in sections"
              :key="section.id"
              :active="selectedId === section.id"
              @click="selectSection(section)"
            >
              <template #prepend>
                <v-btn
                  icon="mdi-arrow-up"
                  size="x-small"
                  variant="text"
                  title="Выше"
                  :disabled="index === 0 || reordering || listLoading"
                  @click.stop="moveSection(index, -1)"
                />
                <v-btn
                  icon="mdi-arrow-down"
                  size="x-small"
                  variant="text"
                  title="Ниже"
                  :disabled="index === sections.length - 1 || reordering || listLoading"
                  @click.stop="moveSection(index, 1)"
                />
              </template>
              <v-list-item-title>{{ section.title }}</v-list-item-title>
              <v-list-item-subtitle>#{{ section.position }} · {{ section.ruleset }}</v-list-item-subtitle>
              <template #append>
                <v-chip size="x-small" :color="section.active ? 'success' : 'warning'" variant="tonal">
                  {{ section.active ? 'активен' : 'выключен' }}
                </v-chip>
                <v-btn
                  size="small"
                  variant="text"
                  :loading="togglingId === section.id"
                  :disabled="reordering"
                  @click.stop="toggleActive(section)"
                >
                  {{ section.active ? 'Выключить' : 'Включить' }}
                </v-btn>
              </template>
            </v-list-item>
          </v-list>
          <v-list-item v-else-if="!listLoading && !listError" title="Разделы ещё не добавлены" />
        </v-card>
      </v-col>
      <v-col cols="12" md="7">
        <CardGuideSectionEditor
          v-if="creating || selectedSection"
          :key="creating ? 'new' : selectedSection?.id"
          :ruleset="effectiveRuleset"
          :section="creating ? null : selectedSection"
          @saved="onSaved"
          @cancel="cancelEditor"
          @dirty-change="onDirtyChange"
        />
        <div v-else-if="!listLoading && effectiveRuleset && !listError" class="text-center text-medium-emphasis pa-8">
          Выберите раздел для редактирования или создайте новый
        </div>
      </v-col>
    </v-row>
  </v-container>
</template>

<style scoped>
.card-guide-admin-page__select {
  max-width: 360px;
}
</style>
