# Undert

Pick a few Steam games, roll an achievement and go unlock it.

**[undert.jkniest.de](https://undert.jkniest.de)**

## Why?

A big Steam library comes with thousands of locked achievements, and deciding what to go for next can take longer than playing. Undert makes that choice smaller: you keep up to three games in focus and it rolls a random locked achievement for each one. That leaves you with one clear goal per game instead of an endless list.

You can also team up with a Steam friend and roll a shared achievement to go after together.

## Local development

You need [Docker](https://www.docker.com) and [just](https://just.systems).

```bash
just initial-install
```

Then add your [Steam Web API key](https://steamcommunity.com/dev/apikey) to `.env` as `STEAM_CLIENT_SECRET` and open <http://localhost>.

Run all tests and linters with:

```bash
./vendor/bin/sail run just test
```

Undert is built with [Laravel](https://laravel.com), [Livewire](https://livewire.laravel.com) and [Tailwind CSS](https://tailwindcss.com).

## License

Undert is open source under the [MIT license](LICENSE). It is not affiliated with Valve or Steam.
