# TRMNL Weather

A full-screen weather recipe for self-hosted [LaraPaper](https://github.com/usetrmnl/larapaper) with Blade enabled. See how long it'll stay dry, when the rain should stop and when it'll drop below freezing.

[Open-Meteo](https://open-meteo.com/en/docs) provides the forecast. [Environment Canada](https://api.weather.gc.ca/collections/weather-alerts) alerts and air quality are optional. No API key needed.

![Current conditions and a two-hour forecast. The headline highlights dry weather through 9 PM, with possible flurries later tonight.](screenshots/flurries.png)

## How the display works

- The headline can show how long it'll stay dry or the gap between showers: **Rain 2–4 PM**, then **More rain 9–11 PM**.
- On dry days, **Peak UV** can replace precipitation chances once UV reaches 3. **Temp** and **Feels** stay side by side.
- Weather warnings go above the headline. For a **Special weather statement**, the banner shows what to expect, including rainfall, snowfall or wind gust ranges when available.
- Low-risk air quality readings stay hidden unless there's an air quality alert.
- The table can include tomorrow's 8 AM forecast.

The 24-hour graph shows swings of 8°C or more, with a dashed line if temperatures cross freezing. Upcoming rain, snow and active alerts take priority.

![The graph shows a drop from 6°C at 2 PM to −10°C at midnight, with temperatures below freezing by 6 PM.](screenshots/cold-front.png)

<details>
<summary>More screenshots: freezing rain + UV</summary>

![Freezing rain warning above the 3–8 AM forecast.](screenshots/freezing-rain.png)

![Hot day with peak UV in the forecast table and a high-risk air quality reading.](screenshots/heat.png)

</details>

## Setup

I run this on LaraPaper 0.52.1 with a Seeed TRMNL OG DIY kit (7.5", 800 × 480, black and white).

This won't work in the hosted TRMNL Liquid editor. Blade runs PHP on your server, so only enable it if you trust everyone who can edit recipes.

1. [Download the ZIP](https://github.com/AndriyYer/trmnl-weather/archive/refs/heads/main.zip) and upload it under **Plugins & Recipes → Add → Import Recipe Archive**.
2. Set your location and alert preferences under **TRMNL Weather → Configuration Fields**.
3. Save, click **Fetch data now**, check the preview and add the recipe to your playlist.

## Configuration

- **Location** - LaraPaper sends the `latitude,longitude` you enter to Open-Meteo. Approximate coordinates are fine. The default is downtown Toronto (`43.65,-79.38`).
- **Environment Canada alerts and air quality** - Turn this off outside Canada. For alerts, Environment Canada receives a small bounding box around your location.
- **Air quality station** - Replace `FCWYG` with your local [AQHI station ID](https://api.weather.gc.ca/collections/aqhi-stations/items?f=html&lang=en&limit=500) or clear it for alerts only. Changing your location doesn't change the station.

The display uses English, metric units and local time (12-hour clock). In a 3–5 PM row, both temperatures are for 3 PM. **Peak chance** is the higher of the two hourly precipitation chances.

The 20-minute setting is for data refreshes, not device wake-ups.

## Updating

Replace the [Full](src/full.blade.php) and [Shared](src/shared.blade.php) templates in your existing recipe. Check [settings.yml](src/settings.yml) for changes to the polling URLs and configuration fields. Reimporting the ZIP creates a new copy.

For alert summaries, make sure the `properties` list in the Environment Canada alerts URL includes `alert_text_en`. Click **Fetch data now** and check the preview.

## License

[MIT](LICENSE). [Weather Icons](https://github.com/erikflowers/weather-icons) by Erik Flowers and Lukas Bischoff are licensed separately under the [SIL Open Font License](WEATHER-ICONS-LICENSE.txt).
