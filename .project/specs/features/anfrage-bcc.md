<!-- spec-status: ungeprueft -->
# Kopie jeder Anfrage an das Lead-Postfach (BCC)

## Zweck
Jede Formular-Anfrage geht an `kontaktformular.mailTo` und zusätzlich als Kopie (BCC) an die Adressen aus `kontaktformular.mailBcc`, z. B. das Lead-Postfach für die Marketing-Auswertung (Lead-Skript im Repo `ads-warehouse`). Das Skript parst die Zeilen `Nummer:`, `Datum:` und `Site:` im Text-Teil und akzeptiert nur Mails mit `dkim=pass`; das Paket signiert nicht selbst, die Signatur macht der Mailserver der Site.
Herkunft: Dashboard-Task #84.

## Daten
- [Anfrage](../domain/anfrage.md)

## Regeln
### Randfälle
- Wert als Array in der veröffentlichten Config (`['a@x.de', 'b@y.de']`) → alle Adressen sind BCC.
- Wert als String mit mehreren Adressen, durch Komma getrennt (`a@x.de, b@y.de`) → beide Adressen sind BCC, Leerzeichen um die Adressen werden ignoriert, leere Teile (`a@x.de,`) ergeben keinen Empfänger.
- Bot-Anfragen (Honeypot, zu kurze Nachricht) → wie bisher keine Mail, also auch keine Kopie.
- Ungültige Adresse in `mailBcc` (nach den Regeln von Symfony Mime, `Address`) → wird verworfen und als Warnung geloggt; gültige Adressen bleiben BCC (AK5). *Ergänzt 2026-12-14, #3508.*

### Weitere Regeln
- Die Kopie hängt an der Mail `Anfrage` selbst, damit jeder Versandweg der Anfrage sie mitnimmt.

## Akzeptanzkriterien
- **AK1 — Kopie per BCC:** Gegeben die Config `kontaktformular.mailBcc` (env `KONTAKTFORMULAR_MAIL_BCC`) mit einer oder mehreren Adressen — Wenn eine gültige Anfrage abgeschickt wird — Dann hat die Mail `Anfrage` jede dieser Adressen als BCC-Empfänger, und der Empfänger `mailTo` bleibt unverändert.
- **AK2 — Ohne Einstellung wie bisher:** Gegeben `mailBcc` ist nicht gesetzt oder leer — Wenn eine gültige Anfrage abgeschickt wird — Dann hat die Mail keinen BCC-Empfänger.
- **AK3 — Format unverändert:** Wenn eine Anfrage mit oder ohne `mailBcc` verschickt wird — Dann sind Absender (`mailFrom`), Betreff, Reply-To und der Inhalt von HTML- und Text-Teil gleich wie ohne BCC; insbesondere bleiben die Zeilen `Nummer:`, `Datum:` und `Site:` im Text-Teil unverändert.
- **AK4 — Dokumentiert:** Die README nennt den Schlüssel `mailBcc` / `KONTAKTFORMULAR_MAIL_BCC`, das Format für mehrere Adressen und den Zweck (Lead-Postfach).
- **AK5 — Ungültige BCC-Adresse verhindert die Hauptmail nicht:** Gegeben `mailBcc` = `lead@example.com, kaputt@@example` — Wenn eine gültige Anfrage abgeschickt wird — Dann geht die Mail `Anfrage` an `mailTo` mit `lead@example.com` als einzigem BCC-Empfänger, es wird keine Ausnahme gemeldet, und das Log enthält eine Warnung, die die verworfene Adresse nennt. Die README nennt dieses Verhalten bei `mailBcc`.

## Offene Punkte
- keine
