import type { Translate } from '@masilia-admin-kit/i18n';

import type { KindInfo } from './catalog';

/** What every part of the builder needs: the texts, the kinds of question, and the configuration of the page picker. */
export interface BuilderContextValue {
    t: Translate;
    catalog: KindInfo[];
    udw: Record<string, unknown>;
}
