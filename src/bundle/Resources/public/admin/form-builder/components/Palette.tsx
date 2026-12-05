import React from 'react';
import { useDraggable } from '@dnd-kit/core';
import { CSS } from '@dnd-kit/utilities';

import { IconSvg } from '@masilia-admin-kit/IconSvg';

import { useBuilder } from '../hooks/useBuilder';
import { kindLabel } from '../lib/labels';
import type { KindInfo } from '../types/catalog';
import { kindDragId } from '../lib/drop';

/** A kind of question: drag it into a step, or click it to add it. */
function PaletteItem({ kind, onAdd }: { kind: KindInfo; onAdd: (kind: KindInfo) => void }): React.ReactElement {
    const { t } = useBuilder();
    const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({ id: kindDragId(kind.id) });

    return (
        <li>
            <button
                type="button"
                ref={setNodeRef}
                className="masilia-fb-palette__item"
                style={{ transform: CSS.Translate.toString(transform), opacity: isDragging ? 0.4 : undefined }}
                onClick={() => onAdd(kind)}
                {...attributes}
                {...listeners}
            >
                <IconSvg name={kind.icon} size="small" />
                <span>{kindLabel(t, kind.id)}</span>
            </button>
        </li>
    );
}

/** The kinds of question. In a form in steps the hint speaks of steps; in a simple form it does not. */
export function Palette({ onAdd, simple }: { onAdd: (kind: KindInfo) => void; simple: boolean }): React.ReactElement {
    const { t, catalog } = useBuilder();

    return (
        <aside className="masilia-fb-palette" aria-labelledby="masilia-fb-palette-title">
            <h3 className="masilia-fb-palette__title" id="masilia-fb-palette-title">{t('builder.palette.title')}</h3>
            <p className="masilia-fb-palette__hint">{t(simple ? 'builder.palette.hint_simple' : 'builder.palette.hint')}</p>
            <ul className="masilia-fb-palette__list">
                {catalog.map((kind) => (
                    <PaletteItem key={kind.id} kind={kind} onAdd={onAdd} />
                ))}
            </ul>
        </aside>
    );
}
