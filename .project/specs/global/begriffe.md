# Begriffe

| Begriff | Bedeutung | Im Code |
|---|---|---|
| Anfrage | Über das Formular abgeschickte Nachricht samt Kontaktdaten ([Anfrage](../domain/anfrage.md)). | Model `Kontaktformular`, Mail `Anfrage` |
| Nummer | Laufende Nummer einer Anfrage je Jahr, steht im Betreff und als `Nummer:` in der Mail ([anfrage-speichern](../features/anfrage-speichern.md)). | `nummer`, `jahr` |
| Seitenadresse | Seite, von der die Anfrage kam (Formularwert `site`), ohne Klick-IDs. | `url`, `SiteAdresse` |
| Herkunft | Erster Einstieg der Session: Klick-ID, UTM-Werte, Einstiegsseite, Referrer-Host ([anfrage-herkunft](../features/anfrage-herkunft.md)). | `herkunft`, `Herkunft`, `HerkunftErfassen` |
| Klick-ID | Werbe-Parameter `gclid`, `gbraid`, `wbraid`; in der Mail steht nur der Name, nie der Wert. | `Herkunft::klickId()` |
| Lead-Postfach | Postfach, das jede Anfrage als BCC-Kopie für die Marketing-Auswertung bekommt ([anfrage-bcc](../features/anfrage-bcc.md)). | `mailBcc` |
| Honeypot | Unsichtbares Feld `fax`; gefüllt gilt die Anfrage als Bot. | `fax` |
| Bot-Danke-Seite | Als Erfolg getarnte Seite für erkannte Bots; nichts wird gespeichert oder verschickt. | Route `danke_bot_formular` |
| Anhang | Hochgeladene Datei, als ZIP auf der Disk abgelegt, Download über Link in der Mail ([anhaenge-disk](../features/anhaenge-disk.md)). | `file_*`, `Anhangablage` |
| Dateifrist, Anfragenfrist | Tage, nach denen der Löschlauf Anhänge bzw. ganze Anfragen entfernt ([loeschfrist](../features/loeschfrist.md)). | `dateien_loeschen_nach_tagen`, `anfragen_loeschen_nach_tagen` |
