# Design: Undert

The locked system. Every Hallmark run reads this first and pages share it. Change it on purpose; the file is the rule.

## System

- Genre: atmospheric
- Shape: app screens inside one top bar; the login page is a type poster
- Theme: the project's own brand (near-black, Trykker, Overpass)
- Axes: dark/roman-serif/neutral, posture: restrained
- Colour comes from the game art. The interface has no hue of its own beyond error and success.

## Tokens

`resources/css/tokens.css` is the source of truth; every colour, font, text size and radius in it is a Tailwind utility (`bg-paper-2`, `text-muted`, `font-display`, `rounded-card`).

- Surfaces: `paper` (page), `paper-2` (lanes, dialogs), `paper-3` (selected, hover, image wells)
- Text: `ink`, `ink-2` (secondary), `muted` (labels)
- Lines: `rule` (dividers), `edge` (control and dialog borders)
- Trykker sets page titles, section titles and achievement names. Overpass sets everything else, at 400 and 600.

## Controls

Defined in `resources/css/app.css`.

- Primary: `btn btn-primary`, ink fill, 40px
- Secondary: `btn`, outlined, same height
- Quiet: `btn btn-text`, reads as text until hovered
- Icon: `btn btn-text btn-icon`, for occasional actions on a game, beside its title; always with an `aria-label` and a `title`. The frequent action keeps its words.
- Destructive: `btn btn-danger`; the filled `btn-danger-fill` only inside a confirmation dialog
- Field: `field`

## Game art

- Always in full colour, never covered by a control.
- In a lane or a game header it sits on the right and fades into the surface (`art-fade`); on a phone it sits on top.

## Footer and documents

- Quiet on every page, `text-sm` in `muted`: one row for the legal links and the copyright line, the Steam disclaimer below it, nothing else.
- Long text from Markdown uses `document`: one column of 68ch in `ink-2`, headings in `ink`.

## Motion

- Still. State changes only; nothing moves on load.
