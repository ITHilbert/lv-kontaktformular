<!-- spec-status: ungeprueft -->
# Testversand nach dem Deploy

## Zweck
Nach einem Deploy prüfen Agenten und Admins, ob die Anfrage-Mail ankommt. Ein Testversand über das öffentliche Formular landet als echte Anfrage im Lead-Postfach und verfälscht die Ads-Auswertung. Der Befehl `php artisan kontaktformular:testversand` schickt stattdessen eine Anfrage-Mail, die für Mensch und Maschine eindeutig als Test erkennbar ist: Betreff beginnt mit `[TEST] ` (das Lead-Skript in `ads-warehouse` ignoriert diese Mails).
Herkunft: Dashboard-Task #3676.

## Daten
- [Anfrage](../domain/anfrage.md) — die Testanfrage wird nicht gespeichert.

## Regeln
### Randfälle
- `--an=<adresse>` → Mail nur an diese Adresse, ohne BCC aus `mailBcc`.
- `--an` mit ungültiger Adresse → Fehlermeldung, keine Mail, Exit-Code ungleich 0.
- `--an=` ohne Wert → wie ungültige Adresse (kein stiller Rückfall auf `mailTo`). *Ergänzt 2026-12-15, #3686.*
- Versand wirft eine Ausnahme (SMTP, ungültige `mailTo`) → Fehlermeldung mit Text der Ausnahme, Exit-Code ungleich 0 (anders als im Formular: der Testversand soll Versandfehler zeigen).

### Weitere Regeln
- Kein Test-Schalter über öffentliche Formularfelder oder HTTP: Besucher können keine echte Anfrage als Test markieren.
- Es wird keine Seite gerendert, also kein Conversion-Ereignis (dataLayer, Ads) ausgelöst.

## Akzeptanzkriterien
- **AK1 — Betreff mit Marker:** Gegeben `subject` = „Anfrage von X“ — Wenn `kontaktformular:testversand` läuft — Dann wird genau eine Mail `Anfrage` versendet, deren Betreff mit `[TEST] ` beginnt und „Anfrage von X“ enthält; der Exit-Code ist 0.
- **AK2 — Gleiche Empfänger wie eine echte Anfrage:** Gegeben `mailTo` und `mailBcc` gesetzt — Wenn der Befehl ohne `--an` läuft — Dann geht die Mail an `mailTo` mit BCC laut `mailBcc`.
- **AK3 — Nicht gespeichert:** Wenn der Befehl läuft — Dann enthält die Tabelle `kontaktformular` danach keine neue Zeile.
- **AK4 — Als Test im Text erkennbar:** Dann nennen HTML- und Text-Teil der Mail in der ersten Zeile „TEST“ und, dass es keine echte Anfrage ist.
- **AK5 — Andere Adresse:** Wenn der Befehl mit `--an=test@example.org` läuft — Dann geht die Mail nur an `test@example.org`, ohne BCC; ungültige Adresse → keine Mail, Exit-Code ungleich 0.
- **AK6 — Versandfehler sichtbar:** Gegeben ein Mailer, der eine Ausnahme wirft — Dann gibt der Befehl eine Fehlermeldung aus und endet mit Exit-Code ungleich 0.
- **AK7 — Echte Anfragen unverändert:** Eine Anfrage über das Formular hat weiter keinen Marker `[TEST]` im Betreff.
- **AK9 — Meldung nennt echtes BCC:** Gegeben `mailBcc` leer — Wenn der Befehl ohne `--an` läuft — Dann erwähnt die Erfolgsmeldung kein BCC; gegeben `mailBcc` = `lead@example.com` — Dann nennt die Meldung `lead@example.com`. *(#3686)*
- **AK10 — Leeres `--an=`:** Wenn der Befehl mit `--an=` läuft — Dann keine Mail, Fehlermeldung, Exit-Code ungleich 0. *(#3686)*
- **AK11 — Nummer im Test:** Dann zeigen HTML- und Text-Teil bei „Nummer:“ den Wert `TEST` statt einer leeren Zeile. *(#3686)*
- **AK8 — README:** Die README beschreibt den Befehl im Abschnitt „Command“ samt Hinweis „Formular nach Deploy nur per Testversand prüfen“.

## Offene Punkte
- keine
