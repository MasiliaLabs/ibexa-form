import React, { useState } from 'react';

import { t } from '../i18n/messages';
import { useFrameMeasure } from '../hooks/useFrameMeasure';
import { smallestAt } from '../lib/slots';
import type { SlotKey } from '../lib/keys';
import type { Device, Measure } from '../types/preview';
import { Outline } from './Outline';

interface MailFrameProps {
    html: string;
    device: Device;
    /** The part whose editor is open: it keeps its outline */
    active: SlotKey | null;
    /** A part of the mail was clicked */
    onSlot: (slot: SlotKey) => void;
    /** Somewhere that is not a part was clicked */
    onBlank: () => void;
    onMeasure: (measure: Measure) => void;
}

/**
 * The mail in a frame that the page can read but the mail cannot act in: `allow-same-origin` without `allow-scripts` lets this page measure
 * the parts of the mail (`data-slot`) and gives the mail no way to run anything. The clicks are not taken inside the frame (a listener of the
 * page in a frame without scripts may be ignored): a transparent layer over the frame takes them, and the part under the pointer is found
 * among the rectangles measured after each drawing and each change of size. The frame is as tall as the mail: it never scrolls inside.
 */
export function MailFrame({ html, device, active, onSlot, onBlank, onMeasure }: MailFrameProps): React.ReactElement {
    const { frameRef, boxRef, height, rects, onLoad } = useFrameMeasure(device, onMeasure);
    const [hover, setHover] = useState<SlotKey | null>(null);

    const at = (event: React.MouseEvent<HTMLDivElement>): SlotKey | null => {
        const bounds = event.currentTarget.getBoundingClientRect();

        return smallestAt(rects, event.clientX - bounds.left, event.clientY - bounds.top);
    };

    const hovered = hover !== null && hover !== active ? rects.get(hover) : undefined;
    const opened = active !== null ? rects.get(active) : undefined;

    return (
        <div ref={boxRef} className={`masilia-form-mails__framebox masilia-form-mails__framebox--${device}`} style={{ height }}>
            <iframe ref={frameRef} className="masilia-form-mails__frame" style={{ height }} title={t('preview.frame')} tabIndex={-1} sandbox="allow-same-origin" srcDoc={html} onLoad={onLoad} />
            {/* the clicks, over the frame: what is under the pointer is looked up in the rectangles of the parts */}
            <div
                className={`masilia-form-mails__layer${hover !== null ? ' masilia-form-mails__layer--over' : ''}`}
                role="presentation"
                onMouseMove={(event) => setHover(at(event))}
                onMouseLeave={() => setHover(null)}
                onClick={(event) => {
                    const slot = at(event);
                    if (slot === null) {
                        onBlank();
                    } else {
                        onSlot(slot);
                    }
                }}
            />
            {opened !== undefined && active !== null ? <Outline slot={active} rect={opened} state="active" /> : null}
            {hovered !== undefined && hover !== null ? <Outline slot={hover} rect={hovered} state="hover" /> : null}
        </div>
    );
}
