# Changelog

Ältere Versionen: siehe Git-Tags und Commit-Historie.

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
