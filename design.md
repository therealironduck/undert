# Undert · Design und Layout

Undert ist ein Steam Achievement-Tracker. Das Dashboard beantwortet zwei Fragen auf einen Blick: Wie weit bin ich bei meinen Fokusspielen und welches Achievement nehme ich mir als Nächstes vor?

Diese Datei beschreibt das aktuelle Mockup und gibt Leitplanken für neue Entwürfe. Die Ideen am Ende sind Vorschläge. Referenz für den aktuellen Stand ist das [Undert-Mockup](https://fixation-achievement-tracker.mail366631.chatgpt.site).

## Produktlogik

- Eine **Hyperfixation** ist ein Spiel aus der eigenen Steam-Bibliothek, das aktiv verfolgt wird. Es gibt bis zu drei Plätze.
- Pro Hyperfixation gibt es höchstens ein **Next Achievement**. **Roll** würfelt ein offenes Achievement, **Select** lässt eines gezielt auswählen. Bei erneutem Würfeln wechselt das Ziel, wenn ein weiteres offenes Achievement verfügbar ist.
- Die **100 %-Spiele** zeigen alle Titel der Bibliothek mit mindestens einem Achievement, bei denen sämtliche Achievements freigeschaltet sind. Die Liste ist unabhängig von den drei Fokusplätzen.
- Im Mockup öffnet der Steam-Demo-Login die App. Profil, Spielzeit und persönlicher Fortschritt sind Beispieldaten. Hyperfixations und Ziele bleiben im Browser gespeichert.

## Visuelle Sprache

Neutraler Schwarz-Weiß-Dark-Mode. Graustufen, Bildausschnitte und Typografie geben den Ansichten Hierarchie. Spielbanner sind entsättigt. Steam-Achievement-Icons bleiben bei freigeschalteten Achievements erkennbar und können dort ihre Originalfarben behalten. Offene Achievements haben ein Schloss und gedämpfte Icons.

Verwende für Layout, Abstände und Farben Standard-Utilities und Standard-Tokens von Tailwind CSS. Halte die Oberfläche in der Palette `neutral`, Schwarz und Weiß. Wiederverwende vorhandene Buttons, Icons und Fortschrittsanzeigen. Das aktuelle Mockup verwendet Tailwind CSS v4.

Titel und die Undert-Wortmarke verwenden [Trykker](https://fonts.google.com/specimen/Trykker?preview.script=Latn) über `font-heading` in der verfügbaren regulären Stärke. Fließtext, Navigation, Buttons, Labels und Zahlen verwenden [Overpass](https://fonts.google.com/specimen/Overpass) über die globale `font-sans`-Schrift. Die Schriften werden über den Vite-Font-Provider geladen.

| Element                    | Richtwert                                                                                          |
| -------------------------- | -------------------------------------------------------------------------------------------------- |
| App-Hintergrund            | `bg-neutral-950 text-neutral-100`                                                                  |
| Karten und Dialoge         | `bg-neutral-900 border border-neutral-800 rounded-2xl`                                             |
| Verschachteltes Ziel-Panel | `bg-neutral-950 border border-neutral-800 rounded-xl p-3`                                          |
| Haupttitel                 | `font-heading text-4xl sm:text-6xl tracking-tight text-white`                                      |
| Abschnittstitel            | `font-heading text-2xl tracking-tight`                                                             |
| Begleittext                | `text-sm leading-relaxed text-neutral-400`                                                         |
| Zahlen und kleine Labels   | `text-xs` in Overpass, Labels bei Bedarf mit `uppercase tracking-widest`                            |
| Primäre Aktion             | `bg-white text-neutral-950 rounded-lg`, Hover mit `bg-neutral-200`                                 |
| Sekundäre Aktion           | `bg-neutral-900 border border-neutral-700 rounded-lg`, Hover mit `bg-neutral-800`                  |
| Fortschrittsbalken         | `h-1.5 rounded-full`, neutrale dunkle Spur und helle Füllung, ergänzt durch Zähler und Prozentwert |
| Spielbanner                | `object-cover grayscale`, dunkler Verlauf hinter dem Titel                                         |

## Ansichten

### Login und App-Rahmen

Die Login-Seite besteht aus einer mittig platzierten Karte mit Undert-Wortmarke, kurzer Erklärung und **Mit Steam anmelden**. Der Demo-Hinweis steht unter der Aktion. Abgemeldete Direktlinks zeigen ebenfalls die Login-Seite.

Nach der Anmeldung zeigt der Header links die Wortmarke, mittig **Dashboard** und **Bibliothek**, rechts den Steam-Demo-Avatar mit Nickname und Pfeil. Das Profilmenü enthält **Settings** und **Logout**. Auf kleinen Displays rückt die Navigation in die nächste Zeile. Der App-Inhalt sitzt in `mx-auto max-w-7xl px-5 sm:px-8`.

### Dashboard

1. **Titel und Kennzahlen.** Zeige aktive Hyperfixations, freigeschaltete Achievements und Spielzeit im Fokus. Auf kleinen Displays stapeln sich die Kennzahlen, ab `sm` stehen sie nebeneinander.
2. **Hyperfixations.** Je Karte zuerst das klickbare Spielbanner mit Titel, dann Fortschritt und **Next Achievement**. Zeige das Ziel mit Icon und Name oder den Zustand „Noch kein Ziel gesetzt“. **Roll** und **Select** bleiben direkt erreichbar. Freie Plätze erscheinen als gestrichelte Karten mit Link zur Bibliothek. Raster mit einer Spalte, ab `md` zwei und ab `lg` drei.
3. **100 %-Spiele.** Kompakte, klickbare Karten mit kleinem Banner, Titel, Achievement-Zähler und einem **100 %**-Badge. Ab `md` zwei Spalten. Bei leerer Liste einen kurzen Hinweis zeigen. Celeste und Portal 2 dienen im Mockup als Beispiele.

### Bibliothek

Durchsuchbare Liste aller Demo-Spiele mit Thumbnail, Titel, Genre, Fortschritt und Spielzeit. Der Titel führt zur Detailansicht. Die Aktion zum Hinzufügen oder Entfernen einer Hyperfixation bleibt separat bedienbar. Markiere Fokusspiele mit **Im Fokus** und zeige **Alle Plätze belegt**, wenn das Limit erreicht ist.

### Spiel-Details

Banner und Spieltitel stehen oben. Darunter folgen persönlicher Fortschritt, Spielzeit und Fokus-Aktion. Die Achievement-Liste bietet **Alle**, **Freigeschaltet** und **Offen** mit Zählern. Jede Zeile zeigt Icon, Titel, verfügbare Beschreibung und globale Freischaltquote. Unterscheide globale Quote und persönlichen Fortschritt durch klare Beschriftung.

Bei Fokusspielen steht das Ziel-Panel mobil oberhalb der Liste und ab `lg` rechts davon. Das gewählte Ziel erhält in der Liste zusätzlich ein **Next Achievement**-Badge. Fehlt ein Steam-Icon, verwende das neutrale Trophäen-Icon. Sind alle Achievements freigeschaltet, zeige den abgeschlossenen Zustand und deaktiviere **Roll** und **Select**.

## Ideen für weitere Entwürfe

| Idee                               | Umsetzung innerhalb des Undert-Looks                                                                                          |
| ---------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Mehr Fokus auf das nächste Ziel    | Gib innerhalb der Spielkarte dem Achievement-Namen mehr Platz. Ordne Fortschritt und Spielzeit weiterhin kompakt oberhalb an. |
| Viele abgeschlossene Spiele        | Zeige auf dem Dashboard eine kleine Auswahl und ergänze bei Bedarf eine Ansicht **Alle 100 %-Spiele**.                        |
| Schneller durch große Bibliotheken | Ergänze neben der Suche Filter wie **Im Fokus** und **100 %** mit denselben Chips wie in der Achievement-Liste.               |

## Arbeitsauftrag für Codex

> Lies `design.md` und die vorhandenen Komponenten. Entwirf zwei mobile und Desktop-taugliche Varianten für **[Ansicht oder Aufgabe]**. Beschreibe pro Variante die Reihenfolge der Inhalte, die primäre Aktion und die relevanten Leer- oder Abschlusszustände. Nutze die Undert-Palette, Standard-Tailwind-Tokens und vorhandene Komponenten. Prüfe Tastaturbedienung, sichtbaren Fokus, lange Spieltitel und fehlende Icons. Warte mit Codeänderungen, bis ich eine Variante auswähle.

Im aktuellen Sites-Quellcode liegt die UI in `dist/app.js`, der Dokumentrahmen in `dist/index.html` und der Tailwind-Einstieg in `tailwind.css`.
