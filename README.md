[![Aktuelle Version](https://img.shields.io/github/package-json/v/rrze-webteam/rrze-multisite-manager/main?label=Version)](https://github.com/RRZE-Webteam/rrze-multisite-manager) [![Release Version](https://img.shields.io/github/v/release/rrze-webteam/rrze-multisite-manager?label=Release+Version)](https://github.com/rrze-webteam/rrze-multisite-manager/releases/) [![GitHub License](https://img.shields.io/github/license/rrze-webteam/rrze-multisite-manager)](https://github.com/RRZE-Webteam/rrze-multisite-manager) [![GitHub issues](https://img.shields.io/github/issues/RRZE-Webteam/rrze-multisite-manager)](https://github.com/RRZE-Webteam/rrze-multisite-manager/issues)

# RRZE Multisite Manager

Verwaltungs- und Analysewerkzeug für WordPress-Multisite-Netzwerke. Das Plugin stellt zentrale Übersichten, technische Monitoring-Daten, zeitgesteuerte Analysen sowie Verwaltungsfunktionen für Websites, Plugins und Themes bereit.

## Contributors

* RRZE-Webteam, https://www.rrze.fau.de

## Copyright

GNU General Public License (GPL) Version 3

## Dokumentation

Die öffentliche Dokumentation und Endanwender-Hinweise liegen unter:

* https://www.wp.rrze.fau.de

## Feedback

* Issues und Feedback: https://github.com/RRZE-Webteam/rrze-multisite-manager/issues
* Kontakt: webmaster@rrze.fau.de

## Requirements

* WordPress ab 7.2
* PHP ab 8.3
* WordPress Multisite
* Node.js/npm nur für lokale Entwicklungs- und Build-Schritte

## External services

Der Server des Plugins nimmt keine Verbindung zu Diensten Dritter auf und nutzt keine Zugangsdaten externer APIs. Ausgehende Anfragen und Links:

* **Erreichbarkeitsprüfung der eigenen Websites:** Das Monitoring prüft per DNS und unauthentifiziertem HTTP-Aufruf die Domains der Websites im Netzwerk. Die Anfragen gehen vom WordPress-Server aus; zeitlich begrenzt, siehe [doc/runtime-state.md](doc/runtime-state.md#availability-monitoring).
* **TinEye** (Rückwärtssuche nach Bildern): optionaler Link in den Details einer Mediendatei. Erst nach einem Klick öffnet der Browser `tineye.com/search` mit der öffentlichen Bildadresse als Parameter. Nutzungsbedingungen: <https://tineye.com/terms>, Datenschutz: <https://tineye.com/privacy>.
* **Google-Suche:** optionaler Link in der Speicheranalyse zur Suche nach der öffentlichen Adresse einer möglicherweise verwaisten Datei. Erst nach einem Klick öffnet der Browser die Suche. Nutzungsbedingungen: <https://policies.google.com/terms>, Datenschutz: <https://policies.google.com/privacy>.

Einzelheiten und optionale Plugin-Integrationen: [doc/integrations.md](doc/integrations.md).

## Installation

* Plugin in das Verzeichnis `wp-content/plugins/rrze-multisite-manager/` legen
* Im Netzwerk aktivieren
* Bei Entwicklungsarbeiten generierte Dateien nicht direkt bearbeiten, sondern aus `src/` nach `build/` neu erzeugen

## Entwicklerdokumentation

Die technische Dokumentation zu Menü-Seiten, Klassen, Caches, Cron-Hooks, Optionen, Transients, Cookies und AJAX-Aktionen liegt in [doc/README.md](doc/README.md). Allgemeine Entwicklungs-, Build-, Test- und Übersetzungshinweise stehen in [doc/development.md](doc/development.md). Die zentrale Referenz für Laufzeitdaten und Scheduler ist [doc/runtime-state.md](doc/runtime-state.md). Für den Betrieb mit dem externen Cron-Service sowie den zweiphasigen Dashboard-Metriklauf sind dort auch Ablaufdarstellungen hinterlegt.
