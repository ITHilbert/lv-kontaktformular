# Changelog

Ältere Versionen: siehe Git-Tags und Commit-Historie.

## 2.4.2 — 2026-12-04
### Behoben
- `kontaktformular:delete_old_files`: Löschfristen über 3650 Tage (auch `PHP_INT_MAX`) gelten als ungültig (Exit-Code 1). Vorher lief `now()->subDays()` über und der Befehl löschte alle Anfragen mit Exit-Code 0 (#2860).
- Bei ungültiger Anfragenfrist werden keine Anfragen gelöscht, die Anhänge nach einer gültigen Dateifrist aber weiterhin (Exit-Code 1). Vorher brach der ganze Lauf ab.

Hosts brauchen keine Änderung.
