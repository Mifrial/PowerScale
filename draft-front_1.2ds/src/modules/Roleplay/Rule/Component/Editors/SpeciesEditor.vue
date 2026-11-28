<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { AgeRange } from '@/modules/Roleplay/Rule/Dto/Race/AgeRange';
import type { BodyPlanAssignment } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import { raceSpecService } from '@/modules/Roleplay/Rule/Service/Instance/raceSpecService';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';
import BodyPlanFieldsEditor from '@/modules/Roleplay/Rule/Component/Editors/BodyPlanFieldsEditor.vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  name: string;
  code: string;
  codeDisabled?: boolean;
  description: string;
  keywordIds: number[];
  spec: RuleSpec | null;
  keywordOptions: { title: string; value: number }[];
  spaceId: number;
  ruleCode?: string;
  rules: Rule[];
}>();

const emit = defineEmits<{
  'update:name': [value: string];
  'update:code': [value: string];
  'update:description': [value: string];
  'update:keywordIds': [value: number[]];
  'update:spec': [value: SpeciesSpec];
}>();

const expandedPanels = ref<string[]>(['general', 'parent', 'abilities', 'bodyPlan', 'ageYears']);

function speciesFromSpec(value: RuleSpec | null): SpeciesSpec {
  if (!value) return raceSpecService.createEmptySpecies();
  const loaded = cloneData(value as SpeciesSpec);
  const spec: SpeciesSpec = {
    parent_race_code: loaded.parent_race_code ?? null,
    abilities: loaded.abilities ?? [],
    age_years: loaded.age_years ? cloneData(loaded.age_years) : undefined,
  };
  if ('body_plan_code' in loaded) spec.body_plan_code = loaded.body_plan_code;
  if (loaded.body_item_overrides?.length) spec.body_item_overrides = cloneData(loaded.body_item_overrides);

  return spec;
}

/** Применяет патч шаблона тела, удаляя отсутствующие ключи (тройное состояние). */
function applyBodyPlan(patch: BodyPlanAssignment): void {
  const next = { ...innerSpec.value };
  if ('body_plan_code' in patch) {
    if (patch.body_plan_code === undefined) delete next.body_plan_code;
    else next.body_plan_code = patch.body_plan_code;
  }
  if (patch.body_item_overrides === undefined) delete next.body_item_overrides;
  else next.body_item_overrides = patch.body_item_overrides;
  innerSpec.value = next;
}

const innerSpec = ref<SpeciesSpec>(speciesFromSpec(props.spec));

const spaceRules = computed(() => props.rules);

const speciesOptions = computed(() =>
  spaceRules.value
    .filter((r: Rule) => r.type === 'species' && r.code !== props.ruleCode)
    .map((r) => ({ code: r.code, name: r.name })),
);

const abilityOptions = computed(() =>
  spaceRules.value.filter((r: Rule) => r.type === 'ability').map((r) => ({ code: r.code, name: r.name })),
);

function updateAbility(index: number, key: 'ability_code' | 'automatic', value: string | boolean) {
  const abilities = innerSpec.value.abilities.map((a, i) => (i === index ? { ...a, [key]: value } : a));
  innerSpec.value = { ...innerSpec.value, abilities };
}

function removeAbility(index: number) {
  innerSpec.value = {
    ...innerSpec.value,
    abilities: innerSpec.value.abilities.filter((_, i) => i !== index),
  };
}

function addAbility() {
  innerSpec.value = {
    ...innerSpec.value,
    abilities: [...innerSpec.value.abilities, { ability_code: '', automatic: false }],
  };
}

const specToEmit = computed<SpeciesSpec>(() => cloneData(innerSpec.value));

watch(
  specToEmit,
  (value) => {
    emit('update:spec', value);
  },
  { deep: true, immediate: true },
);

function addAgeYear(): void {
  innerSpec.value = {
    ...innerSpec.value,
    age_years: [...(innerSpec.value.age_years ?? []), { age: '', ageStart: 0, ageEnd: 0 }],
  };
}

function patchAgeYear(index: number, patch: Partial<AgeRange>): void {
  const ageYears = [...(innerSpec.value.age_years ?? [])];
  ageYears[index] = { ...ageYears[index], ...patch };
  innerSpec.value = { ...innerSpec.value, age_years: ageYears };
}

function removeAgeYear(index: number): void {
  innerSpec.value = {
    ...innerSpec.value,
    age_years: (innerSpec.value.age_years ?? []).filter((_, i) => i !== index),
  };
}
</script>

<template>
  <div>
    <v-expansion-panels v-model="expandedPanels" multiple>
      <v-expansion-panel value="general">
        <v-expansion-panel-title>Общее</v-expansion-panel-title>
        <v-expansion-panel-text>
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
            <template #spec></template>
          </RuleEditorBase>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="parent">
        <v-expansion-panel-title>Родитель</v-expansion-panel-title>
        <v-expansion-panel-text>
          <v-autocomplete
            v-model="innerSpec.parent_race_code"
            :items="speciesOptions"
            item-title="name"
            item-value="code"
            label="Родительский вид/подвид"
            clearable
            density="compact"
            hide-details
          />
          <div class="text-body-2 text-medium-emphasis mt-2">
            Вид — корневой узел без ссылки (пусто). Подвид — с ссылкой на родителя.
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="abilities">
        <v-expansion-panel-title>Способности</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-body-2 text-medium-emphasis mb-2">
            Способности вида/подвида наследуются расами цепочки (вид → подвид → раса).
          </div>
          <div v-for="(ref, index) in innerSpec.abilities" :key="index" class="d-flex ga-2 align-center mb-1">
            <v-autocomplete
              :model-value="ref.ability_code"
              @update:model-value="(v) => updateAbility(index, 'ability_code', v)"
              :items="abilityOptions"
              item-title="name"
              item-value="code"
              label="Способность"
              density="compact"
              hide-details
              class="flex-grow-1"
            />
            <v-switch
              :model-value="ref.automatic"
              @update:model-value="(v) => updateAbility(index, 'automatic', !!v)"
              label="Бесплатная"
              density="compact"
              hide-details
            />
            <v-btn icon size="small" color="error" variant="text" @click="removeAbility(index)">
              <v-icon>mdi-delete</v-icon>
            </v-btn>
          </div>
          <v-btn variant="text" color="primary" size="small" @click="addAbility">
            <v-icon start>mdi-plus</v-icon>
            Добавить способность
          </v-btn>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="bodyPlan">
        <v-expansion-panel-title>Шаблон тела</v-expansion-panel-title>
        <v-expansion-panel-text>
          <BodyPlanFieldsEditor :spec="innerSpec" :rules="spaceRules" @update:spec="applyBodyPlan" />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="ageYears">
        <v-expansion-panel-title>Таблица лет</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-body-2 text-medium-emphasis mb-2">
            Полуинтервал [начало, конец): имя ступени из правила «Возраст». Наследуется расами цепочки.
          </div>
          <div v-for="(range, index) in innerSpec.age_years ?? []" :key="index" class="d-flex ga-2 align-center mb-1">
            <v-text-field
              :model-value="range.age"
              @update:model-value="(v) => patchAgeYear(index, { age: v ?? '' })"
              label="Ступень"
              density="compact"
              hide-details
              class="flex-grow-1"
            />
            <ClampedNumberField
              :model-value="range.ageStart"
              @update:model-value="(v) => patchAgeYear(index, { ageStart: v ?? range.ageStart })"
              label="С"
              :min="0"
              density="compact"
              hide-details
              style="max-width: 100px"
            />
            <ClampedNumberField
              :model-value="range.ageEnd"
              @update:model-value="(v) => patchAgeYear(index, { ageEnd: v ?? range.ageEnd })"
              label="До"
              :min="0"
              density="compact"
              hide-details
              style="max-width: 100px"
            />
            <v-btn icon size="small" color="error" variant="text" @click="removeAgeYear(index)">
              <v-icon>mdi-delete</v-icon>
            </v-btn>
          </div>
          <v-btn variant="text" color="primary" size="small" @click="addAgeYear">
            <v-icon start>mdi-plus</v-icon>
            Добавить диапазон
          </v-btn>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </div>
</template>

<style scoped>
.gap-2 {
  gap: 8px;
}
</style>
