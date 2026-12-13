<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import {
  HUMANOID_BODY_BASE,
  type BodyBaseOrientation,
  type BodyBaseShape,
  type BodyBaseSpec,
  type BodyPlanItem,
  type BodyPlanSpec,
} from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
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
  if (!value) return { items: [], base: cloneData(HUMANOID_BODY_BASE) };

  const spec = value as BodyPlanSpec;

  return {
    items: cloneData(spec.items ?? []),
    base: cloneData(spec.base ?? HUMANOID_BODY_BASE),
  };
}

const shapeOptions = [
  { title: 'Эллипс', value: 'ellipse' },
  { title: 'Капсула', value: 'capsule' },
];

const orientationOptions = [
  { title: 'Фиксированная', value: 'fixed' },
  { title: 'По взгляду', value: 'facing' },
];

function patchBase(patch: Partial<BodyBaseSpec>): void {
  const base = innerSpec.value.base ?? cloneData(HUMANOID_BODY_BASE);
  innerSpec.value = { ...innerSpec.value, base: { ...base, ...patch } };
}

function patchAxis(axis: 'width' | 'depth' | 'length', key: 'base' | 'size', value: number): void {
  const base = innerSpec.value.base ?? cloneData(HUMANOID_BODY_BASE);
  const current = base[axis] ?? { base: 1, size: 0 };
  patchBase({ [axis]: { ...current, [key]: value } } as Partial<BodyBaseSpec>);
}

function setShape(shape: BodyBaseShape): void {
  const base = innerSpec.value.base ?? cloneData(HUMANOID_BODY_BASE);
  if (shape === 'capsule') {
    patchBase({
      shape,
      depth: cloneData(base.width),
      length: base.length ?? { base: Math.max(1, base.width.base), size: base.width.size },
    });

    return;
  }

  patchBase({ shape, length: null });
}

function setOrientation(orientation: BodyBaseOrientation): void {
  patchBase({ orientation, angle: orientation === 'fixed' ? (innerSpec.value.base?.angle ?? 0) : null });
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
      <div class="text-subtitle-2 mb-2">База тела</div>
      <div class="text-body-2 text-medium-emphasis mb-2">
        Опора фигуры: поперёк взгляда — ширина, вдоль — глубина. Круг — эллипс с равными осями. Без базы действует
        гуманоидный круг 1×1 ипари.
      </div>
      <div class="d-flex flex-wrap ga-2 align-center mb-2">
        <v-select
          :model-value="innerSpec.base?.shape ?? 'ellipse'"
          :items="shapeOptions"
          label="Форма"
          density="compact"
          hide-details
          style="max-width: 180px"
          @update:model-value="setShape($event as BodyBaseShape)"
        />
        <v-select
          :model-value="innerSpec.base?.orientation ?? 'fixed'"
          :items="orientationOptions"
          label="Ориентация"
          density="compact"
          hide-details
          style="max-width: 190px"
          @update:model-value="setOrientation($event as BodyBaseOrientation)"
        />
        <ClampedNumberField
          v-if="(innerSpec.base?.orientation ?? 'fixed') === 'fixed'"
          :model-value="innerSpec.base?.angle ?? 0"
          :min="0"
          :max="359"
          label="Угол"
          density="compact"
          hide-details
          style="max-width: 120px"
          @update:model-value="patchBase({ angle: $event ?? 0 })"
        />
      </div>
      <div class="d-flex flex-wrap ga-3 align-center mb-3">
        <div class="d-flex ga-1 align-center">
          <span class="text-body-2">Ширина</span>
          <ClampedNumberField
            :model-value="innerSpec.base?.width?.base ?? 1"
            :min="0"
            label="База"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('width', 'base', $event ?? 1)"
          />
          <ClampedNumberField
            :model-value="innerSpec.base?.width?.size ?? 0"
            :min="-20"
            :max="20"
            label="Размер"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('width', 'size', $event ?? 0)"
          />
        </div>
        <div class="d-flex ga-1 align-center">
          <span class="text-body-2">Глубина</span>
          <ClampedNumberField
            :model-value="innerSpec.base?.depth?.base ?? 1"
            :min="0"
            label="База"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('depth', 'base', $event ?? 1)"
          />
          <ClampedNumberField
            :model-value="innerSpec.base?.depth?.size ?? 0"
            :min="-20"
            :max="20"
            label="Размер"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('depth', 'size', $event ?? 0)"
          />
        </div>
        <div v-if="(innerSpec.base?.shape ?? 'ellipse') === 'capsule'" class="d-flex ga-1 align-center">
          <span class="text-body-2">Длина</span>
          <ClampedNumberField
            :model-value="innerSpec.base?.length?.base ?? 1"
            :min="0"
            label="База"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('length', 'base', $event ?? 1)"
          />
          <ClampedNumberField
            :model-value="innerSpec.base?.length?.size ?? 0"
            :min="-20"
            :max="20"
            label="Размер"
            density="compact"
            hide-details
            style="max-width: 100px"
            @update:model-value="patchAxis('length', 'size', $event ?? 0)"
          />
        </div>
      </div>
      <div class="text-subtitle-2 mb-2">Части тела</div>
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
