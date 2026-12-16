import { cardHtmlService } from '@/modules/Cards/CardSet/Service/Instance/cardHtmlService';
import { CardDefinitionFormService } from '@/modules/Cards/CardSet/Service/CardDefinitionFormService';

export const cardDefinitionFormService = new CardDefinitionFormService(cardHtmlService);
