import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';

import { slotOf } from '../lib/slots';
import type { SlotKey } from '../lib/keys';
import type { Device, Measure, Rect } from '../types/preview';

export interface FrameMeasure {
    frameRef: RefObject<HTMLIFrameElement | null>;
    boxRef: RefObject<HTMLDivElement | null>;
    /** The height of the mail: the frame is as tall, it never scrolls inside */
    height: number;
    /** Where each part is, in the document of the frame */
    rects: ReadonlyMap<SlotKey, Rect>;
    /** To call when the mail was drawn again in the frame */
    onLoad: () => void;
}

/**
 * What the page knows of the mail drawn in its frame: where each part (`data-slot`) is, and how tall the mail is. It measures when the mail
 * is drawn, when its size changes (an image that arrives, a narrower frame) and when the width of the preview changes, and tells the page.
 */
export function useFrameMeasure(device: Device, onMeasure: (measure: Measure) => void): FrameMeasure {
    const frame = useRef<HTMLIFrameElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const observer = useRef<ResizeObserver | null>(null);
    const [height, setHeight] = useState(760);
    const [rects, setRects] = useState<ReadonlyMap<SlotKey, Rect>>(new Map());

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
    const onLoad = (): void => {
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

    return { frameRef: frame, boxRef: box, height, rects, onLoad };
}
