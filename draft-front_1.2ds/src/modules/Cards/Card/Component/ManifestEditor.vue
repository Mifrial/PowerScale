<script setup lang="ts">
import { ref, watch } from 'vue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';
import ManifestModeEditor from '@/modules/Cards/Card/Component/ManifestModeEditor.vue';
import ManifestTypeEditor from '@/modules/Cards/Card/Component/ManifestTypeEditor.vue';
import ManifestTokenTypeEditor from '@/modules/Cards/Card/Component/ManifestTokenTypeEditor.vue';

const props = withDefaults(
  defineProps<{
    record: RuleSetRecord;
    modelValue: RuleSetManifest;
    saving?: boolean;
    dirty?: boolean;
    errors?: string[];
  }>(),
  { saving: false, dirty: false, errors: () => [] },
);

const emit = defineEmits<{
  'update:modelValue': [manifest: RuleSetManifest];
  save: [];
  reset: [];
}>();

const tab = ref<'modes' | 'types' | 'tokens'>('modes');
const savedManifest = ref<RuleSetManifest>(props.record.manifest);

watch(
  () => [props.record.id, props.record.manifest] as const,
  () => {
    savedManifest.value = props.record.manifest;
  },
);

function updateTitle(title: string): void {
  emit('update:modelValue', manifestMutationService.updateTitle(props.modelValue, title));
}
</script>

<template>
  <div class="manifest-editor">
    <div class="d-flex flex-wrap ga-3 align-center mb-3">
      <v-chip color="primary" variant="tonal">{{ props.record.code }}</v-chip>
      <v-text-field
        :model-value="props.modelValue.title"
        label="Название системы правил"
        density="compact"
        hide-details
        class="manifest-editor__title"
        @update:model-value="updateTitle($event ?? '')"
      />
      <v-chip v-if="!props.record.active" color="warning" variant="tonal">система выключена</v-chip>
      <v-spacer />
      <v-btn variant="text" :disabled="!props.dirty" @click="emit('reset')">Сбросить</v-btn>
      <v-btn color="primary" :loading="props.saving" :disabled="!props.dirty" @click="emit('save')"> Сохранить </v-btn>
    </div>

    <v-alert type="info" variant="tonal" density="compact" class="mb-3">
      Версий и снимков нет: сохранение сразу меняет схему для новых чтений. Выключение кодов сохраняет старые значения
      полей карт; жёсткое удаление сохранённых кодов запрещено.
    </v-alert>

    <v-alert v-if="props.errors.length > 0" type="error" class="mb-3">
      <div v-for="error in props.errors" :key="error">{{ error }}</div>
    </v-alert>

    <v-tabs v-model="tab" density="compact" color="primary" class="mb-3">
      <v-tab value="modes">Режимы</v-tab>
      <v-tab value="types">Типы</v-tab>
      <v-tab value="tokens">Жетоны</v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <v-window-item value="modes">
        <ManifestModeEditor
          :manifest="props.modelValue"
          :saved-manifest="savedManifest"
          @update:manifest="emit('update:modelValue', $event)"
        />
      </v-window-item>
      <v-window-item value="types">
        <ManifestTypeEditor
          :manifest="props.modelValue"
          :saved-manifest="savedManifest"
          @update:manifest="emit('update:modelValue', $event)"
        />
      </v-window-item>
      <v-window-item value="tokens">
        <ManifestTokenTypeEditor
          :manifest="props.modelValue"
          :saved-manifest="savedManifest"
          @update:manifest="emit('update:modelValue', $event)"
        />
      </v-window-item>
    </v-window>
  </div>
</template>

<style scoped>
.manifest-editor__title {
  min-width: 280px;
  max-width: 480px;
}
</style>
