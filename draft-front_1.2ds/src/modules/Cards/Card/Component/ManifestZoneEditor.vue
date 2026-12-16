<script setup lang="ts">
import { computed } from 'vue';
import { STARTING_SOURCES } from '@/modules/Cards/Card/Constant/Manifest/STARTING_SOURCES';
import { ZONE_KINDS } from '@/modules/Cards/Card/Constant/Manifest/ZONE_KINDS';
import { ZONE_SCOPES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_SCOPES';
import { ZONE_VISIBILITIES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_VISIBILITIES';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestStarting } from '@/modules/Cards/Card/Dto/ManifestStarting';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { StartingSource } from '@/modules/Cards/Card/Enum/StartingSource';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
  mode: ManifestMode;
  zone: ManifestZone;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedPairs = computed(() => {
  const pairs: string[] = [];
  for (const mode of props.savedManifest.modes) {
    for (const zone of mode.zones) pairs.push(`${mode.code}:${zone.code}`);
  }

  return pairs;
});
const isSaved = computed(() => savedPairs.value.includes(`${props.mode.code}:${props.zone.code}`));

function updateZone(patch: Partial<ManifestZone>): void {
  emit(
    'update:manifest',
    manifestMutationService.updateZone(props.manifest, props.mode.code, props.zone.code, { ...props.zone, ...patch }),
  );
}

function updateStarting(patch: Partial<ManifestStarting>): void {
  const next: ManifestStarting = { ...props.zone.starting, ...patch };
  if (patch.source !== undefined) {
    delete next.count;
    delete next.min;
    delete next.max;
    delete next.shuffle;
    if (patch.source === 'seatDeck') next.shuffle = true;
    if (patch.source === 'drawFromDeck') next.count = 1;
    if (patch.source === 'manual') {
      next.min = 0;
      next.max = 1;
    }
  }
  emit(
    'update:manifest',
    manifestMutationService.updateStarting(props.manifest, props.mode.code, props.zone.code, next),
  );
}

function updateScope(scope: ManifestZone['scope']): void {
  const patch: Partial<ManifestZone> = { scope };
  if (scope === 'table') {
    patch.ownerOnly = false;
    patch.visibility = 'public';
  }
  updateZone(patch);
}

function updateNumber(key: 'count' | 'min' | 'max', raw: string | number | null): void {
  const parsed = Number(raw ?? 0);
  if (!Number.isFinite(parsed)) return;
  updateStarting({ [key]: Math.trunc(parsed) });
}

function remove(): void {
  emit(
    'update:manifest',
    manifestMutationService.removeZone(props.manifest, props.mode.code, props.zone.code, savedPairs.value),
  );
}
</script>

<template>
  <v-card variant="outlined" class="pa-3 mb-3">
    <div class="d-flex flex-wrap ga-2 align-center mb-2">
      <v-chip size="small" variant="tonal">{{ props.zone.code }}</v-chip>
      <v-text-field
        :model-value="props.zone.title"
        label="Название зоны"
        density="compact"
        hide-details
        class="manifest-zone-editor__title"
        @update:model-value="updateZone({ title: $event ?? '' })"
      />
      <v-switch
        :model-value="props.zone.active"
        label="Включена"
        density="compact"
        hide-details
        @update:model-value="updateZone({ active: $event === true })"
      />
      <v-btn
        v-if="!isSaved"
        icon="mdi-trash-can-outline"
        size="small"
        variant="text"
        title="Удалить новую зону"
        @click="remove"
      />
    </div>
    <v-row dense>
      <v-col cols="12" sm="4">
        <v-select
          :model-value="props.zone.scope"
          :items="ZONE_SCOPES"
          label="Область"
          density="compact"
          hide-details
          @update:model-value="updateScope"
        />
      </v-col>
      <v-col cols="12" sm="4">
        <v-select
          :model-value="props.zone.kind"
          :items="ZONE_KINDS"
          label="Вид"
          density="compact"
          hide-details
          @update:model-value="updateZone({ kind: $event })"
        />
      </v-col>
      <v-col cols="12" sm="4">
        <v-select
          :model-value="props.zone.visibility"
          :items="ZONE_VISIBILITIES"
          label="Видимость"
          density="compact"
          hide-details
          :disabled="props.zone.scope === 'table'"
          @update:model-value="updateZone({ visibility: $event })"
        />
      </v-col>
    </v-row>
    <v-checkbox
      :model-value="props.zone.ownerOnly"
      label="Только владелец стула"
      density="compact"
      hide-details
      :disabled="props.zone.scope === 'table'"
      @update:model-value="updateZone({ ownerOnly: $event === true })"
    />
    <div class="text-caption text-medium-emphasis mt-2">Стартовое наполнение</div>
    <v-row dense class="mt-1">
      <v-col cols="12" sm="4">
        <v-select
          :model-value="props.zone.starting.source"
          :items="STARTING_SOURCES"
          label="Источник"
          density="compact"
          hide-details
          @update:model-value="updateStarting({ source: $event as StartingSource })"
        />
      </v-col>
      <v-col v-if="props.zone.starting.source === 'drawFromDeck'" cols="12" sm="4">
        <v-text-field
          :model-value="props.zone.starting.count ?? 0"
          label="Карт из колоды"
          type="number"
          density="compact"
          hide-details
          @update:model-value="updateNumber('count', $event)"
        />
      </v-col>
      <v-col v-if="props.zone.starting.source === 'manual'" cols="12" sm="2">
        <v-text-field
          :model-value="props.zone.starting.min ?? 0"
          label="Минимум"
          type="number"
          density="compact"
          hide-details
          @update:model-value="updateNumber('min', $event)"
        />
      </v-col>
      <v-col v-if="props.zone.starting.source === 'manual'" cols="12" sm="2">
        <v-text-field
          :model-value="props.zone.starting.max ?? 0"
          label="Максимум"
          type="number"
          density="compact"
          hide-details
          @update:model-value="updateNumber('max', $event)"
        />
      </v-col>
      <v-col v-if="props.zone.starting.source === 'seatDeck'" cols="12" sm="4">
        <v-switch
          :model-value="props.zone.starting.shuffle ?? false"
          label="Перемешивать"
          density="compact"
          hide-details
          @update:model-value="updateStarting({ shuffle: $event === true })"
        />
      </v-col>
    </v-row>
  </v-card>
</template>

<style scoped>
.manifest-zone-editor__title {
  min-width: 220px;
}
</style>
