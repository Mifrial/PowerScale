export interface CardDeck {
  id: number;
  ownerId: number;
  ruleset: string;
  mode: string;
  name: string;
  active: boolean;
  createdAt: number;
  updatedAt: number;
}
