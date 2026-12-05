/** The parts of the mail that can be clicked to be edited, and the geometry of the editor that opens beside them. No browser in this file. */

/** In the order of the buttons that open them (the keyboard way to what the click does) */
export const SLOTS = ['band', 'brand', 'tagline', 'title', 'content', 'footer', 'copyright', 'card', 'page'] as const;
export type SlotKey = (typeof SLOTS)[number];

export type MailKind = 'team' | 'recap';

export function isSlot(value: string | null): value is SlotKey {
    return value !== null && (SLOTS as readonly string[]).includes(value);
}

/** What `slotOf` needs of an element: the two methods of a DOM element it calls */
export interface SlotElement {
    closest: (selector: string) => SlotElement | null;
    getAttribute: (name: string) => string | null;
}

/** The part of the mail that an element belongs to: the closest one that carries `data-slot` (a nested part wins over the one around it). */
export function slotOf(element: SlotElement | null): SlotKey | null {
    const found = element?.closest('[data-slot]') ?? null;
    const name = found?.getAttribute('data-slot') ?? null;

    return isSlot(name) ? name : null;
}

/** The key of the text that names a part */
export const slotLabelKey = (slot: SlotKey): string => `slot.${slot}`;

/**
 * The text that a part writes, by mail: the pieces of text are not the same in the two mails (the footer, the title). A part with no text
 * has colours, fonts or images to set instead.
 */
export function textOf(slot: SlotKey, mail: MailKind): 'tagline' | 'copyright' | 'team_footer' | 'recap_footer' | 'recap_intro' | null {
    switch (slot) {
        case 'tagline':
            return 'tagline';
        case 'copyright':
            return 'copyright';
        case 'footer':
            return mail === 'team' ? 'team_footer' : 'recap_footer';
        case 'title':
            return mail === 'recap' ? 'recap_intro' : null;
        default:
            return null;
    }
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

/** The width of an editor and the room it wants under a part, in pixels (the same as the stylesheet) */
export const EDITOR_WIDTH = 360;
export const EDITOR_ROOM = 280;
const GAP = 8;

/**
 * Where the editor of a part opens, in the positioned box that holds the frame: beside the part, kept inside the box, under it, or over
 * it when there is not enough room under it.
 *
 * @param rect      the part, in the document of the frame
 * @param frame     where the frame is in the box, and how tall it is
 * @param container the box that holds the frame and the editor
 */
export function placeEditor(rect: Rect, frame: { offsetLeft: number; offsetTop: number; height: number }, container: { width: number }): Placement {
    // a part that is most of the mail (the background, the card, the answers) has no room under it or over it: its editor opens inside it,
    // at its top, at the side that is free of the text
    if (rect.height > frame.height / 2) {
        return {
            left: Math.max(0, Math.min(frame.offsetLeft + rect.left + rect.width - EDITOR_WIDTH - GAP, container.width - EDITOR_WIDTH - GAP)),
            top: frame.offsetTop + rect.top + GAP,
            above: false,
        };
    }
    const left = Math.max(0, Math.min(frame.offsetLeft + rect.left, container.width - EDITOR_WIDTH - GAP));
    const roomUnder = frame.height - (rect.top + rect.height);
    const above = roomUnder < EDITOR_ROOM && rect.top > EDITOR_ROOM / 2;

    return { left, top: frame.offsetTop + (above ? rect.top - GAP : rect.top + rect.height + GAP), above };
}

/** The part under a point of the frame, from the one that has the smallest area: used to pick the part when the point is on several */
export function smallestAt(rects: ReadonlyMap<SlotKey, Rect>, x: number, y: number): SlotKey | null {
    let best: SlotKey | null = null;
    let area = Number.POSITIVE_INFINITY;
    for (const [slot, rect] of rects) {
        const inside = x >= rect.left && x <= rect.left + rect.width && y >= rect.top && y <= rect.top + rect.height;
        // a part inside another has the same rectangle when it fills it: the one that comes later in the mail is the inner one
        if (inside && rect.width * rect.height <= area) {
            best = slot;
            area = rect.width * rect.height;
        }
    }

    return best;
}
