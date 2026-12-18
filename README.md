# IT & ITSM Event-Kalender (PAAN-Group Consulting)

Kuratierter, automatisch aktualisierter Kalender für **ITSM/ESM-, KI-, Cloud-, Security- und Digital-Transformation-Veranstaltungen**. Der Schwerpunkt liegt auf der DACH-Region, ergänzt um relevante Events aus Europa und einige internationale Flaggschiff-Events.

| Ergebnis | Datei |
|---|---|
| Kalender-Website (GitHub Pages, Deutsch/Englisch) | `docs/index.html` |
| ICS-Feed, alle Events | `docs/events.ics` |
| ICS-Feed, nur ITSM/ESM | `docs/events-itsm.ics` |
| ICS-Feed, nur DACH | `docs/events-dach.ics` |
| Tabellarische Übersicht | `EVENTS.md` |
| Excel-Liste (Events, Beobachtungsliste, Kennzahlen) | `docs/events.xlsx` |
| Datenbasis (Single Source of Truth) | `data/events.yaml` |
| Events ohne bestätigten Termin | `data/watchlist.yaml` |
| Crawler-Quellen | `data/sources.yaml` |

## Architektur

```
data/sources.yaml ─┐
data/watchlist.yaml┴─► scripts/crawl.py ──► data/events.yaml ──► scripts/build.py ──► docs/*.ics, events.json, EVENTS.md
                       (JSON-LD / ICS /       (kuratiert,           (Validierung,          │
                        KI-Extraktion)         Review per PR)        Feeds, Website-Daten)  ▼
                                                                                    GitHub Pages ──► Google Kalender (Abo)
```

**Governance:** Der Crawler veröffentlicht nichts selbst. Er öffnet einen **Pull Request** mit allen neuen und geänderten Events plus einem Crawl-Report, aber nur, wenn sich Veranstaltungsdaten tatsächlich geändert haben; ein Lauf ohne Änderungen erzeugt keinen PR (identische Daten ergeben byte-identische Dateien). Den Crawl-Report mit allen Prüfhinweisen zeigt jeder Lauf zusätzlich in seiner Zusammenfassung unter „Actions“. Erst wenn Sie den PR mergen, landen die Änderungen im Kalender. Bestätigte Termine überschreibt er nie automatisch, sondern meldet Abweichungen nur als Prüfhinweis. Vorläufige Termine aktualisiert und bestätigt er nur aus strukturierten Daten des Veranstalters (iCal, JSON-LD), nie aus der KI-Extraktion. Eine Quelle, deren Inhalt sich nicht auswerten lässt, wird protokolliert und übersprungen; der Crawl-Report zählt sie unter „Fehlgeschlagene Quellen“.

Pro Quelle läuft die Extraktion in drei Stufen:
1. **iCalendar-Feeds** werden direkt gelesen.
2. **schema.org/JSON-LD-Events** werden strukturiert aus dem HTML gelesen.
3. **KI-Extraktion** mit dem Claude API und strukturierter Ausgabe: nur wenn Stufe 1 und 2 nichts liefern und das Secret `ANTHROPIC_API_KEY` gesetzt ist. Events aus dieser Stufe werden als `tentative` markiert, bis Sie sie freigeben. Serverseitige Refusal-Fallbacks sind aktiviert (`fallbacks: "default"`).

**Website:** Zweisprachig (DE/EN, Umschalter oben rechts oder `?lang=en`), Kalenderansicht (Standard) und Listenansicht mit 5 Veranstaltungen pro Seite, Filter nach Zeitraum, Relevanz, Region (inkl. „Nur Deutschland“), Thema, Format und Status.

**LinkedIn:** Event-Seiten und Posts erfordern einen Login, und automatisiertes Auslesen widerspricht den Nutzungsbedingungen. LinkedIn fließt daher nur über die Websuche und manuelle Ergänzungen ein.

## Einbettung als iFrame (sicher)

Den folgenden Block vollständig in die Zielseite einfügen, z. B. in WordPress/Elementor in ein **HTML-Widget** (Speichern als Administrator, sonst entfernt WordPress das iFrame):

```html
<style>
  #pgc-calendar{width:100%;height:1400px;border:0;display:block}
  @media (max-width:767px){#pgc-calendar{height:2400px}} /* nur Rückfall, falls das Skript nicht läuft */
</style>
<iframe id="pgc-calendar"
  src="https://filon123.github.io/itsm-event-calendar/?lang=de&amp;embed=1"
  title="IT &amp; ITSM Event-Kalender" loading="lazy" referrerpolicy="no-referrer"
  sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-downloads"></iframe>
<script>
(function () {
  var GAP = 16; // Abstand des Event-Dialogs zum Bildschirmrand bzw. zu fixierten Leisten
  // Fixierte Leisten am oberen/unteren Rand messen (Sticky-Header, WordPress-Adminleiste, Cookie-Banner),
  // damit der Dialog nicht darunter verschwindet
  function cover(frame, y, edge) {
    var size = 0, vh = window.innerHeight;
    document.elementsFromPoint(window.innerWidth / 2, y).forEach(function (el) {
      var pos = getComputedStyle(el).position, r = el.getBoundingClientRect();
      if ((pos === "fixed" || pos === "sticky") && !el.contains(frame) && r.height < vh / 2)
        size = Math.max(size, edge === "top" ? r.bottom : vh - r.top);
    });
    return size;
  }
  window.addEventListener("message", function (e) {
    // Erst hier suchen: Cookie-Tools fügen das iFrame oft erst nach der Einwilligung ein
    var frame = document.getElementById("pgc-calendar"), d = e.data;
    // In der Sandbox ist e.origin "null", deshalb wird das absendende Fenster geprüft
    if (!frame || e.source !== frame.contentWindow || !d || d.source !== "pgc-calendar") return;
    if (d.type === "height" && typeof d.height === "number" && d.height > 200 && d.height < 50000) {
      frame.style.height = Math.ceil(d.height) + "px";              // Höhe automatisch anpassen
    } else if (d.type === "reveal" && typeof d.top === "number" && typeof d.bottom === "number") {
      var r = frame.getBoundingClientRect(), top = r.top + d.top, bottom = r.top + d.bottom;
      var vh = window.innerHeight;
      var min = cover(frame, 1, "top") + GAP, max = vh - cover(frame, vh - 1, "bottom");
      if (top < min || bottom > max) {                               // Event-Dialog ins Bild scrollen
        var delta = (top < min || bottom - top > max - min) ? top - min : bottom - max + GAP;
        window.scrollBy({ top: delta, behavior: "smooth" });
      }
    }
  });
})();
</script>
```

- `?lang=de` / `?lang=en` legt die Startsprache fest (bei WPML/Polylang je Übersetzung ein eigenes Widget).
- Die Content-Security-Policy in `docs/index.html` nennt die eigene Adresse (`connect-src … https://filon123.github.io/itsm-event-calendar/`). Zieht das Repository um, muss sie mitgeändert werden, sonst lädt Safari im iFrame keine Veranstaltungen („0 von 0“).
- `&embed=1` blendet Logo, Titel und Untertitel des Kalenders aus, weil die Zielseite ihr eigenes Branding hat. Sprachumschalter, Stand und Haftungshinweis bleiben sichtbar.
- Das Skript passt die Höhe des iFrames an den Inhalt an (keine doppelte Scrollleiste) und scrollt den Detail-Dialog eines Events ins Bild. Fixierte Leisten (Sticky-Header, WordPress-Adminleiste, Cookie-Banner) erkennt es selbst, der Dialog landet nicht darunter. Der Kalender sendet dafür nur Layout-Zahlen per `postMessage`. Ohne das Skript bleibt das iFrame bei der festen Höhe und funktioniert trotzdem.
- Caching-/Optimierungs-Plugins (z. B. „JavaScript verzögern“, Lazy Load für iFrames): Falls der Kalender leer bleibt oder die Höhe nicht mitwächst, dieses iFrame und das Inline-Skript dort ausnehmen. Sendet die Website eine eigene Content-Security-Policy, muss `frame-src` die Domain `https://filon123.github.io` erlauben.
- Datenschutz: Das iFrame lädt von `github.io`; die IP-Adresse der Besucher geht damit an GitHub (Microsoft). In der Datenschutzerklärung erwähnen oder das iFrame erst nach Einwilligung laden (Content-Blocker des Cookie-Tools). Das Skript funktioniert auch, wenn das Cookie-Tool das iFrame erst später einfügt; es muss dabei nur die `id="pgc-calendar"` behalten.

Details, Bedrohungsmodell, Testergebnisse und verbleibende Empfehlungen: siehe [`SECURITY.md`](SECURITY.md).
Sicherheitstests: `python -m pytest -q tests` und `node tests/frontend_security.test.js`.

## Nächste Veranstaltung auf anderen Seiten (WordPress-Plugin)

Das Plugin [`wordpress/pgc-next-event.zip`](wordpress/pgc-next-event.zip) stellt den Shortcode `[pgc_next_event]` bereit. Er zeigt eine kompakte Kachel im Rahmen der Beitragskarten, z. B. in der Seitenleiste der Seite „Dienstleistungen“: Überschrift „IT & ITSM Veranstaltungen“ mit Link „Alle >“ zum Kalender, darunter die nächsten 3 Veranstaltungen, je eine Zeile mit Datum („06 JAN 2027“) und Titel (Link zur Website der Veranstaltung, neuer Tab; lange Titel höchstens zweizeilig). Es erscheinen Veranstaltungen, die heute oder später beginnen.

**So funktioniert es:** Der WordPress-Server lädt `events.json` von GitHub Pages, merkt sich die kommenden Veranstaltungen 6 Stunden lang und gibt die nächsten als fertiges HTML aus. Besucher stellen dabei keine Verbindung zu GitHub her (anders als beim iFrame, daher kein Einwilligungsthema), die Kachel ist sofort sichtbar und für Suchmaschinen lesbar. Ist GitHub nicht erreichbar, zeigt das Plugin die zuletzt geladenen Daten. Passt keine Veranstaltung, erscheint nichts; gibt es weniger als 3, zeigt die Kachel entsprechend weniger Zeilen. Das Plugin hat keine Einstellungsseite und keine Schnittstellen, über die jemand etwas in WordPress ändern könnte.

**Installation:**

1. `wordpress/pgc-next-event.zip` herunterladen (auf GitHub die Datei öffnen → „Download raw file“).
2. WordPress: **Plugins → Neues Plugin hinzufügen → Plugin hochladen** → Zip auswählen → **Jetzt installieren** → **Aktivieren**.
3. Elementor: Seite „Dienstleistungen“ bearbeiten → das Widget **Shortcode** in den rechten, mitlaufenden Container der Seitenleiste ziehen (z. B. über das Loop-Grid) → `[pgc_next_event]` eintragen → **Aktualisieren**. Auf der englischen Seite (`/en/services/`) genauso; Überschrift („IT & ITSM Events“), Monatsnamen und Kalender-Link richten sich nach Polylang.
4. Die Seitenleiste ist auf Tablet und Smartphone ausgeblendet. Soll die Kachel dort ebenfalls erscheinen, ein zweites Shortcode-Widget im mobilen Teil der Seite platzieren.

| Option | Wirkung |
|---|---|
| `count="5"` | Anzahl der Veranstaltungen (1–10, Standard 3) |
| `relevance="core"` | Nur ITSM/ESM-Veranstaltungen (`core`, `related`, `peripheral`; mehrere mit Komma) |
| `region="DACH"` | Nur eine Region (`DACH`, `Europe`, `Online`, `International`; mehrere mit Komma) |
| `heading="Nächste Termine"` | Andere Überschrift |
| `link="/…/"` | Anderes Ziel für „Alle“ (Standard: Kalenderseite der jeweiligen Sprache) |

Gestaltung: Farben und Schrift kommen aus den globalen Elementor-Einstellungen; Feinheiten lassen sich per CSS über die Klassen `.pgc-ne`, `.pgc-ne-heading`, `.pgc-ne-all`, `.pgc-ne-date` und `.pgc-ne-event` anpassen.

Änderungen am Plugin: danach `python scripts/package_plugin.py` ausführen (ein Test prüft, dass das Zip aktuell ist) und das neue Zip genauso hochladen; WordPress bietet an, die installierte Version zu ersetzen. Die Laufzeittests in einem echten WordPress beschreibt `tests/wordpress/run.php`. Zieht das Repository um, muss `PGC_NE_SOURCE` im Plugin zusammen mit der Content-Security-Policy geändert werden (ebenfalls per Test geprüft).

## Einrichtung (einmalig)

1. **Branch mergen:** Den Branch `claude/event-calendar-web-crawler-eajf14` nach `main` mergen.
2. **GitHub Pages aktivieren:** Settings → Pages → Source „Deploy from a branch“ → `main` / `/docs`.
3. **Optional, KI-Extraktion:** Settings → Secrets and variables → Actions → `ANTHROPIC_API_KEY` anlegen. Das Modell ist per Umgebungsvariable `CLAUDE_MODEL` überschreibbar.
4. **Actions-Berechtigung:** Settings → Actions → General → „Allow GitHub Actions to create and approve pull requests“ aktivieren.
5. **Google Kalender abonnieren:** Auf der Website „In Google Kalender abonnieren“ klicken, oder in Google Kalender „Weitere Kalender → Per URL“ wählen und die Feed-URL `https://<user>.github.io/<repo>/events.ics` eintragen.
   *Hinweis:* Google aktualisiert abonnierte Kalender nur alle 12–24 Stunden.

> **Sichtbarkeit:** GitHub Pages ist öffentlich, auch bei privaten Repos (außer mit GitHub Enterprise). Die Daten enthalten nur öffentliche Veranstaltungen.

## Pflege

- **Event manuell ergänzen oder korrigieren:** Eintrag in `data/events.yaml` bearbeiten (Felder siehe bestehende Einträge). Nach dem Push nach `main` baut der Workflow `build.yml` die Feeds neu.
- **Neue Quelle:** Eintrag in `data/sources.yaml` hinzufügen.
- **Termin bestätigt:** Event aus `data/watchlist.yaml` nach `data/events.yaml` verschieben.
- **Lokal bauen:** `pip install -r requirements.txt && cd scripts && python build.py`
- **Lokal crawlen:** `cd scripts && python crawl.py` (mit `ANTHROPIC_API_KEY` inklusive KI-Extraktion)
- **Bestehende .ics importieren:** `cd scripts && python import_ics.py <datei.ics>` gibt YAML-Einträge aus.

Stabile UIDs: Events aus der ursprünglichen Datei `EU_IT_Event_Crawl_v5.ics` behalten ihre UIDs. Wer diese Datei bereits in Google importiert hat, bekommt beim Abo deshalb keine Dubletten innerhalb desselben Kalenders. Ein Abo ist allerdings immer ein eigener Kalender. Den alten Import sollten Sie daher löschen, sobald das Abo aktiv ist.

## Datenmodell (`data/events.yaml`)

| Feld | Bedeutung |
|---|---|
| `id` | Stabile ID (Slug), daraus wird die ICS-UID abgeleitet |
| `start` / `end` | Erster und letzter Veranstaltungstag (inklusiv) |
| `status` | `confirmed` oder `tentative` (im Kalender mit „[TBC]“ gekennzeichnet) |
| `relevance` | `core` (ITSM/ESM), `related` (KI/Cloud/Security/Digital), `peripheral` |
| `region` | `DACH`, `Europe`, `International`, `Online` |
| `categories` | ITSM, AI, Cloud, Security, Digital Transformation, Developer |
| `format` | conference, tradefair, forum, workshop, meetup, webinar, training (wird sonst automatisch abgeleitet) |
| `source` / `note` | Herkunft der Daten bzw. Prüfhinweise |
