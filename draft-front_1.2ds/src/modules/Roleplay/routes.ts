import type { RouteRecordRaw } from 'vue-router';
import { routes as characterRoutes } from '@/modules/Roleplay/Character/routes';
import { routes as gameRoutes } from '@/modules/Roleplay/Game/routes';
import { routes as mapRoutes } from '@/modules/Roleplay/Map/routes';
import { routes as sceneRoutes } from '@/modules/Roleplay/Scene/routes';
import { routes as loreRoutes } from '@/modules/Roleplay/Lore/routes';
import { routes as bestiaryRoutes } from '@/modules/Roleplay/Bestiary/routes';
import { createRuleSpaceRoutes } from '@/modules/Roleplay/RuleSpace/routes';
import { adminChildren as keywordAdminChildren } from '@/modules/Roleplay/Keyword/routes';
import { adminChildren as mechanicAdminChildren } from '@/modules/Roleplay/Mechanic/routes';
import { adminChildren as standeeAdminChildren } from '@/modules/Roleplay/Standee/routes';
import { ruleCtxChildren } from '@/modules/Roleplay/Rule/routes';

export const roleplayRoutes: RouteRecordRaw[] = [
  ...characterRoutes,
  ...gameRoutes,
  ...mapRoutes,
  ...sceneRoutes,
  ...loreRoutes,
  ...bestiaryRoutes,
  ...createRuleSpaceRoutes(ruleCtxChildren),
];

export const roleplayAdminChildren: RouteRecordRaw[] = [
  ...keywordAdminChildren,
  ...mechanicAdminChildren,
  ...standeeAdminChildren,
];
