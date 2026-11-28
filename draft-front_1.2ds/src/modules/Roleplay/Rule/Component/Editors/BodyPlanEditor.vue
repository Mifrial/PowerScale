<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { BodyPlanItem, BodyPlanSpec } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';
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
  rules: Rule[];
}>();

const emit = defineEmits<{
  'update:name': [value: string];
  'update:code': [value: string];
  'update:description': [value: string];
  'update:keywordIds': [value: number[]];
  'update:spec': [value: BodyPlanSpec];
}>();

function bodyPlanFromSpec(value: RuleSpec | null): BodyPlanSpec {
  if (!value) return { items: [] };

  return { items: cloneData((value as BodyPlanSpec).items ?? []) };
}

const innerSpec = ref<BodyPlanSpec>(bodyPlanFromSpec(props.spec));

watch(
  () => props.spec,
  (value) => {
    innerSpec.value = bodyPlanFromSpec(value);
  },
);

const specToEmit = computed<BodyPlanSpec>(() => cloneData(innerSpec.value));
watch(
  specToEmit,
  (value) => {
    emit('update:spec', value);
  },
  { deep: true, immediate: true },
);

const itemOptions = computed(() =>
  props.rules.filter((rule) => rule.type === 'item').map((rule) => ({ title: rule.name, value: rule.code })),
);

function patchItem(index: number, patch: Partial<BodyPlanItem>): void {
  innerSpec.value = {
    ...innerSpec.value,
    items: innerSpec.value.items.map((item, i) => (i === index ? { ...item, ...patch } : item)),
  };
}

function removeItem(index: number): void {
  innerSpec.value = { ...innerSpec.value, items: innerSpec.value.items.filter((_, i) => i !== index) };
}

function addItem(): void {
  innerSpec.value = { ...innerSpec.value, items: [...innerSpec.value.items, { item_code: '', quantity: 1 }] };
}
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
      <div class="text-body-2 text-medium-emphasis mb-2">
        Части тела, которые получает гуманоид. Вид или раса может наследовать шаблон, заменить его или отключить.
      </div>
      <div v-for="(item, index) in innerSpec.items" :key="index" class="d-flex ga-2 align-center mb-1">
        <v-autocomplete
          :model-value="item.item_code"
          :items="itemOptions"
          item-title="title"
          item-value="value"
          label="Предмет"
          density="compact"
          hide-details
          class="flex-grow-1"
          @update:model-value="patchItem(index, { item_code: $event ?? '' })"
        />
        <ClampedNumberField
          :model-value="item.quantity"
          :min="0"
          label="Количество"
          density="compact"
          hide-details
          style="max-width: 140px"
          @update:model-value="patchItem(index, { quantity: $event ?? item.quantity })"
        />
        <v-btn icon size="small" color="error" variant="text" @click="removeItem(index)">
          <v-icon>mdi-delete</v-icon>
        </v-btn>
      </div>
      <v-btn variant="text" color="primary" size="small" @click="addItem">
        <v-icon start>mdi-plus</v-icon>
        Добавить часть тела
      </v-btn>
    </template>
  </RuleEditorBase>
</template>
