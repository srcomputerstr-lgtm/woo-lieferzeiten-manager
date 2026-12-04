# Standard-Lieferzeit je Attributwert – Version 1.44.0

## Einrichtung

Vor dem Update die bisherige Plugin-ZIP und ein aktuelles Shop-/Datenbankbackup sichern. Die ZIP `woo-lieferzeiten-manager-v1.44.0.zip` unter **Plugins → Installieren → Plugin hochladen** installieren und die vorhandene Version ersetzen. Nicht parallel ein zweites gleichnamiges Plugin aktivieren. Die neue Zuordnung ist nach dem Update zunächst **deaktiviert**; ohne Aktivierung bleibt der bisherige globale Standard maßgeblich.

Unter **WooCommerce → Einstellungen → Versand → MEGA Versandmanager → Zeiteinstellungen** bleibt das vorhandene Feld **Standard-Lieferzeit** bestehen. Im neuen Bereich die attributabhängige Standard-Lieferzeit aktivieren und das gewünschte Attribut auswählen. Globale WooCommerce-Attribute und individuelle Produktattribute werden dynamisch erkannt. Es gibt keine fest programmierten Namen wie „lagerstatus“, „Bestellware“ oder „Lagerware“.

Die Tabelle zeigt die erkannten Attributwerte, die Anzahl zugeordneter Produkte und das Eingabefeld für die Standard-Lieferzeit. Die gewünschten Zeiten eintragen und die Einstellungen speichern. Anschließend die Seite neu laden und die gespeicherte Auswahl prüfen.

## Bedeutung der Eingaben

- **Ganze Zahl von 0 bis 365:** Anzahl der Werktage bis zur Produktverfügbarkeit. Der vorhandene Werktags- und Feiertagskalender gilt weiterhin.
- **0:** Keine zusätzliche Wartezeit bis zur Verfügbarkeit. Bearbeitungs- und Versandzeit werden dadurch nicht aufgehoben.
- **Leeres Feld:** Keine eigene Standardzeit für diesen Wert.
- **Keine passende ausgefüllte Zuordnung oder Zuordnung deaktiviert:** Der bisherige globale Standard wird verwendet.
- **Mehrere passende ausgefüllte Werte:** Die längste konfigurierte Zeit gilt, nicht die Summe. Der globale Standard wird nicht zusätzlich in dieses Maximum eingemischt.

Ein Produkt mit den Werten A und B, für die 2 und 8 Werktage eingetragen sind, verwendet daher 8 Werktage. Ist nur A mit 2 Werktagen ausgefüllt, verwendet es 2 Werktage – auch wenn der globale Standard höher ist.

## Welche Produkte werden gezählt?

Gezählt werden **veröffentlichte Hauptprodukte**, nicht Lagerbestände oder Stückzahlen. Ein Hauptprodukt zählt je Wert höchstens einmal. Varianten werden nicht als zusätzliche Hauptprodukte gezählt; erkannte eigene Variantenwerte werden ihrem veröffentlichten Hauptprodukt zugerechnet. Ein Produkt mit mehreren Werten kann deshalb in mehreren Tabellenzeilen erscheinen. Die Summe aller Zeilenzahlen muss nicht der Gesamtproduktzahl entsprechen.

Unbenutzte globale Attributwerte können mit 0 Produkten erscheinen. Produkte ohne Wert beim gewählten Attribut werden gesondert ausgewiesen und verwenden den globalen Standard. Die Statistik bezieht sich auf die lokale Shop-Datenbank im Backend, nicht auf eine vermutete vollständige Zuordnung aller Produkte.

## Bestehende Prioritäten

Ausreichender vorhandener Bestand und ein gültiges manuelles „Lieferbar ab“-Datum behalten ihre bisherige höhere Priorität. Positive produktspezifische Lieferzeiten haben Vorrang vor Standardzeiten. Eine produktspezifisch gespeicherte 0 bleibt wie bisher ein Rückgriff auf den Standard; sie wird durch dieses Update nicht neu als produktspezifischer Override ausgelegt.

Das berechnete Verfügbarkeitsdatum bleibt Bestandteil der vorhandenen Berechnung. Bei einer aktiven passenden Attributzuordnung wird der dazugehörige berechnete Datums-Cache kontrolliert an die neue Standardzeit angepasst. Dies verhindert, dass ein altes zukünftiges Standarddatum die neue Zuordnung bis zum nächsten Cronlauf verdeckt. Dabei werden weder das manuelle Verfügbarkeitsdatum noch die eigene Produkt-Lieferzeit überschrieben. Bei Deaktivierung beziehungsweise Entfernung einer zuvor wirksamen Zuordnung wird für diese markierten Daten wieder der verbleibende Produkt-/Globalstandard hergestellt. Unmarkierte Produkte ohne passende aktive Zuordnung werden nicht pauschal migriert.

Produktanzeige, Warenkorb/Checkout und die Einlagerungsprüfung beziehen ihre Verfügbarkeit über denselben bestehenden Calculator. Der tägliche Verfügbarkeits-Cron und die Standardhinweise im Produkt-/Varianteneditor berücksichtigen ebenfalls die Zuordnung. Expressregeln, Zuschläge, Zahlungsfreigaben, Einlagerungs-SKUs und bereits gespeicherte Bestelltermine werden nicht umgebaut.

## Hinweise zu Attributänderungen und API

Die Auswahl richtet sich nach dem normalisierten internen Attributnamen; das Präfix `pa_` globaler WooCommerce-Attribute wird dabei entfernt. Globale und individuelle Attribute mit demselben normalisierten Schlüssel werden zusammengefasst. Unterschiedliche interne Schlüssel bleiben unterschiedliche Attribute, auch wenn ihre sichtbaren Beschriftungen ähnlich sind.

Die Zeiten werden über die normalisierte menschliche Wertbezeichnung zugeordnet, nicht über fest programmierte Term-Slugs. Wird ein Wert umbenannt oder ein anderes Attribut ausgewählt, die Tabelle und die zugehörigen Zeiten erneut prüfen. Ein neuer, noch nicht konfigurierter Wert fällt ohne einen anderen konfigurierten Treffer auf den globalen Standard zurück.

Die bestehenden REST-Schreibschnittstellen für explizite Produkt-Lieferzeiten behalten ihre bisherige Bedeutung. Insbesondere kann eine explizite Zeit über bestimmte ID-Routen weiterhin zusätzlich ein manuelles Verfügbarkeitsdatum setzen. Ein solches gültiges manuelles Datum hat Vorrang vor der neuen Standardzuordnung; das Update verändert diese API-Semantik nicht.

Die neue Attributzuordnung wird getrennt in der WordPress-Datenbank gespeichert. Der bisherige JSON-Export der allgemeinen Plugin-Einstellungen wird nicht erweitert und enthält diese neue getrennte Option daher nicht. Für ein vollständiges Backup beziehungsweise die Übernahme auf eine Shopkopie auch die Datenbank sichern; nicht allein auf den bisherigen JSON-Einstellungsexport verlassen.

## Vor dem produktiven Einsatz

Zuerst auf einer Shopkopie prüfen: je einen Artikel pro Wert, einen Artikel ohne Zuordnung, ein Produkt mit eigener positiver Lieferzeit, eine Variante und ein Produkt mit manuellem Verfügbarkeitsdatum. Produktseite und Warenkorb vergleichen. Danach Cron sowie Checkout einschließlich Einlagerung, Express und verwendeter Zahlungsarten mit einer Testbestellung prüfen. Erst anschließend die neue Zuordnung im produktiven Shop einschalten.

Es wurde kein Zugriff auf oder Update von mega-holz.de vorgenommen. Lokale Tests können die konkreten Shopdaten, das Theme, Caches und sämtliche Fremdplugins nicht vollständig abdecken.
