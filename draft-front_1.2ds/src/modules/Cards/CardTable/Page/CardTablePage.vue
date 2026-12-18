<script setup lang="ts">
import { computed, provide } from 'vue';
import { useRouter } from 'vue-router';
import CardTableShell from '@/modules/Cards/CardTable/Component/Shell/CardTableShell.vue';
import { useCardTablePage } from '@/modules/Cards/CardTable/Composables/useCardTablePage';
import { CARD_TABLE_REFRESH_KEY } from '@/modules/Cards/CardTable/Constant/CardTableRefreshKey';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';

const props = defineProps<{ tableId: number | string }>();
const router = useRouter();
const page = useCardTablePage(() => Number(props.tableId));
const detail = computed(() => page.detail.value);
const isPlayMode = computed(() => detail.value !== null && detail.value.table.status !== 'preparing');
provide(CARD_TABLE_REFRESH_KEY, page.requestDetailRefresh);
provide(CARD_TABLE_SWITCHING_KEY, page.switching);

function backToList(): void {
  void router.push({ name: 'CardTables' });
}
</script>

<template>
  <div class="card-table-page" :class="{ 'card-table-page--play': isPlayMode }">
    <v-progress-linear v-if="page.loading.value && !detail" indeterminate />
    <v-alert v-if="page.error.value && !detail" type="error" class="ma-4">
      {{ page.error.value }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="backToList">К списку</v-btn>
        <v-btn size="small" variant="tonal" class="ml-2" @click="page.load">Повторить</v-btn>
      </template>
    </v-alert>
    <v-alert v-if="page.error.value && detail" type="error" class="ma-3">
      {{ page.error.value }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="page.requestDetailRefresh()">Повторить</v-btn>
      </template>
    </v-alert>
    <CardTableShell
      v-if="detail"
      :detail="detail"
      :active-seat-id="page.activeSeatId.value"
      :switching="page.switching.value"
      :sync-health="page.syncHealth.value"
      @updated="page.setDetail"
      @refresh="page.load"
      @retry-sync="page.retrySync"
      @reconnect-sync="page.resetSync"
      @select-seat="page.setActiveSeat"
      @back="backToList"
    />
  </div>
</template>

<style scoped>
.card-table-page {
  min-height: 100vh;
  background: rgb(var(--v-theme-background));
}

.card-table-page--play {
  display: flex;
  flex-direction: column;
  height: 100vh;
  height: 100dvh;
  min-height: 0;
  overflow: hidden;
  background: #141a17;
}
</style>
