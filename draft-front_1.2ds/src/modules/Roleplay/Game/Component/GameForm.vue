<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import type { CreateGameData } from '@/modules/Roleplay/Game/Dto/CreateGameData';
import type { CreateGameWithSpaceData } from '@/modules/Roleplay/Game/Dto/CreateGameWithSpaceData';
import type { GameFormDraft } from '@/modules/Roleplay/Game/Dto/GameFormDraft';
import GameDescriptionFields from '@/modules/Roleplay/Game/Component/Form/GameDescriptionFields.vue';
import GameRulesFields from '@/modules/Roleplay/Game/Component/Form/GameRulesFields.vue';
import GameAccessFields from '@/modules/Roleplay/Game/Component/Form/GameAccessFields.vue';
import GamePacksTab from '@/modules/Roleplay/Game/Component/GamePacksTab.vue';

const props = withDefaults(
  defineProps<{
    initial?: CreateGameData | null;
    spaceReadonly?: boolean;
    forkMode?: boolean;
    tabbed?: boolean;
    gameId?: number | null;
    submitLabel: string;
    submitLoading?: boolean;
    submitError?: string | null;
  }>(),
  {
    initial: null,
    spaceReadonly: false,
    forkMode: false,
    tabbed: false,
    gameId: null,
    submitLoading: false,
    submitError: null,
  },
);

const emit = defineEmits<{
  submit: [data: CreateGameData];
  submitWithSpace: [data: CreateGameWithSpaceData];
  cancel: [];
}>();

const activeTab = ref('description');

function emptyDraft(): GameFormDraft {
  return {
    name: '',
    shortDescription: '',
    description: '',
    spaceId: null,
    spaceCode: null,
    rulesRevision: null,
    status: 'draft',
    visibility: 'all',
    joinPolicy: 'anyone',
    osPointsLimit: null,
    orPointsLimit: null,
    moneyLimit: null,
    tags: [],
    forbiddenTags: [],
  };
}

function draftFrom(initial: CreateGameData | null): GameFormDraft {
  const draft = emptyDraft();
  if (!initial) return draft;

  return {
    name: initial.name,
    shortDescription: initial.shortDescription ?? '',
    description: initial.description ?? '',
    spaceId: initial.spaceId,
    spaceCode: initial.spaceCode,
    rulesRevision: initial.rulesRevision,
    status: initial.status,
    visibility: initial.visibility,
    joinPolicy: initial.joinPolicy,
    osPointsLimit: initial.osPointsLimit,
    orPointsLimit: initial.orPointsLimit,
    moneyLimit: initial.moneyLimit,
    tags: [...initial.tags],
    forbiddenTags: [...initial.forbiddenTags],
  };
}

const draft = reactive<GameFormDraft>(draftFrom(props.initial));

const canSubmit = computed(
  () =>
    draft.name.trim().length > 0 && draft.spaceId !== null && draft.spaceCode !== null && draft.rulesRevision !== null,
);

function submit(): void {
  if (!canSubmit.value) return;
  const spaceId = draft.spaceId as number;
  const spaceCode = draft.spaceCode as string;
  const rulesRevision = draft.rulesRevision as number;
  const common = {
    name: draft.name.trim(),
    shortDescription: draft.shortDescription.trim() || null,
    description: draft.description.trim() || null,
    status: draft.status,
    visibility: draft.visibility,
    joinPolicy: draft.joinPolicy,
    osPointsLimit: draft.osPointsLimit,
    olPointsLimit: null,
    orPointsLimit: draft.orPointsLimit,
    moneyLimit: draft.moneyLimit,
  };

  if (props.forkMode) {
    emit('submitWithSpace', { ...common, inheritFromSpaceId: spaceId, inheritRevision: rulesRevision });

    return;
  }
  emit('submit', {
    ...common,
    spaceId,
    spaceCode,
    rulesRevision,
    tags: [...draft.tags],
    forbiddenTags: [...draft.forbiddenTags],
  });
}
</script>

<template>
  <v-card class="mb-6" :max-width="props.tabbed ? undefined : 640">
    <v-card-text>
      <v-alert v-if="submitError" type="error" variant="tonal" density="compact" class="mb-4">
        {{ submitError }}
      </v-alert>

      <template v-if="props.tabbed">
        <v-tabs v-model="activeTab" color="primary" density="compact" class="mb-4">
          <v-tab value="description">Описание</v-tab>
          <v-tab value="rules">Правила</v-tab>
          <v-tab value="access">Доступ</v-tab>
          <v-tab value="packs">Наборы существ</v-tab>
        </v-tabs>
        <v-window v-model="activeTab">
          <v-window-item value="description">
            <GameDescriptionFields
              v-model:name="draft.name"
              v-model:short-description="draft.shortDescription"
              v-model:description="draft.description"
              v-model:status="draft.status"
              v-model:tags="draft.tags"
              v-model:forbidden-tags="draft.forbiddenTags"
            />
          </v-window-item>
          <v-window-item value="rules">
            <GameRulesFields
              v-model:space-id="draft.spaceId"
              v-model:space-code="draft.spaceCode"
              v-model:rules-revision="draft.rulesRevision"
              v-model:os-points-limit="draft.osPointsLimit"
              v-model:or-points-limit="draft.orPointsLimit"
              v-model:money-limit="draft.moneyLimit"
              :space-readonly="props.spaceReadonly"
              :fork-mode="props.forkMode"
            />
          </v-window-item>
          <v-window-item value="access">
            <GameAccessFields v-model:visibility="draft.visibility" v-model:join-policy="draft.joinPolicy" />
          </v-window-item>
          <v-window-item value="packs">
            <GamePacksTab
              v-if="props.gameId !== null"
              :active="activeTab === 'packs'"
              :game-id="props.gameId"
              :space-id="draft.spaceId"
              :space-code="draft.spaceCode"
              :rules-revision="draft.rulesRevision"
            />
          </v-window-item>
        </v-window>
      </template>
      <template v-else>
        <GameDescriptionFields
          v-model:name="draft.name"
          v-model:short-description="draft.shortDescription"
          v-model:description="draft.description"
          v-model:status="draft.status"
          v-model:tags="draft.tags"
          v-model:forbidden-tags="draft.forbiddenTags"
        />
        <v-divider class="my-4" />
        <GameRulesFields
          v-model:space-id="draft.spaceId"
          v-model:space-code="draft.spaceCode"
          v-model:rules-revision="draft.rulesRevision"
          v-model:os-points-limit="draft.osPointsLimit"
          v-model:or-points-limit="draft.orPointsLimit"
          v-model:money-limit="draft.moneyLimit"
          :space-readonly="props.spaceReadonly"
          :fork-mode="props.forkMode"
        />
        <v-divider class="my-4" />
        <GameAccessFields v-model:visibility="draft.visibility" v-model:join-policy="draft.joinPolicy" />
      </template>
    </v-card-text>
    <v-card-actions class="pa-4">
      <v-btn color="primary" :disabled="!canSubmit || submitLoading" :loading="submitLoading" @click="submit">
        {{ submitLabel }}
      </v-btn>
      <v-btn variant="text" :disabled="submitLoading" @click="emit('cancel')"> Отмена </v-btn>
    </v-card-actions>
  </v-card>
</template>
