// Tests für src/Resources/Vue/nachrichtPruefen.mjs (#2898, Spec anfrage-website-feld AK15).
// Lauf: node --test tests/js/nachrichtPruefen.test.mjs   (Node 22, ohne npm-Pakete)
//
//   export function nachrichtFehler(text, pflicht)
//     Rückgabe: '' wenn in Ordnung, sonst die Meldung für das Feld.
//     Regel wie im Controller: nur bei pflicht; getrimmt leer → MELDUNG_PFLICHT,
//     kürzer als 10 Zeichen oder ohne Leerzeichen → MELDUNG_ZU_KURZ.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { nachrichtFehler, MELDUNG_PFLICHT, MELDUNG_ZU_KURZ } from '../../src/Resources/Vue/nachrichtPruefen.mjs';

test('Pflicht: kurze oder leerzeichenlose Nachricht ergibt Meldung', () => {
    for (const text of ['Hallo', 'zu kurz', 'ohneleerzeichenundlang', '  Hallo  ']) {
        assert.equal(nachrichtFehler(text, true), MELDUNG_ZU_KURZ, text);
    }
});

test('Pflicht: leere Nachricht ergibt Pflicht-Meldung', () => {
    for (const text of ['', '   ', null, undefined]) {
        assert.equal(nachrichtFehler(text, true), MELDUNG_PFLICHT, String(text));
    }
});

test('Pflicht: gültige Nachricht ergibt keine Meldung', () => {
    assert.equal(nachrichtFehler('Bitte rufen Sie mich an.', true), '');
});

test('Kann-Angabe: nie eine Meldung', () => {
    for (const text of ['', 'Hallo', 'ohneleerzeichenundlang', 'Bitte rufen Sie mich an.']) {
        assert.equal(nachrichtFehler(text, false), '', text);
    }
});

test('Meldungen sind nicht leer und verschieden', () => {
    assert.ok(MELDUNG_PFLICHT.length > 0);
    assert.ok(MELDUNG_ZU_KURZ.length > 0);
    assert.notEqual(MELDUNG_PFLICHT, MELDUNG_ZU_KURZ);
});
