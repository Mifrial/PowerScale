<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { manifestLookupService } from '@/modules/Cards/CardSet/Service/Instance/manifestLookupService';
import { setCardSetTitle } from '@/modules/Cards/CardSet/init';
import CardDefinitionEditor from '@/modules/Cards/CardSet/Component/CardDefinitionEditor.vue';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';

const props = defineProps<{ setId: number | string; definitionId?: number | string }>();
const router = useRouter();
const { currentUser } = useCurrentUser();
const set = ref<CardSet | null>(null);
const manifest = ref<RuleSetManifest | null>(null);
const definition = ref<CardDefinition | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
let requestId = 0;

const setId = computed(() => Number(props.setId));
const isNew = computed(() => props.definitionId === undefined);
const isOwner = computed(() => set.value !== null && currentUser.value?.id === set.value.ownerId);
const canCreate = computed(
  () => isOwner.value && accessService.hasAnyPermission(currentUser.value, ['cardSet.create']),
);
const canEdit = computed(() => isOwner.value && (!isNew.value || canCreate.value));

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const loadedSet = await getCardSetsApi().getSet(setId.value);
    const loadedManifest = await manifestLookupService.getManifest(loadedSet.ruleset);
    let loadedDefinition: CardDefinition | null = null;
    if (!isNew.value) {
      loadedDefinition = await getCardSetsApi().getCard(Number(props.definitionId));
    }
    if (current !== requestId) return;
    set.value = loadedSet;
    manifest.value = loadedManifest;
    definition.value = loadedDefinition;
    setCardSetTitle(setId.value, loadedSet.name);
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить карту';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function onSaved(saved: CardDefinition): void {
  if (isNew.value) {
    void router.replace({
      name: 'CardDefinition',
      params: { setId: setId.value, definitionId: saved.id },
    });

    return;
  }
  definition.value = saved;
}

watch(
  () => [props.setId, props.definitionId] as const,
  () => {
    void load();
  },
);

onMounted(load);
</script>

<template>
  <v-container>
    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>

    <div v-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>

    <template v-else-if="set && manifest">
      <div class="d-flex align-center ga-2 mb-4">
        <v-btn
          variant="text"
          prepend-icon="mdi-arrow-left"
          @click="router.push({ name: 'CardSet', params: { setId } })"
        >
          {{ set.name }}
        </v-btn>
        <v-spacer />
        <v-chip size="small" variant="tonal">{{ manifest.title }}</v-chip>
      </div>

      <v-alert v-if="!canEdit && isNew" type="warning" class="mb-3">
        Создавать карты может владелец набора с правом создания наборов карт.
      </v-alert>

      <template v-else-if="canEdit">
        <CardDefinitionEditor :set-id="setId" :definition="definition" :manifest="manifest" @saved="onSaved" />
      </template>

      <template v-else-if="definition">
        <div class="card-definition-page__layout">
          <v-card class="card-definition-page__info pa-4">
            <v-text-field :model-value="definition.name" label="Название" readonly />
            <v-text-field :model-value="definition.form" label="Форма" readonly />
            <v-text-field :model-value="definition.types.join(', ')" label="Типы" readonly />
          </v-card>
          <aside class="card-definition-page__preview">
            <div class="card-definition-page__preview-sticky">
              <CardPreview :definition="definition" :manifest="manifest" />
            </div>
          </aside>
        </div>
      </template>
    </template>
  </v-container>
</template>

<style scoped>
.card-definition-page__layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(300px, 380px);
  gap: 24px;
  align-items: start;
}

.card-definition-page__preview-sticky {
  position: sticky;
  top: 16px;
}

@media (max-width: 960px) {
  .card-definition-page__layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .card-definition-page__preview-sticky {
    position: static;
    max-width: 360px;
    margin-inline: auto;
  }
}
</style>
