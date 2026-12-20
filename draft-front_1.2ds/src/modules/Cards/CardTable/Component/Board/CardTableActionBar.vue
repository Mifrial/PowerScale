<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';

const TOPBAR_TARGET_ID = 'card-table-topbar-actions';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    currentUserId: number | null;
    readonly?: boolean;
    busy?: boolean;
    stackAvailable?: boolean;
    stackCount?: number;
    stackOpen?: boolean;
  }>(),
  { readonly: false, busy: false, stackAvailable: false, stackCount: 0, stackOpen: false },
);

const emit = defineEmits<{
  saveRound: [round: number];
  createToken: [];
  untapMine: [];
  resetHand: [];
  showHand: [];
  openOffers: [];
  toggleStack: [];
  updated: [detail: CardTableDetail];
}>();

function resolveTopbarTarget(): string | null {
  if (typeof document === 'undefined' || !document.getElementById(TOPBAR_TARGET_ID)) return null;

  return `#${TOPBAR_TARGET_ID}`;
}

const topbarTarget = ref<string | null>(resolveTopbarTarget());
const roundInput = ref(props.detail.table.round);
const canEditRound = computed(
  () => !props.readonly && cardTableViewService.canSetRound(props.detail, props.currentUserId),
);
const canEditTableCounter = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'table', props.detail.table.id, props.currentUserId),
);
const showTableCounters = computed(() => props.detail.table.counters.length > 0 || canEditTableCounter.value);
const hasRoundMenu = computed(() => canEditRound.value || showTableCounters.value);
const roundLabel = computed(() => cardTablePresentationService.getRoundLabel(props.detail.table.round));
const tokenTargets = computed(() => cardTableBoardService.getTokenTargetZones(props.detail, props.currentUserId));
const canCreateToken = computed(
  () =>
    !props.readonly &&
    tokenTargets.value.length > 0 &&
    cardTableViewService.canUseSeatedTools(props.detail, props.currentUserId),
);
const canUntapMine = computed(
  () => !props.readonly && cardTableViewService.canUntapMine(props.detail, props.currentUserId),
);
const ownHand = computed(
  () => cardTableViewService.getOwnZonesByKind(props.detail, props.currentUserId, 'hand')[0] ?? null,
);
const ownGraveyards = computed(() =>
  cardTableViewService.getOwnZonesByKind(props.detail, props.currentUserId, 'graveyard'),
);
const canResetHand = computed(
  () =>
    !props.readonly &&
    ownHand.value !== null &&
    ownGraveyards.value.some((zone) =>
      ownHand.value ? cardTableViewService.canResetHand(props.detail, ownHand.value, zone, props.currentUserId) : false,
    ),
);
const canShowHand = computed(
  () => !props.readonly && cardTableViewService.canShowHand(props.detail, props.currentUserId),
);
const offersCount = computed(
  () =>
    cardTableViewService.getClaimableOffers(props.detail, props.currentUserId).length +
    cardTableViewService.getOwnedOffers(props.detail, props.currentUserId).length,
);
const hasTools = computed(() => canCreateToken.value || canUntapMine.value || canResetHand.value || canShowHand.value);
const helpNotes = computed(() => cardTablePresentationService.getHelpNotes());
const rulesHref = computed(() => cardTablePresentationService.getRulesHref(props.detail.table.ruleset));

watch(
  () => props.detail.table.round,
  (round) => {
    roundInput.value = round;
  },
);

onMounted(() => {
  if (topbarTarget.value === null) topbarTarget.value = resolveTopbarTarget();
});

function saveRound(): void {
  emit('saveRound', Number(roundInput.value));
}
</script>

<template>
  <Teleport :to="topbarTarget ?? 'body'" :disabled="topbarTarget === null">
    <div class="action-bar">
      <v-menu v-if="hasRoundMenu" :close-on-content-click="false" location="bottom start">
        <template #activator="{ props: activatorProps }">
          <span v-bind="activatorProps" class="action-bar__anchor">
            <span class="action-bar__chip">
              <i class="mdi mdi-counter" aria-hidden="true" />
              {{ roundLabel }}
              <i class="mdi mdi-chevron-down" aria-hidden="true" />
            </span>
          </span>
        </template>
        <v-card class="action-bar__popover" min-width="320">
          <v-card-text class="d-flex flex-column ga-2">
            <div v-if="canEditRound" class="d-flex align-center ga-2">
              <v-text-field v-model.number="roundInput" type="number" label="Раунд" density="compact" hide-details />
              <v-btn size="small" variant="tonal" :disabled="props.busy" @click="saveRound">Сохранить раунд</v-btn>
            </div>
            <CardTableCounterEditor
              v-if="showTableCounters"
              :detail="props.detail"
              target-type="table"
              :target-id="props.detail.table.id"
              :counters="props.detail.table.counters"
              :current-user-id="props.currentUserId"
              @updated="emit('updated', $event)"
            />
          </v-card-text>
        </v-card>
      </v-menu>
      <span v-else class="action-bar__chip">
        <i class="mdi mdi-counter" aria-hidden="true" />
        {{ roundLabel }}
      </span>

      <v-btn
        v-if="props.stackAvailable"
        size="small"
        :variant="props.stackOpen ? 'flat' : 'tonal'"
        prepend-icon="mdi-layers-outline"
        title="Стек стола"
        @click="emit('toggleStack')"
      >
        Стек
        <span class="action-bar__badge">{{ props.stackCount }}</span>
      </v-btn>

      <v-btn
        v-if="offersCount > 0"
        size="small"
        variant="tonal"
        prepend-icon="mdi-eye-outline"
        title="Показанные карты и заявки"
        @click="emit('openOffers')"
      >
        Показ
        <span class="action-bar__badge">{{ offersCount }}</span>
      </v-btn>

      <v-menu v-if="hasTools" location="bottom start">
        <template #activator="{ props: activatorProps }">
          <span v-bind="activatorProps" class="action-bar__anchor">
            <v-btn size="small" variant="tonal" prepend-icon="mdi-tools" append-icon="mdi-chevron-down">
              Инструменты
            </v-btn>
          </span>
        </template>
        <v-list density="compact" class="action-bar__menu">
          <v-list-item
            v-if="canCreateToken"
            prepend-icon="mdi-plus-box-outline"
            title="Создать фишку"
            @click="emit('createToken')"
          />
          <v-list-item
            v-if="canUntapMine"
            prepend-icon="mdi-restore"
            title="Развернуть мои"
            @click="emit('untapMine')"
          />
          <v-list-item
            v-if="canResetHand"
            prepend-icon="mdi-hand-back-left-outline"
            title="Сбросить руку"
            @click="emit('resetHand')"
          />
          <v-list-item
            v-if="canShowHand"
            prepend-icon="mdi-eye-outline"
            title="Показать руку…"
            @click="emit('showHand')"
          />
        </v-list>
      </v-menu>

      <v-menu location="bottom end">
        <template #activator="{ props: activatorProps }">
          <span v-bind="activatorProps" class="action-bar__anchor">
            <v-btn icon="mdi-help-circle-outline" size="small" variant="text" title="Справка" aria-label="Справка" />
          </span>
        </template>
        <v-card class="action-bar__popover action-bar__help" max-width="380">
          <v-card-title>{{ cardTablePresentationService.getHelpTitle() }}</v-card-title>
          <v-card-text>
            <ul class="action-bar__notes">
              <li v-for="note in helpNotes" :key="note">{{ note }}</li>
            </ul>
            <router-link :to="rulesHref" class="action-bar__rules">Правила системы</router-link>
          </v-card-text>
        </v-card>
      </v-menu>
    </div>
  </Teleport>
</template>

<style scoped>
.action-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.action-bar__anchor {
  display: inline-flex;
}

.action-bar__chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border: 1px solid rgba(255, 255, 255, 0.16);
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.25);
  color: #e7ece8;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.action-bar__badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  min-height: 18px;
  margin-left: 4px;
  padding: 0 5px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.16);
  font-size: 11px;
  font-weight: 700;
}

.action-bar__popover {
  --v-theme-surface: 39, 48, 44;
  --v-theme-on-surface: 231, 236, 232;
  color: #e7ece8;
}

.action-bar__notes {
  margin: 0 0 8px;
  padding-left: 18px;
  font-size: 13px;
}

.action-bar__notes li + li {
  margin-top: 4px;
}

.action-bar__rules {
  color: #8fd3b6;
  font-size: 13px;
  font-weight: 600;
}

.action-bar__menu {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: #1d2522;
  color: #e7ece8;
}
</style>
