<script setup lang="ts">
import type { MenuTreeNode } from '@/modules/Core/UI/Dto/Navigation/MenuTreeNode';
import MenuTreeNodeView from '@/modules/Core/UI/Component/Navigation/MenuTreeNode.vue';

defineProps<{
  nodes: MenuTreeNode[];
}>();
</script>

<template>
  <v-list nav :prepend-gap="12" :indent="10">
    <MenuTreeNodeView v-for="node in nodes" :key="node.id" :node="node" />
  </v-list>
</template>

<style scoped>
/* Раскрытая группа — единый задник: заголовок выделен, дети идут от него без разрыва. */
:deep(.v-list-group--open) {
  background: rgba(var(--v-theme-primary), 0.05);
  border-radius: 8px;
  padding-bottom: 2px;
}
:deep(.v-list-group--open > .v-list-group__header) {
  background: rgba(var(--v-theme-primary), 0.09);
  border-radius: 8px 8px 0 0;
}
:deep(.v-list-group--open > .v-list-group__header .v-list-item__title) {
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}
:deep(.v-list-group--open > .v-list-group__items > .v-list-item) {
  margin-top: 0;
}
</style>
