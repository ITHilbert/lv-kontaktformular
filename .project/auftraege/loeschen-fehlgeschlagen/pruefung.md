# Prüfung: loeschen-fehlgeschlagen — 2026-12-22
Branch `task/loeschen-fehlgeschlagen-4536`, Stand 398f78d.

| Kriterium / Aussage (Zitat) | Ergebnis | Nachweis |
|---|---|---|
| AK1–AK6 (Fristen, Zahlen, Exit-Codes) | bestanden | `LoeschfristTest` 37 grün |
| AK7 „Anhang, dessen Datei sich nicht löschen lässt (z. B. schreibgeschützter Ordner)“ → „bleiben die Anfrage und ein leeres `file_deleted_at` bestehen“ | nicht bestanden | Ordner 0555: hält. Ordner ohne Suchrecht (0600, 0000): Datei liegt noch, `file_deleted_at` gesetzt bzw. Anfrage gelöscht |
| AK7 „auch wenn die Disk dabei eine Ausnahme wirft (`throw`)“ | bestanden (0555) | Probe mit `throw` an und aus gleich; Test mit beiden Werten |
| AK7 „sodass der nächste Lauf es erneut versucht“ | bestanden (0555) | `test_naechster_lauf_versucht_es_erneut` |
| AK7 „der Fehler steht einmal je Anfrage im Log (`error`, Anfrage-ID und Pfad auf der Disk, kein Dateiname des Besuchers)“ | bestanden (0555) | `assertEinFehlerImLog`, auch wenn beide Fristen greifen |
| AK7 „die übrigen Anfragen werden bearbeitet“ | bestanden | beide AK7-Tests mit zweiter Anfrage |
| AK7 „die Zahlen nennen nur wirklich Gelöschtes“ | nicht bestanden | Ordner 0600/0000: „Gelöschte Anhänge: 1“, Datei liegt noch |
| AK7 „der Command endet mit Exit-Code 1“ | nicht bestanden | Ordner 0555: 1; Ordner 0600/0000: 0 |
| Randfall „Anhang-Datei fehlt bereits → kein Fehler“ | bestanden | `LoeschfristTest` |
| anhaenge-disk AK4 | bestanden | `AnhaengeDiskTest` 36 grün |

## Sicherheit
Siehe muss-Fund (Speicherbegrenzung). Log ohne Dateinamen des Besuchers.
## Regressionen
`LoeschfristTest` 37 grün, `AnhaengeDiskTest` 36 grün (Laravel 13). Unter Laravel 12 nicht ausgeführt.
Kein App-Code außerhalb des Pakets ruft `Anhangablage::loeschen()` auf; der neue Exit-Code 1 ist gewollt.
## Funde: 1 muss, 0 sollte, 1 kann
- muss: `src/Anhangablage.php:75` — Darf der Prozess den Ordner nicht betreten, gilt der Anhang als gelöscht: Exit 0, kein Log, Datei bleibt; mit Anfragenfrist ist danach auch die Anfrage weg und die Datei verwaist. Ursache: `LocalFilesystemAdapter::delete()` kehrt bei `file_exists() === false` ohne Fehler zurück. Naheliegender Anlass: Flysystem legt Ordner auf der privaten Disk mit 0700 an (gemessen); läuft der Scheduler unter einem anderen Nutzer als der Webserver, tritt genau das ein. Beleg: Probe 0600 und 0000, `throw` an/aus, mit und ohne Anfragenfrist, 8 von 8 Fällen falsch.
- kann: `src/Commands/KontaktformularCommand.php:124` (`ursache`) — Bei `throw=false` ist die Ursache im Log immer `null`, weil Laravel die Ausnahme schluckt.
## Neue Tasks: keine
## Fazit: nicht freigegeben

## Behebung (Moderator)
- muss, nicht betretbarer Ordner: behoben mit Test (`Anhangablage::pruefeZugriff()`, auch für Ordner darüber).
