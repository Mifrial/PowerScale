import type { TreeNode } from '@/modules/Core/UI/Dto/Tree/TreeNode';

/** Параметры слота строки дерева: узел и признак наличия детей. */
export interface TreeNodeSlotProps {
  node: TreeNode;
  hasChildren: boolean;
}
