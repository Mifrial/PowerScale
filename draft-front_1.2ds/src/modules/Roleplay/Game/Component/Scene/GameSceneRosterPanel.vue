<script setup lang="ts">
import { ref, watch } from 'vue';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';

const props = defineProps<{
  roster: GamePiece[];
  characters: GameCharacterMembership[];
  npcs: GameNpcListItem[];
  canEdit: boolean;
  saving: boolean;
}>();

const emit = defineEmits<{
  save: [roster: GameSceneRosterEntry[]];
}>();

const selected = ref<string[]>([]);

watch(
  () => props.roster,
  (pieces) => {
    selected.value = pieces.map(keyOf).filter((key): key is string => key !== null);
  },
  { immediate: true },
);

function keyOf(piece: GamePiece): string | null {
  if (piece.actorKind === 'npc') return piece.actorId === null ? null : `npc:${piece.actorId}`;
  if (piece.actorKind !== 'character') return null;
  const id = piece.rosterId ?? null;

  return id === null ? null : `character:${id}`;
}

function toggle(key: string, value: unknown): void {
  if (value === true) {
    if (!selected.value.includes(key)) selected.value = [...selected.value, key];

    return;
  }

  selected.value = selected.value.filter((item) => item !== key);
}

function isSelected(key: string): boolean {
  return selected.value.includes(key);
}

function save(): void {
  const entries: GameSceneRosterEntry[] = [];
  for (const key of selected.value) {
    const [kind, rawId] = key.split(':');
    const id = Number(rawId);
    if ((kind !== 'character' && kind !== 'npc') || !Number.isInteger(id)) continue;
    entries.push({ kind, id });
  }

  emit('save', entries);
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-title class="text-subtitle-2">Состав сцены</v-card-title>
    <v-card-text>
      <div class="text-caption text-medium-emphasis mb-2">Персонажи</div>
      <v-checkbox
        v-for="character in characters"
        :key="character.characterId"
        :model-value="isSelected(`character:${character.characterId}`)"
        :label="character.characterName"
        density="compact"
        hide-details
        :disabled="!canEdit || character.membershipStatus !== 'active'"
        @update:model-value="toggle(`character:${character.characterId}`, $event)"
      />
      <div v-if="characters.length === 0" class="text-caption text-medium-emphasis mb-2">Нет персонажей</div>

      <div class="text-caption text-medium-emphasis mt-4 mb-2">НПС</div>
      <v-checkbox
        v-for="npc in npcs"
        :key="npc.id"
        :model-value="isSelected(`npc:${npc.id}`)"
        :label="npc.name"
        density="compact"
        hide-details
        :disabled="!canEdit"
        @update:model-value="toggle(`npc:${npc.id}`, $event)"
      />
      <div v-if="npcs.length === 0" class="text-caption text-medium-emphasis">Нет НПС</div>
    </v-card-text>
    <v-card-actions v-if="canEdit">
      <v-btn size="small" color="primary" variant="tonal" :loading="saving" @click="save">Сохранить состав</v-btn>
    </v-card-actions>
  </v-card>
</template>
