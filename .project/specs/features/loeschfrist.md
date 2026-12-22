<!-- spec-status: ungeprueft -->
# Löschfrist für Anfragen und Anhänge

## Zweck
Für die DSGVO (Speicherbegrenzung, Art. 5 Abs. 1 lit. e) löscht `kontaktformular:delete_old_files` Anhänge und Anfragen nach einstellbaren Fristen. Ohne eigene Einstellung bleibt das bisherige Verhalten (nur Anhänge nach 30 Tagen). Die tägliche Einplanung regelt [anhaenge-disk](anhaenge-disk.md) AK6.
Herkunft: it-hilbert.com (2026-10-21), Nachtrag #2860.

## Daten
- [Anfrage](../domain/anfrage.md)

## Regeln
### Randfälle
- Anhang-Datei fehlt bereits → kein Fehler, Datensatz wird trotzdem behandelt.
- `anfragen_loeschen_nach_tagen` kleiner als `dateien_loeschen_nach_tagen` → Anfrage samt Anhang wird nach der kürzeren Frist gelöscht.
- Ungültiger Wert (0, negativ, kein Integer, über 3650) → Command meldet verständlich und endet mit Exit-Code 1 (Einzelheiten AK5, AK6).

### Weitere Regeln
- Gelöscht wird, nicht anonymisiert; versendete E-Mails im Postfach bleiben unberührt.
- Der Name des Commands bleibt aus Kompatibilität.

## Akzeptanzkriterien
- **AK1 — Einstellbar:** Gegeben die Config `kontaktformular.dateien_loeschen_nach_tagen` (env `KONTAKTFORMULAR_DATEIEN_LOESCHEN_NACH_TAGEN`, Standard `30`) und `kontaktformular.anfragen_loeschen_nach_tagen` (env `KONTAKTFORMULAR_ANFRAGEN_LOESCHEN_NACH_TAGEN`, Standard `null`) — Wenn keine davon gesetzt ist — Dann verhält sich `kontaktformular:delete_old_files` wie bisher: Anhänge älter als 30 Tage werden gelöscht, Anfragen bleiben.
- **AK2 — Anfragen löschen:** Gegeben `anfragen_loeschen_nach_tagen = N` — Wenn der Command läuft — Dann sind alle Anfragen mit `created_at` älter als N Tage aus der Tabelle gelöscht, samt ihres Anhangs auf der Platte; jüngere bleiben unverändert.
- **AK3 — Anhänge nach eigener Frist:** Gegeben `dateien_loeschen_nach_tagen = M` — Wenn der Command läuft — Dann sind Anhänge älter als M Tage gelöscht und `file_deleted_at` gesetzt; der Datensatz bleibt (sofern AK2 ihn nicht löscht).
- **AK4 — Rückmeldung:** Wenn der Command ohne Fehler (AK5–AK7) läuft — Dann nennt er die Zahl gelöschter Anhänge und Anfragen und endet mit Exit-Code 0.
- **AK5 — Obergrenze (#2860):** Gegeben `dateien_loeschen_nach_tagen` oder `anfragen_loeschen_nach_tagen` über 3650 (auch `PHP_INT_MAX`) — Wenn der Command läuft — Dann gilt der Wert als ungültig wie 0, negative Werte und Text: Meldung „Ungültige Löschfrist …“, Exit-Code 1, mit dieser Frist wird nichts gelöscht. 3650 ist gültig. *Anlass:* `now()->subDays(PHP_INT_MAX)` lief über und löschte alle Anfragen mit Exit 0 (homepage-betreuung.com, #2855).
- **AK6 — Anhänge trotz ungültiger Anfragenfrist (#2860):** Gegeben eine ungültige `anfragen_loeschen_nach_tagen` und eine gültige `dateien_loeschen_nach_tagen` — Wenn der Command läuft — Dann werden keine Anfragen gelöscht, die Anhänge nach der Dateifrist aber schon; der Command meldet den Fehler und endet mit Exit-Code 1. Ist die Dateifrist ungültig, wird wie bisher nichts gelöscht.
- **AK7 — Löschen scheitert (#4536):** Gegeben ein Anhang, dessen Datei sich nicht löschen lässt (z. B. Ordner schreibgeschützt oder für den Prozess nicht betretbar), auch wenn die Disk dabei eine Ausnahme wirft (`throw`) — Wenn der Command läuft — Dann bleiben die Anfrage und ein leeres `file_deleted_at` bestehen, sodass der nächste Lauf es erneut versucht; der Fehler steht einmal je Anfrage im Log (`error`, Anfrage-ID und Pfad auf der Disk, kein Dateiname des Besuchers), die übrigen Anfragen werden bearbeitet, die Zahlen nennen nur wirklich Gelöschtes, und der Command endet mit Exit-Code 1.

## Offene Punkte
- keine
