<script setup lang="ts">
import { computed, ref } from 'vue';
import { getBestiaryApi } from '@/modules/Roleplay/Bestiary/init';
import { bestiaryCopyAction } from '@/modules/Roleplay/Bestiary/Utils/bestiaryCopyAction';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryConflict } from '@/modules/Roleplay/Bestiary/Dto/BestiaryConflict';
import type { BestiaryCopyRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyRequest';
import type { BestiaryCopyResult } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyResult';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';

const props = defineProps<{
  creature: BestiaryCreature;
  gameId?: number;
}>();

const emit = defineEmits<{
  close: [];
  copied: [result: BestiaryCopyResult];
}>();

const scopeOptions: { title: string; value: BestiaryScope }[] = [
  { title: 'Личное', value: 'personal' },
  { title: 'Общее', value: 'shared' },
  { title: 'Игровое', value: 'game' },
];

const targetScope = ref<BestiaryScope>(props.gameId === undefined ? 'personal' : 'game');
const targetGameId = ref<number | null>(props.gameId ?? null);
const targetSpaceId = ref<number>(props.creature.version.spaceId);
const targetRevision = ref<number>(props.creature.version.rulesRevision);
const choicesText = ref(JSON.stringify(props.creature.version.choices, null, 2));
const conflicts = ref<BestiaryConflict[]>([]);
const isCopying = ref(false);
const errorMessage = ref('');
const action = computed(() => bestiaryCopyAction(conflicts.value));

function parseChoices(): Record<string, unknown> {
  const parsed: unknown = JSON.parse(choicesText.value);
  if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
    throw new Error('Choices must be a JSON object');
  }

  return parsed as Record<string, unknown>;
}

async function copy(isRetry: boolean): Promise<void> {
  errorMessage.value = '';
  isCopying.value = true;
  try {
    const request: BestiaryCopyRequest = { creatureId: props.creature.id, targetScope: targetScope.value };
    if (targetScope.value === 'game') {
      if (targetGameId.value !== null) request.gameId = targetGameId.value;
    } else {
      request.targetSpaceId = targetSpaceId.value;
      request.targetRevision = targetRevision.value;
    }
    // Первый раз используем сохранённые choices; после конфликта — исправленные вручную.
    if (isRetry) request.choices = parseChoices();

    const result = await getBestiaryApi().copyTo(request);
    conflicts.value = result.conflicts;
    if (result.conflicts.length > 0) {
      choicesText.value = JSON.stringify(result.choices, null, 2);

      return;
    }

    emit('copied', result);
    emit('close');
  } catch (error: unknown) {
    errorMessage.value = error instanceof Error ? error.message : 'Не удалось перенести существо';
  } finally {
    isCopying.value = false;
  }
}
</script>

<template>
  <v-card title="Перенести существо">
    <v-card-text>
      <v-select
        v-model="targetScope"
        :items="scopeOptions"
        item-title="title"
        item-value="value"
        label="Область назначения"
        density="compact"
      />
      <v-text-field
        v-if="targetScope === 'game'"
        v-model.number="targetGameId"
        label="Игра"
        type="number"
        density="compact"
      />
      <template v-else>
        <v-text-field v-model.number="targetSpaceId" label="Мир" type="number" density="compact" />
        <v-text-field v-model.number="targetRevision" label="Ревизия" type="number" density="compact" />
      </template>

      <v-alert v-if="errorMessage" type="error" density="compact" class="mb-3">{{ errorMessage }}</v-alert>
      <div v-if="conflicts.length > 0" class="mb-3">
        <v-alert type="warning" density="compact" class="mb-2">
          Авто-перенос остановлен: исправьте choices и повторите.
        </v-alert>
        <div v-for="(conflict, index) in conflicts" :key="`${conflict.code}-${index}`" class="text-caption mb-1">
          <strong>{{ conflict.code }}</strong>
          <span v-if="conflict.path"> · {{ conflict.path }}</span>
          — {{ conflict.message }}
        </div>
      </div>

      <v-textarea
        v-model="choicesText"
        label="Choices (JSON)"
        hint="При конфликте — исправьте отмеченные поля и повторите"
        rows="8"
      />
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
      <v-btn v-if="action === 'create'" color="primary" :loading="isCopying" @click="copy(false)"> Перенести </v-btn>
      <v-btn v-else color="warning" :loading="isCopying" @click="copy(true)">Повторить с исправлениями</v-btn>
    </v-card-actions>
  </v-card>
</template>
