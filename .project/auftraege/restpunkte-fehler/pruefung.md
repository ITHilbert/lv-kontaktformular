# Prüfung: restpunkte-fehler — 2026-12-14
Branch `task/restpunkte-fehler-3508` (Paket-Repo kontaktformular), Commits 5ed0f84, a2c89e9, 85ffa56.

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| anfrage-speichern Zweck „Jede gespeicherte Anfrage bekommt eine eindeutige laufende Nummer je Jahr“ | nicht bestanden | MariaDB-Sonde (`packages_dev_review_test`, REPEATABLE-READ): 12 gleichzeitige `save()` auf Jahr ohne Zeilen → 23 INSERT-Versuche (11 Deadlock-Wiederholungen), alle 12 Zeilen mit `nummer` 1 |
| Randfall „Wird `nummer` beim Anlegen ausdrücklich gesetzt → dieser Wert bleibt“ | bestanden | `test_ak3_ausdrueckliche_nummer_bleibt` grün |
| Randfall „Erste Anfrage eines Jahres → Nummer 1“ | bestanden | `test_ak1_erste_anfrage_eines_neuen_jahres_bekommt_nummer_1` grün (einzeln); gleichzeitig siehe Zeile 1 |
| Randfall „die Nummer wird erst beim Einfügen vergeben“ | bestanden | `Kontaktformular::performInsert`, Konstruktor setzt nur noch `jahr`; Test AK1 grün |
| Randfall „in einer Transaktion, die die Zeilen des Jahres per `lockForUpdate()` sperrt“ | bestanden | Test AK2 grün; MariaDB-Sonde mit vorhandenen Zeilen: 12 gleichzeitige Saves → Nummern 2–13 eindeutig, je 1 INSERT-Versuch |
| Randfall „eine zweite Anfrage wartet und liest danach die neue höchste Nummer“ | teilweise | gilt nur, wenn das Jahr schon Zeilen hat (Sonde gefüllt: eindeutig); bei leerem Jahr nehmen alle Transaktionen kompatible Gap-Locks, lesen max = 0 und laufen beim INSERT in Deadlocks |
| Randfall „Bricht die Datenbank eine Transaktion wegen Deadlock ab, wird sie bis zu dreimal wiederholt“ | nicht bestanden | Wiederholung findet statt (23 Versuche für 12 Saves), aber mit der im ersten Versuch gesetzten Nummer: `if (! isset($this->attributes['nummer']))` in `src/Models/Kontaktformular.php:67` ist beim zweiten Versuch falsch → alter Wert wird eingefügt → doppelte Nummern |
| Regel „Kein Unique-Index auf (`jahr`, `nummer`)“ | bestanden | keine Index-Migration im Diff |
| Regel „`url` wird per Migration im Paket zur Spalte `text`“ | bestanden | Migration `2026_12_14_120000_…` auf MariaDB: `varchar(255)` → `text`, `NOT NULL` bleibt |
| Regel „Bestehende Daten bleiben unverändert“ | bestanden | MariaDB-Sonde: Rollback, Zeile mit 250-Zeichen-URL und `nummer` 7 eingefügt, Migration → Zeile unverändert (nummer 7, length 250) |
| AK1 „zwei Anfragen, die beide angelegt werden, bevor eine davon gespeichert ist … verschiedene, aufeinanderfolgende Nummern“ | bestanden | `test_ak1_zwei_vor_dem_speichern_angelegte_anfragen_bekommen_verschiedene_nummern` grün |
| AK2 „Abfrage der höchsten Nummer des Jahres innerhalb einer Datenbank-Transaktion mit Sperre (`lockForUpdate`)“ | bestanden | Test AK2 grün (Lock-Flag über Grammatik, Transaktionsebene ≥ 1); auf MariaDB Serialisierung bei gefüllter Tabelle beobachtet |
| AK2 „die auch das Einfügen umfasst“ | bestanden | Test AK2 prüft Transaktionsebene des INSERT; Code `parent::performInsert` im Callback |
| AK3 „Dann bleibt diese Nummer“ | bestanden | Test AK3 grün |
| AK4 „`url` eine Spalte vom Typ `text`“ | bestanden | `test_ak4_url_ist_nach_den_migrationen_eine_text_spalte` grün (SQLite); MariaDB-Sonde `text` |
| AK4 „Anfrage mit einem Formularwert `site` von 2048 Zeichen wird vollständig gespeichert“ | bestanden | Test grün (SQLite, prüft Länge nicht streng); MariaDB `STRICT_TRANS_TABLES`: INSERT 2049 Zeichen in `url` gespeichert |
| AK4 „und verschickt“ | bestanden | `Mail::assertSent(Anfrage::class, 1)` im Test AK4 |
| anfrage-bcc Randfall „Ungültige Adresse in `mailBcc` … wird verworfen“ | bestanden | `test_ak5_ungueltige_bcc_adresse_wird_verworfen_und_die_mail_geht_an_mail_to` grün (Array-Transport, echte Symfony-Mail) |
| anfrage-bcc Randfall „und als Warnung geloggt“ | bestanden | Test AK5 prüft Warning mit `kaputt@@example` im TestHandler |
| anfrage-bcc Randfall „gültige Adressen bleiben BCC“ | bestanden | Test AK5: BCC = `['lead@example.com']` |
| AK5 „Dann geht die Mail `Anfrage` an `mailTo`“ | bestanden | Test AK5: To = `to@example.com`, 1 Nachricht im Transport |
| AK5 „mit `lead@example.com` als einzigem BCC-Empfänger“ | bestanden | Test AK5 |
| AK5 „es wird keine Ausnahme gemeldet“ | bestanden | `Exceptions::assertNothingReported()` |
| AK5 „das Log enthält eine Warnung, die die verworfene Adresse nennt“ | bestanden | Test AK5 |
| AK5 „Die README nennt dieses Verhalten bei `mailBcc`“ | bestanden | README Abschnitt „Kopie an das Lead-Postfach“, Test `test_ak5_readme_…` grün |
| mailversand AK4 (Beispiel jetzt ungültige `mailTo`) „Dann gelten AK1–AK3 ebenso“ | bestanden | `test_ungueltige_mail_to_adresse_haelt_den_besucher_nicht_auf_und_anfrage_bleibt_gespeichert` grün |
| mailversand AK5 „mit BCC laut `mailBcc`“ (unverändert) | bestanden | bestehende Tests in `MailversandFehlerTest`/`AnfrageBccTest` grün |
| ZIEL „sicherer Standard für alle 15 nutzenden Apps“ | teilweise | Migration läuft automatisch (`loadMigrationsFrom`), kein neuer Config-Schlüssel, Verhalten ohne Option; Nummernvergabe aber bei Deadlock fehlerhaft (siehe muss) |

## Sicherheit
- Mass-Assignment: `$fillable` unverändert, kein `$guarded = []`.
- Log-Warnung enthält nur die BCC-Adresse aus der Config, keine Secrets oder Besucherdaten.
- `lockForUpdate()->max()` über den Query-Builder mit Binding, kein Raw-SQL.
- Keine neuen Routen, keine Änderung an Autorisierung oder Escaping.

## Regressionen
- `cd /home/joerg/projekte/packages_dev && php artisan test --compact packages/kontaktformular/tests` → 757 passed (9637 assertions), einmal gelaufen.
- MariaDB-Sonden gegen `packages_dev_review_test` (Host-Migrationen + Paket-Migrationen vorwärts, Rollback nur `--step=1` der neuen Migration); Testzeilen danach gelöscht, Schema bleibt.

## Funde: 1 muss, 0 sollte, 2 kann
- muss: Wiederholung nach Deadlock fügt die alte Nummer erneut ein → doppelte Nummern, genau im Fall, den die Spec mit „bis zu dreimal wiederholt“ abdecken will. `performInsert` setzt `$this->nummer` im ersten Versuch; bei der Wiederholung überspringt `! isset($this->attributes['nummer'])` die Neuvergabe. Sonde: 12 gleichzeitige Saves, Jahr ohne Zeilen → 23 INSERT-Versuche, 12 × `nummer` 1. Behebung: vor der Transaktion merken, ob `nummer` vorgegeben war, und im Callback bei nicht vorgegebener Nummer immer neu vergeben; Test, der einen Deadlock im ersten Versuch simuliert (z. B. INSERT einmal mit `QueryException` „Deadlock found“ scheitern lassen) und die Nummer der Wiederholung prüft.
- kann: Ruft eine App `save()` in einer eigenen Transaktion auf, wiederholt Laravel die innere Transaktion nicht (`DeadlockException` wird weitergeworfen); ggf. in der Spec als Randfall nennen.
- kann: `down()` der Migration scheitert im strikten Modus, sobald URLs über 255 Zeichen gespeichert sind; für eine Rücknahme üblich, ggf. im Kommentar nennen.

## Neue Tasks: keine

## Fazit: nicht freigegeben

## Nachprüfung — 2026-12-14 (Fix 17959db, geprüft gegen 85ffa56)
Umfang: nur der muss-Fund (Deadlock-Wiederholung) und der Fix-Diff `85ffa56..17959db`. Die Spec ist seit der Prüfung nur in diesem Randfall ergänzt, der Fix baut nichts darüber hinaus um (keine neue Klasse oder Migration, keine geteilte Komponente) → kein volles Review. Übrige Aussagen: bestanden (Prüfung 85ffa56).

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| Zweck „eine eindeutige laufende Nummer je Jahr“ | bestanden | MariaDB-Sonde wie zuvor, 12 gleichzeitige Saves, Jahr ohne Zeilen: Lauf 1 mit 27 INSERT-Versuchen (15 Wiederholungen nach Deadlock) → 12 Zeilen, Nummern 1–12 eindeutig, kein Fehler; Lauf 2 (leer) 1–12 eindeutig; Lauf gefüllt 13–24 eindeutig |
| Randfall „eine zweite Anfrage wartet und liest danach die neue höchste Nummer“ | bestanden | Sonde oben, auch bei leerem Jahr |
| Randfall „wird sie bis zu dreimal wiederholt“ | bestanden | Sonde: 27 Versuche für 12 Saves, alle gespeichert |
| Randfall „jede Wiederholung liest die höchste Nummer neu“ (neu) | bestanden | `test_randfall_deadlock_wiederholung_vergibt_die_nummer_neu` grün; erwartet 6 statt der alten 5, wäre mit dem Code von 85ffa56 rot; `src/Models/Kontaktformular.php` merkt `$nummerVorgegeben` vor der Transaktion |
| Randfall „Wird `nummer` beim Anlegen ausdrücklich gesetzt → dieser Wert bleibt“ (vom Fix berührt) | bestanden | `test_ak3_ausdrueckliche_nummer_bleibt` grün |
| Randfall „Speichert eine App die Anfrage in ihrer eigenen Transaktion, wiederholt Laravel die innere nicht“ (neu) | bestanden | Framework-Verhalten: `ManagesTransactions::handleTransactionException` wirft bei `transactions > 1` eine `DeadlockException`; reine Doku-Aussage, kein Paketcode |

### Sicherheit (Fix-Diff)
Keine Auswirkung: nur eine lokale Variable im Closure; Testdatei `AnfrageBccTest` nur `use`-Import statt FQCN im PHPDoc.

### Regressionen
- `php artisan test --compact packages/kontaktformular/tests/Feature/AnfrageSpeichernTest.php` → 7 passed (21 assertions)
- `php artisan test --compact packages/kontaktformular/tests/Feature/AnfrageBccTest.php` → 19 passed (146 assertions)
- MariaDB-Sonde gegen `packages_dev_review_test`; Testzeilen danach gelöscht.

### Funde: 0 muss, 0 sollte, 0 kann
Der muss-Fund ist behoben. Die beiden kann-Funde aus der ersten Prüfung bleiben: eigene Transaktion der App jetzt in der Spec genannt, `down()` bei langen URLs unverändert.

### Fazit: freigegeben
