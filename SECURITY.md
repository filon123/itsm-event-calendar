# Security Review – IT & ITSM Event-Kalender

**Stand:** 09.11.2026 · **Scope:** Website (`docs/`), Datenpipeline (`scripts/`), GitHub Actions (`.github/workflows/`) · **Einsatz:** Einbettung als iFrame in eine Unternehmenswebsite

## 1. Bedrohungsmodell

| Element | Bewertung |
|---|---|
| **Schutzgüter** | Integrität der Website und der einbettenden Seite, Besucher (Browser, Excel, Kalender-Clients), Repository und Secrets, Reputation von PAAN-Group |
| **Haupteintrittspunkt** | **Fremde Inhalte von Event-Websites**: Der Crawler liest JSON-LD, iCal und Seitentext (KI-Extraktion) von über 70 Drittseiten. Jede dieser Seiten kann kompromittiert oder böswillig sein. |
| **Weitere Angriffsflächen** | Einbettung per iFrame (Clickjacking, Zugriff auf die Host-Seite), Drittanbieter-Ressourcen, Lieferkette (GitHub Actions, PyPI), Prompt-Injection gegen die KI-Extraktion |
| **Nicht vorhanden (reduziert das Risiko)** | Kein Login, keine Formulare, keine Cookies, keine personenbezogenen Daten, kein Backend und keine Datenbank (rein statische Seite auf GitHub Pages) |

## 2. Simulierte Angriffe und Befunde

Die Angriffe wurden mit präparierten Daten gegen den **ungepatchten** Stand ausgeführt (Payloads: `tests/attack_payloads.py`).

| # | Angriff | Befund vorher | Schwere | Behebung | Nachher |
|---|---|---|---|---|---|
| 1 | **Gespeichertes XSS über `javascript:`- oder `data:`-URL** in Event-Daten (z. B. per JSON-LD einer Event-Website) | Link wurde unverändert gerendert. **Exploit bestätigt:** Code lief im Kontext der Seite, inklusive Zugriff auf localStorage. | **Hoch** | `safe_url()` im Build (bricht dann ab), im Crawler (verwirft den Kandidaten) und im Browser (`safeUrl()` und `extLink()`); nur absolute http(s)-URLs ohne Zugangsdaten | Blockiert |
| 2 | **HTML-/Skript-Injection** in Titel, Ort, Beschreibung und Watchlist | Bereits sicher (Ausgabe per `textContent`) | – | Zusätzlich: Entfernen von HTML-Tags beim Import, keine `innerHTML`-Nutzung mehr, CSP blockiert Inline-Handler | Blockiert (mehrschichtig) |
| 3 | **Formel-Injection in Excel** (`=HYPERLINK(...)`, `+cmd\|...`) | Titel `=HYPERLINK(...)` wurde von Excel **als Formel ausgeführt**, `javascript:`/`data:`-Hyperlinks wurden übernommen | **Hoch** | `excel_safe()` setzt ein `'` vor gefährliche Präfixe, Zelltyp wird als Text erzwungen, Hyperlinks nur bei http(s) | Blockiert |
| 4 | **ICS-Injection** (CR/LF in Feldern → zusätzliche Properties wie `ATTACH:` oder `VALARM`) | Ein einzelnes CR erzeugte eine **eingeschleuste `ATTACH:`-Zeile**, eine `javascript:`-URL landete im Feed | **Mittel** | Steuerzeichen werden entfernt, RFC-5545-Escaping, URL-Prüfung im Feed | Blockiert |
| 5 | **Unicode-Bidi-Spoofing** (`Normal‮gnp.exe`) | Übernommen | Niedrig | Bidi- und Zero-Width-Zeichen werden entfernt | Blockiert |
| 6 | **Fehlende Content-Security-Policy** | Keine CSP, Inline-Skript und Inline-Styles | **Mittel** | Strikte CSP: `default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'`, JS und CSS ausgelagert, keine Inline-Handler. `font-src 'self' data:` nur für die in FullCalendar eingebettete Icon-Schrift (Pfeile im Kalender); Schriften von fremden Servern bleiben blockiert. `connect-src` nennt zusätzlich die eigene GitHub-Pages-Adresse, weil Safari (WebKit) in einem sandboxed iFrame `'self'` für Datenabrufe nicht anerkennt; ohne sie lädt der Kalender auf dem iPhone keine Veranstaltungen | Aktiv |
| 7 | **Drittanbieter-Ressource Google Fonts** | Bei jedem Seitenaufruf ging die IP-Adresse an Google: **DSGVO-Risiko** (LG München I, 20.01.2022, 3 O 17493/20) und zusätzliche Abhängigkeit in der Lieferkette | **Mittel** (Compliance) | Maven Pro wird selbst gehostet (OFL-1.1), keine externen Requests mehr | 0 externe Requests |
| 8 | **iFrame liest die Host-Seite** (bei gleicher Domain ohne `sandbox`) | Möglich (`hostSecret` auslesbar) | **Mittel** (abhängig von der Einbettung) | Einbettung mit `sandbox` ohne `allow-same-origin` (Abschnitt 4), Seite funktioniert darin vollständig | Blockiert |
| 9 | **Referrer-Leak, Reverse Tabnabbing** | Kein Referrer-Policy | Niedrig | `<meta name="referrer" content="no-referrer">`, `rel="noopener noreferrer"` auf allen externen Links | Behoben |
| 10 | **Prompt-Injection gegen die KI-Extraktion** („Ignore all previous instructions…“) | Seitentext ging ohne Schutzhinweis an das Modell | Mittel | System-Prompt markiert den Seiteninhalt als Daten, Ausgabe nur über ein festes Schema, URL-Prüfung, KI-Funde immer `tentative`, Freigabe per Pull Request | Gemindert |
| 11 | **Lieferkette GitHub Actions / PyPI** | Actions über verschiebbare Tags (`@v4`), Abhängigkeiten mit `>=` | Mittel | Actions auf Commit-SHA gepinnt, exakte Versionen in `requirements.txt`, `persist-credentials: false`, minimale `permissions`, Timeouts | Behoben |
| 12 | **Übergroße oder bösartige Antworten** (DoS gegen den Crawler) | Unbegrenzt | Niedrig | Seiten über 5 MB werden verworfen, Textfelder sind längenbegrenzt | Behoben |

**Weitere Prüfpunkte ohne Befund:**
- `yaml.safe_load` wird überall verwendet.
- Es gibt kein `eval`, kein `exec` und kein `shell=True`.
- Workflows verwenden kein `pull_request_target` und keine Ausdrucks-Injection über `${{ github.event.* }}`.
- Das Secret `ANTHROPIC_API_KEY` ist nur im Crawl-Schritt sichtbar.

## 3. Verbleibende Risiken und Empfehlungen

| Risiko | Einschätzung | Empfehlung |
|---|---|---|
| **Clickjacking / fremde Einbettung**: GitHub Pages kann keine HTTP-Header setzen, daher fehlt `frame-ancestors` (im `<meta>`-CSP wirkungslos) | Gering: Die Seite hat keine zustandsändernden Aktionen, keine Anmeldung und keine Formulare. Fremdes Einbetten ist möglich, aber ohne Schadenspotenzial für Besucher. | Wer es strikt will, hostet hinter einer eigenen Domain oder einem CDN (z. B. Cloudflare Pages oder Netlify) mit dem Header `Content-Security-Policy: frame-ancestors https://paan-group.com https://www.paan-group.com` sowie `X-Content-Type-Options: nosniff` |
| `style-src 'unsafe-inline'` | Gering: FullCalendar injiziert sein CSS zur Laufzeit. Skripte bleiben strikt `'self'`. | Bei einem späteren FullCalendar-Update prüfen, ob eine Nonce-Variante möglich ist |
| Freigabe der Crawler-PRs | Prozessrisiko: Ein unachtsamer Merge könnte falsche, aber harmlose Termine übernehmen. Technisch gefährliche Inhalte blockieren Build und Tests. | Branch Protection auf `main`: PR-Pflicht mit grünem Workflow „Security tests“ |
| GitHub-Pages-Einstellung | – | Unter **Settings → Pages** die Option „Enforce HTTPS“ aktivieren |
| Aktualität der Abhängigkeiten | – | Dependabot für `github-actions` und `pip` aktivieren, Updates nur per PR mit grünen Tests |

## 4. Sichere Einbettung (iFrame-Code)

```html
<iframe
  src="https://filon123.github.io/itsm-event-calendar/?lang=de&amp;embed=1"
  title="IT &amp; ITSM Event-Kalender"
  loading="lazy"
  referrerpolicy="no-referrer"
  sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-downloads"
  style="width:100%; height:1400px; border:0;">
</iframe>
```

- **Nie** `allow-same-origin` **zusammen mit** `allow-scripts` setzen. Die Kombination hebt die Sandbox auf.
- `allow-popups` und `allow-popups-to-escape-sandbox` sind nötig, damit externe Links und „In Google Kalender abonnieren“ normal in einem neuen Tab öffnen.
- `allow-downloads` ist nötig für die Downloads von `.ics` und `.xlsx`.
- Mit `?lang=en` startet die Seite auf Englisch; `&embed=1` blendet das eigene Branding (Logo, Titel) aus.
- Automatische Höhe und Dialog-Position: das Skript aus dem README („Einbettung als iFrame“) auf der Zielseite einfügen. Der Kalender sendet per `postMessage` nur Layout-Zahlen (Höhe, Dialog-Position), keine Inhalte. Der Listener prüft das absendende Fenster (`e.source`), weil `e.origin` in der Sandbox `"null"` ist, und übernimmt nur plausible Zahlenwerte.

### WordPress-Plugin „Nächste Veranstaltung“ (`wordpress/pgc-next-event`)

- Der **Server** lädt die Daten (`wp_safe_remote_get`: nur öffentliche Adressen, 8 s Timeout, höchstens 4 MB), nicht der Browser der Besucher. Keine IP-Weitergabe an GitHub, kein Drittanbieter-Request auf der Seite.
- Eingangsdaten werden wie fremde Daten behandelt: Textfelder per `sanitize_text_field`, Datumswerte streng geprüft, Links nur `http(s)` (`esc_url_raw`), ungültige Einträge verworfen.
- Ausgabe ausschließlich über `esc_html`, `esc_attr` und `esc_url`; das Attribut `link` erlaubt nur `http(s)` oder relative Pfade, sonst gilt der Standard; `heading` wird von HTML befreit, `count` auf 1–10 begrenzt.
- Keine Einstellungsseite, kein AJAX- oder REST-Endpunkt, keine Speicherung von Besucher- oder Redakteurseingaben. `Update URI: false` verhindert, dass ein gleichnamiges Plugin aus dem WordPress-Verzeichnis es „aktualisiert“.
- Zwischenspeicher (Transient, 6 h) und letzte gültige Kopie (Option, nicht autoload) werden beim Deaktivieren und Deinstallieren gelöscht.

## 5. Tests

| Test | Inhalt | Ausführen |
|---|---|---|
| `tests/test_security.py` (39 Tests) | URL-, Text-, ID- und Enum-Validierung, Build schlägt bei unsicheren Daten fehl, ICS- und Excel-Injection, bösartiges JSON-LD, CSP-Strenge, kein Inline-Code, keine externen Ressourcen, keine gefährlichen DOM-Sinks, generierte Daten sauber | `pip install -r requirements-dev.txt && python -m pytest -q tests` |
| `tests/test_crawler.py` (20 Tests) | Robustheit gegen fehlerhafte Drittseiten (unmögliche Daten, Objekt-Werte in JSON-LD, defekte iCal-Feeds, nicht-lateinische Titel); eine fehlerhafte Quelle bricht den Lauf nicht ab; KI-Funde bestätigen nie automatisch einen Termin | `python -m pytest -q tests` |
| `tests/frontend_security.test.js` (2 Szenarien in Chromium und WebKit/Safari, je ca. 27 Prüfungen) | Echter Browser mit bösartigen Daten in einem normalen und einem sandboxed iFrame: keine Ausführung, sichere Links, CSP blockiert injizierte Handler, Isolation von der Host-Seite, keine Drittanbieter-Requests, Kalender und Sprachwechsel funktionieren unter CSP | `node tests/frontend_security.test.js` (benötigt `playwright` mit Chromium und WebKit sowie `python3`) |
| `tests/test_build.py`, `tests/test_wordpress_plugin.py` | Reproduzierbarer Build (gleiche Daten, byte-gleiche Dateien); Plugin: Zip aktuell, Datenquelle passt zur CSP, sichere Voreinstellungen, kein Ereignisfeld ohne Escaping in der Ausgabe | `python -m pytest -q tests` |
| `tests/wordpress/run.php` (40 Prüfungen) | Plugin in einem echten WordPress (PHP 7.4, 8.3, 8.5): Auswahl, Anzahl und Filter, Datumsformate DE/EN, bösartige Daten und Attribute, Cache, Ausfall von GitHub, echter Abruf, Aufräumen beim Deaktivieren | siehe Kopf der Datei (WordPress Playground) |
| Workflow `security.yml` | Führt beide Test-Suiten bei jedem Push nach `main` und bei jedem Pull Request aus. Build und Crawl führen zusätzlich die pytest-Suite aus. | automatisch |

**Validierung der Tests:** Gegen den ungepatchten Stand schlagen die Tests fehl: Der Browser-Test meldet 10 Fehler, die pytest-Suite startet nicht, weil die Sicherheitsfunktionen fehlen. Gegen den gepatchten Stand bestehen alle Tests.

## 6. Meldung von Sicherheitsproblemen

Bitte nicht als öffentliches Issue melden, sondern vertraulich über das Kontaktformular auf https://paan-group.com.
