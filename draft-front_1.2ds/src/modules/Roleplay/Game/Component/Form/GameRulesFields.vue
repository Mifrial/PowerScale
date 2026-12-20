<script setup lang="ts">
import { computed, ref } from 'vue';
import { useSpaceCatalog, useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import type { Space } from '@/modules/Roleplay/RuleSpace/Dto/Space';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';

const props = defineProps<{ spaceReadonly: boolean; forkMode: boolean }>();

const spaceId = defineModel<number | null>('spaceId', { required: true });
const spaceCode = defineModel<string | null>('spaceCode', { required: true });
const rulesRevision = defineModel<number | null>('rulesRevision', { required: true });
const osPointsLimit = defineModel<number | null>('osPointsLimit', { required: true });
const orPointsLimit = defineModel<number | null>('orPointsLimit', { required: true });
const moneyLimit = defineModel<number | null>('moneyLimit', { required: true });

const spaceCatalog = useSpaceCatalog();
const spaceRevision = useSpaceRevision();
const { signal } = useAbortable();
const spaces = spaceCatalog.spaces;
const revisions = ref<number[]>([]);

const revisionItems = computed(() => revisions.value.map((value) => ({ title: `Ревизия ${value}`, value })));

/** Список ревизий, затем выбор: preferred если есть в списке, иначе последняя. */
async function loadRevisions(id: number, preferred: number | null): Promise<void> {
  try {
    const meta = await spaceRevision.fetchRevisionsMeta(id, signal.value);
    revisions.value = meta.map((entry) => entry.revision).sort((a, b) => b - a);
  } catch {
    const space = spaces.value.find((entry) => entry.id === id);
    revisions.value = space ? [space.revision] : [];
  }
  rulesRevision.value =
    preferred !== null && revisions.value.includes(preferred) ? preferred : (revisions.value[0] ?? null);
}

/**
 * Пространство по id. `defineModel` отдаёт значение родителю и обновляет локальное
 * только на следующем рендере, поэтому сразу после выбора читать `spaceId` нельзя.
 */
function spaceById(id: number | null): Space | null {
  return id === null ? null : (spaces.value.find((space) => space.id === id) ?? null);
}

/** Подставляет лимиты пространства как дефолты; пространство без лимитов очищает поля. */
function applySpaceLimits(space: Space | null): void {
  osPointsLimit.value = space?.osPointsLimit ?? null;
  orPointsLimit.value = space?.orPointsLimit ?? null;
  moneyLimit.value = space?.moneyLimit ?? null;
}

async function onSpaceSelect(value?: number | null): Promise<void> {
  const id = value ?? null;
  const space = spaceById(id);
  spaceId.value = id;
  if (!space) {
    revisions.value = [];
    rulesRevision.value = null;
    spaceCode.value = null;
    applySpaceLimits(null);

    return;
  }
  spaceCode.value = space.code;
  applySpaceLimits(space);
  await loadRevisions(space.id, null);
}

function setLimit(field: 'os' | 'or' | 'money', value: number | null): void {
  if (field === 'os') osPointsLimit.value = value;
  else if (field === 'or') orPointsLimit.value = value;
  else moneyLimit.value = value;
}

async function initialize(): Promise<void> {
  await spaceCatalog.fetchSpaces();
  if (spaceId.value !== null) await loadRevisions(spaceId.value, rulesRevision.value);
}

void initialize();
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <v-select
      :model-value="spaceId"
      :label="props.forkMode ? 'Основное пространство правил' : 'Пространство правил'"
      :items="spaces"
      item-title="name"
      item-value="id"
      :disabled="props.spaceReadonly"
      hint="Правила и лимиты берутся из выбранного пространства"
      persistent-hint
      hide-details="auto"
      @update:model-value="onSpaceSelect($event)"
    />
    <v-select
      v-model="rulesRevision"
      label="Ревизия правил"
      :items="revisionItems"
      item-title="title"
      item-value="value"
      :disabled="props.spaceReadonly || props.forkMode"
      :hint="
        props.forkMode
          ? 'Игра получит копию текущей головы выбранного пространства'
          : 'При смене ревизии/пространства персонажи игры потребуют перевода на новую версию правил'
      "
      persistent-hint
      hide-details="auto"
    />

    <div class="text-subtitle-2 mt-2">Лимиты создания персонажей</div>
    <div class="text-caption text-medium-emphasis">Пустое поле — лимит не задан.</div>
    <ClampedNumberField
      :model-value="osPointsLimit as number"
      label="ОС"
      :min="0"
      nullable
      hide-details="auto"
      @update:model-value="setLimit('os', $event)"
    />
    <div class="d-flex ga-4">
      <ClampedNumberField
        :model-value="orPointsLimit as number"
        label="ОР"
        :min="0"
        nullable
        hide-details="auto"
        class="flex-grow-1"
        @update:model-value="setLimit('or', $event)"
      />
      <ClampedNumberField
        :model-value="moneyLimit as number"
        label="Деньги (гм)"
        :min="0"
        nullable
        hide-details="auto"
        class="flex-grow-1"
        @update:model-value="setLimit('money', $event)"
      />
    </div>
  </div>
</template>
