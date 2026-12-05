import React, { useEffect, useRef, useState } from 'react';

import { t } from './messages';
import { slotLabelKey, slotOf, smallestAt } from './slots';
import type { Rect, SlotKey } from './slots';

export type Device = 'desktop' | 'mobile';

/** What the page knows of the frame after it drew the mail: where each part is, where the frame is in its box, and how wide the box is. */
export interface Measure {
    rects: ReadonlyMap<SlotKey, Rect>;
    frame: { offsetLeft: number; offsetTop: number; height: number };
    containerWidth: number;
}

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

/** The part drawn as an outline: where it is in the frame, and its name */
function Outline({ slot, rect, state }: { slot: SlotKey; rect: Rect; state: 'hover' | 'active' }): React.ReactElement {
    return (
        <div className={`masilia-form-mails__outline masilia-form-mails__outline--${state}`} style={{ left: rect.left, top: rect.top, width: rect.width, height: rect.height }} aria-hidden="true">
            <span className="masilia-form-mails__outline-name">{t(slotLabelKey(slot))}</span>
        </div>
    );
}

/**
 * The mail in a frame that the page can read but the mail cannot act in: `allow-same-origin` without `allow-scripts` lets this page measure
 * the parts of the mail (`data-slot`) and gives the mail no way to run anything. The clicks are not taken inside the frame (a listener of the
 * page in a frame without scripts may be ignored): a transparent layer over the frame takes them, and the part under the pointer is found
 * among the rectangles measured after each drawing and each change of size. The frame is as tall as the mail: it never scrolls inside.
 */
export function MailFrame({ html, device, active, onSlot, onBlank, onMeasure }: MailFrameProps): React.ReactElement {
    const frame = useRef<HTMLIFrameElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const observer = useRef<ResizeObserver | null>(null);
    const [height, setHeight] = useState(760);
    const [rects, setRects] = useState<ReadonlyMap<SlotKey, Rect>>(new Map());
    const [hover, setHover] = useState<SlotKey | null>(null);

    const measure = (): void => {
        const element = frame.current;
        const document = element?.contentDocument ?? null;
        if (element === null || document === null) {
            return;
        }
        const found = new Map<SlotKey, Rect>();
        for (const node of Array.from(document.querySelectorAll('[data-slot]'))) {
            const slot = slotOf(node);
            if (slot !== null && !found.has(slot)) {
                const rect = node.getBoundingClientRect();
                found.set(slot, { left: rect.left, top: rect.top, width: rect.width, height: rect.height });
            }
        }
        // the height of the mail itself: the root element is never shorter than the window of the frame, so it could not get smaller
        const next = Math.max(Math.ceil(document.body.getBoundingClientRect().height), 200);
        // where the frame is in the box that holds the editor (the stage, the positioned parent of the box of the frame), not in its own box
        const framebox = box.current;
        const stage = framebox?.offsetParent ?? null;
        setHeight(next);
        setRects(found);
        onMeasure({
            rects: found,
            frame: { offsetLeft: (framebox?.offsetLeft ?? 0) + element.offsetLeft, offsetTop: (framebox?.offsetTop ?? 0) + element.offsetTop, height: next },
            containerWidth: stage?.clientWidth ?? framebox?.offsetWidth ?? element.offsetWidth,
        });
    };

    // the mail is drawn again: measure it, and measure it again when its size changes (an image that arrives, a narrower frame)
    const loaded = (): void => {
        measure();
        observer.current?.disconnect();
        // the body, whose height follows the mail (the root follows the frame, which this sets)
        const root = frame.current?.contentDocument?.body ?? null;
        if (root !== null && typeof ResizeObserver !== 'undefined') {
            observer.current = new ResizeObserver(() => measure());
            observer.current.observe(root);
        }
    };

    useEffect(() => () => observer.current?.disconnect(), []);
    // a change of width draws the mail again at the new width
    useEffect(() => {
        const timer = window.setTimeout(measure, 50);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [device]);

    const at = (event: React.MouseEvent<HTMLDivElement>): SlotKey | null => {
        const bounds = event.currentTarget.getBoundingClientRect();

        return smallestAt(rects, event.clientX - bounds.left, event.clientY - bounds.top);
    };

    const hovered = hover !== null && hover !== active ? rects.get(hover) : undefined;
    const opened = active !== null ? rects.get(active) : undefined;

    return (
        <div ref={box} className={`masilia-form-mails__framebox masilia-form-mails__framebox--${device}`} style={{ height }}>
            <iframe ref={frame} className="masilia-form-mails__frame" style={{ height }} title={t('preview.frame')} tabIndex={-1} sandbox="allow-same-origin" srcDoc={html} onLoad={loaded} />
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
