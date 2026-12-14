<!-- spec-status: ungeprueft -->
# Feld „Adresse Ihrer Website“ und Nachricht als Kann-Angabe

## Zweck
Per Config schaltbar: ein optionales Feld für die Website des Anfragenden (Spalte `website`, getrennt von `url` = Herkunftsseite `site`) und die Nachricht als Kann-Angabe. Anlass: Betreiber kleiner Websites können ihr Problem schwer aufschreiben, die Adresse der Website ist für die Erstanalyse wichtiger als ein langer Text. Die Standards lassen alle bestehenden Hosts unverändert. Risiko: kritisch — neue personenbezogene Angabe, gespeichert und per Mail versendet.
Herkunft: Dashboard-Task #1312, Nachträge #1325, #1327, #2898.

## Daten
- [Anfrage](../domain/anfrage.md)

## Regeln
### Randfälle
- `Website` mit nur Leerzeichen → gilt als leer (`website` bleibt `null`).
- `nachricht_pflicht=false` und `Nachricht` besteht nur aus Leerzeichen → gilt als leer (AK8).
- `feld_website=true` ohne ausgeführte Migration → Datenbankfehler beim Speichern; die README nennt die Reihenfolge (AK12), kein Abfangen im Code.
- Bestehende Datensätze → `website` bleibt `null`, kein Nachbefüllen.
- Mail-Betreff, Absender, Reply-To und die Zeilen `Nummer:`, `Datum:`, `Site:` im Text-Teil bleiben unverändert.

### Weitere Regeln
- Die Website-Adresse wird nicht als URL validiert (Besucher tippen oft `example.org` ohne Schema), nur die Länge; das Feld ist ein Textfeld mit `inputmode="url"`, weil `type="url"` ein Schema verlangt.
- `nachricht` bleibt `NOT NULL`; bei Kann-Angabe ohne Nachricht wird `''` gespeichert.
- Spamschutz ist der Honeypot `fax`; die Inhaltsprüfung der Nachricht greift nur bei Pflicht und dort als sichtbarer Validierungsfehler (#2898).
- Die Zeilenumbruch-Neutralisierung (AK5) gilt nur für `Website`.

## Akzeptanzkriterien
- **AK1 — Config-Schlüssel und Standards:** Gegeben die Config `config/kontaktformular.php` des Pakets — Dann gibt es `feld_website` (bool, Standard `false`, env `KONTAKTFORMULAR_FELD_WEBSITE`) und `nachricht_pflicht` (bool, Standard `true`, env `KONTAKTFORMULAR_NACHRICHT_PFLICHT`); beide folgen der Auswertung von `herkunft_erfassen` (aus bei `false`, `0`, `off`, `no` oder leerem Wert, sonst an).
- **AK2 — Website wird gespeichert:** Gegeben `feld_website` ist `true` — Wenn eine gültige Anfrage mit dem Feld `Website` (z. B. `https://example.org/shop`) abgeschickt wird — Dann steht der Wert in der neuen, nullbaren Spalte `website` der Tabelle `kontaktformular` (Migration im Paket, `string` mit 2048 Zeichen).
- **AK3 — Website bleibt optional und begrenzt:** Gegeben `feld_website` ist `true` — Wenn `Website` fehlt oder leer ist, wird die Anfrage normal gespeichert und `website` bleibt `null`; ist `Website` länger als 2048 Zeichen, lehnt die Validierung die Anfrage ab (Rückkehr zum Formular mit Fehler, kein Datensatz, keine Mail). Ein Wert ohne Schema (`example.org`) wird angenommen.
- **AK4 — Website in der Mail:** Gegeben die Anfrage hat eine `website` — Wenn die Mail `Anfrage` verschickt wird — Dann enthalten HTML- und Text-Teil direkt nach der Zeile `E-Mail:` bzw. `Telefon:` (also vor `Mitteilung:`) eine Zeile `Website:` mit dem Wert; HTML-Zeichen sind maskiert wie bei den anderen Feldern. Hat die Anfrage keine `website`, steht keine Zeile `Website:` in der Mail.
- **AK5 — Zeilenumbrüche neutralisiert:** Gegeben `feld_website` ist `true` — Wenn `Website` Zeilenumbrüche (`\r`, `\n`) enthält — Dann werden sie beim Speichern durch je ein Leerzeichen ersetzt, sodass im Text-Teil der Mail keine zusätzliche Zeile (z. B. eine eingeschleuste Zeile `Site: …`) entstehen kann.
- **AK6 — Standard `feld_website=false` wie bisher:** Gegeben `feld_website` ist `false` oder nicht gesetzt — Wenn eine Anfrage mit einem Feld `Website` abgeschickt wird — Dann wird der Wert weder gespeichert noch in der Mail ausgegeben, und die Anfrage funktioniert auch auf einer Tabelle ohne die Spalte `website` (Host hat die neue Migration noch nicht ausgeführt).
- **AK7 — Pflicht-Nachricht fehlt oder ist zu kurz (Geändert 2026-12-04, #2898):** Gegeben `nachricht_pflicht` ist `true` oder nicht gesetzt — Wenn eine Anfrage ohne `Nachricht`, mit leerer oder mit zu kurzer `Nachricht` (kürzer als 10 Zeichen oder ohne Leerzeichen, z. B. „Hallo“) abgeschickt wird — Dann leitet der Server mit einem Validierungsfehler am Feld `Nachricht` zurück zum Formular (Meldung aus der Sprachdatei `kontaktformular::kontaktformular.nachricht_zu_kurz` bzw. `nachricht_pflicht`), kein Datensatz, keine Mail, keine Weiterleitung zur Bot-Danke-Seite. *Vorher:* stille Weiterleitung zur Bot-Danke-Seite.
- **AK8 — Nachricht als Kann-Angabe:** Gegeben `nachricht_pflicht` ist `false` — Wenn eine Anfrage ohne oder mit leerer `Nachricht` abgeschickt wird (sonst gültig) — Dann wird sie gespeichert (`nachricht` = leerer String), die Mail verschickt und zur Danke-Seite (`danke_formular`) weitergeleitet. In der Mail steht dann keine Zeile `Mitteilung:`; mit Nachricht bleibt sie wie bisher.
- **AK9 — Kurze Nachricht bei Kann-Angabe wird angenommen (Geändert 2026-12-04, #2898):** Gegeben `nachricht_pflicht` ist `false` — Wenn die `Nachricht` gefüllt, aber kürzer als 10 Zeichen ist oder kein Leerzeichen enthält (z. B. „Hallo“) — Dann wird die Anfrage wie eine ohne Nachricht behandelt: gespeichert (Nachricht getrimmt) und per Mail gemeldet, Weiterleitung zur Danke-Seite. Die Inhaltsprüfung greift nur, wenn die Nachricht Pflicht ist (AK7). Der Honeypot `fax` greift in beiden Einstellungen still wie bisher (Bot-Danke-Seite). *Vorher:* Bot-Heuristik auch hier, die Anfrage ging still verloren.
- **AK10 — Vue-Komponente:** Gegeben die Komponente `src/Resources/Vue/kontaktformular.vue` — Dann hat sie die Props `feld-website` (Boolean, Standard `false`) und `nachricht-pflicht` (Boolean, Standard `true`). Mit `feld-website` zeigt sie nach der Telefonnummer ein optionales Feld `Website` (Label „Adresse Ihrer Website“, `type="text"` mit `inputmode="url"`, `maxlength="2048"`, kein `required`); ohne Prop erscheint kein solches Feld. Mit `nachricht-pflicht=false` hat das Nachricht-Feld kein `required`, das Label „Ihre Nachricht“ ohne `*` und mit dem Zusatz „(optional)“; ohne die Einstellung bleibt es wie heute.
- **AK11 — Standard-View reicht die Config durch:** Wenn die mitgelieferte View `kontaktformular::show` gerendert wird — Dann übergibt sie `feld-website` und `nachricht-pflicht` entsprechend der Config an die Komponente.
- **AK12 — Dokumentiert:** Die README nennt beide Schlüssel samt env-Namen, Standards und die Props der Komponente, beschreibt die neue Spalte `website` (Migration ausführen, bevor `feld_website` an ist), das Verhalten der Bot-Heuristik bei `nachricht_pflicht=false` (AK9), den Hinweis „Hosts mit eigener Kopie der Komponente bauen das Feld selbst ein“ und den Hinweis, dass die Datenschutzerklärung des Hosts das neue Feld nennen muss.
- **AK13 — Gespeicherte Nachricht ist getrimmt (Ergänzt 2026-11-16, #1325):** Wenn eine Anfrage mit einer Nachricht abgeschickt wird, die Leerzeichen oder Zeilenumbrüche am Anfang oder Ende hat — Dann werden sie beim Speichern entfernt (`trim`), in beiden Einstellungen von `nachricht_pflicht`; der Inhalt zwischen den Rändern bleibt unverändert. README nennt das Verhalten. *Entscheidung: Variante A des Tasks (getrimmt beibehalten); gilt für alle Hosts, auch bei Standard-Config, harmlos und sauberere Daten.*
- **AK14 — Nachricht keine Zeichenkette (Ergänzt 2026-11-16, #1327):** Wenn `Nachricht` als Liste (`Nachricht[]=a`) oder sonst keine Zeichenkette gesendet wird — Dann leitet der Controller zur Bot-Danke-Seite (`danke_bot_formular`) weiter, ohne Datensatz und ohne Mail, in beiden Einstellungen von `nachricht_pflicht`; es gibt keinen Serverfehler (500). Eine gültige Nachricht wird wie bisher gespeichert.
- **AK15 — Hinweis im Browser am Feld (Ergänzt 2026-12-04, #2898):** Gegeben die Komponente `kontaktformular.vue` mit `nachricht-pflicht` an — Wenn der Besucher eine zu kurze Nachricht (Regel wie AK7) absenden will — Dann zeigt der Browser am Feld `Nachricht` die Meldung (`setCustomValidity`/`reportValidity`) und das Formular wird nicht abgeschickt; mit `nachricht-pflicht` aus gibt es keine Prüfung im Browser. Die Regel liegt testbar in `src/Resources/Vue/nachrichtPruefen.mjs`.
- **AK16 — Serverfehler in der Komponente (Ergänzt 2026-12-04, #2898):** Gegeben die Komponente bekommt die neue Prop `fehler-nachricht` (String, Standard leer) — Dann zeigt sie den Text unter dem Feld `Nachricht` (`invalid-feedback d-block`); die mitgelieferte View `kontaktformular::show` übergibt `$errors->first('Nachricht')`.
- **AK17 — Text-Mail ohne HTML-Entities (#2898 AK3):** bereits erfüllt durch Feature [plain-mail-ohne-entities](plain-mail-ohne-entities.md) (#688).

## Offene Punkte
- keine
