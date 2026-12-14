# API-Definitionen: ITHilbert Kontaktformular

Alle Routen liegen in `src/Routes/web.php` in der Middleware-Gruppe `web` (Session, CSRF). Die Pfade sind ohne Präfix.

| Methode | Pfad | Name | Controller-Methode | Middleware |
|---|---|---|---|---|
| POST | `anfrage` | `anfrage` | `anfrage` | `throttle:6,1` |
| GET | `kontaktformular/csrf-token` | `kontaktformular.csrf_token` | `csrf_token` | `throttle:60,1` |
| GET | `danke-formular` | `danke_formular` | `danke_formular` | – |
| GET | `danke-bot-formular` | `danke_bot_formular` | `danke_bot_formular` | – |
| GET | `kontaktformular/file/{hash}/{name}/{id}` | `kontaktformular.file` | `file_download` | – |

## POST `anfrage`

Felder:

| Feld | Regel |
|---|---|
| `Name` | required, string, max 255 |
| `Email` | required, email, max 255 |
| `Telefon` | optional, string, max 50 |
| `Nachricht` | bei `nachricht_pflicht` (Standard): required, mindestens 10 Zeichen und ein Leerzeichen (sonst Validierungsfehler am Feld); sonst optional. Kein String (z. B. Array) → Bot-Weiterleitung |
| `datenverarbeitung` | required, accepted |
| `site` | required, string, max 2048; wird ohne `gclid`, `gbraid`, `wbraid` gespeichert |
| `Datei` | optional, file, max 10240 KB, mimes `pdf,jpg,png,zip,doc,docx,xls,xlsx` |
| `fax` | Honeypot: ist das Feld gefüllt, erfolgt Weiterleitung auf `danke-bot-formular` ohne Speichern |

Verhalten:

- Honeypot gefüllt oder `Nachricht` kein String: Redirect auf `danke_bot_formular`, nichts wird gespeichert oder versendet.
- Validierungsfehler: Standard-Redirect von Laravel mit Fehlermeldungen.
- Erfolg: Anfrage wird gespeichert, Mail an `mailTo` versendet, Redirect auf `danke_formular`.
- Versandfehler nach dem Speichern (Ausnahme beim Versand, z. B. SMTP oder ungültige `mailTo`-Adresse; ungültige `mailBcc`-Adressen werden vorher verworfen): Redirect auf `danke_formular` wie im Erfolgsfall; die Anfrage bleibt gespeichert, die Ausnahme wird per `report()` als `AnfrageMailNichtVersendet` gemeldet (Log, Kontext `id` und `nummer`). Kein 500.
- Die Herkunft kommt nicht aus dem Request, sondern aus der Session (Key `kontaktformular_herkunft`). Bei `kontaktformular.herkunft_erfassen` = aus wird sie nicht übernommen, die Spalte `herkunft` bleibt `null`.

## GET `kontaktformular/csrf-token`

Liefert `{"token": "…"}` mit `Cache-Control: no-store, private`; die Vue-Komponente holt damit vor dem Absenden ein frisches CSRF-Token ([csrf-token](../specs/features/csrf-token.md)).

## GET `kontaktformular/file/{hash}/{name}/{id}`

- Die Anfrage mit `id` muss existieren und `file_hash` sowie `file_name` müssen zu `hash` und `name` passen; sonst 404.
- Die ZIP-Datei `kontaktformular/{hash}.zip` fehlt auf der Disk `kontaktformular.disk`: 410.
- Erfolg: Download als `{name}.zip`, `file_downloaded_at` wird gesetzt, die Datei bleibt bestehen.

## GET `danke-formular` und `danke-bot-formular`

Reine Anzeige-Seiten. `danke-bot-formular` erscheint als Erfolg, obwohl nichts gespeichert wurde.
