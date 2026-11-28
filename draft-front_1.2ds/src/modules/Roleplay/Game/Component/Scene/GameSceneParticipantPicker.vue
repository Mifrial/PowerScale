<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameParticipantCandidate } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidate';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';

/** Слайдер НПС тяжёлый: грузим только при открытии выбора. */
const NpcSelectSlider = defineAsyncComponent(
  () => import('@/modules/Roleplay/Game/Component/Detail/NpcSelectSlider.vue'),
);

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  gameId: number;
  characters: GameCharacterMembership[];
  /** Character id уже добавленных персонажей. */
  participantCharacterIds: readonly number[];
  /** NPC id уже добавленных НПС. */
  participantNpcIds: readonly number[];
}>();

const emit = defineEmits<{
  select: [entries: GameSceneRosterEntry[]];
}>();

const selectedCharacterIds = ref<number[]>([]);
const selectedNpcs = ref<GameParticipantCandidate[]>([]);
const npcOpen = ref(false);

const availableCharacters = computed(() =>
  props.characters.filter(
    (character) =>
      character.membershipStatus === 'active' && !props.participantCharacterIds.includes(character.characterId),
  ),
);
const selectedCount = computed(() => (selectedCharacterIds.value?.length ?? 0) + selectedNpcs.value.length);

watch(open, (value) => {
  if (value) reset();
});

function reset(): void {
  selectedCharacterIds.value = [];
  selectedNpcs.value = [];
  npcOpen.value = false;
}

function addNpcs(candidates: GameParticipantCandidate[]): void {
  for (const candidate of candidates) {
    if (candidate.kind !== 'npc') continue;
    if (props.participantNpcIds.includes(candidate.id)) continue;
    if (selectedNpcs.value.some((npc) => npc.id === candidate.id)) continue;
    selectedNpcs.value = [...selectedNpcs.value, candidate];
  }
}

function removeNpc(id: number): void {
  selectedNpcs.value = selectedNpcs.value.filter((npc) => npc.id !== id);
}

function confirm(): void {
  const entries: GameSceneRosterEntry[] = [
    ...(selectedCharacterIds.value ?? []).map((id) => ({ kind: 'character' as const, id })),
    ...selectedNpcs.value.map((npc) => ({ kind: 'npc' as const, id: npc.id })),
  ];
  if (entries.length === 0) return;
  emit('select', entries);
  open.value = false;
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable>
    <v-card>
      <v-card-title>Добавить участников</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-autocomplete
          v-model="selectedCharacterIds"
          :items="availableCharacters"
          item-title="characterName"
          item-value="characterId"
          label="Персонажи"
          placeholder="Начните вводить имя"
          multiple
          chips
          closable-chips
          clearable
          density="compact"
          variant="outlined"
          hide-details
        />

        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn variant="tonal" prepend-icon="mdi-account-plus-outline" @click="npcOpen = true"> Выбрать НПС </v-btn>
          <v-chip v-for="npc in selectedNpcs" :key="npc.id" closable variant="tonal" @click:close="removeNpc(npc.id)">
            {{ npc.name }}
          </v-chip>
        </div>

        <v-alert
          v-if="availableCharacters.length === 0 && selectedNpcs.length === 0"
          type="info"
          variant="tonal"
          density="compact"
        >
          Нет свободных персонажей. НПС выбираются отдельным списком.
        </v-alert>
        <v-alert v-else type="info" variant="tonal" density="compact">
          Персонажи ищутся по имени, НПС — в папках и по тегам. Выбранные сразу попадут в участники сцены.
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :disabled="selectedCount === 0" @click="confirm"> Добавить </v-btn>
      </v-card-actions>
    </v-card>

    <NpcSelectSlider v-model:open="npcOpen" :game-id="gameId" @select="addNpcs" />
  </v-dialog>
</template>
