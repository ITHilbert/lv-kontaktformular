<!-- spec-status: ungeprueft -->
# Danke-Seiten mit eigenem Robots-Meta

## Zweck
Die Danke-Seiten `danke_formular` und `danke_bot_formular` bringen ihr Robots-Meta selbst mit und brauchen keine Host-View `header.robots_disallow` (die nur in den Homepage-Projekten existiert und sonst ein 500 auslöste).

## Daten
- keine

## Regeln
### Randfälle
- **Randfall 1:** Host mit View `header.robots_disallow` (Homepage-Projekte) → die Danke-Seiten binden sie nicht mehr ein; es gilt AK1 unverändert.

### Weitere Regeln
- Robots-Tags, die das Host-Layout selbst ausgibt, unterdrückt das Paket nicht.

## Akzeptanzkriterien
- **AK1 — Danke-Seiten ohne Host-View:** Gegeben ein Host ohne View `header.robots_disallow`, wenn `danke-formular` oder `danke-bot-formular` aufgerufen wird, dann antwortet die Seite mit 200 und enthält genau ein `<meta name="robots" content="noindex, nofollow">`.

## Offene Punkte
- keine
