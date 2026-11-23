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
  /** Плеск у оснований в воде: поверх декора, иначе край спрайта режет воду. */
  | 'waterSplash'
  | 'roofs'
  | 'overlay'
  | 'fog'
  | 'route'
  | 'selection'
  | 'gizmos';
