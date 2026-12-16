<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';

const props = defineProps<{
  modelValue: boolean;
  deck: CardDeck | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  updated: [deck: CardDeck];
  deactivated: [];
}>();

const name = ref('');
const saving = ref(false);
const deactivating = ref(false);
const confirmDeactivate = ref(false);
const error = ref<string | null>(null);
const canSave = computed(() => props.deck !== null && name.value.trim() !== '' && !saving.value);

watch(
  () => [props.modelValue, props.deck?.id] as const,
  () => {
    if (!props.modelValue || !props.deck) return;
    name.value = props.deck.name;
    confirmDeactivate.value = false;
    error.value = null;
  },
);

async function save(): Promise<void> {
  if (!props.deck || !canSave.value) return;
  saving.value = true;
  error.value = null;
  try {
    const updated = await getCardDecksApi().updateDeck({ id: props.deck.id, name: name.value.trim() });
    emit('update:modelValue', false);
    emit('updated', updated);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось переименовать колоду';
  } finally {
    saving.value = false;
  }
}

async function deactivate(): Promise<void> {
  if (!props.deck) return;
  if (!confirmDeactivate.value) {
    confirmDeactivate.value = true;

    return;
  }
  deactivating.value = true;
  error.value = null;
  try {
    await getCardDecksApi().deactivateDeck(props.deck.id);
    emit('update:modelValue', false);
    emit('deactivated');
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось выключить колоду';
  } finally {
    deactivating.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="480" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Колода</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="error" type="error" density="compact">{{ error }}</v-alert>
        <v-text-field v-model="name" label="Название" maxlength="255" density="comfortable" />
        <v-alert v-if="confirmDeactivate" type="warning" density="compact">
          Колода будет выключена и скрыта из публичного списка. Состав сохранится.
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-btn v-if="props.deck?.active" color="error" variant="text" :loading="deactivating" @click="deactivate">
          {{ confirmDeactivate ? 'Подтвердить выключение' : 'Выключить' }}
        </v-btn>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canSave" :loading="saving" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
