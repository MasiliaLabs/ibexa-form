/*
 * The anti-spam question of masilia/ibexa-form: gives the widget (altcha/altcha.min.js) the texts of the form, in the language of the
 * page, which the server translated. Nothing else: the challenge, the proof of work and the field that carries the answer are the widget's.
 */
(function () {
    'use strict';

    var altcha = window.$altcha;
    if (!altcha || !altcha.i18n) {
        return;
    }

    Array.prototype.forEach.call(document.querySelectorAll('altcha-widget[data-masilia-strings]'), function (widget) {
        var language = widget.getAttribute('language') || 'en';
        try {
            altcha.i18n.set(language, JSON.parse(widget.getAttribute('data-masilia-strings') || '{}'));
        } catch (error) {
            // the texts of the widget stay in English
        }
    });
})();
