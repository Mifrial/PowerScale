<script setup lang="ts">
import { computed } from 'vue';
import { MANIFEST_LIMITS } from '@/modules/Cards/Card/Constant/Manifest/MANIFEST_LIMITS';
import type { ManifestDeck } from '@/modules/Cards/Card/Dto/ManifestDeck';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
  mode: ManifestMode;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedSectionCodes = computed(() => {
  const savedMode = props.savedManifest.modes.find((mode) => mode.code === props.mode.code);

  return (savedMode?.deck?.sections ?? []).map((section) => section.code);
});
const seatZones = computed(() =>
  props.mode.zones.filter((zone) => zone.active !== false && zone.scope === 'seat').map((zone) => zone.code),
);
const typeItems = computed(() => props.manifest.types.map((type) => type.code));

function updateDeck(deck: ManifestDeck | null): void {
  emit('update:manifest', manifestMutationService.updateModeDeck(props.manifest, props.mode.code, deck));
}

function addDeck(): void {
  updateDeck({
    sections: [],
    uniqueField: null,
  });
  addSection();
}

function addSection(): void {
  const existing = new Set((props.mode.deck?.sections ?? []).map((section) => section.code));
  let index = (props.mode.deck?.sections.length ?? 0) + 1;
  let code = `section${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `section${index}`;
  }
  const section: ManifestDeckSection = {
    code,
    title: 'Новая секция',
    min: 0,
    max: 1,
    cardTypes: [],
    excludeCardTypes: [],
    fieldFilters: [],
    maxCopies: 1,
    targetZone: seatZones.value[0] ?? '',
    shuffle: false,
    faceUp: null,
  };
  emit('update:manifest', manifestMutationService.addDeckSection(props.manifest, props.mode.code, section));
}

function updateSection(section: ManifestDeckSection, patch: Partial<ManifestDeckSection>): void {
  emit(
    'update:manifest',
    manifestMutationService.updateDeckSection(props.manifest, props.mode.code, section.code, {
      ...section,
      ...patch,
    }),
  );
}

function updateUniqueField(value: string | null): void {
  if (!props.mode.deck) return;
  updateDeck({ ...props.mode.deck, uniqueField: value && value.trim() !== '' ? value.trim() : null });
}

function updateNumber(section: ManifestDeckSection, key: 'min' | 'max' | 'maxCopies', raw: unknown): void {
  const parsed = Number(raw ?? 0);
  if (!Number.isFinite(parsed)) return;
  updateSection(section, { [key]: Math.trunc(parsed) });
}

function removeSection(section: ManifestDeckSection): void {
  emit(
    'update:manifest',
    manifestMutationService.removeDeckSection(props.manifest, props.mode.code, section.code, savedSectionCodes.value),
  );
}
</script>

<template>
  <v-card variant="outlined" class="pa-3 mb-3">
    <div class="d-flex flex-wrap ga-2 align-center mb-2">
      <div class="text-subtitle-2">Состав колоды</div>
      <v-chip v-if="!props.mode.deck" size="x-small" variant="tonal">не задан</v-chip>
      <v-spacer />
      <v-btn v-if="!props.mode.deck" size="small" variant="tonal" prepend-icon="mdi-plus" @click="addDeck">
        Добавить состав
      </v-btn>
      <template v-else>
        <v-text-field
          :model-value="props.mode.deck.uniqueField ?? ''"
          label="Поле уникальности"
          density="compact"
          hide-details
          class="manifest-deck-editor__field"
          @update:model-value="updateUniqueField(typeof $event === 'string' ? $event : null)"
        />
        <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addSection">Секция</v-btn>
        <v-btn size="small" variant="text" color="error" @click="updateDeck(null)">Убрать состав</v-btn>
      </template>
    </div>
    <div v-for="section in props.mode.deck?.sections ?? []" :key="section.code" class="mb-3 pa-2 border rounded">
      <div class="d-flex flex-wrap ga-2 align-center mb-2">
        <v-chip size="small" variant="tonal">{{ section.code }}</v-chip>
        <v-text-field
          :model-value="section.title"
          label="Название"
          density="compact"
          hide-details
          class="manifest-deck-editor__field"
          @update:model-value="updateSection(section, { title: String($event ?? '') })"
        />
        <v-text-field
          :model-value="section.min"
          label="Мин"
          type="number"
          density="compact"
          hide-details
          class="manifest-deck-editor__small"
          @update:model-value="updateNumber(section, 'min', $event)"
        />
        <v-text-field
          :model-value="section.max"
          label="Макс"
          type="number"
          density="compact"
          hide-details
          class="manifest-deck-editor__small"
          @update:model-value="updateNumber(section, 'max', $event)"
        />
        <v-text-field
          :model-value="section.maxCopies"
          label="Копий"
          type="number"
          density="compact"
          hide-details
          class="manifest-deck-editor__small"
          @update:model-value="updateNumber(section, 'maxCopies', $event)"
        />
        <v-btn
          v-if="!savedSectionCodes.includes(section.code)"
          icon="mdi-trash-can-outline"
          size="small"
          variant="text"
          title="Удалить новую секцию"
          @click="removeSection(section)"
        />
      </div>
      <v-row dense>
        <v-col cols="12" sm="4">
          <v-select
            :model-value="section.targetZone"
            :items="seatZones"
            label="Зона"
            density="compact"
            hide-details
            @update:model-value="updateSection(section, { targetZone: String($event ?? '') })"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-select
            :model-value="section.cardTypes"
            :items="typeItems"
            label="Типы (пусто — любые)"
            multiple
            chips
            density="compact"
            hide-details
            @update:model-value="updateSection(section, { cardTypes: ($event as string[]) ?? [] })"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-select
            :model-value="section.excludeCardTypes"
            :items="typeItems"
            label="Исключить типы"
            multiple
            chips
            density="compact"
            hide-details
            @update:model-value="updateSection(section, { excludeCardTypes: ($event as string[]) ?? [] })"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-checkbox
            :model-value="section.shuffle"
            label="Перемешивать"
            density="compact"
            hide-details
            @update:model-value="updateSection(section, { shuffle: $event === true })"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-select
            :model-value="section.faceUp === null ? 'auto' : section.faceUp ? 'up' : 'down'"
            :items="[
              { title: 'По зоне', value: 'auto' },
              { title: 'Лицом вверх', value: 'up' },
              { title: 'Лицом вниз', value: 'down' },
            ]"
            label="Лицо"
            density="compact"
            hide-details
            @update:model-value="updateSection(section, { faceUp: $event === 'auto' ? null : $event === 'up' })"
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-text-field
            :model-value="section.fieldFilters[0]?.field ?? ''"
            label="Фильтр: поле"
            density="compact"
            hide-details
            @update:model-value="
              updateSection(section, {
                fieldFilters:
                  String($event ?? '').trim() === ''
                    ? []
                    : [{ field: String($event ?? '').trim(), value: section.fieldFilters[0]?.value ?? 0 }],
              })
            "
          />
        </v-col>
        <v-col cols="12" sm="4">
          <v-text-field
            :model-value="String(section.fieldFilters[0]?.value ?? '')"
            label="Фильтр: значение"
            density="compact"
            hide-details
            :disabled="section.fieldFilters.length === 0"
            @update:model-value="
              updateSection(section, {
                fieldFilters: [
                  {
                    field: section.fieldFilters[0]?.field ?? '',
                    value: /^-?\d+$/.test(String($event ?? '')) ? Number($event) : String($event ?? ''),
                  },
                ],
              })
            "
          />
        </v-col>
      </v-row>
      <div class="text-caption text-medium-emphasis mt-1">
        Максимум секции {{ MANIFEST_LIMITS.deckSectionCount }} карт, копий до {{ MANIFEST_LIMITS.deckCopies }}.
      </div>
    </div>
  </v-card>
</template>

<style scoped>
.manifest-deck-editor__field {
  min-width: 180px;
}
.manifest-deck-editor__small {
  max-width: 100px;
}
</style>
