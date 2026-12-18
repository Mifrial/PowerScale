<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { displayName } from '@/modules/Core/User/init';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { cardTableSetupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableSetupService';
import { useCardTableUserPicker } from '@/modules/Cards/CardTable/Composables/useCardTableUserPicker';

const props = defineProps<{
  modelValue: boolean;
  rulesets: RuleSetRecord[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  created: [];
}>();

const router = useRouter();
const picker = useCardTableUserPicker();
const ruleset = ref('');
const mode = ref('');
const name = ref('');
const reservedIds = ref<(number | null)[]>([null, null]);
const hotSeat = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const errorField = ref<string | null>(null);

const selectedRecord = computed(() => props.rulesets.find((entry) => entry.code === ruleset.value) ?? null);
const modeItems = computed(() =>
  (selectedRecord.value?.manifest.modes ?? [])
    .filter((entry) => entry.active !== false)
    .map((entry) => ({ title: entry.title, value: entry.code })),
);
const userItems = computed(() =>
  picker.users.value.map((user) => ({ title: displayName(user.name, user.surname, user.login), value: user.id })),
);
const canCreate = computed(
  () =>
    ruleset.value !== '' &&
    mode.value !== '' &&
    name.value.trim() !== '' &&
    reservedIds.value.length >= 2 &&
    reservedIds.value.length <= 6 &&
    !saving.value,
);

function resetForm(): void {
  ruleset.value = props.rulesets[0]?.code ?? '';
  mode.value = modeItems.value[0]?.value ?? '';
  name.value = '';
  reservedIds.value = [null, null];
  hotSeat.value = false;
  error.value = null;
  errorField.value = null;
}

function addSeat(): void {
  if (reservedIds.value.length < 6) reservedIds.value.push(null);
}

function removeSeat(index: number): void {
  if (reservedIds.value.length > 2) reservedIds.value.splice(index, 1);
}

function setReserved(index: number, value: number | null): void {
  reservedIds.value = [...reservedIds.value.slice(0, index), value, ...reservedIds.value.slice(index + 1)];
}

function onReservedChange(index: number, value: unknown): void {
  setReserved(index, typeof value === 'number' ? value : null);
}

async function create(): Promise<void> {
  if (!canCreate.value) return;
  saving.value = true;
  error.value = null;
  errorField.value = null;
  try {
    const detail = await getCardTableApi().createTable({
      ruleset: ruleset.value,
      mode: mode.value,
      name: name.value.trim(),
      hotSeat: hotSeat.value,
      seats: cardTableSetupService.buildSeatCreate(reservedIds.value, hotSeat.value),
    });
    emit('update:modelValue', false);
    emit('created');
    void router.push({ name: 'CardTable', params: { tableId: detail.table.id } });
  } catch (caught) {
    if (caught instanceof ActionFailure) {
      error.value = caught.message;
      const details = (caught.details ?? {}) as { field?: unknown };
      errorField.value = typeof details.field === 'string' ? details.field : null;
    } else {
      error.value = 'Не удалось создать стол';
    }
  } finally {
    saving.value = false;
  }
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
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="640" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Новый стол</v-card-title>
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
        <v-text-field
          v-model="name"
          label="Название"
          maxlength="255"
          density="comfortable"
          :error-messages="errorField === 'name' ? ['Некорректное название'] : []"
        />
        <v-checkbox
          v-model="hotSeat"
          label="Хот-сит (несколько игроков за одним устройством)"
          density="compact"
          hide-details
        />
        <div class="d-flex align-center">
          <div class="text-subtitle-2">Стулья (2–6)</div>
          <v-spacer />
          <v-btn size="small" variant="tonal" :disabled="reservedIds.length >= 6" @click="addSeat">Добавить</v-btn>
        </div>
        <div v-for="(_reserved, index) in reservedIds" :key="index" class="d-flex align-center ga-2">
          <span class="text-caption">Стул {{ index + 1 }}</span>
          <span v-if="hotSeat" class="text-body-2">Вы (хост)</span>
          <span v-else-if="index === 0" class="text-body-2">Вы (хост)</span>
          <v-select
            v-else
            :model-value="reservedIds[index] ?? null"
            :items="userItems"
            label="Резерв (необязательно)"
            density="compact"
            clearable
            :loading="picker.loading.value"
            @update:search="picker.search"
            @update:model-value="onReservedChange(index, $event)"
          />
          <v-btn
            v-if="index > 0"
            icon="mdi-trash-can-outline"
            size="small"
            variant="text"
            :disabled="reservedIds.length <= 2"
            @click="removeSeat(index)"
          />
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canCreate" :loading="saving" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
