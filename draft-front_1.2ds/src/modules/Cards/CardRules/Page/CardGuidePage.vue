<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import DescriptionHtml from '@/modules/Core/UI/Component/DescriptionHtml.vue';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardRulesetsApi } from '@/modules/Cards/Card/init';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import { getCardGuidesApi, cardGuideViewService } from '@/modules/Cards/CardRules/init';
import { CardGuideLimits } from '@/modules/Cards/CardRules/Constant/CardGuideLimits';

const route = useRoute();
const router = useRouter();
const activeRulesets = ref<RuleSetRecord[]>([]);
const rulesetsLoading = ref(false);
const rulesetsError = ref<string | null>(null);
const rulesetsLoaded = ref(false);
const sections = ref<CardGuideSection[]>([]);
const sectionsLoading = ref(false);
const sectionsError = ref<string | null>(null);
const inactiveSystem = ref(false);
const inactiveRuleset = ref<RuleSetRecord | null>(null);
let rulesetsRequestId = 0;
let sectionsRequestId = 0;
let sectionsController: AbortController | null = null;

const queryRuleset = computed(() => (typeof route.query.ruleset === 'string' ? route.query.ruleset.trim() : ''));
const effectiveRuleset = computed(() => queryRuleset.value || activeRulesets.value[0]?.code || '');
const rulesetOptions = computed(() =>
  cardGuideViewService.rulesetOptions(activeRulesets.value, inactiveRuleset.value, effectiveRuleset.value),
);

async function loadRulesets(): Promise<void> {
  const current = ++rulesetsRequestId;
  rulesetsLoading.value = true;
  rulesetsError.value = null;
  try {
    const list = await getCardRulesetsApi().getRulesets();
    if (current !== rulesetsRequestId) return;
    activeRulesets.value = list;
    rulesetsLoaded.value = true;
    const first = list[0];
    if (queryRuleset.value === '' && first) {
      await router.replace({ query: { ...route.query, ruleset: first.code }, hash: '' });

      return;
    }
    await loadSections();
  } catch (caught) {
    if (current !== rulesetsRequestId) return;
    activeRulesets.value = [];
    rulesetsError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить системы правил';
    rulesetsLoaded.value = true;
    if (queryRuleset.value !== '') await loadSections();
  } finally {
    if (current === rulesetsRequestId) rulesetsLoading.value = false;
  }
}

async function loadSections(): Promise<void> {
  sectionsController?.abort();
  const current = ++sectionsRequestId;
  const code = effectiveRuleset.value;
  if (code === '') {
    sections.value = [];
    sectionsError.value = null;
    sectionsLoading.value = false;
    inactiveSystem.value = false;
    inactiveRuleset.value = null;

    return;
  }

  const controller = new AbortController();
  sectionsController = controller;
  sectionsLoading.value = true;
  sectionsError.value = null;
  inactiveSystem.value = false;
  inactiveRuleset.value = null;
  try {
    if (!activeRulesets.value.some((record) => record.code === code)) {
      const record = await getCardRulesetsApi().getRulesetByCode(code, controller.signal);
      if (current !== sectionsRequestId) return;
      inactiveRuleset.value = record;
      inactiveSystem.value = true;
    }
    const list = await getCardGuidesApi().getSections(code, controller.signal);
    if (current !== sectionsRequestId) return;
    sections.value = list;
    await nextTick();
    scrollToHash();
  } catch (caught) {
    if (current !== sectionsRequestId || controller.signal.aborted) return;
    sections.value = [];
    sectionsError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить разделы правил';
  } finally {
    if (current === sectionsRequestId) sectionsLoading.value = false;
  }
}

function onSelectRuleset(code: string | null): void {
  if (!code || code === queryRuleset.value) return;
  void router.replace({ query: { ...route.query, ruleset: code }, hash: '' });
}

function onTocClick(section: CardGuideSection): void {
  const hash = `#${cardGuideViewService.anchor(section.id)}`;
  void router.replace({ query: { ...route.query, ruleset: effectiveRuleset.value }, hash });
  void nextTick().then(scrollToHash);
}

function scrollToHash(): void {
  const hash = route.hash;
  if (!hash.startsWith(`#${CardGuideLimits.anchorPrefix}`)) return;
  const element = document.getElementById(decodeURIComponent(hash.slice(1)));
  element?.scrollIntoView({ block: 'start' });
}

watch(
  () => route.query.ruleset,
  (value, previous) => {
    if (!rulesetsLoaded.value || value === previous) return;
    void loadSections();
  },
);

watch(
  () => route.hash,
  (hash) => {
    if (hash !== '') void nextTick().then(scrollToHash);
  },
);

onMounted(() => {
  void loadRulesets();
});

onUnmounted(() => {
  sectionsController?.abort();
});
</script>

<template>
  <v-container class="card-guide-page">
    <div class="d-flex flex-wrap ga-3 align-center mb-4">
      <v-select
        :model-value="effectiveRuleset || null"
        :items="rulesetOptions"
        item-title="title"
        item-value="value"
        label="Система правил"
        density="compact"
        hide-details
        class="card-guide-page__select"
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

    <v-progress-linear v-if="sectionsLoading" indeterminate class="mb-4" />
    <v-alert v-if="sectionsError" type="error" class="mb-4">
      {{ sectionsError }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="loadSections">Повторить</v-btn>
      </template>
    </v-alert>
    <div
      v-if="!sectionsLoading && !sectionsError && effectiveRuleset && sections.length === 0"
      class="text-center text-medium-emphasis pa-8"
    >
      Разделы правил пока не добавлены
    </div>

    <v-row v-if="sections.length > 0">
      <v-col cols="12" md="3">
        <nav aria-label="Оглавление правил">
          <v-card variant="outlined" class="pa-2">
            <v-list density="compact" nav>
              <v-list-item
                v-for="section in sections"
                :key="section.id"
                :href="`#${cardGuideViewService.anchor(section.id)}`"
                @click.prevent="onTocClick(section)"
              >
                <v-list-item-title>{{ section.title }}</v-list-item-title>
              </v-list-item>
            </v-list>
          </v-card>
        </nav>
      </v-col>
      <v-col cols="12" md="9">
        <section
          v-for="section in sections"
          :id="cardGuideViewService.anchor(section.id)"
          :key="section.id"
          class="card-guide-page__section"
        >
          <h2 class="text-h5 mb-2">{{ section.title }}</h2>
          <DescriptionHtml :html="section.html" />
        </section>
      </v-col>
    </v-row>
  </v-container>
</template>

<style scoped>
.card-guide-page__select {
  max-width: 360px;
}

.card-guide-page__section {
  scroll-margin-top: 80px;
  margin-bottom: 24px;
}
</style>
