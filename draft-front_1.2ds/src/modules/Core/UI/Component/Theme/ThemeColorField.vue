<script setup lang="ts">
import { computed, ref, watch } from 'vue';

const props = withDefaults(
  defineProps<{
    id: string;
    label: string;
    modelValue?: string;
    isAuto?: boolean;
    derivedColor?: string;
    hint?: string;
    disabled?: boolean;
  }>(),
  { modelValue: undefined, isAuto: undefined, derivedColor: '', hint: '', disabled: false },
);

const emit = defineEmits<{ 'update:modelValue': [value: string | undefined] }>();

const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;
const FALLBACK_COLOR = '#000000';

const text = ref(props.modelValue ?? '');
const localError = ref<string | null>(null);

const pickerValue = computed(() => props.modelValue || props.derivedColor || FALLBACK_COLOR);

watch(
  () => props.modelValue,
  (value) => {
    text.value = value ?? '';
    localError.value = null;
  },
);

/** Оставляет только `#` и до шести hex-символов, чтобы поле не накапливало мусор. */
function filterHex(raw: string): string {
  if (raw.length === 0) {
    return '';
  }
  const body = raw.startsWith('#') ? raw.slice(1) : raw;

  return `#${body.replace(/[^0-9a-fA-F]/g, '').slice(0, 6)}`;
}

function onTextInput(value: string): void {
  const filtered = filterHex(value);
  text.value = filtered;
  if (filtered === '') {
    localError.value = null;
    if (props.isAuto !== undefined) {
      emit('update:modelValue', undefined);
    }

    return;
  }
  if (!HEX_COLOR.test(filtered)) {
    localError.value = 'Введите цвет в формате #rrggbb';

    return;
  }
  localError.value = null;
  emit('update:modelValue', filtered);
}

/** На blur валидное значение приводится к каноническому нижнему регистру. */
function onBlur(): void {
  if (!HEX_COLOR.test(text.value)) {
    if (props.isAuto === undefined) {
      text.value = props.modelValue ?? '';
      localError.value = null;
    }

    return;
  }
  const normalized = text.value.toLowerCase();
  text.value = normalized;
  emit('update:modelValue', normalized);
}

function onPickerInput(event: Event): void {
  const value = (event.target as HTMLInputElement).value;
  text.value = value;
  localError.value = null;
  emit('update:modelValue', value);
}

function resetToAuto(): void {
  text.value = '';
  localError.value = null;
  emit('update:modelValue', undefined);
}
</script>

<template>
  <div class="color-field">
    <label :for="id" class="color-field__label">{{ label }}</label>
    <div class="color-field__row">
      <input
        :id="`${id}-picker`"
        type="color"
        class="color-field__picker"
        :value="pickerValue"
        :disabled="disabled"
        :aria-label="`${label}: выбрать цвет`"
        @input="onPickerInput"
      />
      <v-text-field
        :id="id"
        class="color-field__text"
        :model-value="text"
        :placeholder="isAuto ? derivedColor : ''"
        :hint="hint"
        :persistent-hint="Boolean(hint)"
        :error-messages="localError === null ? [] : [localError]"
        :disabled="disabled"
        density="compact"
        hide-details="auto"
        @update:model-value="onTextInput"
        @focusout="onBlur"
      />
      <v-btn
        v-if="isAuto === false"
        type="button"
        size="small"
        variant="text"
        :disabled="disabled"
        @click="resetToAuto"
      >
        Сбросить в авто
      </v-btn>
    </div>
    <p v-if="isAuto" class="color-field__auto">авто: {{ derivedColor }}</p>
  </div>
</template>

<style scoped>
.color-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.color-field__label {
  font-weight: 600;
}
.color-field__row {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}
.color-field__picker {
  flex-shrink: 0;
  width: 44px;
  height: 40px;
  padding: 2px;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: transparent;
  cursor: pointer;
}
.color-field__text {
  flex: 1;
  min-width: 0;
}
.color-field__auto {
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
}
</style>
