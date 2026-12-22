# Prozesse: ITHilbert Kontaktformular

Regeln und Kriterien stehen in den Specs unter `.project/specs/features/`; hier nur der Ablauf.

## Anfrage absenden
1. Seitenaufruf in der Gruppe `web`: `HerkunftErfassen` speichert beim ersten Seitenaufruf der Session die Herkunft ([anfrage-herkunft](../specs/features/anfrage-herkunft.md), abschaltbar per [herkunft-schalter](../specs/features/herkunft-schalter.md)).
2. Vor dem Absenden holt die Vue-Komponente ein frisches CSRF-Token (`GET kontaktformular/csrf-token`, [csrf-token](../specs/features/csrf-token.md)).
3. `POST anfrage`: Honeypot `fax` gefüllt → Bot-Danke-Seite, Ende. Sonst Validierung ([07_API-Definitionen.md](07_API-Definitionen.md)).
4. Speichern: Seitenadresse ohne Klick-IDs, Herkunft aus der Session, Anhang als ZIP auf der Disk ([anhaenge-disk](../specs/features/anhaenge-disk.md)), Nummer beim Einfügen unter Sperre ([anfrage-speichern](../specs/features/anfrage-speichern.md)).
5. Mail `Anfrage` synchron an `mailTo`, Kopie an `mailBcc` ([anfrage-bcc](../specs/features/anfrage-bcc.md)). Versandfehler → gemeldet, Besucher sieht trotzdem die Danke-Seite ([mailversand](../specs/features/mailversand.md)).
6. Redirect auf `danke_formular`.

## Anhang herunterladen
Link aus der Mail (`kontaktformular/file/{hash}/{name}/{id}`): Hash und Name müssen zur Anfrage passen (sonst 404), Datei fehlt → 410, sonst Download und `file_downloaded_at`.

## Löschlauf
`kontaktformular:delete_old_files` (täglich im Scheduler der App): löscht Anfragen nach der Anfragenfrist samt Anhang und danach Anhänge nach der Dateifrist (`file_deleted_at`), meldet die Zahlen. Nicht löschbare Anhänge bleiben samt Anfrage für den nächsten Lauf stehen, mit Log-Eintrag und Exit-Code 1 ([loeschfrist](../specs/features/loeschfrist.md)).
