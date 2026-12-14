<!-- spec-status: ungeprueft -->
# Anhänge über die Storage-Disk

## Zweck
Anhänge werden auf einer einstellbaren Laravel-Disk gespeichert, gezippt, ausgeliefert und gelöscht — nie über einen festen `storage_path('app/…')`. In Laravel-11/12/13-Skeletten liegt die Disk `local` unter `storage/app/private`; ein fester Pfad ließ dort ZIP, Download und Löschung ins Leere laufen. Das Paket plant den Lösch-Command selbst täglich ein (abschaltbar).
Herkunft: Dashboard-Task #119.

## Daten
- [Anfrage](../domain/anfrage.md)
- Anhang `kontaktformular/<file_hash>.zip` auf der Disk `kontaktformular.disk`

## Regeln
### Randfälle
- Upload ist selbst ein ZIP → wird nicht erneut gepackt, liegt als `kontaktformular/<hash>.zip` auf der Disk (wie bisher).
- Anhang-Datei fehlt beim Löschen bereits → kein Fehler, Datensatz wird trotzdem behandelt (wie bisher).
- Ein Projekt plant den Command zusätzlich selbst ein (z. B. Plesk-Aufgabe bei it-hilbert.com) → doppelte Ausführung ist harmlos, der Command ist wiederholbar.
- `KONTAKTFORMULAR_LOESCHEN_EINPLANEN` als String (`false`, `0`, `off`) → wird als Bool gewertet (`filter_var(…, FILTER_VALIDATE_BOOL)`).

### Weitere Regeln
- Nur Disks mit lokalem Pfad: das ZIP entsteht mit `ZipArchive` auf dem lokalen Dateisystem; Remote-Disks (S3 o. ä.) werden nicht unterstützt (README).
- Die Pfadlogik liegt an einer Stelle (`Anhangablage`); Controller und Command enthalten sie nicht doppelt.
- Vorhandene Anhänge werden nicht zwischen `storage/app` und `storage/app/private` verschoben.

## Akzeptanzkriterien
- **AK1 — Disk einstellbar:** Gegeben die Config `kontaktformular.disk` (env `KONTAKTFORMULAR_DISK`, Standard `local`) — Wenn das Paket Anhänge speichert, zippt, ausliefert oder löscht — Dann nutzt es ausschließlich diese Disk (Pfade unter `kontaktformular/` auf der Disk), keinen fest verdrahteten `storage_path('app/…')`.
- **AK2 — Upload bei Disk-Root `storage/app/private`:** Gegeben die Disk `local` mit Root `storage/app/private` — Wenn eine Anfrage mit einer Datei (kein ZIP) abgeschickt wird — Dann liegt auf der Disk `kontaktformular/<file_hash>.zip`, das ZIP enthält die Datei unter ihrem bereinigten Namen, die unverpackte Datei ist entfernt, und `file_name`, `file_hash`, `file_type`, `file_size` sind wie bisher gesetzt.
- **AK3 — Download bei Disk-Root `storage/app/private`:** Gegeben eine Anfrage aus AK2 — Wenn der Link aus der Mail (`kontaktformular.file` mit Hash, Name, ID) aufgerufen wird — Dann antwortet die Route mit 200 und dem ZIP als Download `<file_name>.zip`, und `file_downloaded_at` ist gesetzt. Fehlt die Datei auf der Disk → 410; falscher Hash, Name oder ID → 404 (wie bisher).
- **AK4 — Löschen bei Disk-Root `storage/app/private`:** Gegeben ein Anhang auf der Disk, dessen Anfrage älter als `dateien_loeschen_nach_tagen` ist — Wenn `kontaktformular:delete_old_files` läuft — Dann ist `kontaktformular/<file_hash>.zip` von der Disk entfernt und `file_deleted_at` gesetzt; jüngere Anhänge bleiben. Gleiches gilt für Anfragen, die nach `anfragen_loeschen_nach_tagen` samt Anhang gelöscht werden.
- **AK5 — Bestand bei Disk-Root `storage/app` unverändert:** Gegeben die Disk `local` mit Root `storage/app` und ein vorhandener Anhang `storage/app/kontaktformular/<hash>.zip` — Wenn hochgeladen, heruntergeladen oder gelöscht wird — Dann liegen neue Anhänge wie bisher unter `storage/app/kontaktformular/`, der vorhandene Anhang ist über seinen Link herunterladbar und wird nach Ablauf der Frist gelöscht.
- **AK6 — Löschung eingeplant:** Gegeben die Config `kontaktformular.loeschen_einplanen` (env `KONTAKTFORMULAR_LOESCHEN_EINPLANEN`, Standard `true`) — Wenn der Scheduler der App aufgebaut wird — Dann enthält er `kontaktformular:delete_old_files` täglich; bei `false` ist der Command nicht eingeplant.

## Offene Punkte
- keine
