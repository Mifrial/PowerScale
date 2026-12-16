import { mergeAttributes } from '@tiptap/core';
import Link, { type LinkOptions } from '@tiptap/extension-link';
import { descriptionHrefPolicyService } from '@/modules/Core/UI/Service/Instance/descriptionHrefPolicyService';

/** Безопасная ссылка обычного rich-text: только href, проверенный общей политикой URL. */
export const safeLinkExtension = Link.extend({
  name: 'safeLink',

  addOptions() {
    const parent = this.parent?.() as LinkOptions;

    return {
      ...parent,
      openOnClick: false,
      autolink: false,
      linkOnPaste: false,
      HTMLAttributes: {},
      isAllowedUri: (url: string) => descriptionHrefPolicyService.isSafeHref(url),
    };
  },

  addAttributes() {
    return {
      href: {
        default: null,
        parseHTML: (element: HTMLElement) => {
          const href = element.getAttribute('href') ?? '';

          return descriptionHrefPolicyService.isSafeHref(href) ? href.trim() : null;
        },
        renderHTML: (attributes: Record<string, unknown>) => {
          const href = typeof attributes.href === 'string' ? attributes.href : '';

          return descriptionHrefPolicyService.isSafeHref(href) ? { href } : {};
        },
      },
    };
  },

  parseHTML() {
    return [
      {
        tag: 'a[href]:not([data-rule-code])',
        getAttrs: (dom: HTMLElement) => {
          const href = dom.getAttribute('href') ?? '';

          return descriptionHrefPolicyService.isSafeHref(href) ? null : false;
        },
      },
    ];
  },

  renderHTML({ HTMLAttributes }) {
    const href = typeof HTMLAttributes.href === 'string' ? HTMLAttributes.href : '';
    const safeAttributes = descriptionHrefPolicyService.isSafeHref(href) ? { href } : {};

    return ['a', mergeAttributes(this.options.HTMLAttributes, safeAttributes), 0];
  },
});
