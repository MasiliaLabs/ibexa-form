import type { SlotKey } from '../lib/keys';

/** The geometry and the choices of the preview of a mail: no browser, no React. */

export type MailKind = 'team' | 'recap';
export type Device = 'desktop' | 'mobile';

/** What `slotOf` needs of an element: the two methods of a DOM element it calls */
export interface SlotElement {
    closest: (selector: string) => SlotElement | null;
    getAttribute: (name: string) => string | null;
}

export interface Rect {
    left: number;
    top: number;
    width: number;
    height: number;
}

export interface Placement {
    left: number;
    top: number;
    /** The editor opens over the part (its bottom is at `top`) instead of under it */
    above: boolean;
}

/** What the page knows of the frame after it drew the mail: where each part is, where the frame is in its box, and how wide the box is. */
export interface Measure {
    rects: ReadonlyMap<SlotKey, Rect>;
    frame: { offsetLeft: number; offsetTop: number; height: number };
    containerWidth: number;
}
