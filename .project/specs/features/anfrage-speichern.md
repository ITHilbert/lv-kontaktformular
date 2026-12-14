<!-- spec-status: ungeprueft -->
# Anfrage speichern: Nummer und Seitenadresse

## Zweck
Jede gespeicherte Anfrage bekommt eine eindeutige laufende Nummer je Jahr (steht als `Nummer:` in der Mail und im Betreff) und behält die vollständige Seitenadresse, von der sie kam. Bisher konnten parallele Anfragen dieselbe Nummer bekommen, und Seitenadressen über 255 Zeichen scheiterten im strikten SQL-Modus beim Speichern.
Herkunft: Dashboard-Task #3508 (Restpunkte der alten Planungsliste, Punkte 1 und 2).

## Daten
- [Anfrage](../domain/anfrage.md)

## Regeln
### Randfälle
- Wird `nummer` beim Anlegen ausdrücklich gesetzt → dieser Wert bleibt.
- Erste Anfrage eines Jahres → Nummer 1.
- Gleichzeitige Anfragen → die Nummer wird erst beim Einfügen vergeben, in einer Transaktion, die die Zeilen des Jahres per `lockForUpdate()` sperrt; eine zweite Anfrage wartet und liest danach die neue höchste Nummer. Bricht die Datenbank eine Transaktion wegen Deadlock ab, wird sie bis zu dreimal wiederholt; jede Wiederholung liest die höchste Nummer neu (Review 2026-12-14). Speichert eine App die Anfrage in ihrer eigenen Transaktion, wiederholt Laravel die innere nicht.

### Weitere Regeln
- Kein Unique-Index auf (`jahr`, `nummer`): Bestehende Tabellen der Apps könnten schon doppelte Nummern haben, die Migration würde dort scheitern.
- `url` wird per Migration im Paket zur Spalte `text`, damit jede Adresse, die die Validierung (`site` bis 2048 Zeichen) annimmt, gespeichert werden kann. Bestehende Daten bleiben unverändert.

## Akzeptanzkriterien
- **AK1 — Nummer erst beim Speichern:** Gegeben zwei Anfragen, die beide angelegt (`new Kontaktformular`) werden, bevor eine davon gespeichert ist — Wenn beide gespeichert werden — Dann haben sie verschiedene, aufeinanderfolgende Nummern (z. B. 1 und 2).
- **AK2 — Vergabe gesperrt in einer Transaktion:** Wenn eine Anfrage ohne Nummer gespeichert wird — Dann läuft die Abfrage der höchsten Nummer des Jahres innerhalb einer Datenbank-Transaktion mit Sperre (`lockForUpdate`), die auch das Einfügen umfasst.
- **AK3 — Ausdrückliche Nummer bleibt:** Gegeben eine Anfrage mit gesetzter `nummer` — Wenn sie gespeichert wird — Dann bleibt diese Nummer.
- **AK4 — Lange Seitenadresse:** Gegeben die Migrationen des Pakets — Wenn sie laufen — Dann ist `url` eine Spalte vom Typ `text`, und eine Anfrage mit einem Formularwert `site` von 2048 Zeichen wird vollständig gespeichert und verschickt.

## Offene Punkte
- keine
