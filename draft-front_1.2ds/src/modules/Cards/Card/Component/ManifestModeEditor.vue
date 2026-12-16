<script setup lang="ts">
import { computed } from 'vue';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';
import ManifestZoneEditor from '@/modules/Cards/Card/Component/ManifestZoneEditor.vue';
import ManifestDeckEditor from '@/modules/Cards/Card/Component/ManifestDeckEditor.vue';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedModeCodes = computed(() => props.savedManifest.modes.map((mode) => mode.code));

function addMode(): void {
  const existing = new Set(props.manifest.modes.map((mode) => mode.code));
  let index = props.manifest.modes.length + 1;
  let code = `mode${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `mode${index}`;
  }
  const mode: ManifestMode = { code, title: 'Новый режим', active: true, zones: [] };
  emit('update:manifest', manifestMutationService.addMode(props.manifest, mode));
}

function addZone(mode: ManifestMode): void {
  const existing = new Set(mode.zones.map((zone) => zone.code));
  let index = mode.zones.length + 1;
  let code = `zone${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `zone${index}`;
  }
  const zone: ManifestZone = {
    code,
    title: 'Новая зона',
    scope: 'table',
    kind: 'storage',
    visibility: 'public',
    ownerOnly: false,
    active: true,
    starting: { source: 'none' },
  };
  emit('update:manifest', manifestMutationService.addZone(props.manifest, mode.code, zone));
}

function updateMode(modeCode: string, title: string, active: boolean): void {
  emit('update:manifest', manifestMutationService.updateMode(props.manifest, modeCode, title, active));
}

function toggleMode(modeCode: string, active: boolean): void {
  emit('update:manifest', manifestMutationService.setModeActive(props.manifest, modeCode, active));
}

function removeMode(modeCode: string): void {
  emit('update:manifest', manifestMutationService.removeMode(props.manifest, modeCode, savedModeCodes.value));
}
</script>

<template>
  <div>
    <div class="d-flex justify-end mb-2">
      <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addMode">Добавить режим</v-btn>
    </div>
    <v-expansion-panels variant="accordion">
      <v-expansion-panel v-for="mode in props.manifest.modes" :key="mode.code">
        <v-expansion-panel-title>
          <div class="d-flex flex-wrap ga-2 align-center">
            <v-chip size="small" variant="tonal">{{ mode.code }}</v-chip>
            <span>{{ mode.title }}</span>
            <v-chip v-if="!mode.active" size="x-small" color="warning" variant="tonal">выключен</v-chip>
          </div>
        </v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="d-flex flex-wrap ga-2 align-center mb-3">
            <v-text-field
              :model-value="mode.title"
              label="Название режима"
              density="compact"
              hide-details
              class="manifest-mode-editor__title"
              @update:model-value="updateMode(mode.code, $event ?? '', mode.active)"
            />
            <v-switch
              :model-value="mode.active"
              label="Включён"
              density="compact"
              hide-details
              @update:model-value="toggleMode(mode.code, $event === true)"
            />
            <v-btn
              v-if="!savedModeCodes.includes(mode.code)"
              icon="mdi-trash-can-outline"
              size="small"
              variant="text"
              title="Удалить новый режим"
              @click="removeMode(mode.code)"
            />
            <v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addZone(mode)">Зона</v-btn>
          </div>
          <ManifestZoneEditor
            v-for="zone in mode.zones"
            :key="`${mode.code}:${zone.code}`"
            :manifest="props.manifest"
            :saved-manifest="props.savedManifest"
            :mode="mode"
            :zone="zone"
            @update:manifest="emit('update:manifest', $event)"
          />
          <ManifestDeckEditor
            :manifest="props.manifest"
            :saved-manifest="props.savedManifest"
            :mode="mode"
            @update:manifest="emit('update:manifest', $event)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </div>
</template>

<style scoped>
.manifest-mode-editor__title {
  min-width: 220px;
}
</style>
