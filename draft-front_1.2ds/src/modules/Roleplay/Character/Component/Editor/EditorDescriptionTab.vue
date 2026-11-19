<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useCharacterDraftStore } from '@/modules/Roleplay/Character/Store/characterDraft';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import EthnicityNativeFields from '@/modules/Roleplay/Character/Component/Editor/EthnicityNativeFields.vue';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterEditorModel } from '@/modules/Roleplay/Character/Dto/Editor/CharacterEditorModel';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const props = defineProps<{
  build: CharacterBuild;
  draftKey: string | null;
  model: CharacterEditorModel | null;
  rules: Rule[];
}>();

const draftStore = useCharacterDraftStore();

/** Текущая ступень возраста по числу лет (из сводки «Личности»). */
const ageStep = computed(() => {
  const personality = props.model?.personality;
  if (!personality) return null;

  return personality.ageScale.find((step) => step.name === personality.ageName) ?? null;
});

/** Значение поля «Число лет»: текущее число лет или минимум выбранной ступени. */
const ageYearsValue = computed(() => props.build.ageYears ?? ageStep.value?.min ?? 0);

// Патчим стор по паузе/blur: на каждый символ не должны пересчитываться опции комбобоксов и localStorage.
const name = ref(props.build.name);
const shortDescription = ref(props.build.shortDescription ?? '');
const fullDescription = ref(props.build.fullDescription ?? '');
const pending = { name: false, shortDescription: false, fullDescription: false };
let commitTimer: ReturnType<typeof setTimeout> | undefined;

watch(
  () => props.build.name,
  (value) => {
    if (!pending.name) name.value = value;
  },
);
watch(
  () => props.build.shortDescription,
  (value) => {
    if (!pending.shortDescription) shortDescription.value = value ?? '';
  },
);
watch(
  () => props.build.fullDescription,
  (value) => {
    if (!pending.fullDescription) fullDescription.value = value ?? '';
  },
);

function patch(patch: Partial<CharacterBuild>): void {
  draftStore.patchBuild(props.draftKey, patch);
}

function patchName(value: string): void {
  if (value === props.build.name) return;
  patch({ name: value });
}

function patchShortDescription(value: string): void {
  const next = value || null;
  if (next === props.build.shortDescription) return;
  patch({ shortDescription: next });
}

function patchFullDescription(value: string): void {
  const next = value || null;
  if (next === props.build.fullDescription) return;
  patch({ fullDescription: next });
}

function commit(): void {
  clearTimeout(commitTimer);
  commitTimer = undefined;
  if (pending.name) {
    patchName(name.value);
    pending.name = false;
  }
  if (pending.shortDescription) {
    patchShortDescription(shortDescription.value);
    pending.shortDescription = false;
  }
  if (pending.fullDescription) {
    patchFullDescription(fullDescription.value);
    pending.fullDescription = false;
  }
}

function scheduleCommit(): void {
  clearTimeout(commitTimer);
  commitTimer = setTimeout(commit, 250);
}

function onNameInput(value: unknown): void {
  const next = String(value);
  if (next === name.value) return;
  name.value = next;
  pending.name = true;
  scheduleCommit();
}

function onShortDescriptionInput(value: unknown): void {
  const next = value ? String(value) : '';
  if (next === shortDescription.value) return;
  shortDescription.value = next;
  pending.shortDescription = true;
  scheduleCommit();
}

function onFullDescriptionInput(value: unknown): void {
  const next = value ? String(value) : '';
  if (next === fullDescription.value) return;
  fullDescription.value = next;
  pending.fullDescription = true;
  scheduleCommit();
}

window.addEventListener('pagehide', commit);
onBeforeUnmount(() => {
  window.removeEventListener('pagehide', commit);
  commit();
});
</script>

<template>
  <v-card>
    <v-card-text>
      <div class="d-flex align-center ga-4 mb-4">
        <v-text-field
          :model-value="name"
          label="Имя персонажа"
          placeholder="Введите имя"
          class="flex-grow-1"
          @update:model-value="onNameInput"
          @blur="commit"
        />
        <div v-if="ageStep" class="d-flex align-center ga-3">
          <ClampedNumberField
            :model-value="ageYearsValue"
            :min="ageStep.min"
            :max="ageStep.max ?? undefined"
            label="Число лет"
            min-width="125px"
            density="compact"
            control-variant="stacked"
            hide-details
            @update:model-value="(v) => patch({ ageYears: v })"
          />
          <span class="text-body-2 text-medium-emphasis">
            Ступень: {{ ageStep.name }} ({{
              ageStep.min === 0
                ? `до ${ageStep.max}`
                : ageStep.max === null
                  ? `от ${ageStep.min}`
                  : `от ${ageStep.min} до ${ageStep.max}`
            }})
          </span>
        </div>
      </div>
      <div v-if="!ageStep" class="text-body-2 text-medium-emphasis mb-4">Выберите возраст на этапе «Личность».</div>
      <EthnicityNativeFields class="mb-4" :build="build" :rules="rules" :draft-key="draftKey" />
      <v-text-field
        :model-value="shortDescription"
        label="Краткое описание"
        placeholder="Кратко о персонаже"
        class="mb-4"
        @update:model-value="onShortDescriptionInput"
        @blur="commit"
      />
      <v-textarea
        :model-value="fullDescription"
        label="Полное описание"
        rows="6"
        @update:model-value="onFullDescriptionInput"
        @blur="commit"
      />
    </v-card-text>
  </v-card>
</template>
