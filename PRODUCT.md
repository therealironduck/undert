# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Steam achievement hunters who want to track the games they are working toward finishing.

## Product Purpose

Undert helps players keep a small set of Steam games in focus, see their achievement progress, and choose the achievement to pursue next. Success means a player can quickly tell how far they have come in their focus games and what to work on next.

## Operating Context

Players sign in with Steam and use their Steam game library as the starting point. They move between their library, a dashboard of focus games, and individual game achievements. A completed-games view is part of the planned tracker.

## Capabilities and Constraints

- Steam sign-in is the account entry point.
- A player can keep up to three games from their Steam library in focus. The product calls these **Hyperfixations**.
- Each focus game can have at most one **Next Achievement**. The planned tracker lets players select one or roll for an open achievement.
- The planned tracker shows personal achievement progress and games with all achievements unlocked.
- The current Laravel app has Steam sign-in, imports a player's game list, and shows that list in a library. The dashboard remains a placeholder; achievement progress, focus-game management, next-achievement selection, and completed-game tracking are not yet implemented.
- Other product decisions remain open for discussion.

## Brand Commitments

The product name is **Undert**. The existing app and `design.md` use the terms **Hyperfixation** and **Next Achievement** for focus games and their selected goals.

## Evidence on Hand

- `routes/web.php`, `app/Steam/`, and `resources/views/pages/` show the current sign-in, library, and dashboard flows.
- `design.md` describes a prior interactive mockup and the intended achievement-tracking behavior. Its demo data and browser storage describe that mockup, not the current Laravel implementation.
- No real user research, testimonials, or performance claims are recorded in this repository.

## Product Principles

- Make current progress and the next goal easy to find.
- Keep the active game list intentionally limited to three.
- Let players choose a goal directly or discover one from their remaining achievements.
- Keep planned capabilities distinct from those already working in the app.
