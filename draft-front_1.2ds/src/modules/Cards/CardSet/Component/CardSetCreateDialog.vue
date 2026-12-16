<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';

const props = defineProps<{
  modelValue: boolean;
  rulesets: RuleSetRecord[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  created: [set: CardSet];
}>();

const ruleset = ref('');
const name = ref('');
const saving = ref(false);
const error = ref<string | null>(null);
const canCreate = computed(() => ruleset.value !== '' && name.value.trim() !== '' && !saving.value);

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    name.value = '';
    ruleset.value = props.rulesets[0]?.code ?? '';
    error.value = null;
  },
);

async function create(): Promise<void> {
  if (!canCreate.value) return;
  saving.value = true;
  error.value = null;
  try {
    const created = await getCardSetsApi().createSet({ ruleset: ruleset.value, name: name.value.trim() });
    emit('update:modelValue', false);
    emit('created', created);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось создать набор';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="480" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Новый набор карт</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="error" type="error" density="compact">{{ error }}</v-alert>
        <v-select
          v-model="ruleset"
          :items="props.rulesets.map((entry) => ({ title: entry.manifest.title, value: entry.code }))"
          label="Система правил"
          density="comfortable"
        />
        <v-text-field v-model="name" label="Название" maxlength="255" density="comfortable" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canCreate" :loading="saving" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
