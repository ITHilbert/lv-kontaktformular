# Plan: Kurze Nachricht nicht still verwerfen (#2898)

Spec: [anfrage-website-feld](../../specs/features/anfrage-website-feld.md) AK7, AK9 (geändert), AK15–AK17 (neu).

Stand: Code, README, CHANGELOG fertig; nächster Schritt pruefen, abschliessen, Tag 2.4.3.
Bestehende Tests: tests/Feature/AnfrageWebsiteFeldTest.php, tests/Feature/KontaktformularTest.php, tests/Feature/AnfrageBccTest.php, tests/Feature/AnfrageNachrichtRandTest.php, tests/Feature/PlainMailEntitiesTest.php

## Gehört in ein Paket für alle?
Task aus der Anwendung homepage-betreuung.com (Review #1329). Nutzende Apps (composer.lock und vendor): IST-Zeiten, access-programmierer.com, corlog-online.de, dashboard, db-anonymizer, dokumente, excel-programmierer.com, homepage-betreuung.com, it-entwickler-hilbert.de, it-hilbert.com, kunden, newLV, start.lan, vba-programmierer.com.
- a) Alle Apps brauchen es: In jeder App geht eine kurze echte Anfrage still verloren, der Besucher sieht trotzdem „Danke“.
- b) Ja, Verhalten ändert sich für alle: Pflicht-Nachricht zu kurz → Validierungsfehler statt Bot-Seite; Kann-Nachricht kurz → gespeichert. Gespeichert wird bei Pflicht weiterhin nichts Zusätzliches; bei Kann-Nachricht nichts, was nicht schon ohne Nachricht angenommen wird. Keine Config, Migration oder Standardwert ändert sich.
- c) Eine Option wäre möglich, aber der alte Zustand ist ein Fehler (Anfragen verloren), kein Wahlverhalten.
- Entscheidung: allgemein bauen, ohne Schalter, Patch-Release (Bugfix). Hosts brauchen nichts zu tun; wer die Serverfehlermeldung in eigener Kopie der Komponente zeigen will, nutzt `$errors->first('Nachricht')`.

## Annahmen
- Eine fehlende oder leere Pflicht-Nachricht gilt auch als „zu kurz“ → Validierungsfehler (`required`), nicht mehr Bot-Seite. Umkehr: leere Nachricht wieder vor der Validierung auf die Bot-Seite leiten.
- „Zeitprüfung“ aus dem Task gibt es im Paket nicht (nur Honeypot `fax`); falls eine App eine eigene hat, ist sie nicht berührt.
- AK3 des Tasks (Text-Mail ohne Entities) ist durch #688 erfüllt (`PlainMailEntitiesTest`), kein neuer Code.
- Bestehende Tests, die das alte Verhalten festschreiben (kurze Nachricht → Bot-Seite), werden an die geänderte Spec angepasst; das ist Spec-Änderung, kein Grünmachen.

## Aufgaben
- [x] T1 (AK7, AK9) Controller: Heuristik nur bei Pflicht, als Validierung — Tests: tests/Feature/KurzeNachrichtTest.php
- [x] T2 (AK15) `nachrichtPruefen.mjs` + Komponente — Tests: tests/js/nachrichtPruefen.test.mjs
- [x] T3 (AK16) Prop `fehler-nachricht`, View `show` — Tests: tests/Feature/KurzeNachrichtTest.php
- [x] T4 README, CHANGELOG 2.4.3
