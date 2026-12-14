<!-- spec-status: ungeprueft -->
# Übersicht Datenmodell

| Objekt | Bedeutung |
|---|---|
| [Anfrage](anfrage.md) | Abgeschickte Kontaktanfrage samt optionalem Anhang und Herkunft |

## Beziehungen
- Das Paket hat nur ein Objekt. Die Herkunft lebt bis zum Absenden in der Session des Besuchers ([anfrage-herkunft](../features/anfrage-herkunft.md)) und wird dann mit der Anfrage gespeichert.
