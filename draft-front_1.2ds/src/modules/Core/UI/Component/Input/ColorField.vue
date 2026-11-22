<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { UI_COLOR_PALETTE } from '@/modules/Core/UI/Constant/Color/UI_COLOR_PALETTE';
import { ColorPaletteService } from '@/modules/Core/UI/Service/ColorPaletteService';

const props = withDefaults(
  defineProps<{
    modelValue: string;
    label?: string;
    palette?: readonly string[];
    usedColors?: readonly string[];
    random?: boolean;
    disabled?: boolean;
  }>(),
  {
    label: undefined,
    palette: undefined,
    usedColors: () => [],
    random: true,
    disabled: false,
  },
);

const emit = defineEmits<{
  'update:modelValue': [value: string];
}>();

const palette = computed(() => props.palette ?? UI_COLOR_PALETTE);
const swatches = computed(() => [palette.value]);
const service = computed(() => new ColorPaletteService(palette.value));
const draft = ref(props.modelValue);
const isValid = computed(() => service.value.normalizeColor(draft.value) !== null);

watch(
  () => props.modelValue,
  (value) => {
    draft.value = value;
  },
);

function setColor(value: string): void {
  draft.value = value;
  const normalized = service.value.normalizeColor(value);
  if (normalized !== null) {
    emit('update:modelValue', normalized);
  }
}

function randomize(): void {
  setColor(service.value.pickFreeColor([...props.usedColors, props.modelValue]));
}
</script>

<template>
  <v-menu :close-on-content-click="false" location="bottom end" :disabled="disabled">
    <template #activator="{ props: activatorProps }">
      <v-btn
        v-bind="activatorProps"
        :color="modelValue"
        :disabled="disabled"
        size="small"
        variant="tonal"
        :title="label ?? 'Выбрать цвет'"
      >
        <v-icon icon="mdi-palette" />
        <span v-if="label" class="color-field__label">{{ label }}</span>
      </v-btn>
    </template>
    <v-card width="280">
      <v-card-text class="d-flex flex-column ga-2">
        <v-color-picker
          :model-value="modelValue"
          mode="hex"
          hide-canvas
          hide-inputs
          hide-sliders
          show-swatches
          :swatches="swatches"
          @update:model-value="setColor(String($event))"
        />
        <v-text-field
          :model-value="draft"
          label="#RRGGBB"
          density="compact"
          hide-details="auto"
          :error="!isValid"
          @update:model-value="setColor(String($event))"
        />
        <v-btn v-if="random" variant="tonal" size="small" prepend-icon="mdi-shuffle" @click="randomize">
          Случайный
        </v-btn>
      </v-card-text>
    </v-card>
  </v-menu>
</template>

<style scoped>
.color-field__label {
  margin-left: 8px;
}
</style>
