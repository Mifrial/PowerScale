<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useNotificationStore } from '@/modules/Messages/Notifications/Store/notifications';
import ThemePageMenu from '@/modules/Core/UI/Component/Theme/ThemePageMenu.vue';
import AppBreadcrumbs from '@/shell/AppBreadcrumbs.vue';

defineEmits<{ 'toggle-sidebar': []; 'toggle-notifications': [] }>();

const route = useRoute();
const notificationStore = useNotificationStore();

const unreadCount = computed(() => notificationStore.unreadCount);
const pageKey = computed(() => (typeof route.name === 'string' ? route.name : undefined));
</script>

<template>
  <v-app-bar flat height="50" class="border-b">
    <v-app-bar-nav-icon @click="$emit('toggle-sidebar')" />

    <AppBreadcrumbs />

    <div id="editor-status" class="d-flex align-center ga-2 ml-2"></div>

    <div id="editor-mode" class="topbar-mode"></div>

    <v-spacer />

    <div id="editor-actions" class="d-flex align-center ga-2 mr-2"></div>

    <ThemePageMenu :page-key="pageKey" />

    <v-btn icon variant="text" aria-label="Уведомления" @click="$emit('toggle-notifications')">
      <v-badge :model-value="unreadCount > 0" :content="unreadCount" color="error" size="small">
        <v-icon>mdi-bell-outline</v-icon>
      </v-badge>
    </v-btn>
  </v-app-bar>
</template>

<style scoped>
.topbar-mode {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  pointer-events: none;
}

.topbar-mode > * {
  pointer-events: auto;
}
</style>
