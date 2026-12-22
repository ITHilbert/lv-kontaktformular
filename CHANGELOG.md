# Changelog

Ältere Versionen: siehe Git-Tags und Commit-Historie.

## 2.5.2 — 2026-12-22
### Behoben
- `kontaktformular:delete_old_files`: Lässt sich ein Anhang nicht löschen, gilt er nicht mehr als gelöscht. `file_deleted_at` bleibt leer, die Anfrage bleibt bestehen, der nächste Lauf versucht es erneut. Der Fehler steht im Log, der Befehl endet mit Exit-Code 1, die übrigen Anfragen werden bearbeitet (#4536).

Hosts brauchen keine Änderung. Anhänge, die frühere Versionen trotz Fehlschlag als gelöscht vermerkt haben, findet der Befehl erst mit der Anfragenfrist: bei Schreibproblemen in der Vergangenheit den Ordner `kontaktformular/` der Disk einmal prüfen.

## 2.5.1 — 2026-12-15
### Geändert
- `kontaktformular:testversand`: Erfolgsmeldung nennt die tatsächlichen BCC-Adressen (keine BCC-Angabe bei leerem `mailBcc`); `--an=` ohne Wert ist ein Fehler statt stillem Rückfall auf `mailTo`; „Nummer:“ zeigt in der Testmail `TEST` (#3686).

Hosts brauchen keine Änderung.

## 2.5.0 — 2026-12-15
### Neu
- Befehl `php artisan kontaktformular:testversand` (Option `--an=<adresse>`): schickt nach einem Deploy eine Anfrage-Mail mit Betreff `[TEST] …` und Hinweis in der ersten Zeile, ohne sie zu speichern; Versandfehler enden mit Exit-Code 1 (#3676).

Hosts brauchen keine Änderung. Formular nach Deploy nur noch per Testversand prüfen. Projekte mit veröffentlichten Mail-Views bekommen nur den Betreff-Marker.

## 2.4.5 — 2026-12-14
### Geändert
- `kontaktformular:delete_old_files` lädt Anfragen in Blöcken (`lazyById`) statt alle auf einmal; Ergebnis unverändert (#3508).
- README: Routen als Tabelle mit `throttle`-Limits, Hinweis zu `_previous.url` beim Session-Treiber `cookie`.
- Eigene `pint.json` (preset `laravel`), Pint-Altbestand behoben; Doku (Prozesse, Begriffe, API, Datenbankschema) nachgezogen.

Hosts brauchen keine Änderung.

## 2.4.4 — 2026-12-14
### Behoben
- Gleichzeitige Anfragen konnten dieselbe `nummer` bekommen. Die Nummer wird jetzt erst beim Einfügen vergeben, in einer Transaktion mit `lockForUpdate()` (bis zu 3 Versuche bei Deadlock). Eine ausdrücklich gesetzte `nummer` bleibt. `nummer` ist vor dem Speichern nicht mehr gesetzt (#3508).
- Seitenadressen (`site`) über 255 Zeichen scheiterten im strikten SQL-Modus beim Speichern. Neue Migration `2026_12_14_120000`: Spalte `url` wird `text` (Validierung erlaubt weiter bis 2048 Zeichen).
- Eine ungültige Adresse in `mailBcc` verhinderte die ganze Mail, auch an `mailTo`. Ungültige BCC-Adressen werden jetzt verworfen und als Warnung geloggt.

Hosts: `php artisan migrate` ausführen.

## 2.4.3 — 2026-12-05
### Behoben
- Eine kurze Nachricht (z. B. „Hallo“) ging still verloren: Weiterleitung auf die Bot-Danke-Seite, kein Datensatz, keine Mail, der Besucher sah trotzdem „Danke“ (#2898).
  - `nachricht_pflicht` aus: Die kurze Nachricht wird wie eine ohne Nachricht gespeichert und gemeldet.
  - `nachricht_pflicht` an (Standard): Fehlende, leere oder zu kurze Nachricht (unter 10 Zeichen oder ohne Leerzeichen) ergibt einen Validierungsfehler am Feld `Nachricht` statt der Bot-Seite. Neue Sprachschlüssel `nachricht_pflicht`, `nachricht_zu_kurz` (de/en).
- Die Vue-Komponente prüft die Pflicht-Nachricht vor dem Absenden und zeigt die Meldung am Feld; neue Prop `fehler-nachricht` für die Serverfehlermeldung, die Standard-View übergibt sie.

Hosts mit der Standard-View brauchen keine Änderung (Vue neu bauen). Hosts mit eigener Kopie von View oder Komponente übernehmen `fehler-nachricht` bei Bedarf selbst. Der Honeypot `fax` bleibt still.

## 2.4.2 — 2026-12-04
### Behoben
- `kontaktformular:delete_old_files`: Löschfristen über 3650 Tage (auch `PHP_INT_MAX`) gelten als ungültig (Exit-Code 1). Vorher lief `now()->subDays()` über und der Befehl löschte alle Anfragen mit Exit-Code 0 (#2860).
- Bei ungültiger Anfragenfrist werden keine Anfragen gelöscht, die Anhänge nach einer gültigen Dateifrist aber weiterhin (Exit-Code 1). Vorher brach der ganze Lauf ab.

Hosts brauchen keine Änderung.
