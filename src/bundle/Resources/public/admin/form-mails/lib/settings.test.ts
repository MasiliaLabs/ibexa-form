import assert from 'node:assert/strict';
import { test } from 'node:test';

import type { SiteDocument } from '../types/site';
import { clearHeroImage, emptySettings, fallbackText, fromDocument, ibexaLanguage, imagesOf, isDirty, setHeroImage, setHeroSource, setLogo, setText, setToken, toBody, toPreviewBody, tokenValue } from './settings';

const BASE = { primary: '#1f4e79', contrast: '#ffffff', text: '#1c2430', muted: '#5b6575', background: '#f3f4f6', surface: '#ffffff', accent: '' };

function document(overrides: Partial<SiteDocument> = {}): SiteDocument {
    return {
        site: { identifier: 'mattcch_group', name: 'MATTCCh', design: 'mattcch' },
        languages: [{ code: 'en', ibexa: 'eng-GB' }, { code: 'fr', ibexa: 'fre-FR' }],
        saved: false,
        updatedAt: null,
        base: BASE,
        rings: 'https://mattcch.ddev.site/bundles/x/hero-rings.png',
        tokens: {},
        texts: {},
        textDefaults: {},
        logo: null,
        hero: { source: null, image: null },
        ...overrides,
    };
}

test('a site that set nothing has empty settings', () => {
    assert.deepEqual(fromDocument(document()), emptySettings());
});

test('what was saved comes back as settings, with the contents of its images', () => {
    const settings = fromDocument(document({
        tokens: { primary: '#111111' },
        texts: { fr: { copyright: '© x' } },
        logo: { contentId: 3936, name: 'Logo', thumbnail: '/t.png' },
        hero: { source: 'content', image: { contentId: 4001, name: 'Hero', thumbnail: '/h.png' } },
    }));

    assert.deepEqual(settings.tokens, { primary: '#111111' });
    assert.equal(settings.logo, 3936);
    assert.deepEqual(settings.hero, { source: 'content', contentId: 4001 });
});

test('a token that is emptied is not set any more', () => {
    const set = setToken(emptySettings(), 'primary', '#065f46');

    assert.deepEqual(set.tokens, { primary: '#065f46' });
    assert.deepEqual(setToken(set, 'primary', '  ').tokens, {});
    assert.deepEqual(set.tokens, { primary: '#065f46' }, 'the settings that were given are not changed');
});

test('a text is kept by language, and a language with no text is not kept', () => {
    let set = setText(emptySettings(), 'fr', 'copyright', '© 2026');
    set = setText(set, 'en', 'tagline', 'Together');

    assert.deepEqual(set.texts, { fr: { copyright: '© 2026' }, en: { tagline: 'Together' } });
    set = setText(set, 'fr', 'copyright', '');
    assert.deepEqual(set.texts, { en: { tagline: 'Together' } });
});

test('the image of the band is kept only for the source "content"', () => {
    let set = setHeroImage(emptySettings(), 4001);
    assert.deepEqual(set.hero, { source: 'content', contentId: 4001 });

    set = setHeroSource(set, 'rings');
    assert.deepEqual(set.hero, { source: 'rings', contentId: null });
    assert.deepEqual(setHeroSource(set, 'content').hero, { source: 'content', contentId: null }, 'the picked image was let go with the source');
    assert.deepEqual(setHeroSource(set, null).hero, { source: null, contentId: null });
});

test('what is sent has no empty value, in a stable order', () => {
    let set = setToken(emptySettings(), 'radius', '16px');
    set = setToken(set, 'primary', '#065f46');
    set = setText(set, 'fr', 'tagline', 'A');
    set = setText(set, 'fr', 'copyright', 'B');
    set = setLogo(set, 7);

    assert.equal(JSON.stringify(toBody(set)), JSON.stringify({
        tokens: { primary: '#065f46', radius: '16px' },
        texts: { fr: { tagline: 'A', copyright: 'B' } },
        logo: 7,
        hero: { source: null, contentId: null },
    }));
});

test('what is not a token of the mails is not sent', () => {
    const set = { ...emptySettings(), tokens: { primary: '#fff', nope: 'x' } };

    assert.deepEqual(toBody(set).tokens, { primary: '#fff' });
});

test('changes are dirty, and writing the same thing again is not', () => {
    const saved = fromDocument(document({ tokens: { primary: '#111111' } }));

    assert.equal(isDirty(saved, saved), false);
    assert.equal(isDirty(saved, setToken(saved, 'primary', '#222222')), true);
    assert.equal(isDirty(saved, setToken(saved, 'primary', '#111111')), false);
    assert.equal(isDirty(saved, setToken(saved, 'accent', '')), false, 'an empty token is not a change');
    assert.equal(isDirty(null, saved), false);
});

test('the value of a token is what the site set, else the base', () => {
    const set = setToken(emptySettings(), 'primary', '#ff0000');

    assert.equal(tokenValue(set, BASE, 'primary'), '#ff0000');
    assert.equal(tokenValue(set, BASE, 'text'), '#1c2430');
    assert.equal(tokenValue(set, BASE, 'name'), '');
});

test('a space at the end of what is typed is kept while it is typed and trimmed when it is sent', () => {
    let set = setToken(emptySettings(), 'name', 'Mon ');
    set = setToken(set, 'name', 'Mon s');

    assert.equal(set.tokens.name, 'Mon s');
    assert.equal(setToken(emptySettings(), 'name', 'Mon ').tokens.name, 'Mon ');
    assert.equal(toBody(setToken(emptySettings(), 'name', ' Mon site ')).tokens.name, 'Mon site');
    assert.deepEqual(setToken(set, 'name', '   ').tokens, {}, 'only spaces is nothing');
});

test('the font of a person is typed with its commas and spaces', () => {
    const typed = 'Arial, Helvetica';
    let set = emptySettings();
    for (let i = 1; i <= typed.length; i++) {
        set = setToken(set, 'font', typed.slice(0, i));
    }

    assert.equal(set.tokens.font, typed);
});

test('the image of the band is taken out and the source stays an image', () => {
    const set = setHeroImage(emptySettings(), 4001);

    assert.deepEqual(clearHeroImage(set).hero, { source: 'content', contentId: null });
    assert.equal(isDirty(set, clearHeroImage(set)), true);
});

test('the preview of an image source with no image is drawn as if no source were said', () => {
    const none = setHeroSource(emptySettings(), 'content');

    assert.deepEqual(toPreviewBody(none).hero, { source: null, contentId: null });
    assert.deepEqual(toBody(none).hero, { source: 'content', contentId: null }, 'what is saved is checked by the server');
    assert.deepEqual(toPreviewBody(setHeroImage(emptySettings(), 4001)).hero, { source: 'content', contentId: 4001 });
});

test('a text left empty shows the text of the other language that the mail will use', () => {
    const languages = [{ code: 'en' }, { code: 'fr' }, { code: 'ar' }];
    const set = setText(setText(emptySettings(), 'en', 'copyright', '© EN'), 'ar', 'copyright', '© AR');

    assert.equal(fallbackText(set, languages, 'fr', 'copyright'), '© EN', 'the languages of the site in order');
    assert.equal(fallbackText(set, languages, 'en', 'copyright'), '© AR');
    assert.equal(fallbackText(set, languages, 'fr', 'tagline'), null, 'nobody wrote it: the translation of the package');
    assert.equal(fallbackText(setText(emptySettings(), 'fr', 'copyright', '© FR'), languages, 'fr', 'copyright'), null, 'its own text is not a fallback');
});

test('the images of a document are by content, whichever way they are used', () => {
    const logo = { contentId: 3936, name: 'Logo', thumbnail: '/l.png' };
    const hero = { contentId: 4001, name: 'Hero', thumbnail: '/h.png' };

    assert.deepEqual(imagesOf(document()), {});
    assert.deepEqual(imagesOf(document({ logo, hero: { source: 'content', image: hero } })), { 3936: logo, 4001: hero });
    assert.deepEqual(imagesOf(document({ logo, hero: { source: 'rings', image: null } })), { 3936: logo });
});

test('the language of Ibexa of a code of the page is the one of the site, else its first, else English', () => {
    const languages = [{ code: 'en', ibexa: 'eng-GB' }, { code: 'fr', ibexa: 'fre-FR' }];

    assert.equal(ibexaLanguage(languages, 'fr'), 'fre-FR');
    assert.equal(ibexaLanguage(languages, 'ar'), 'eng-GB', 'a code that is not the site\'s: its first language');
    assert.equal(ibexaLanguage([], 'fr'), 'eng-GB', 'a site with none');
});
