# TRMNL Weather

A full-screen weather recipe for [LaraPaper](https://github.com/usetrmnl/larapaper). It shows current conditions, a forecast in two-hour intervals and a headline that changes based on what's coming up.

The forecast comes from [Open-Meteo](https://open-meteo.com/en/docs). In Canada, you can also get [weather alerts](https://api.weather.gc.ca/collections/weather-alerts) and air quality readings from Environment Canada. No API key needed.

![Mostly dry through 9 PM, with a 44% chance of flurries around midnight](screenshots/flurries.png)

## How the display changes

- The headline shows when rain or snow is expected. In the example above, flurries are still hours away, so it tells you how long it'll stay dry instead.
- [Weather warnings](screenshots/freezing-rain.png) go above the forecast, with an end time when available.
- On [dry days with high UV](screenshots/heat.png), peak UV replaces the precipitation column. **Temp** and **Feels** stay side by side.
- A [24-hour graph](screenshots/cold-front.png) shows temperature swings of 8°C or more, with a dashed line at freezing. Rain, snow and alerts take priority over the graph.
- When there's room, the table includes tomorrow morning's forecast at 8 AM.

In a 3–5 PM row, both temperatures are for 3 PM. **Peak chance** is the higher of the two hourly precipitation chances.

## Setup

I run this on LaraPaper 0.52.1 with a Seeed TRMNL OG DIY kit (7.5", 800 × 480, black and white).

You'll need a self-hosted LaraPaper instance with Blade enabled. This won't work in the hosted TRMNL Liquid editor. Blade runs PHP on your server, so only enable it if you trust everyone who can edit recipes.

1. [Download the ZIP](https://github.com/AndriyYer/trmnl-weather/archive/refs/heads/main.zip).
2. In LaraPaper, go to **Plugins & Recipes → Add → Import Recipe Archive** and upload the ZIP.
3. Open **TRMNL Weather → Configuration Fields**. Set **Location** to `latitude,longitude`. The default is downtown Toronto (`43.65,-79.38`). Approximate coordinates are fine.
4. In Canada, replace `FCWYG` with your local [AQHI station ID](https://api.weather.gc.ca/collections/aqhi-stations/items?f=html&lang=en&limit=500). Leave the field blank for alerts only. Outside Canada, turn off **Environment Canada alerts and air quality**.
5. Save, click **Fetch data now** and check the preview. Add the recipe to your playlist.

The 20-minute setting controls when LaraPaper refetches data, not how often the device wakes up.

## Editing the recipe

- [full.blade.php](src/full.blade.php) - forecast logic and layout
- [shared.blade.php](src/shared.blade.php) - weather icons
- [settings.yml](src/settings.yml) - polling URLs and configuration fields

To update an existing installation, edit the recipe in LaraPaper. Importing the ZIP again creates a new copy.

## License

[MIT](LICENSE). [Weather Icons](https://github.com/erikflowers/weather-icons) by Erik Flowers and Lukas Bischoff are licensed separately under the [SIL Open Font License](WEATHER-ICONS-LICENSE.txt).
