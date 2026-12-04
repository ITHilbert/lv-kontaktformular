// Gleiche Regel wie KontaktformularController::nachrichtAusreichend (#2898).
export const MELDUNG_PFLICHT = 'Bitte geben Sie eine Nachricht ein.';
export const MELDUNG_ZU_KURZ = 'Bitte beschreiben Sie Ihr Anliegen in mindestens 10 Zeichen und mehr als einem Wort.';

export function nachrichtFehler(text, pflicht) {
    if (!pflicht) {
        return '';
    }
    const wert = String(text ?? '').trim();
    if (wert === '') {
        return MELDUNG_PFLICHT;
    }
    if (wert.length < 10 || !wert.includes(' ')) {
        return MELDUNG_ZU_KURZ;
    }
    return '';
}
