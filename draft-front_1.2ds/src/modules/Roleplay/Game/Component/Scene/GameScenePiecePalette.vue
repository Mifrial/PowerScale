<script setup lang="ts">
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';

defineProps<{
  npcs: GameNpcListItem[];
  placedNpcIds: readonly number[];
  activeNpcId: number | null;
  error: string | null;
}>();

const emit = defineEmits<{
  pick: [npc: GameNpcListItem];
  cancel: [];
}>();
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <div class="text-caption text-medium-emphasis">
      Выберите НПС и кликните по полю. Уже стоящие отмечены и повторно не ставятся.
    </div>

    <v-list v-if="npcs.length > 0" density="compact" class="py-0">
      <v-list-item
        v-for="npc in npcs"
        :key="npc.id"
        :title="npc.name"
        :active="activeNpcId === npc.id"
        :disabled="placedNpcIds.includes(npc.id)"
        @click="emit('pick', npc)"
      >
        <template #append>
          <v-chip v-if="placedNpcIds.includes(npc.id)" size="x-small" variant="tonal" color="info"> на сцене </v-chip>
        </template>
      </v-list-item>
    </v-list>
    <div v-else class="text-caption text-medium-emphasis">В игре нет НПС.</div>

    <v-btn v-if="activeNpcId !== null" size="small" variant="text" @click="emit('cancel')"> Отменить постановку </v-btn>

    <v-alert v-if="error" type="error" variant="tonal" density="compact">{{ error }}</v-alert>
  </div>
</template>
