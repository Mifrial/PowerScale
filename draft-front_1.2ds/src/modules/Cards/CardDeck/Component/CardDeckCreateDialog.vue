<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';

const props = defineProps<{
  modelValue: boolean;
  rulesets: RuleSetRecord[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  created: [deck: CardDeck];
}>();

const ruleset = ref('');
const mode = ref('');
const name = ref('');
const saving = ref(false);
const error = ref<string | null>(null);
const selectedRecord = computed(() => props.rulesets.find((entry) => entry.code === ruleset.value) ?? null);
const modeItems = computed(() =>
  (selectedRecord.value?.manifest.modes ?? [])
    .filter((entry) => entry.active !== false)
    .map((entry) => ({ title: entry.title, value: entry.code })),
);
const canCreate = computed(
  () => ruleset.value !== '' && mode.value !== '' && name.value.trim() !== '' && !saving.value,
);

function resetForm(): void {
  ruleset.value = props.rulesets[0]?.code ?? '';
  mode.value = modeItems.value[0]?.value ?? '';
  name.value = '';
  error.value = null;
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) resetForm();
  },
);

watch(
  () => ruleset.value,
  () => {
    if (!modeItems.value.some((item) => item.value === mode.value)) {
      mode.value = modeItems.value[0]?.value ?? '';
    }
  },
);

async function create(): Promise<void> {
  if (!canCreate.value) return;
  saving.value = true;
  error.value = null;
  try {
    const created = await getCardDecksApi().createDeck({
      ruleset: ruleset.value,
      mode: mode.value,
      name: name.value.trim(),
    });
    emit('update:modelValue', false);
    emit('created', created);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось создать колоду';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="480" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Новая колода</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="error" type="error" density="compact">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="tonal" :loading="saving" @click="create">Повторить</v-btn>
          </template>
        </v-alert>
        <v-select
          v-model="ruleset"
          :items="props.rulesets.map((entry) => ({ title: entry.manifest.title, value: entry.code }))"
          label="Система правил"
          density="comfortable"
        />
        <v-select v-model="mode" :items="modeItems" label="Режим" density="comfortable" />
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
