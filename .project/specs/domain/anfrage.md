<!-- spec-status: ungeprueft -->
# Anfrage

Eine über das Kontaktformular abgeschickte Anfrage (Tabelle `kontaktformular`, Model `Kontaktformular`). Spaltentypen, Migrationen und Indizes: [08_Datenbankschema.md](../../doku/08_Datenbankschema.md).

## Felder
| Feld | Pflicht | Bedeutung und Regeln |
|---|---|---|
| `jahr` | ja | Jahr der Anfrage; wird beim Speichern auf das aktuelle Jahr gesetzt. |
| `nummer` | ja | Laufende Nummer je `jahr` (`max(nummer) + 1`); steht als `Nummer:` in der Mail. |
| `url` | ja | Seite, von der die Anfrage kam (Formularwert `site`), ohne die Klick-ID-Parameter `gclid`, `gbraid`, `wbraid` ([anfrage-herkunft](../features/anfrage-herkunft.md) AK6). |
| `herkunft` | nein | Erfasste Herkunft (Klick-ID, UTM-Werte, Einstiegsseite, Referrer-Host) aus der Session, First Touch; `null` ohne erfasste Herkunft und solange `herkunft_erfassen` aus ist ([anfrage-herkunft](../features/anfrage-herkunft.md), [herkunft-schalter](../features/herkunft-schalter.md)). |
| `name` | ja | Name der anfragenden Person. |
| `email` | ja | E-Mail-Adresse der anfragenden Person. |
| `telefon` | nein | Telefonnummer. |
| `website` | nein | Website der anfragenden Person, nur bei `feld_website`; höchstens 2048 Zeichen, Zeilenumbrüche durch Leerzeichen ersetzt ([anfrage-website-feld](../features/anfrage-website-feld.md)). |
| `nachricht` | ja | Nachricht, getrimmt; bei Kann-Angabe ohne Nachricht leerer Text ([anfrage-website-feld](../features/anfrage-website-feld.md)). |
| `datenverarbeitung` | ja | Zustimmung zur Datenverarbeitung; ohne sie wird keine Anfrage angenommen. |
| `file_name`, `file_type`, `file_hash`, `file_size` | nein | Anhang: Name ohne Endung, ursprüngliche Endung, Dateiname des ZIP auf der Disk (`kontaktformular/<file_hash>.zip`), Größe ([anhaenge-disk](../features/anhaenge-disk.md)). |
| `file_downloaded_at` | nein | Zeitpunkt des letzten Downloads über den Link aus der Mail. |
| `file_deleted_at` | nein | Gesetzt, wenn der Anhang nach Ablauf der Frist gelöscht wurde ([loeschfrist](../features/loeschfrist.md)). |

## Zustände
| Zustand | Bedeutung | Übergänge |
|---|---|---|
| gespeichert | Anfrage liegt vor, Mail verschickt oder Versandfehler gemeldet ([mailversand](../features/mailversand.md)) | → Anhang gelöscht (Dateifrist), → gelöscht (Anfragenfrist) |
| Anhang gelöscht | `file_deleted_at` gesetzt, Datensatz bleibt | → gelöscht (Anfragenfrist) |
| gelöscht | Datensatz samt Anhang entfernt | – |

## Beziehungen
- Keine Beziehungen zu anderen Tabellen. Der Anhang liegt als Datei auf der Disk `kontaktformular.disk`.

## Offene Punkte
- `nummer` per `max + 1` ohne Unique-Index oder Sperre: parallele Anfragen können dieselbe Nummer bekommen (aus der alten Planungsliste, noch ohne Task).
- `url` ist in der Datenbank `string(255)`, die Validierung von `site` erlaubt 2048 Zeichen: lange Seitenadressen scheitern im strikten SQL-Modus (aus der alten Planungsliste, noch ohne Task).
- `08_Datenbankschema.md` nennt die Spalte `website` (Migration `2026_11_16_120000`) noch nicht und beschreibt `file_hash` noch unter `storage/app/kontaktformular/` statt auf der Disk.
