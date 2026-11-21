<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import RuleSpecView from '@/modules/Roleplay/Rule/Component/RuleSpecView.vue';
import { RULE_TYPE_LABELS } from '@/modules/Roleplay/Rule/Constant/RULE_TYPE_LABELS';
import { ruleRevisionResolverService } from '@/modules/Roleplay/Rule/Service/Instance/ruleRevisionResolverService';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import DescriptionHtml from '@/modules/Core/UI/Component/DescriptionHtml.vue';

const props = defineProps<{
  ruleCode: string | null;
  /** Контекст ревизии (пространство + номер ревизии): резолвим правило из её среза, а не каталога. */
  spaceId?: number | null;
  rulesRevision?: number | null;
  /** Код пространства для перехода на страницу правила. */
  spaceCode?: string | null;
  /** Контекст маршрута (`draft` или номер ревизии); по умолчанию — `rulesRevision`. */
  ctx?: string | number | null;
  /** Готовый срез правил (редактор/карточка персонажа) — без повторной загрузки ревизии. */
  rules?: Rule[];
  keywords?: Keyword[];
  /** Поверх открытого диалога, из которого показываем правило. */
  zIndex?: number;
}>();

const open = defineModel<boolean>('open', { default: false });
const { keywords: catalogKeywords, fetchTags } = useKeywords();

const ruleData = ref<Rule | null>(null);
const sliceRules = ref<Rule[]>([]);
const error = ref<string | null>(null);
const nestedRuleId = ref<string | null>(null);
const nestedOpen = ref(false);

const typeLabel = computed(() =>
  ruleData.value ? (RULE_TYPE_LABELS[ruleData.value.type] ?? ruleData.value.type) : '',
);

const resolvedKeywords = computed(() => props.keywords ?? catalogKeywords.value);

const pageCtx = computed(() => props.ctx ?? props.rulesRevision ?? null);

const pageTo = computed(() => {
  const rule = ruleData.value;
  const spaceCode = props.spaceCode;
  const ctx = pageCtx.value;
  if (!rule || !spaceCode || ctx == null || ctx === '') return null;

  return `/space/${spaceCode}/${ctx}/rules/${encodeURIComponent(rule.code)}`;
});

async function loadRule() {
  const id = props.ruleCode;
  if (id == null) {
    ruleData.value = null;
    sliceRules.value = [];
    error.value = null;

    return;
  }
  error.value = null;
  ruleData.value = null;
  sliceRules.value = [];
  try {
    if (props.rules?.length) {
      const found = props.rules.find((rule) => rule.code === id) ?? null;
      ruleData.value = found;
      sliceRules.value = props.rules;
      if (found == null) error.value = 'Правило не найдено в ревизии';
    } else {
      const slice = await ruleRevisionResolverService.resolveRevisionSlice({
        spaceId: props.spaceId ?? null,
        rulesRevision: props.rulesRevision ?? null,
        ruleCode: id,
      });
      ruleData.value = slice.rule;
      sliceRules.value = slice.rules;
      if (slice.rule == null) error.value = 'Правило не найдено в ревизии';
    }
    if (!props.keywords && catalogKeywords.value.length === 0) {
      await fetchTags();
    }
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    error.value = 'Не удалось загрузить правило';
  }
}

function openInlineRule(ruleCode: string): void {
  nestedRuleId.value = ruleCode;
  nestedOpen.value = true;
}

watch(
  () => `${props.ruleCode ?? ''}|${props.spaceId ?? ''}|${props.rulesRevision ?? ''}|${props.rules?.length ?? 0}`,
  loadRule,
  { immediate: true },
);
</script>

<template>
  <SlidePanel v-model="open" width="640px" :page-to="pageTo" page-label="Открыть страницу правила" :z-index="zIndex">
    <div v-if="ruleData" class="pa-6">
      <div class="rule-slider__title">
        <div class="rule-slider__title-main">
          <h2 class="text-h6 font-weight-medium">{{ ruleData.name }}</h2>
          <v-chip size="x-small" variant="tonal">{{ typeLabel }}</v-chip>
        </div>
        <code class="rule-slider__code text-caption text-medium-emphasis">{{ ruleData.code }}</code>
      </div>
      <v-card variant="outlined" class="mb-4">
        <v-card-title class="text-body-2 font-weight-bold">Описание</v-card-title>
        <v-card-text class="rule-slider__description">
          <DescriptionHtml :html="ruleData.description" @open-rule="openInlineRule" />
        </v-card-text>
      </v-card>
      <RuleSpecView :rule="ruleData" :rules="sliceRules" :keywords="resolvedKeywords" @open-rule="openInlineRule" />
    </div>
    <v-alert v-else-if="error" type="error" class="ma-6">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="loadRule">Попробовать снова</v-btn>
      </template>
    </v-alert>
    <div v-else class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <RuleSlider
      v-model:open="nestedOpen"
      :rule-code="nestedRuleId"
      :space-code="spaceCode"
      :ctx="pageCtx"
      :rules="sliceRules"
      :keywords="resolvedKeywords"
      :z-index="(zIndex ?? 2000) + 10"
    />
  </SlidePanel>
</template>

<style scoped>
.rule-slider__title {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 16px;
}

.rule-slider__title-main {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.rule-slider__title-main h2 {
  min-width: 0;
  overflow-wrap: anywhere;
}

.rule-slider__code {
  flex-shrink: 0;
  margin-left: auto;
  white-space: nowrap;
}

/* Переносы строк внутри описания правила (текст моков содержит \n). */
.rule-slider__description {
  white-space: pre-line;
}
</style>
