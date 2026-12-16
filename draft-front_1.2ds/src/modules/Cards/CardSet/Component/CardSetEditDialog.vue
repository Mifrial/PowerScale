<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';

const props = defineProps<{
  modelValue: boolean;
  set: CardSet | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  updated: [set: CardSet];
  deactivated: [];
}>();

const name = ref('');
const saving = ref(false);
const deactivating = ref(false);
const confirmDeactivate = ref(false);
const error = ref<string | null>(null);
const canSave = computed(() => props.set !== null && name.value.trim() !== '' && !saving.value);

watch(
  () => [props.modelValue, props.set?.id] as const,
  () => {
    if (!props.modelValue || !props.set) return;
    name.value = props.set.name;
    confirmDeactivate.value = false;
    error.value = null;
  },
);

async function save(): Promise<void> {
  if (!props.set || !canSave.value) return;
  saving.value = true;
  error.value = null;
  try {
    const updated = await getCardSetsApi().updateSet({ setId: props.set.id, name: name.value.trim() });
    emit('update:modelValue', false);
    emit('updated', updated);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось переименовать набор';
  } finally {
    saving.value = false;
  }
}

async function deactivate(): Promise<void> {
  if (!props.set) return;
  if (!confirmDeactivate.value) {
    confirmDeactivate.value = true;

    return;
  }
  deactivating.value = true;
  error.value = null;
  try {
    await getCardSetsApi().deactivateSet(props.set.id);
    emit('update:modelValue', false);
    emit('deactivated');
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось выключить набор';
  } finally {
    deactivating.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="480" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Набор карт</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="error" type="error" density="compact">{{ error }}</v-alert>
        <v-text-field v-model="name" label="Название" maxlength="255" density="comfortable" />
        <v-alert v-if="confirmDeactivate" type="warning" density="compact">
          Набор будет выключен и скрыт из публичного списка. Карты и связи сохранятся.
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-btn v-if="props.set?.active" color="error" variant="text" :loading="deactivating" @click="deactivate">
          {{ confirmDeactivate ? 'Подтвердить выключение' : 'Выключить' }}
        </v-btn>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canSave" :loading="saving" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
