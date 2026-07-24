# OpenMeteo Wetter für Symcon

Eigenständiges Symcon-Modul mit nativer Wetterkachel und automatischer Variablenanlage. Das Modul ruft aktuelle Wetterdaten und eine stündliche Prognose direkt von Open-Meteo ab.

## Eigenschaften

- native Kachel für die Tile-Visualisierung
- aktuelle Temperatur, gefühlte Temperatur, Luftfeuchtigkeit und Wind
- konfigurierbare Anzeige von drei bis zwölf Prognosestunden
- aktuelle Wetter-, Niederschlags-, Wind- und Strahlungswerte
- vollständige stündliche Prognose als JSON
- eigener Aktualisierungstimer mit drei Abrufversuchen
- letzte gültige Daten bleiben bei kurzen Ausfällen erhalten
- keine Zugangsdaten für Open-Meteo erforderlich

## Kollisionsfreie Installation

Alle Variablen werden als Kinder der jeweiligen Modulinstanz angelegt. Das Modul verwendet keine festen Objekt-IDs und sucht nicht nach bestehenden Wettervariablen. Bereits vorhandene Skripte, Kategorien und Variablen werden deshalb weder überschrieben noch verändert.

Auch mehrere Instanzen sind möglich, beispielsweise für unterschiedliche Standorte. Jede Instanz besitzt ihren eigenen Variablensatz.

## Angelegte Variablen

- Außentemperatur
- Gefühlte Temperatur
- Relative Luftfeuchte
- Windgeschwindigkeit und Windrichtung
- Wettercode und Wetterlage
- Tag/Nacht
- Bewölkungsgrad
- Niederschlag und Regen
- horizontale, direkte und diffuse Strahlung
- Quellenzeit, Aktualisierungszeit, Gültigkeit und Fehlermeldung
- stündliche Prognose als JSON

## Konfiguration

- Breitengrad und Längengrad
- Zeitzone, beispielsweise `Europe/Berlin`
- Abrufintervall, mindestens 300 Sekunden
- drei bis zwölf sichtbare Prognosestunden

## Voraussetzungen

- Symcon ab Version 7.1
- Internetzugriff auf `api.open-meteo.com`

## Darstellung

Für eine vollständige Darstellung wird eine Kachelgröße von mindestens 3 × 3 Feldern empfohlen.

## Datenschutz

Das Modul überträgt Standortkoordinaten und Zeitzone an Open-Meteo.

## Lizenz

MIT
