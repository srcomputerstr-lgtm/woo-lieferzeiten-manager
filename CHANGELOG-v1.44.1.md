# Woo Lieferzeiten Manager 1.44.1

**Datum:** 04.12.2026  
**Ausgangsversion:** 1.44.0  
**Umfang:** Geschützte Konsolendiagnose; noch keine Fehlerkorrektur auf Verdacht.

## Ergänzt

- Manueller Konsolenbefehl `await wlmDiagnose()` auf Produktseiten für angemeldete Administratoren mit `manage_options`.
- Separate AJAX-Aktion `wlm_diagnose_product_window` mit eigener Nonce, Administratorprüfung, POST- und Eingabevalidierung sowie Prüfung der Hauptprodukt-/Variantenbeziehung. Kein öffentlicher Diagnosehandler.
- Attributname, tatsächlich aufgelöste Wertnamen, Herkunft Variante/Hauptprodukt, Zuordnungstreffer, aktuelle Standard-/Effektivtage und globaler Rückfallwert aus dem bestehenden Resolver.
- Direkte Beobachtung der sechs bestehenden Verfügbarkeits-Rückgabestellen im Calculator, einschließlich tatsächlich angefragter Menge und unmittelbar verwendeter Tageszahl, sofern dieser Pfad überhaupt eine Tageszahl verwendet.
- Eigene Lieferzeit, manuelles und berechnetes Datum sowie Cachemarker vor und nach der normalen Berechnung. Aktuelle Konfiguration und historische Cacheherkunft werden nicht gleichgesetzt.
- Getrennte Sicht auf möglicherweise importierte nichtnative Variantenattributdaten, ohne sie neu als Berechnungsgrundlage einzuführen.
- Eindeutige Formularauswahl, vollständiger JSON-Konsolenbericht und Hinweis, wenn die Browserauswahl während einer Anfrage geändert wird.

## Bewusst unverändert

- Bisherige Prioritäten und Kalender-/Werktagsarithmetik.
- Bestehender Attributresolver, Cacheberechtigung und Cacheaktualisierungsregeln.
- Öffentliche Frontend-AJAX- und REST-Antworten; bisherige Varianten- und Mengenhandler.
- Versand, Express, Zuschläge, Warenkorb/Checkout, Einlagerung, Zahlungsfreigaben, SKUs, Bestellungen und Cronlogik.
- Keine neuen Options- oder Metadaten-Setter, keine automatische Diagnoseabfrage und keine Debugbox.

Die normale Berechnung kann wie bisher abgelaufene/ungültige manuelle Datumswerte bereinigen und berechtigte berechnete Cachewerte aktualisieren. Die Diagnose beobachtet diese normalen Abläufe; sie ist keine Garantie für eine vollständig schreibfreie normale Berechnung.

## Verwendung

Nach dem Update als Administrator die Produktseite mit Strg+F5 neu laden, Variante und Menge wählen, die normale Aktualisierung abwarten und ausführen:

```javascript
await wlmDiagnose();
```

Für die zweite Auswahl wiederholen und beide vollständigen Ausgaben vergleichen bzw. zur weiteren Ursachenanalyse bereitstellen. Einrichtung und Felder sind in `ANLEITUNG-Konsolendiagnose.md` erklärt.
