<script setup lang="ts">
import { computed } from 'vue';
import type { ManifestTokenType } from '@/modules/Cards/Card/Dto/ManifestTokenType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';

const props = defineProps<{
  manifest: RuleSetManifest;
  savedManifest: RuleSetManifest;
}>();

const emit = defineEmits<{
  'update:manifest': [manifest: RuleSetManifest];
}>();

const savedCodes = computed(() => props.savedManifest.tokenTypes.map((token) => token.code));

function addToken(): void {
  const existing = new Set(props.manifest.tokenTypes.map((token) => token.code));
  let index = props.manifest.tokenTypes.length + 1;
  let code = `token${index}`;
  while (existing.has(code)) {
    index += 1;
    code = `token${index}`;
  }
  emit(
    'update:manifest',
    manifestMutationService.addTokenType(props.manifest, { code, title: 'Новый жетон', active: true }),
  );
}

function update(tokenCode: string, patch: Partial<ManifestTokenType>): void {
  const current = props.manifest.tokenTypes.find((token) => token.code === tokenCode);
  if (!current) return;
  emit('update:manifest', manifestMutationService.updateTokenType(props.manifest, tokenCode, { ...current, ...patch }));
}

function toggle(tokenCode: string, active: boolean): void {
  emit('update:manifest', manifestMutationService.setTokenTypeActive(props.manifest, tokenCode, active));
}

function remove(tokenCode: string): void {
  emit('update:manifest', manifestMutationService.removeTokenType(props.manifest, tokenCode, savedCodes.value));
}
</script>

<template>
  <div>
    <div class="d-flex justify-end mb-2">
      <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addToken">Добавить жетон</v-btn>
    </div>
    <v-card v-for="token in props.manifest.tokenTypes" :key="token.code" variant="outlined" class="pa-2 mb-2">
      <v-row dense class="align-center">
        <v-col cols="12" md="3">
          <v-chip size="small" variant="tonal">{{ token.code }}</v-chip>
        </v-col>
        <v-col cols="12" md="4">
          <v-text-field
            :model-value="token.title"
            label="Название жетона"
            density="compact"
            hide-details
            @update:model-value="update(token.code, { title: $event ?? '' })"
          />
        </v-col>
        <v-col cols="6" md="3">
          <v-checkbox
            :model-value="token.active"
            label="Включён"
            density="compact"
            hide-details
            @update:model-value="toggle(token.code, $event === true)"
          />
        </v-col>
        <v-col cols="6" md="2" class="d-flex justify-end">
          <v-btn
            v-if="!savedCodes.includes(token.code)"
            icon="mdi-trash-can-outline"
            size="small"
            variant="text"
            title="Удалить новый жетон"
            @click="remove(token.code)"
          />
        </v-col>
      </v-row>
    </v-card>
  </div>
</template>
