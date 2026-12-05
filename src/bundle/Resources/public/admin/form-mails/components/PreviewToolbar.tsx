import React from 'react';

import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { languageLabel } from '@masilia-admin-kit/language';
import { SegmentedField } from '@masilia-admin-kit/Segmented';
import { t } from '../i18n/messages';
import type { Device, MailKind } from '../types/preview';
import type { MailLanguage } from '../types/site';

interface PreviewToolbarProps {
    mail: MailKind;
    onMail: (mail: MailKind) => void;
    languages: MailLanguage[];
    /** The code of the language of the page (`fr`) */
    language: string;
    onLanguage: (code: string) => void;
    device: Device;
    onDevice: (device: Device) => void;
}

/** What is chosen above the mail: the language first, then which mail (to the team, or the recap) and at which width. */
export function PreviewToolbar({ mail, onMail, languages, language, onLanguage, device, onDevice }: PreviewToolbarProps): React.ReactElement {
    return (
        <div className="masilia-form-mails__toolbar">
            <DropdownField
                label={t('preview.language')}
                hideLabel
                value={language}
                options={languages.map((one) => ({ value: one.code, label: languageLabel(one.code) }))}
                onChange={onLanguage}
            />
            <SegmentedField<MailKind>
                label={t('preview.mail')}
                hideLabel
                value={mail}
                options={[{ value: 'team', label: t('preview.team') }, { value: 'recap', label: t('preview.recap') }]}
                onChange={onMail}
            />
            <SegmentedField<Device>
                label={t('preview.device')}
                hideLabel
                value={device}
                options={[{ value: 'desktop', label: t('preview.desktop') }, { value: 'mobile', label: t('preview.mobile') }]}
                onChange={onDevice}
            />
        </div>
    );
}
