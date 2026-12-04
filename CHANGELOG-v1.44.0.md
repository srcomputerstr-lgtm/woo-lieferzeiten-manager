# Changelog – Woo Lieferzeiten Manager 1.44.0

**Datum:** 04.12.2026  
**Basis:** 1.43.4 (`1d688ce88d417d7106c247f61fcafbe77ad0067e`)

## Neu

Abschaltbare Standard-Lieferzeit je dynamisch ausgewähltem Attributwert im bestehenden Bereich „Zeiteinstellungen“. Globale WooCommerce-Attribute und individuelle Produktattribute werden erkannt; keine feste Zuordnung von Attribut- oder Wertnamen.

Die Tabelle zeigt erkannte Werte, zugeordnete veröffentlichte Hauptprodukte und konfigurierbare Werktage. Varianten werden nicht doppelt als Hauptprodukte gezählt; fehlende Werte und unbenutzte globale Werte sind erkennbar. Ganze Zahlen von 0 bis 365 sind zulässig. 0 ist eine gültige Standardzeit, leer bedeutet keine eigene Zuordnung. Bei mehreren konfigurierten Treffern gilt die längste Zeit; ohne Treffer bleibt die globale Standard-Lieferzeit der Fallback.

## Konsistente Einbindung

Ein gemeinsamer Resolver ergänzt ausschließlich die bisherigen Standardzeit-Stellen: Calculator, tägliche Verfügbarkeitsberechnung, Produkt-/Varianten-Standardhinweise und Sicherheitshorizont der Einlagerungsprüfung. Varianten verwenden zuerst ihren eigenen ausgewählten Attributwert; bei fehlendem oder beliebigem Wert die Elternattribute.

Eine eigene Herkunftsmarkierung begrenzt die Aktualisierung bereits berechneter Standarddaten. Neue oder geänderte passende Zuordnungen werden nicht durch einen alten zukünftigen Standard-Cache verdeckt. 0 und das Entfernen beziehungsweise Deaktivieren einer zuvor wirksamen Zuordnung werden kontrolliert berücksichtigt. Keine pauschale Migration unmarkierter Produkte ohne aktive passende Zuordnung und keine Änderung manueller Datumsfelder oder Produkt-Lieferzeitwerte durch den neuen Resolver.

## Schutz und unveränderte Bereiche

Die neue Konfiguration liegt in einer getrennten Option. Speicherung ist mit dem bestehenden Admin-Nonce und `manage_woocommerce` geschützt; neue Zeiten werden vor Einstellungsänderungen validiert. Andere Backend-Tabs überschreiben die Zuordnung nicht. Standardmäßig bleibt die Funktion ausgeschaltet.

Ausreichender Bestand, gültige manuelle Verfügbarkeitsdaten und positive eigene Produkt-Lieferzeiten behalten ihre bestehende Bedeutung. Explizite REST-Produktangaben, Versand-/Expressregeln, Zuschläge einschließlich Maß- und Warenkorb-Ausschlüssen, Einlagerungs-/Produkt-SKUs, Zahlungsfreigaben und gespeicherte Bestelltermine werden nicht umgebaut. Bearbeitungs-/Transitzeit sowie die vorhandene Kalenderarithmetik bleiben bestehen.

## Prüfung und Installation

Die Release-ZIP enthält den bisherigen Pluginordner `woo-lieferzeiten-manager/` und Version 1.44.0. Konkrete lokale Testzahlen und Grenzen stehen im mitgelieferten Testbericht. Keine Live-Shop-Installation vorgenommen. Vor Einschalten der neuen Funktion ist eine Prüfung mit den tatsächlichen Shopdaten und Drittplugins auf einer Shopkopie empfohlen.
