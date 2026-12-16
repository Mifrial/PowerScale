<script setup lang="ts">
import { computed, watch } from 'vue';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { SenseSpec } from '@/modules/Roleplay/Rule/Dto/SenseSpec';
import type { SenseCoverage } from '@/modules/Roleplay/Rule/Dto/SenseCoverage';
import type { SenseReveal } from '@/modules/Roleplay/Rule/Enum/SenseReveal';
import { SENSE_REVEAL_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Sense/SENSE_REVEAL_OPTIONS';
import { SENSE_COVERAGE_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Sense/SENSE_COVERAGE_OPTIONS';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';

const props = defineProps<{
  name: string;
  code: string;
  codeDisabled?: boolean;
  description: string;
  keywordIds: number[];
  spec: RuleSpec | null;
  keywordOptions: { title: string; value: number }[];
}>();

const emit = defineEmits<{
  'update:name': [value: string];
  'update:code': [value: string];
  'update:description': [value: string];
  'update:keywordIds': [value: number[]];
  'update:spec': [value: SenseSpec];
}>();

const specToEmit = computed<SenseSpec>(() => {
  if (props.spec && 'type' in props.spec && props.spec.type === 'sense') return props.spec;

  return {
    type: 'sense',
    status: 'precise',
    radius: { base: 30, size: 0 },
    auto_add: false,
    reveals: ['terrain', 'creatures', 'objects'],
    coverage: { shape: 'circle', angle: 360 },
  };
});

const reveals = computed<SenseReveal[]>(() => specToEmit.value.reveals ?? []);

const coverage = computed<SenseCoverage>(() => specToEmit.value.coverage ?? { shape: 'circle', angle: 360 });

function setAutoAdd(autoAdd: boolean): void {
  emit('update:spec', { ...specToEmit.value, auto_add: autoAdd });
}

function setReveals(value: SenseReveal[] | null): void {
  emit('update:spec', { ...specToEmit.value, reveals: value ?? [] });
}

function setCoverageShape(value: string | null): void {
  const shape = value === 'sector' ? 'sector' : 'circle';
  emit('update:spec', {
    ...specToEmit.value,
    coverage: { shape, angle: shape === 'sector' ? (coverage.value.angle === 360 ? 180 : coverage.value.angle) : 360 },
  });
}

function setCoverageAngle(value: number | string | null): void {
  const parsed = typeof value === 'number' ? value : Number(value);
  if (!Number.isFinite(parsed)) return;
  emit('update:spec', {
    ...specToEmit.value,
    coverage: { shape: 'sector', angle: Math.max(1, Math.min(359, Math.round(parsed))) },
  });
}
watch(specToEmit, (value) => emit('update:spec', value), { immediate: true });
</script>

<template>
  <RuleEditorBase
    :name="name"
    @update:name="(v) => emit('update:name', v)"
    :code="code"
    @update:code="(v) => emit('update:code', v)"
    :code-disabled="codeDisabled"
    :description="description"
    @update:description="(v) => emit('update:description', v)"
    :keyword-ids="keywordIds"
    @update:keyword-ids="(v) => emit('update:keywordIds', v)"
    :keyword-options="keywordOptions"
  >
    <template #spec>
      <div class="text-body-2 text-medium-emphasis mt-2">
        Чувство — метка для даров «модификатор чувства». Значение на персонаже складывается из даров.
      </div>
      <v-switch
        :model-value="specToEmit.auto_add === true"
        label="Автодобавление персонажу"
        color="primary"
        hide-details
        class="mt-2"
        @update:model-value="(value) => setAutoAdd(value === true)"
      />
      <v-select
        :model-value="reveals"
        :items="SENSE_REVEAL_OPTIONS"
        label="Что раскрывает в тумане боя"
        multiple
        chips
        density="compact"
        class="mt-3"
        @update:model-value="setReveals"
      />
      <div class="d-flex ga-2 mt-2">
        <v-select
          :model-value="coverage.shape"
          :items="SENSE_COVERAGE_OPTIONS"
          label="Форма области"
          density="compact"
          hide-details
          @update:model-value="setCoverageShape"
        />
        <v-text-field
          v-if="coverage.shape === 'sector'"
          :model-value="coverage.angle"
          label="Угол, °"
          type="number"
          min="1"
          max="359"
          density="compact"
          hide-details
          style="max-width: 120px"
          @update:model-value="setCoverageAngle"
        />
      </div>
    </template>
  </RuleEditorBase>
</template>
