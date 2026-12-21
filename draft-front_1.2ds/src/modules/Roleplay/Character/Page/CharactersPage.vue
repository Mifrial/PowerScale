<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { storeToRefs } from 'pinia';
import { useCharacterStore } from '@/modules/Roleplay/Character/Store/characters';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { accessService, displayName, useCurrentUser, useUserCatalog } from '@/modules/Core/User/init';
import { useFilteredRows } from '@/modules/Core/UI/Composables/useFilteredRows';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import { filterFields } from '@/modules/Roleplay/Character/Constant/charactersGridManifest';
import { CHARACTER_STATUS_OPTIONS } from '@/modules/Roleplay/Character/Constant/CHARACTER_STATUS_OPTIONS';
import { CHARACTER_STATUS_COLOR } from '@/modules/Roleplay/Character/Constant/CHARACTER_STATUS_COLOR';
import type { Character } from '@/modules/Roleplay/Character/Dto/Character';
import type { CharacterStatus } from '@/modules/Roleplay/Character/Enum/CharacterStatus';

const router = useRouter();
const store = useCharacterStore();
const { currentUser } = useCurrentUser();
const { users, ensureUsers } = useUserCatalog();
const { loading } = storeToRefs(store);
const { signal } = useAbortable();

const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['character.create']));

const ownerLabels = computed(() => {
  const labels = new Map<number, string>();
  for (const user of users.value) {
    labels.set(user.id, displayName(user.name, user.surname, user.login) || user.login);
  }

  return labels;
});

const rows = computed(() =>
  store.characters.map((character) => ({
    ...character,
    ownerName: ownerLabels.value.get(character.ownerId) ?? character.ownerName,
    inGame: character.gameId !== null,
  })),
);

const { appliedFilters, filteredRows, onFilterChange } = useFilteredRows({
  getItems: () => rows.value,
  fields: filterFields,
  searchFields: ['name', 'raceLabel', 'ownerName', 'gameName'],
});

const hasOwnerFilter = computed(() => appliedFilters.value.ownerId !== undefined);

function showAllOwners(): void {
  const next = { ...appliedFilters.value };
  delete next.ownerId;
  onFilterChange(next);
}

function statusLabel(status: CharacterStatus): string {
  return CHARACTER_STATUS_OPTIONS.find((option) => option.value === status)?.label ?? status;
}

function statusColor(status: CharacterStatus): string {
  return CHARACTER_STATUS_COLOR[status];
}

function pointsSummary(character: Character): string {
  const parts: string[] = [`ОР ${character.currentPoints.or ?? '—'}`];
  if (character.currentPoints.os !== 0) parts.push(`ОС ${character.currentPoints.os}`);
  if (character.currentPoints.ol !== 0) parts.push(`ОЛ ${character.currentPoints.ol}`);

  return parts.join(' · ');
}

onMounted(async () => {
  const id = currentUser.value?.id;
  if (id !== undefined) onFilterChange({ ownerId: id });
  await store.fetchCharacters(signal.value);
  await ensureUsers(store.characters.map((character) => character.ownerId));
});
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn
        v-if="canCreate"
        variant="tonal"
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        @click="router.push('/characters/new')"
      >
        Новый персонаж
      </v-btn>
    </Teleport>

    <FilterBar
      :fields="filterFields"
      :model-value="appliedFilters"
      settings-key="characters"
      @update:model-value="onFilterChange"
    />

    <v-alert v-if="store.error" type="error" class="mt-4">
      {{ store.error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="store.fetchCharacters(signal)">Повторить</v-btn>
      </template>
    </v-alert>

    <v-row class="mt-4">
      <v-col v-for="character in filteredRows" :key="character.id" cols="12" sm="6" md="6">
        <v-card :to="`/characters/${character.id}`" class="character-card">
          <v-card-title class="d-flex align-center character-card-title">
            <span class="character-card-name">{{ character.name }}</span>
            <v-spacer />
            <v-chip :color="statusColor(character.status)" variant="tonal" size="x-small" class="character-card-chip">
              {{ statusLabel(character.status) }}
            </v-chip>
          </v-card-title>
          <v-card-subtitle class="character-card-subtitle">
            {{ character.raceLabel ?? 'Раса не выбрана' }}
            <v-chip
              v-if="character.inGame"
              color="primary"
              variant="outlined"
              size="x-small"
              density="comfortable"
              class="character-card-game"
            >
              {{ character.gameName }}
            </v-chip>
          </v-card-subtitle>
          <v-card-text>
            <div class="text-body-2 character-card-description">
              {{ character.shortDescription ?? '—' }}
            </div>
            <div class="text-caption text-medium-emphasis">
              Владелец: {{ character.ownerName || '—' }} · {{ pointsSummary(character) }}
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <div v-if="filteredRows.length === 0 && !loading" class="text-center text-medium-emphasis pa-8">
      <div>Персонажи не найдены</div>
      <v-btn v-if="hasOwnerFilter" variant="text" size="small" class="mt-2" @click="showAllOwners">
        Показать всех
      </v-btn>
    </div>
  </v-container>
</template>

<style scoped>
.character-card {
  height: 100%;
  transition:
    background-color 0.2s,
    transform 0.2s,
    box-shadow 0.2s;
}
.character-card:hover {
  background-color: rgb(var(--v-theme-primary-container));
}
:deep(.character-card:hover .v-card__overlay) {
  opacity: 0;
}
.character-card-title {
  min-width: 0;
}
.character-card-name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.character-card-chip {
  flex-shrink: 0;
  margin-left: 8px;
}
.character-card-subtitle {
  display: flex;
  align-items: center;
  gap: 8px;
}
.character-card-game {
  flex-shrink: 0;
}
.character-card-description {
  margin-bottom: 8px;
}
</style>
