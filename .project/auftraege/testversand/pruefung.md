# Prüfung: testversand — 2026-12-15 (Stapel-Review BEREICH 2.4.5..main, Paket kontaktformular)

Commits: 0e7a9a1 (Spec), 6689dd2 (Tests), 9b86ca6 (Befehl), 0f4ad07 (Merge, Tag 2.5.0), alle #3676.

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK1 „wird genau eine Mail `Anfrage` versendet“ | bestanden | `test_ak1…` (`assertCount(1)` in `einzigeMail`) grün |
| AK1 „deren Betreff mit `[TEST] ` beginnt“ | bestanden | Test grün; echter Lauf `MAIL_MAILER=log php artisan kontaktformular:testversand` → Log `Subject: [TEST] Anfrage von XXX` |
| AK1 „und „Anfrage von X“ enthält“ | bestanden | `assertStringContainsString('Anfrage von X')` grün; Log s. o. |
| AK1 „der Exit-Code ist 0“ | bestanden | Test grün; echter Lauf exit=0 |
| AK2 „geht die Mail an `mailTo`“ | bestanden | `test_ak2…` `hasTo('to@example.com')` grün; Log `To: <mailTo des Hosts>`; Befehl nutzt wie der Controller `Mail::to(config('kontaktformular.mailTo'))` |
| AK2 „mit BCC laut `mailBcc`“ | bestanden | `hasBcc('lead@example.com')` grün; BCC kommt aus demselben Konstruktor (`bccAdressen()`) wie bei der echten Anfrage |
| AK3 „enthält die Tabelle `kontaktformular` danach keine neue Zeile“ | bestanden | `test_ak3…` `assertDatabaseCount(0)` grün; Code: Modell nur mit `new`, kein `save()` |
| AK4 „HTML- … Teil … in der ersten Zeile „TEST““ | bestanden | Test grün (erste sichtbare Zeile nach `strip_tags`); Log: `<p><b>TEST – Testversand nach Deploy, keine echte Anfrage.</b></p>` direkt nach `<html>` |
| AK4 „Text-Teil … in der ersten Zeile „TEST““ | bestanden | Test grün; Log: Text-Teil beginnt mit „TEST – Testversand nach Deploy, keine echte Anfrage.“ |
| AK4 „und, dass es keine echte Anfrage ist“ | bestanden | beide Teile enthalten „keine echte Anfrage“ (Test + Log). Hinweis: Apps mit veröffentlichten Mail-Views bekämen nur den Betreff-Marker; Prüfung `/home/joerg/projekte/*/resources/views/vendor/kontaktformular/mail` → keine App betroffen |
| AK5 „geht die Mail nur an `test@example.org`“ | bestanden | `test_ak5_andere_adresse…` grün; echter Lauf `--an=ich@example.org` → Log `To: ich@example.org`, kein weiterer Empfänger |
| AK5 „ohne BCC“ | bestanden | `assertFalse(hasBcc('lead@example.com'))` grün (`$mail->bcc = []`, `build()` fügt kein BCC hinzu) |
| AK5 „ungültige Adresse → keine Mail“ | bestanden | `test_ak5_ungueltige…` `Mail::assertNothingSent()` grün; Sonde `--an='a@b.de>,x@evil.de'` → „Ungültige Adresse…“, keine Mail im Log |
| AK5 „Exit-Code ungleich 0“ | bestanden | Test exit 1; Sonde exit=1 |
| AK6 „gibt der Befehl eine Fehlermeldung aus“ | bestanden | `test_ak6…` mit echtem werfendem Transport (kein Fake), `expectsOutputToContain('SMTP kaputt')` grün |
| AK6 „und endet mit Exit-Code ungleich 0“ | bestanden | `assertExitCode(1)` grün |
| AK7 „Eine Anfrage über das Formular hat weiter keinen Marker `[TEST]` im Betreff“ | bestanden | `test_ak7…` POST `route('anfrage')` → Betreff ohne `[TEST]`, beginnt mit Betreff-Config; Konstruktor-Standard `testversand=false`, Controller unverändert |
| AK8 „Die README beschreibt den Befehl im Abschnitt „Command““ | bestanden | `test_ak8…` grün; README: „### Testversand nach dem Deploy“ unter „## Command“ |
| AK8 „samt Hinweis „Formular nach Deploy nur per Testversand prüfen““ | bestanden | wörtlich in README, Test grün |
| Randfall „`--an=<adresse>` → Mail nur an diese Adresse, ohne BCC aus `mailBcc`“ | bestanden | wie AK5 |
| Randfall „`--an` mit ungültiger Adresse → Fehlermeldung, keine Mail, Exit-Code ungleich 0“ | bestanden | wie AK5; Meldung „Ungültige Adresse für --an: … Es wurde nichts gesendet.“ |
| Randfall „Versand wirft eine Ausnahme … → Fehlermeldung mit Text der Ausnahme, Exit-Code ungleich 0“ | bestanden | wie AK6; `catch (Throwable)` gibt `$e->getMessage()` aus |
| Regel „Kein Test-Schalter über öffentliche Formularfelder oder HTTP“ | bestanden | Diff 2.4.5..main ändert weder Controller noch Routen; `testversand` nur als Konstruktor-Parameter, gesetzt ausschließlich im Befehl |
| Regel „Es wird keine Seite gerendert, also kein Conversion-Ereignis“ | bestanden | Befehl ruft nur `Mail::to()->send()`; keine Route, kein View außer den Mail-Views |
| Daten „die Testanfrage wird nicht gespeichert“ | bestanden | wie AK3 |
| ZIEL „echte Formular-Anfragen bleiben unverändert“ | bestanden | AK7 + alle bestehenden Paket-Tests grün (u. a. `AnfrageBccTest`, `PlainMailEntitiesTest`, `MailversandFehlerTest`) |

## Sicherheit
- Header-Injection über `--an`: doppelte Prüfung (`FILTER_VALIDATE_EMAIL` + `Symfony\Mime\Address`); Sonde mit `>,x@evil.de` abgewiesen.
- Kein HTTP-Zugang zum Test-Kennzeichen, keine Mass-Assignment-Änderung, kein Speichern.
- Escaping der Mail-Views unverändert; neuer Hinweistext ist statisch.
- Befehl nur in der Konsole registriert (`runningInConsole()`).

## Regressionen
- `php artisan test --compact packages/kontaktformular/tests` (aus dem Host-Root): 769 passed (9679 assertions), darin `TestversandTest` (9 Tests) und alle Tests, die `Anfrage`/Mail-Views/ServiceProvider nennen.
- Echter Lauf mit `MAIL_MAILER=log` (3 Mails im Log, kein `local.ERROR` im Log).
- Ganze Host-Suite nicht gelaufen (kein `SUITE: ja`).

## Funde: 0 muss, 1 sollte, 2 kann
- sollte: Erfolgsmeldung hängt „(mit BCC laut mailBcc)“ ohne `--an` immer an, auch wenn `mailBcc` leer ist oder alle Adressen verworfen wurden. Nachweis: echter Lauf im Host (kein BCC im Log) meldet trotzdem „mit BCC laut mailBcc“ — `src/Commands/TestversandCommand.php` (`info(...)`).
- kann: `--an=` mit leerem Wert fällt still auf `mailTo` samt BCC zurück (`trim($an) !== ''`); nicht von der Spec verlangt.
- kann: Die Testmail zeigt eine leere Zeile „Nummer:“ (Log), weil die Testanfrage keine Nummer hat.

## Neue Tasks: #3686 Testversand – Nacharbeit aus Review testversand
## Fazit: freigegeben
