# TRMNL Weather

A full-screen weather recipe for self-hosted [LaraPaper](https://github.com/usetrmnl/larapaper) with Blade enabled. One headline tells you what's next and when: how long it'll stay dry, when the rain should stop or when it'll drop below freezing.

[Open-Meteo](https://open-meteo.com/en/docs) provides the forecast. [Environment Canada](https://api.weather.gc.ca/collections/weather-alerts) alerts and air quality are optional. No API key needed.

![It's 2° now, with a 70% chance of flurries from 8 to 11 PM. Tomorrow will be −5° at 8 AM and cloudy with a high of 0°.](screenshots/flurries.png)

## How the display works

- **Left side** - The temperature now, what it feels like and the next sunrise or sunset.
- **Headline** - The next thing worth knowing: **Rain 2–5 PM**, **Down to −10° by midnight** or **Sunny, high 22°**. In the evening or during an alert, it can be about tomorrow.
- **Details** - Whatever helps with the headline, like how much rain to expect or the high. Strong gusts, high-risk air quality, UV and humid air only show up when they matter.
- **Bottom row** - Tomorrow's temperature at 8 AM, what to expect and the high. From midnight to 5 AM, it's the day ahead.
- **Alerts** - Across the top. Warnings have a black background and everything else gets an outline. The headline usually follows the most serious one and uses its numbers, like the amount of snow or the wind chill.

![It's 6° now and will be down to −10° by midnight, with temperatures below freezing by 5 PM.](screenshots/cold-front.png)

<details>
<summary>More screenshots: freezing rain + heat</summary>

![A full-width freezing rain warning ends at 9 AM tomorrow. The forecast calls for freezing rain from 3 to 9 AM, with icy roads and sidewalks.](screenshots/freezing-rain.png)

![A heat warning runs until 8 PM Sunday. It's humid and feels like 36°, with a high of 34° and a UV index of 10.](screenshots/heat.png)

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

## Good to know

- The display uses English, metric units and local time (12-hour clock).
- **Possible** means a 60% chance or less.
- Gusts show up from 60 km/h and air quality from 7.
- UV shows up from 3, when [sunscreen is recommended](https://www.canada.ca/en/health-canada/services/sun-safety/sunscreens.html). Below 8, something more urgent can take its place.
- Rain that falls while it's below freezing is shown as freezing rain, even if the forecast only says rain.
- The 20-minute setting is for data refreshes, not device wake-ups.
- Alerts can be a little behind, so don't rely on the display in an emergency. It'll say so if the alerts couldn't be checked.

## Updating

Replace both the [Full](src/full.blade.php) and [Shared](src/shared.blade.php) templates in your existing recipe. They only work together. Check [settings.yml](src/settings.yml) for changes to the polling URLs and configuration fields. Reimporting the ZIP creates a new copy.

For alert summaries, make sure the `properties` list in the Environment Canada alerts URL includes `alert_text_en`. Click **Fetch data now** and check the preview.

## License

[MIT](LICENSE). The [Material Symbols](https://github.com/google/material-design-icons) icons by Google are licensed separately under [Apache 2.0](MATERIAL-SYMBOLS-LICENSE.txt).
