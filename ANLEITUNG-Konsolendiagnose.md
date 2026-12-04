# WLM 1.44.1 – Konsolendiagnose der Verfügbarkeit

## Zweck und Grenzen

Diese Version ergänzt eine gezielte Diagnose. Sie behebt noch keine vermutete Ursache der identischen Verfügbarkeitsdaten. Die bestehende Berechnung, ihre Prioritäten, der Attributresolver sowie die bisherigen öffentlichen AJAX-/REST-Antworten bleiben inhaltlich unverändert.

Die Diagnose zeigt einerseits die **aktuell aufgelöste Attribut-/Lieferzeitkonfiguration** und andererseits die **tatsächlich durchlaufene Verfügbarkeitsentscheidung**. Das ist wichtig: Ein gespeichertes berechnetes Datum beweist allein nicht, mit welcher historischen Tageszahl es entstanden ist.

## Installation

1. Wie bei einem produktiven Pluginupdate üblich zunächst ein aktuelles Backup sichern.
2. Die ZIP `woo-lieferzeiten-manager-v1.44.1.zip` über **Plugins → Installieren → Plugin hochladen** installieren und die bestehende Version ersetzen. Der ZIP-Hauptordner bleibt `woo-lieferzeiten-manager`; keine zweite Plugininstallation anlegen.
3. Prüfen, dass WordPress die Version **1.44.1** als aktive Version zeigt.
4. Im selben Browser als WordPress-Administrator angemeldet die betreffende Produktseite öffnen und mit **Strg+F5** neu laden.

Es müssen keine Lieferzeit-Einstellungen geändert werden. Der bisherige globale Debugmodus muss nicht eingeschaltet werden.

## Aktuelle Auswahl prüfen

Zuerst alle Variantenmerkmale und die gewünschte Menge einstellen. Warten, bis das normale Lieferpanel aktualisiert wurde. Dann **F12 → Konsole** öffnen und ausführen:

```javascript
await wlmDiagnose();
```

Die Ausgabe beginnt mit `WLM-Diagnose:` und enthält den vollständigen JSON-Bericht. Anschließend die zweite Größe/Menge wählen, auf die normale Aktualisierung warten und denselben Befehl erneut ausführen.

Für die Zwischenablage kann in der Chrome-/Edge-Entwicklerkonsole stattdessen einmalig Folgendes ausgeführt werden:

```javascript
const wlmBericht = await wlmDiagnose();
if (wlmBericht) copy(JSON.stringify(wlmBericht, null, 2));
```

Diesen `const`-Namen nicht nochmals in derselben Konsole deklarieren; für eine weitere Ausgabe einfach `await wlmDiagnose()` verwenden oder einen anderen Namen wählen.

### Optional: bekannte IDs ausdrücklich abfragen

Auf einer Produktseite, auf der der Administratorenhelfer geladen wurde:

```javascript
await wlmDiagnose({product_id: 137685, variation_id: 137688, quantity: 1});
await wlmDiagnose({product_id: 137685, variation_id: 137693, quantity: 250});
```

Die expliziten Parameter bestimmen die Serverberechnung. Sie müssen nicht der gerade sichtbaren Browserauswahl entsprechen; in diesem Fall ist der sichtbare Paneltext **kein direkter Vergleich** zur ausdrücklich abgefragten Variante. Das Formular und seine Auswahl werden vom Helfer nicht geändert.

Bei mehreren sichtbaren Produktformularen muss das gewünschte Formular eindeutig mit `form` angegeben werden, beispielsweise mit einem passenden CSS-Selektor. Der Helfer wählt dann nicht stillschweigend das erste möglicherweise falsche Formular.

## Entscheidende Felder

Der Serverbericht steht unter **`server.data`**. Die Browserauswahl und die sichtbaren Paneltexte werden getrennt protokolliert.

| Feld unter `server.data` | Bedeutung |
|---|---|
| `request` | Tatsächlich angefragtes Hauptprodukt, Variante und Menge |
| `product.stock_quantity` | Tatsächlicher Bestand, nicht die eventuell begrenzte Kundenanzeige |
| `attribute.enabled` / `attribute.attribute` | Ob das Mapping aktiviert ist und welches logische Attribut konfiguriert wurde |
| `attribute.attribute_value_source` | `variation`, `parent`, `product` oder `none`: woher der Resolver den Attributwert bezieht |
| `attribute.attribute_value_product_id` | ID dieses Herkunftsprodukts |
| `attribute.native_variation_attributes` | Von WooCommerce tatsächlich geladene native Variantenattribute |
| `attribute.parent_values` | Werte am Hauptprodukt als zusätzlicher Kontext |
| `attribute.observed_values` | Beobachtete Resolverwerte, auch bei deaktiviertem Mapping; dann nicht automatisch angewendet |
| `attribute.resolved_values` | Für die aktuelle Standardauflösung berücksichtigte Wertnamen |
| `attribute.mapping_matches` | Zuordnung je Wertname; `configured: false` bedeutet keine ausgefüllte Tageszuordnung, `days: 0` ist dagegen eine gültige Zuordnung |
| `attribute.standard_source` / `attribute.standard_days` | Attributstandard oder globaler Rückfall und aktuell aufgelöste Standardtage |
| `attribute.global_default_days` | Globaler Standard als Vergleich |
| `attribute.effective_lead_time_source` / `attribute.effective_lead_time_days` | Aktuelle Lieferzeitquelle/-tage einschließlich eines positiven eigenen Produkt-/Variantenwerts; das bedeutet noch nicht, dass ein vorrangiges Datum unberücksichtigt bleibt |
| `metadata_before` / `metadata_after` | Eigene Tage, manuelles Datum, berechnetes Datum und Cachemarker vor/nach der normalen Berechnung |
| `attribute.current_cache_source` | Heutige Cacheberechtigung, Quelltage und Quellsignatur aus dem bestehenden Cachehelper |
| `cache_marker_matches_current_source_before` / `cache_marker_matches_current_source_after` | Ob der gespeicherte Marker zur aktuellen Quellsignatur passt |
| `availability_decisions` | Direkte Beobachtung der tatsächlich erreichten Rückgabestellen des Calculators |
| `delivery_window.stock_status` | Lageranzeige einschließlich des tatsächlich errechneten Wiederverfügbarkeitsdatums für die angefragte Menge |
| `delivery_window.window_formatted` | Lieferzeitfenster einschließlich bestehender Bearbeitungs-/Transportberechnung |

`availability_decisions` kann mehrere Einträge enthalten, weil der bestehende Calculator sowohl das Lieferfenster als auch den Lagertext berechnet. Es wird keine zweite Entscheidungslogik nachgebaut.

### Tatsächlich beobachtete Entscheidungsquellen

- `sufficient_stock`: Bestand reicht für die angefragte Menge.
- `manual_date`: Ein gültiges manuelles Verfügbarkeitsdatum wurde verwendet.
- `calculated_date`: Das gespeicherte berechnete Datum nach der normalen Cacheprüfung wurde verwendet.
- `product_lead_time`: Die positive eigene Lieferzeit wurde unmittelbar zur Berechnung verwendet.
- `standard_lead_time`: Die aufgelöste Standardzeit wurde unmittelbar verwendet; die Tageszahl steht im Eintrag unter `lead_time_days_used`.
- `immediate_fallback`: Es gab keine positive anzuwendende Tageszeit; der Sofort-Fallback wurde erreicht.

Bei `manual_date`, `calculated_date` und `sufficient_stock` ist `lead_time_days_used` bewusst **null**. Insbesondere dürfen bei einem alten berechneten Datum nicht heutige Standardtage als nachgewiesene historische Rechengrundlage ausgegeben werden.

## Besonders wichtig bei Varianten

Ein eigener nichtleerer nativer Variantenwert für das konfigurierte Attribut hat Vorrang. Fehlt er, liest der unveränderte Resolver die entsprechenden Werte des Hauptprodukts. Unterschiedliche Lagerbestände ändern nicht automatisch das Attribut zwischen „Lagerware“ und „Bestellware“.

`raw_variant_attribute_data` zeigt zusätzlich möglicherweise importierte Rohdaten: passende `attribute_*`-Metas, passende individuelle `_product_attributes`-Einträge und direkte globale Termzuordnungen an der Variante. **Solche Rohdaten sind nicht automatisch native, vom bestehenden Resolver verwendete WooCommerce-Variantenattribute.** Sie werden zur Untersuchung sichtbar gemacht, nicht stillschweigend neu in die Berechnung aufgenommen.

## Zugriffsschutz und Auswirkungen

- Nur angemeldete Benutzer mit der Administratorberechtigung `manage_options` erhalten den Konsolenhelfer und dürfen die Route ausführen.
- Der Server prüft diese Berechtigung unabhängig vom sichtbaren Skript und zusätzlich eine eigene Diagnose-Nonce. Die normale öffentliche Frontend-Nonce reicht nicht.
- Keine neue öffentliche REST-Route und kein `nopriv`-Diagnosehandler.
- Keine automatischen Diagnoseanfragen, dauerhafte Debugoption, Debugbox oder Änderung vorhandener Varianten-/Mengenhandler.
- Die Diagnose bietet keine Setter. Sie ruft die **normale Berechnung** auf; diese kann wie bisher ungültige/veraltete manuelle Datumswerte bereinigen oder berechtigte berechnete Cachewerte aktualisieren. Deshalb stehen die Metadaten vor und nach der Berechnung im Bericht. Ein absolut schreibfreier Aufruf der normalen Berechnung wird nicht behauptet.
- Es werden keine Bestellungen angelegt, Lagerbestände geändert oder Lieferzeitoptionen gespeichert.
- Die Ausgabe enthält Produktdaten wie Bestand und SKU, aber keine Zugangsdaten/Nonces. Den Bericht nur mit den Personen teilen, die an der Diagnose beteiligt sind.

## Wenn der Befehl nicht verfügbar ist

Bei `wlmDiagnose is not defined` die aktive Pluginversion, Administratoranmeldung und Produktseite prüfen und die Seite vollständig neu laden. Ein alter oder falsch zwischengespeicherter Seitenstand kann den neuen Helfer noch nicht enthalten.

Bei HTTP 403 erneut anmelden bzw. die Produktseite neu laden, damit die benutzergebundene Diagnose-Nonce erneuert wird. Eine Shop-Manager-Rolle ohne `manage_options` ist absichtlich nicht freigeschaltet.

Während der Anfrage die Auswahl möglichst nicht ändern. Falls sie sich dennoch ändert, kennzeichnet der Helfer dies ausdrücklich; die Serverantwort gehört dann zur Auswahl **vor** der Anfrage.
