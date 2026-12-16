<script setup lang="ts">
import { computed } from 'vue';
import { CARD_FIELD_TYPES } from '@/modules/Cards/Card/Constant/Manifest/CARD_FIELD_TYPES';
import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
  type: ManifestType;
  field: ManifestField;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedPairs = computed(() => {
  const pairs: string[] = [];
  for (const type of props.savedManifest.types) {
    for (const field of type.fields) pairs.push(`${type.code}:${field.code}`);
  }

  return pairs;
});
const isSaved = computed(() => savedPairs.value.includes(`${props.type.code}:${props.field.code}`));

function update(patch: Partial<ManifestField>): void {
  emit(
    'update:manifest',
    manifestMutationService.updateField(props.manifest, props.type.code, props.field.code, {
      ...props.field,
      ...patch,
    }),
  );
}

function updateIcon(value: string | null): void {
  const trimmed = (value ?? '').trim();
  update({ icon: trimmed === '' ? null : trimmed });
}

function updateColor(value: string | null): void {
  const trimmed = (value ?? '').trim();
  update({ color: trimmed === '' ? null : trimmed });
}

function toggle(fieldCode: string, active: boolean): void {
  emit('update:manifest', manifestMutationService.setFieldActive(props.manifest, props.type.code, fieldCode, active));
}

function remove(): void {
  emit(
    'update:manifest',
    manifestMutationService.removeField(props.manifest, props.type.code, props.field.code, savedPairs.value),
  );
}
</script>

<template>
  <v-card variant="outlined" class="pa-2 mb-2">
    <v-row dense class="align-center">
      <v-col cols="12" md="2">
        <v-chip size="small" variant="tonal">{{ props.field.code }}</v-chip>
      </v-col>
      <v-col cols="12" md="3">
        <v-text-field
          :model-value="props.field.title"
          label="Подпись"
          density="compact"
          hide-details
          @update:model-value="update({ title: $event ?? '' })"
        />
      </v-col>
      <v-col cols="12" md="2">
        <v-select
          :model-value="props.field.type"
          :items="CARD_FIELD_TYPES"
          label="Тип"
          density="compact"
          hide-details
          @update:model-value="update({ type: $event as CardFieldType })"
        />
      </v-col>
      <v-col cols="6" md="2">
        <v-checkbox
          :model-value="props.field.required"
          label="Обязательное"
          density="compact"
          hide-details
          @update:model-value="update({ required: $event === true })"
        />
      </v-col>
      <v-col cols="6" md="2">
        <v-checkbox
          :model-value="props.field.active"
          label="Включено"
          density="compact"
          hide-details
          @update:model-value="toggle(props.field.code, $event === true)"
        />
      </v-col>
      <v-col cols="12" md="1" class="d-flex justify-end">
        <v-btn
          v-if="!isSaved"
          icon="mdi-trash-can-outline"
          size="small"
          variant="text"
          title="Удалить новое поле"
          @click="remove"
        />
      </v-col>
    </v-row>
    <v-row dense class="align-center mt-1">
      <v-col cols="12" md="4">
        <v-text-field
          :model-value="props.field.icon ?? ''"
          label="Иконка (MDI, например mdi-star-four-points)"
          density="compact"
          hide-details
          @update:model-value="updateIcon($event)"
        />
      </v-col>
      <v-col cols="12" md="3">
        <v-text-field
          :model-value="props.field.color ?? ''"
          label="Цвет иконки (#RRGGBB)"
          density="compact"
          hide-details
          @update:model-value="updateColor($event)"
        />
      </v-col>
      <v-col v-if="props.field.icon" cols="12" md="5">
        <span class="manifest-field-editor__icon-preview">
          <i :class="props.field.icon" :style="{ color: props.field.color ?? undefined }" />
          {{ props.field.title }}
        </span>
      </v-col>
    </v-row>
    <div v-if="!props.field.active" class="text-caption text-medium-emphasis mt-1">
      Значения этого поля у существующих карт сохранятся, но перестанут отображаться.
    </div>
  </v-card>
</template>

<style scoped>
.manifest-field-editor__icon-preview {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: rgba(var(--v-theme-on-surface), 0.78);
  font-size: 0.9rem;
}
</style>
