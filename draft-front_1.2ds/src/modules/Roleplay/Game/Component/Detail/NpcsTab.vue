<script setup lang="ts">
import { computed, defineAsyncComponent, onUnmounted, ref, watch } from 'vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import { useCurrentUser } from '@/modules/Core/User/init';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';
import type { SheetVisibility } from '@/modules/Roleplay/Character/Dto/SheetVisibility';
import type { GameMember } from '@/modules/Roleplay/Game/Dto/GameMember';
import NpcCard, { type NpcCardData } from '@/modules/Roleplay/Game/Component/Detail/NpcCard.vue';
import SheetVisibilityDialog from '@/modules/Roleplay/Game/Component/Detail/SheetVisibilityDialog.vue';
import NpcMigrationDialog from '@/modules/Roleplay/Game/Component/Detail/NpcMigrationDialog.vue';
import NpcMassMigrationDialog from '@/modules/Roleplay/Game/Component/Detail/NpcMassMigrationDialog.vue';
import NpcDetailSlider from '@/modules/Roleplay/Game/Component/Detail/NpcDetailSlider.vue';
import NpcTagColorsDialog from '@/modules/Roleplay/Game/Component/Detail/NpcTagColorsDialog.vue';
import { needsNpcMigration } from '@/modules/Roleplay/Game/Utils/npcRevision';
import { buildNpcRows } from '@/modules/Roleplay/Game/Utils/npcBatchRows';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import GameBestiaryPackDialog from '@/modules/Roleplay/Game/Component/GameBestiaryPackDialog.vue';

/** Динамический импорт: Game не может статически импортировать Component бестиария. */
const BestiaryPicker = defineAsyncComponent(() => import('@/modules/Roleplay/Bestiary/Component/BestiaryPicker.vue'));
const BestiaryPackVariationDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Bestiary/Component/BestiaryPackVariationDialog.vue'),
);
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';

const props = defineProps<{
  /** Активна ли вкладка: перезагрузка при активации (v-window не размонтирует вкладки). */
  active: boolean;
  gameId: number;
  canManage: boolean;
  isMember: boolean;
  members: GameMember[];
  spaceId: number | null;
  spaceCode: string | null;
  rulesRevision: number | null;
}>();

const { currentUser } = useCurrentUser();

const tagFilter = new GameNpcTagFilterService();
const npcs = ref<GameNpcListItem[]>([]);
const expandedBatches = ref<Set<number>>(new Set());
const rows = computed(() => buildNpcRows(npcs.value, expandedBatches.value));
const pickerOpen = ref(false);
const variationIds = ref<number[]>([]);
const packScope = ref<BestiaryScope | undefined>(undefined);
const packDialogOpen = ref(false);
const mismatchRevision = ref<number | null>(null);
const mismatchSpaceId = ref<number | null>(null);
const revisionDialogOpen = ref(false);
const mismatchPackId = ref<number | null>(null);
const mismatchSourceId = ref<number | null>(null);

async function loadPacks(): Promise<void> {
  try {
    const attachments = await getGameApi().getBestiaryPacks(props.gameId);
    const active = attachments.filter((item) => item.active && item.packActive);
    variationIds.value = active.map((item) => item.id);
    packScope.value = active[0]?.packScope;
  } catch {
    variationIds.value = [];
    packScope.value = undefined;
  }
}

async function onSpawnError(error: { code: string; message: string; details?: unknown }): Promise<void> {
  if (error.code !== 'BESTIARY_REVISION_MISMATCH') return;
  const attachments = await getGameApi().getBestiaryPacks(props.gameId);
  const first = attachments.find((item) => item.packActive);
  if (!first) return;
  mismatchPackId.value = first.packId;
  mismatchSourceId.value = first.id;
  const details = error.details as { gameSpaceId?: number; gameRevision?: number } | undefined;
  mismatchSpaceId.value = details?.gameSpaceId ?? props.spaceId ?? 3;
  mismatchRevision.value =
    details?.gameRevision ?? (props as unknown as { rulesRevision?: number | null }).rulesRevision ?? 1;
  revisionDialogOpen.value = true;
}

async function spawnFromBestiary(data: SpawnBestiaryData): Promise<SpawnBestiaryResult> {
  return getGameApi().spawnBestiary(props.gameId, data);
}

async function onCreaturesSpawned(): Promise<void> {
  pickerOpen.value = false;
  await load();
}
const facetTags = ref<GameNpcTag[]>([]);
/** Модель FilterBar — единственный источник фильтра списка. */
const filters = ref<Record<string, FilterValue>>({});
const filterFields = computed<FilterField[]>(() => [
  {
    key: 'tags',
    label: 'Теги',
    type: 'npc-tags',
    options: facetTags.value.map((tag) => ({ label: tag.label, value: tag.code, color: tag.color })),
  },
]);
const colorsDialogOpen = ref(false);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref<string | null>(null);
const actionError = ref<string | null>(null);
let loadSequence = 0;
let realtimeRequestSequence = 0;
let stopRealtimeSubscription: (() => void) | null = null;
let realtimeCursor = 0;
let realtimeApplyChain = Promise.resolve();

const adding = ref(false);
const newName = ref('');
const creating = ref(false);
const proposing = ref(false);
const proposalName = ref('');
const proposalDescription = ref('');

const cardOpen = ref(false);
const selectedNpc = ref<GameNpc | null>(null);

const npcSliderOpen = ref(false);
const sliderNpcId = ref<number | null>(null);

const visibilityOpen = ref(false);
const visibilityTarget = ref<GameNpc | null>(null);

const migrationOpen = ref(false);
const migrationTarget = ref<GameNpc | null>(null);
const massMigrationOpen = ref(false);

function toggleBatch(batchId: number): void {
  const next = new Set(expandedBatches.value);
  if (next.has(batchId)) next.delete(batchId);
  else next.add(batchId);
  expandedBatches.value = next;
}

function toggleTag(code: string): void {
  const selected = filters.value.tags;
  filters.value = {
    ...filters.value,
    tags: tagFilter.toggle(Array.isArray(selected) ? selected : [], code),
  };
  void load();
}

function onFilterChange(model: Record<string, FilterValue>): void {
  filters.value = model;
  if (props.active) void load();
}

async function onTagColorsSave(payload: { gameId: number; colors: { code: string; color: string }[] }): Promise<void> {
  await run(async () => {
    await getGameApi().setNpcTagColors(payload.gameId, payload.colors);
    colorsDialogOpen.value = false;
    await load();
    if (selectedNpc.value) selectedNpc.value = await getGameApi().getNpc(props.gameId, selectedNpc.value.id);
  });
}

function npcNeedsMigration(npc: GameNpc): boolean {
  return needsNpcMigration(npc, { rulesRevision: props.rulesRevision, spaceCode: props.spaceCode });
}

function npcListItemNeedsMigration(npc: GameNpcListItem): boolean {
  if (props.rulesRevision === null || props.spaceCode === null) return false;
  if (npc.rulesRevision == null || npc.spaceCode == null) return false;

  return npc.rulesRevision !== props.rulesRevision || npc.spaceCode !== props.spaceCode;
}

async function openMigration(npc: { id: number }): Promise<void> {
  await run(async () => {
    migrationTarget.value = await getGameApi().getNpc(props.gameId, npc.id);
  });
  cardOpen.value = false;
  migrationOpen.value = true;
}

function onCardMigrate(): void {
  if (selectedNpc.value) openMigration(selectedNpc.value);
}

function briefVisibility(): SheetVisibility {
  return [{ audience: 'all', sections: ['shortDescription'] }];
}

async function load(append = false): Promise<void> {
  const requestSequence = ++loadSequence;
  if (append) loadingMore.value = true;
  else loading.value = true;
  error.value = null;
  try {
    const result = await getGameApi().getNpcList(
      tagFilter.toListQuery(props.gameId, filters.value, append ? (nextCursor.value ?? undefined) : undefined),
    );
    if (requestSequence !== loadSequence) return;
    npcs.value = append ? [...npcs.value, ...result.items] : result.items;
    nextCursor.value = result.nextCursor;
    facetTags.value = tagFilter.facetLabels(result.facets);
    connectRealtime();
  } catch (e) {
    if (requestSequence === loadSequence) error.value = e instanceof Error ? e.message : 'Не удалось загрузить НПС';
  } finally {
    if (requestSequence === loadSequence) {
      loading.value = false;
      loadingMore.value = false;
    }
  }
}

async function refreshRealtimeNpc(npcId: number): Promise<boolean> {
  const requestSequence = ++realtimeRequestSequence;
  if (selectedNpc.value?.id === npcId) {
    const updated = await getGameApi().getNpc(props.gameId, npcId);
    if (requestSequence !== realtimeRequestSequence) return false;

    npcs.value = npcs.value.map((npc) =>
      npc.id === npcId ? { ...npc, name: updated.name, actualVersion: updated.actualVersion } : npc,
    );
    selectedNpc.value = updated;

    return true;
  }

  const projection = await getGameApi().getRuntimeEntity(props.gameId, `npc:${npcId}`, 'summary');
  if (requestSequence !== realtimeRequestSequence || !projection) return false;

  npcs.value = npcs.value.map((npc) =>
    npc.id === npcId ? { ...npc, name: projection.summary.name, actualVersion: npc.actualVersion } : npc,
  );

  return true;
}

function onRealtimeEvent(event: GameRealtimeEvent): void {
  if (event.gameId !== props.gameId || event.eventKind !== 'npc.changed' || !event.entityKey) return;
  const [kind, rawId] = event.entityKey.split(':');
  const npcId = Number(rawId);
  if (kind !== 'npc' || !Number.isInteger(npcId)) return;
  realtimeApplyChain = realtimeApplyChain
    .then(async () => {
      if (event.cursor <= realtimeCursor) return;
      const refreshed = await refreshRealtimeNpc(npcId);
      if (!refreshed) {
        realtimeCursor = 0;
        await load();

        return;
      }
      realtimeCursor = event.cursor;
    })
    .catch(async (reason: unknown) => {
      actionError.value = reason instanceof Error ? reason.message : 'Не удалось обновить НПС';
      realtimeCursor = 0;
      await load();
    });
}

function connectRealtime(): void {
  stopRealtimeSubscription?.();
  stopRealtimeSubscription = props.active
    ? getGameRealtimePort().subscribe(props.gameId, onRealtimeEvent, (realtimeError) => {
        error.value = realtimeError.message;
      })
    : null;
}

function loadMore(): void {
  if (nextCursor.value && !loadingMore.value) void load(true);
}

async function run(action: () => Promise<void>): Promise<void> {
  actionError.value = null;
  try {
    await action();
  } catch (e) {
    actionError.value = e instanceof Error ? e.message : 'Не удалось выполнить действие';
  }
}

function openAdd(): void {
  adding.value = true;
  newName.value = '';
}

async function create(): Promise<void> {
  const name = newName.value.trim();
  if (!name) return;
  creating.value = true;
  await run(async () => {
    await getGameApi().createNpc(props.gameId, {
      name,
      shortDescription: null,
      fullDescription: null,
      tags: [],
      visibility: briefVisibility(),
    });
    adding.value = false;
    await load();
  });
  creating.value = false;
}

function openPropose(): void {
  proposing.value = true;
  proposalName.value = '';
  proposalDescription.value = '';
}

async function propose(): Promise<void> {
  const name = proposalName.value.trim();
  if (!name) return;
  creating.value = true;
  await run(async () => {
    await getGameApi().proposeNpc(props.gameId, {
      name,
      shortDescription: proposalDescription.value.trim() || null,
      fullDescription: null,
      tags: [],
      visibility: briefVisibility(),
    });
    proposing.value = false;
    await load();
  });
  creating.value = false;
}

async function openCard(npc: GameNpcListItem): Promise<void> {
  await run(async () => {
    selectedNpc.value = await getGameApi().getNpc(props.gameId, npc.id);
    cardOpen.value = true;
  });
}

async function onNpcTranslated(): Promise<void> {
  await load();
  const id = selectedNpc.value?.id ?? migrationTarget.value?.id;
  if (id === undefined) return;
  const updated = await getGameApi().getNpc(props.gameId, id);
  selectedNpc.value = updated;
}

async function onMassTranslated(): Promise<void> {
  await load();
  const id = selectedNpc.value?.id;
  if (id === undefined) return;
  selectedNpc.value = await getGameApi().getNpc(props.gameId, id);
}

function openNpcSlider(npc: GameNpcListItem): void {
  sliderNpcId.value = npc.id;
  npcSliderOpen.value = true;
}

async function handleSave(npcId: number, data: NpcCardData): Promise<void> {
  await run(async () => {
    const target = selectedNpc.value?.id === npcId ? selectedNpc.value : await getGameApi().getNpc(props.gameId, npcId);
    const updated = await getGameApi().updateNpc(npcId, {
      ...data,
      gameId: props.gameId,
      version: target.version,
      expectedNpcActualVersion: target.actualVersion,
    });
    await load();
    if (selectedNpc.value?.id === npcId) {
      selectedNpc.value = updated;
    }
  });
}

async function handleDelete(npcId: number): Promise<void> {
  await run(async () => {
    await getGameApi().deleteNpc(npcId);
    cardOpen.value = false;
    await load();
  });
}

async function openVisibility(npc: GameNpcListItem): Promise<void> {
  await run(async () => {
    visibilityTarget.value = await getGameApi().getNpc(props.gameId, npc.id);
    visibilityOpen.value = true;
  });
}

async function saveVisibility(visibility: SheetVisibility): Promise<void> {
  const target = visibilityTarget.value;
  if (!target) return;
  await run(async () => {
    const current = await getGameApi().getNpc(props.gameId, target.id);
    const updated = await getGameApi().updateNpc(target.id, {
      gameId: props.gameId,
      name: target.name,
      shortDescription: target.shortDescription,
      fullDescription: target.fullDescription,
      tags: target.tags.map((tag) => tag.label),
      visibility,
      version: current.version,
      expectedNpcActualVersion: current.actualVersion,
    });
    visibilityOpen.value = false;
    await load();
    if (selectedNpc.value?.id === target.id) {
      selectedNpc.value = updated;
    }
  });
}

// Перезагрузка при активации вкладки (лист/видимость НПС меняются и на других экранах).
watch(
  () => props.active,
  (value) => {
    if (value) {
      void load();
      void loadPacks();
    } else {
      stopRealtimeSubscription?.();
      stopRealtimeSubscription = null;
    }
  },
  { immediate: true },
);

watch(
  () => props.gameId,
  () => {
    realtimeCursor = 0;
    realtimeApplyChain = Promise.resolve();
    stopRealtimeSubscription?.();
    stopRealtimeSubscription = null;
    if (props.active) void load();
  },
);

onUnmounted(() => {
  stopRealtimeSubscription?.();
  stopRealtimeSubscription = null;
});
</script>

<template>
  <Teleport to="#editor-actions" defer>
    <template v-if="active">
      <v-btn v-if="canManage" variant="tonal" size="small" prepend-icon="mdi-palette" @click="colorsDialogOpen = true">
        Цвета тегов
      </v-btn>
      <v-btn
        v-if="canManage && rulesRevision !== null && spaceCode !== null"
        variant="tonal"
        size="small"
        prepend-icon="mdi-arrow-right-bold"
        @click="massMigrationOpen = true"
      >
        Перевести всех
      </v-btn>
      <v-btn
        v-if="canManage && !adding"
        variant="tonal"
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        @click="openAdd"
      >
        Добавить НПС
      </v-btn>
      <v-btn
        v-if="canManage && !adding"
        variant="tonal"
        size="small"
        prepend-icon="mdi-account-group"
        @click="pickerOpen = true"
      >
        Из бестиария
      </v-btn>
      <v-btn
        v-if="canManage"
        variant="tonal"
        size="small"
        prepend-icon="mdi-puzzle-plus"
        @click="
          packDialogOpen = true;
          void loadPacks();
        "
      >
        Подключить пак
      </v-btn>
      <v-btn
        v-else-if="isMember && !proposing && !adding"
        variant="tonal"
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        @click="openPropose"
      >
        Предложить НПС
      </v-btn>
    </template>
  </Teleport>

  <div class="d-flex flex-column ga-4">
    <v-alert v-if="actionError" type="error" variant="tonal" density="compact">{{ actionError }}</v-alert>

    <v-card>
      <v-card-text class="pa-0">
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="ma-3">{{ error }}</v-alert>

        <div class="px-3 pt-3 pb-3">
          <FilterBar :fields="filterFields" :model-value="filters" @update:model-value="onFilterChange" />
        </div>

        <!-- inline-добавление (ведущий) -->
        <div v-if="adding" class="d-flex align-center ga-2 px-3 pb-3">
          <v-text-field v-model="newName" label="Имя НПС" density="compact" hide-details @keydown.enter="create" />
          <v-btn color="primary" variant="tonal" size="small" :loading="creating" @click="create">Сохранить</v-btn>
          <v-btn variant="text" size="small" @click="adding = false">Отмена</v-btn>
        </div>

        <!-- inline-предложение (игрок) -->
        <div v-else-if="proposing" class="d-flex flex-column ga-2 px-3 pb-3">
          <v-text-field v-model="proposalName" label="Имя НПС" density="compact" hide-details />
          <v-text-field v-model="proposalDescription" label="Краткое описание" density="compact" hide-details />
          <div class="d-flex align-center ga-2">
            <v-btn color="primary" variant="tonal" size="small" :loading="creating" @click="propose">
              Отправить на модерацию
            </v-btn>
            <v-btn variant="text" size="small" @click="proposing = false">Отмена</v-btn>
          </div>
        </div>

        <div v-if="loading" class="d-flex justify-center pa-4">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>

        <v-list v-else density="compact" lines="two">
          <template v-for="row in rows" :key="row.kind === 'batch' ? `batch-${row.batchId}` : `npc-${row.npc.id}`">
            <v-list-item v-if="row.kind === 'batch'" @click="toggleBatch(row.batchId)">
              <div class="d-flex align-center ga-2 py-1">
                <v-avatar color="secondary" size="28" variant="tonal" class="flex-shrink-0">
                  <v-icon size="small">mdi-account-group</v-icon>
                </v-avatar>
                <span class="text-body-2">{{ row.name }} ×{{ row.count }}</span>
                <v-spacer />
                <v-icon size="small">
                  {{ expandedBatches.has(row.batchId) ? 'mdi-chevron-up' : 'mdi-chevron-down' }}
                </v-icon>
              </div>
            </v-list-item>
            <v-list-item
              v-for="npc in row.kind === 'batch' ? row.items : [row.npc]"
              :key="npc.id"
              :class="row.kind === 'batch' ? 'pl-6' : ''"
              @click="openCard(npc)"
            >
              <div class="d-flex align-center ga-2 py-1">
                <v-avatar color="primary" size="28" variant="tonal" class="flex-shrink-0">
                  <v-icon size="small">mdi-account-question</v-icon>
                </v-avatar>
                <span class="text-body-2">{{ npc.name }}</span>
                <v-chip
                  v-if="canManage && npcListItemNeedsMigration(npc)"
                  color="warning"
                  variant="tonal"
                  size="x-small"
                >
                  Требует перехода
                </v-chip>
                <v-chip
                  v-for="tag in npc.tags"
                  :key="tag.code"
                  :color="tag.color"
                  size="x-small"
                  variant="tonal"
                  @click.stop="toggleTag(tag.code)"
                >
                  {{ tag.label }}
                </v-chip>
                <v-btn
                  v-if="canManage && npcListItemNeedsMigration(npc)"
                  size="x-small"
                  variant="tonal"
                  color="warning"
                  class="flex-shrink-0"
                  @click.stop="openMigration(npc)"
                >
                  Перевести
                </v-btn>
                <v-btn icon variant="text" size="x-small" title="Открыть лист НПС" @click.stop="openNpcSlider(npc)">
                  <v-icon>mdi-account-details</v-icon>
                </v-btn>
                <v-btn
                  v-if="canManage"
                  icon
                  variant="text"
                  size="x-small"
                  title="Видимость НПС"
                  @click.stop="openVisibility(npc)"
                >
                  <v-icon>mdi-eye-settings-outline</v-icon>
                </v-btn>
              </div>
            </v-list-item>
          </template>
        </v-list>
        <div v-if="nextCursor && !loading" class="d-flex justify-center pa-3">
          <v-btn variant="text" size="small" :loading="loadingMore" @click="loadMore">Загрузить ещё</v-btn>
        </div>

        <div v-if="!loading && npcs.length === 0" class="text-center text-medium-emphasis pa-6">НПС не найдены</div>
      </v-card-text>
    </v-card>
  </div>

  <NpcCard
    v-if="selectedNpc"
    v-model:open="cardOpen"
    :npc="selectedNpc"
    :is-gm="canManage"
    :user="currentUser"
    :members="members"
    :space-id="spaceId"
    :rules-revision="rulesRevision"
    :needs-migration="npcNeedsMigration(selectedNpc)"
    @save="handleSave"
    @delete="handleDelete"
    @migrate="onCardMigrate"
    @tag-click="toggleTag"
  />

  <NpcMigrationDialog
    v-if="spaceId !== null && spaceCode !== null && rulesRevision !== null"
    v-model:open="migrationOpen"
    :game-space-id="spaceId"
    :game-space-code="spaceCode"
    :game-rules-revision="rulesRevision"
    :npc="migrationTarget"
    @applied="onNpcTranslated"
  />

  <NpcMassMigrationDialog
    v-if="spaceCode !== null && rulesRevision !== null"
    v-model:open="massMigrationOpen"
    :game-id="gameId"
    :space-code="spaceCode"
    :rules-revision="rulesRevision"
    @finished="onMassTranslated"
  />

  <SheetVisibilityDialog
    v-model:open="visibilityOpen"
    :title="`Видимость НПС — ${visibilityTarget?.name ?? ''}`"
    :visibility="visibilityTarget?.visibility ?? null"
    :members="members"
    @save="saveVisibility"
  />

  <NpcDetailSlider v-model:open="npcSliderOpen" :game-id="props.gameId" :npc-id="sliderNpcId" />

  <NpcTagColorsDialog
    v-model:open="colorsDialogOpen"
    :game-id="props.gameId"
    :tags="facetTags"
    @save="onTagColorsSave"
  />

  <v-dialog v-model="pickerOpen" max-width="720">
    <BestiaryPicker
      v-if="pickerOpen"
      :game-id="props.gameId"
      :spawn-creature="spawnFromBestiary"
      :variation-ids="variationIds"
      :pack-scope="packScope"
      @close="pickerOpen = false"
      @spawn-error="onSpawnError"
      @spawned="onCreaturesSpawned"
    />
  </v-dialog>
  <GameBestiaryPackDialog
    :game-id="props.gameId"
    :open="packDialogOpen"
    @close="packDialogOpen = false"
    @attached="loadPacks"
  />
  <v-dialog v-model="revisionDialogOpen" max-width="520">
    <BestiaryPackVariationDialog
      v-if="revisionDialogOpen && mismatchPackId !== null && mismatchRevision !== null"
      :pack-id="mismatchPackId"
      :source-variation-id="mismatchSourceId"
      :space-id="mismatchSpaceId ?? props.spaceId ?? 3"
      :revision="mismatchRevision"
      @close="revisionDialogOpen = false"
      @created="
        revisionDialogOpen = false;
        loadPacks();
      "
    />
  </v-dialog>
</template>

<style scoped>
.npc-brief {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
