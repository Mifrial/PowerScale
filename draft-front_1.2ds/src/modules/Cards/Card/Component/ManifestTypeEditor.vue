<script setup lang="ts">
import { computed } from 'vue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';
import ManifestFieldEditor from '@/modules/Cards/Card/Component/ManifestFieldEditor.vue';
import ManifestLayoutEditor from '@/modules/Cards/Card/Component/ManifestLayoutEditor.vue';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedTypeCodes = computed(() => props.savedManifest.types.map((type) => type.code));

function addType(): void {
  const existing = new Set(props.manifest.types.map((type) => type.code));
  let index = props.manifest.types.length + 1;
  let code = `type${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `type${index}`;
  }
  const type: ManifestType = {
    code,
    title: 'Новый тип',
    active: true,
    fields: [{ code: 'text', title: 'Текст', type: 'text', required: false, active: true }],
    layout: [
      { slot: 'headerRight', fields: [] },
      { slot: 'art', fields: [] },
      { slot: 'typeLine', fields: [] },
      { slot: 'body', fields: ['text'] },
    ],
  };
  emit('update:manifest', manifestMutationService.addType(props.manifest, type));
}

function addField(type: ManifestType): void {
  const existing = new Set(type.fields.map((field) => field.code));
  let index = type.fields.length + 1;
  let code = `field${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `field${index}`;
  }
  const field: ManifestField = { code, title: 'Новое поле', type: 'text', required: false, active: true };
  emit('update:manifest', manifestMutationService.addField(props.manifest, type.code, field));
}

function updateType(code: string, title: string, active: boolean, icon?: string | null): void {
  emit('update:manifest', manifestMutationService.updateType(props.manifest, code, title, active, icon));
}

function toggleType(code: string, active: boolean): void {
  emit('update:manifest', manifestMutationService.setTypeActive(props.manifest, code, active));
}

function toggleGroupExpanded(code: string, expanded: boolean): void {
  emit('update:manifest', manifestMutationService.setTypeGroupExpanded(props.manifest, code, expanded));
}

function removeType(code: string): void {
  emit('update:manifest', manifestMutationService.removeType(props.manifest, code, savedTypeCodes.value));
}
</script>

<template>
  <div>
    <div class="d-flex justify-end mb-2">
      <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addType">Добавить тип</v-btn>
    </div>
    <v-expansion-panels variant="accordion">
      <v-expansion-panel v-for="type in props.manifest.types" :key="type.code">
        <v-expansion-panel-title>
          <div class="d-flex flex-wrap ga-2 align-center">
            <v-chip size="small" variant="tonal">{{ type.code }}</v-chip>
            <span>{{ type.title }}</span>
            <v-chip v-if="!type.active" size="x-small" color="warning" variant="tonal">выключен</v-chip>
          </div>
        </v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="d-flex flex-wrap ga-2 align-center mb-3">
            <v-text-field
              :model-value="type.title"
              label="Название типа"
              density="compact"
              hide-details
              class="manifest-type-editor__title"
              @update:model-value="updateType(type.code, $event ?? '', type.active)"
            />
            <v-text-field
              :model-value="type.icon ?? ''"
              label="Иконка (mdi-...)"
              density="compact"
              hide-details
              class="manifest-type-editor__icon"
              @update:model-value="updateType(type.code, type.title, type.active, $event ?? '')"
            />
            <v-switch
              :model-value="type.active"
              label="Включён"
              density="compact"
              hide-details
              @update:model-value="toggleType(type.code, $event === true)"
            />
            <v-switch
              :model-value="type.groupExpanded === true"
              label="Группа развёрнута"
              title="Карты, вложенные под этот тип, показываются развёрнутыми по умолчанию"
              density="compact"
              hide-details
              @update:model-value="toggleGroupExpanded(type.code, $event === true)"
            />
            <v-btn
              v-if="!savedTypeCodes.includes(type.code)"
              icon="mdi-trash-can-outline"
              size="small"
              variant="text"
              title="Удалить новый тип"
              @click="removeType(type.code)"
            />
            <v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addField(type)">Поле</v-btn>
          </div>
          <div v-if="!type.active" class="text-caption text-medium-emphasis mb-2">
            Значения полей карт этого типа сохранятся, но перестанут отображаться в новых рендерах.
          </div>
          <ManifestFieldEditor
            v-for="field in type.fields"
            :key="`${type.code}:${field.code}`"
            :manifest="props.manifest"
            :saved-manifest="props.savedManifest"
            :type="type"
            :field="field"
            @update:manifest="emit('update:manifest', $event)"
          />
          <ManifestLayoutEditor
            :manifest="props.manifest"
            :saved-manifest="props.savedManifest"
            :type="type"
            @update:manifest="emit('update:manifest', $event)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </div>
</template>

<style scoped>
.manifest-type-editor__title {
  min-width: 220px;
}

.manifest-type-editor__icon {
  min-width: 180px;
}
</style>
