/*
 * The forms of masilia/ibexa-form-builder: from one step to the next. Nothing else: the server validates, and without this script
 * every step is on the page at once.
 */
(function () {
    'use strict';

    function init(form) {
        if (form.dataset.masiliaReady === '1') {
            return;
        }
        var steps = Array.prototype.slice.call(form.querySelectorAll('[data-masilia-step]'));
        if (steps.length < 2) {
            return;
        }
        form.dataset.masiliaReady = '1';

        // the browser's own validation would stop at a field of a step that is not shown: each step is checked as it is left
        form.noValidate = true;

        var actions = form.querySelector('[data-masilia-actions]');
        var submit = actions.querySelector('[type="submit"]');
        var previous = document.createElement('button');
        var next = document.createElement('button');
        var status = document.createElement('p');
        previous.type = next.type = 'button';
        previous.className = 'masilia-form__previous';
        next.className = 'masilia-form__next';
        status.className = 'masilia-form__progress';
        status.setAttribute('aria-live', 'polite');
        previous.textContent = form.dataset.labelPrevious || '<';
        next.textContent = form.dataset.labelNext || '>';
        actions.insertBefore(next, submit);
        actions.insertBefore(previous, next);
        actions.insertBefore(status, previous);

        var current = 0;

        function fieldsOf(step) {
            return Array.prototype.slice.call(step.querySelectorAll('input, select, textarea'));
        }

        // the first invalid field of a step, after having told the visitor about it
        function reportInvalid(step) {
            var fields = fieldsOf(step);
            for (var i = 0; i < fields.length; i++) {
                if (!fields[i].checkValidity()) {
                    fields[i].reportValidity();
                    return true;
                }
            }
            return false;
        }

        function show(index) {
            current = index;
            steps.forEach(function (step, i) {
                step.hidden = i !== index;
            });
            previous.hidden = index === 0;
            next.hidden = index === steps.length - 1;
            submit.hidden = index !== steps.length - 1;
            status.textContent = (form.dataset.labelStep || '')
                .replace('__current__', String(index + 1))
                .replace('__total__', String(steps.length));
            var first = fieldsOf(steps[index])[0];
            if (first && form.dataset.masiliaFocus === '1') {
                first.focus();
            }
        }

        next.addEventListener('click', function () {
            form.dataset.masiliaFocus = '1';
            if (!reportInvalid(steps[current])) {
                show(current + 1);
            }
        });
        previous.addEventListener('click', function () {
            form.dataset.masiliaFocus = '1';
            show(current - 1);
        });
        form.addEventListener('submit', function (event) {
            for (var i = 0; i < steps.length; i++) {
                if (fieldsOf(steps[i]).some(function (field) { return !field.checkValidity(); })) {
                    event.preventDefault();
                    show(i);
                    reportInvalid(steps[i]);
                    return;
                }
            }
        });

        // a form that comes back from the server with errors starts at the first step that has one
        var start = 0;
        for (var i = 0; i < steps.length; i++) {
            if (steps[i].querySelector('.masilia-form__row--invalid, [aria-invalid="true"]')) {
                start = i;
                break;
            }
        }
        show(start);
    }

    function boot() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-masilia-form]'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
