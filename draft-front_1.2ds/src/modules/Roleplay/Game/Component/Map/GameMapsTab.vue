<script setup lang="ts">
import { computed, ref } from 'vue';
import GameMapAddDialog from '@/modules/Roleplay/Game/Component/Map/GameMapAddDialog.vue';
import { useGameMaps } from '@/modules/Roleplay/Game/Composables/useGameMaps';
import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';

const props = defineProps<{
  gameId: number;
  ownerId: number;
}>();

const { maps, canManage, loading, busyId, error, load, add, remove, setVisibility, setCurrent } = useGameMaps(
  computed(() => props.gameId),
);

const addOpen = ref(false);
const excludeMapIds = computed(() => maps.value.map((row) => row.mapId));

async function onSelectMap(map: MapSummary): Promise<void> {
  if (await add(map.id)) addOpen.value = false;
}

function toggleVisibility(row: GameWorldMap): void {
  void setVisibility(row.id, row.visibility === 'all' ? 'gm' : 'all');
}

function kindLabel(row: GameWorldMap): string {
  return row.map?.kind === 'region' ? 'Регион' : 'Карта';
}

function visibilityLabel(row: GameWorldMap): string {
  return row.visibility === 'all' ? 'Открыта игрокам' : 'Только ведущему';
}
</script>

<template>
  <div>
    <Teleport to="#editor-actions" defer>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="load">
        Обновить
      </v-btn>
      <v-btn
        v-if="canManage"
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        @click="addOpen = true"
      >
        Добавить карту
      </v-btn>
    </Teleport>

    <v-card>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="text" @click="load">Повторить</v-btn>
          </template>
        </v-alert>

        <v-progress-linear v-if="loading" indeterminate class="mt-3" />

        <v-table v-if="maps.length > 0" class="mt-3">
          <thead>
            <tr>
              <th>Карта</th>
              <th>Тип</th>
              <th>Доступ</th>
              <th>Текущая</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in maps" :key="row.id">
              <td>
                <template v-if="row.map !== null">
                  <v-btn
                    variant="text"
                    class="px-0 text-none"
                    :to="`/maps/${row.mapId}`"
                    target="_blank"
                  >
                    {{ row.map.name }}
                  </v-btn>
                  <div class="text-caption text-medium-emphasis">{{ row.map.description }}</div>
                  <v-chip v-if="row.map.isArchived" size="x-small" variant="tonal" color="info" class="mt-1">
                    В архиве
                  </v-chip>
                </template>
                <template v-else>
                  <span class="text-error">Карта удалена</span>
                  <div class="text-caption text-medium-emphasis">id {{ row.mapId }}</div>
                </template>
              </td>
              <td>{{ kindLabel(row) }}</td>
              <td>
                <v-chip
                  size="x-small"
                  variant="tonal"
                  :color="row.visibility === 'all' ? 'success' : 'warning'"
                >
                  {{ visibilityLabel(row) }}
                </v-chip>
              </td>
              <td>
                <v-chip v-if="row.isCurrent" size="x-small" variant="tonal" color="primary">Текущая</v-chip>
                <span v-else class="text-medium-emphasis">—</span>
              </td>
              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="canManage && !row.isBroken && !row.isCurrent && row.visibility === 'all'"
                  size="small"
                  variant="text"
                  :loading="busyId === row.id"
                  @click="setCurrent(row.id)"
                >
                  Сделать текущей
                </v-btn>
                <v-btn
                  v-if="canManage && !row.isBroken"
                  size="small"
                  variant="text"
                  :loading="busyId === row.id"
                  @click="toggleVisibility(row)"
                >
                  {{ row.visibility === 'all' ? 'Скрыть' : 'Открыть' }}
                </v-btn>
                <v-btn
                  v-if="canManage"
                  size="small"
                  variant="text"
                  color="error"
                  :loading="busyId === row.id"
                  @click="remove(row.id)"
                >
                  Убрать
                </v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>

        <v-alert v-else-if="!loading" type="info" variant="tonal" class="mt-3">
          В игре пока нет карт. Добавьте карту из своей библиотеки.
        </v-alert>
      </v-card-text>
    </v-card>

    <GameMapAddDialog
      v-if="canManage"
      v-model:open="addOpen"
      :owner-id="ownerId"
      :exclude-map-ids="excludeMapIds"
      @select="onSelectMap"
    />
  </div>
</template>
