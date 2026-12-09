/** Слой рендерера локации, снизу вверх. */
export type SceneLayerName =
  | 'backdrop'
  | 'grid'
  | 'terrain'
  /** Толща воды: под затопленной частью декора, но над дном. */
  | 'waterBody'
  /** Затопленная часть декора: под плёнкой и бликами, над толщей. */
  | 'underwater'
  | 'waterPlane'
  | 'islands'
  | 'supports'
  | 'obstacles'
  | 'openings'
  | 'ground'
  /** Проходимые крыши: настил над домом, сортируется с акторами. */
  | 'deckRoofs'
  | 'decor'
  | 'roofs'
  | 'overlay'
  | 'fog'
  /** Одноразовые эффекты боя: вспышки и удары поверх мира и тумана. */
  | 'fx'
  | 'route'
  | 'waypoints'
  /** Сектор бесплатного доворота у выбранной цели. */
  | 'facing'
  | 'selection'
  | 'gizmos';
