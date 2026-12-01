/**
 * The preview of a form in the view of a content in the admin: with more than one step, one step at a time, as the visitor goes through
 * the form, and a switcher to go to any of them. A picture of the form: every button is `type="button"`, nothing is sent.
 *
 * The page (preview_form.html.twig) draws every step and hides the switcher and the buttons that go from one step to the next. Without
 * this script, or with the script not loaded, the steps are all on the page one after the other and those buttons stay hidden.
 */
import { stepState } from './steps';

const ROOT = '[data-masilia-preview]';

function all<T extends Element>(root: ParentNode, selector: string): T[] {
    return Array.from(root.querySelectorAll<T>(selector));
}

function init(root: HTMLElement): void {
    if (root.dataset.masiliaReady === '1') {
        return;
    }
    const steps = all<HTMLElement>(root, '[data-masilia-preview-step]');
    if (steps.length < 2) {
        return;
    }
    root.dataset.masiliaReady = '1';

    const switcher = root.querySelector<HTMLElement>('[data-masilia-preview-switcher]');
    const tabs = all<HTMLButtonElement>(root, '[data-masilia-preview-goto]');
    const previous = root.querySelector<HTMLButtonElement>('[data-masilia-preview-previous]');
    const next = root.querySelector<HTMLButtonElement>('[data-masilia-preview-next]');
    const status = root.querySelector<HTMLElement>('[data-masilia-preview-status]');
    const submit = root.querySelector<HTMLElement>('[data-masilia-preview-submit]');
    const template = status?.dataset.template ?? '';

    let index = 0;

    function show(wanted: number): void {
        const state = stepState(wanted, steps.length);
        index = state.index;
        const focused = document.activeElement;

        steps.forEach((step, position) => {
            step.hidden = position !== state.index;
        });
        tabs.forEach((tab, position) => {
            const active = position === state.index;
            tab.classList.toggle('ibexa-tab-switcher__tab--active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (previous !== null) {
            previous.disabled = state.isFirst;
        }
        if (next !== null) {
            next.hidden = state.isLast;
        }
        if (submit !== null) {
            submit.hidden = !state.isLast;
        }
        if (status !== null) {
            status.textContent = template.replace('__current__', String(state.current)).replace('__total__', String(state.total));
        }

        // Next goes away on the last step and Previous is off on the first: the one that was pressed must not take the focus with it
        if ((focused === previous && state.isFirst) || (focused === next && state.isLast)) {
            tabs[state.index]?.focus();
        }
    }

    tabs.forEach((tab, position) => tab.addEventListener('click', () => show(position)));
    previous?.addEventListener('click', () => show(index - 1));
    next?.addEventListener('click', () => show(index + 1));

    // what the script shows now: the switcher and the buttons, hidden by the page until there is something to run them
    for (const element of [switcher, previous, status]) {
        if (element !== null) {
            element.hidden = false;
        }
    }
    show(0);
}

function initAll(): void {
    all<HTMLElement>(document, ROOT).forEach(init);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
} else {
    initAll();
}
