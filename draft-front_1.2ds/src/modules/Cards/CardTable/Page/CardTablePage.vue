<script setup lang="ts">
import { computed, provide } from 'vue';
import { useRouter } from 'vue-router';
import CardTableShell from '@/modules/Cards/CardTable/Component/Shell/CardTableShell.vue';
import { useCardTablePage } from '@/modules/Cards/CardTable/Composables/useCardTablePage';
import { CARD_TABLE_REFRESH_KEY } from '@/modules/Cards/CardTable/Constant/CardTableRefreshKey';

const props = defineProps<{ tableId: number | string }>();
const router = useRouter();
const page = useCardTablePage(() => Number(props.tableId));
const detail = computed(() => page.detail.value);
provide(CARD_TABLE_REFRESH_KEY, page.requestDetailRefresh);

function backToList(): void {
  void router.push({ name: 'CardTables' });
}
</script>

<template>
  <div class="card-table-page">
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
      :sync-health="page.syncHealth.value"
      @updated="page.setDetail"
      @refresh="page.load"
      @retry-sync="page.retrySync"
      @reconnect-sync="page.resetSync"
      @back="backToList"
    />
  </div>
</template>

<style scoped>
.card-table-page {
  min-height: 100vh;
  background: rgb(var(--v-theme-background));
}
</style>
