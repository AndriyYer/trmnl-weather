@props(['size' => 'full'])
@php
  // ---------- Feeds and time ----------

  // Several polling URLs arrive as IDX_0, IDX_1 and so on. A single URL returns the forecast itself.
  $forecast = (array) Arr::get($data, 'IDX_0', $data);
  $airReading = null;
  $alertItems = [];
  foreach (['IDX_1', 'IDX_2'] as $feed) {
    foreach ((array) Arr::get($data, $feed . '.features', []) as $feature) {
      $properties = $feature['properties'] ?? null;
      if (!is_array($properties)) {
        continue;
      }
      if (array_key_exists('aqhi', $properties)) {
        $airReading ??= $properties;
      } else {
        $alertItems[] = $properties;
      }
    }
  }

  // The alerts are the last feed. When they couldn't be fetched, the screen says so instead of looking like there aren't any.
  $alertFeed = Arr::get($data, 'IDX_2') ?? Arr::get($data, 'IDX_1');
  $alertsMissing = $alertFeed !== null && !isset($alertFeed['features']) && !$alertItems;

  $timezone = $forecast['timezone'] ?? Arr::get($trmnl ?? [], 'user.time_zone_iana');
  if (!in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
    $timezone = 'UTC';
  }
  $localTime = fn($time) => \Carbon\Carbon::parse($time, $timezone);
  $toLocal = fn($time) => \Carbon\Carbon::parse($time)->setTimezone($timezone);

  // The display wakes a minute or two after this is drawn.
  $drawnAt = $toLocal(now());
  $shownAt = $drawnAt->copy()->addMinutes(2);
  $tomorrow = $shownAt->copy()->addDay();
  $hourNow = $shownAt->hour;
  $evening = $hourNow >= 20;
  $overnight = $hourNow < 5;
  // In the middle of the night, "tomorrow" could mean either day.
  $tomorrowName = $overnight ? $tomorrow->format('l') : 'tomorrow';

  // The latest reading, unless it's too old to call current.
  $current = (array) Arr::get($forecast, 'current', []);
  $currentCode = is_numeric($current['weather_code'] ?? null) ? (int) $current['weather_code'] : -1;
  $observedAt = null;
  try {
    $observedAt = !empty($current['time']) ? $localTime($current['time']) : null;
  } catch (\Exception $e) {
    /* Treated as missing. */
  }
  $fresh =
    $observedAt &&
    $observedAt->gte($drawnAt->copy()->subMinutes(90)) &&
    is_numeric($current['temperature_2m'] ?? null);

  // LaraPaper leaves 780 x 460 px inside the screen's own padding: a column on the left, a wider one on the right.
  $left = 14;
  $leftWidth = 288;
  $right = 338;
  $rightWidth = 428;

  // ---------- Words ----------

  $nbsp = "\u{00A0}";
  $degrees = fn($v) => str_replace('-', '−', (string) (int) round((float) $v)) . '°';
  $clock = fn($t) => match ($t->hour) {
    0 => 'midnight',
    12 => 'noon',
    default => $t->format('g') . $nbsp . $t->format('A'),
  };
  $clockExact = fn($t) => $t->format('g:i') . $nbsp . $t->format('A');
  $range = fn($a, $b) => ($a->hour % 12 && $b->hour % 12 && $a->format('Y-m-d A') === $b->format('Y-m-d A')
    ? $a->format('g')
    : $clock($a)) .
    '–' .
    $clock($b);
  // "10 PM–3 PM" or "11 AM–1 AM" would look like a mistake, so anything that long only gets a start.
  $lastsLong = function ($a, $b) {
    $end = $b->copy()->subMinute();
    return !$end->isSameDay($a) && ($end->hour >= 9 || $end->format('A') === $a->format('A'));
  };
  $dayName = function ($t) use ($shownAt, $tomorrow, $tomorrowName) {
    // Midnight belongs to the evening before it.
    $t = $t->hour === 0 && $t->minute === 0 ? $t->copy()->subMinute() : $t;
    if ($t->isSameDay($shownAt) || $t->lt($shownAt)) {
      return '';
    }
    return $t->isSameDay($tomorrow) ? $tomorrowName : $t->format('l');
  };
  // By day, the next early morning needs no day: "until 4 AM".
  // At 5:15 AM, "from 5 AM" would sound like now.
  $dayIfNeeded = fn($t) => $t->hour < 6 && !$overnight && $t->lt($shownAt->copy()->addHours(22)) ? '' : $dayName($t);
  $clockDay = fn($t) => trim($clock($t) . ' ' . $dayIfNeeded($t));
  // From noon on, "until 8 AM" can only be tomorrow too.
  $endDay = fn($t) => $hourNow >= 12 && $t->hour < 10 && $t->lt($shownAt->copy()->addDay()) ? '' : $dayIfNeeded($t);
  $partOfDay = fn($t) => match (true) {
    $t->hour === 0 && $t->isSameDay($tomorrow) => 'by midnight',
    $t->isSameDay($shownAt) => $t->hour < 12 ? 'this morning' : ($t->hour < 17 ? 'this afternoon' : 'this evening'),
    $t->hour < 5 => 'overnight',
    $t->hour < 12 => 'by morning',
    default => $tomorrowName,
  };

  // Open-Meteo weather codes.
  $sky = [
    0 => ['sunny', 'Clear'],
    1 => ['sunny', 'Clear'],
    2 => ['partly', 'Partly cloudy'],
    3 => ['cloud', 'Cloudy'],
    45 => ['fog', 'Fog'],
    48 => ['fog', 'Freezing fog'],
    51 => ['rain', 'Light drizzle'],
    53 => ['rain', 'Drizzle'],
    55 => ['rain', 'Heavy drizzle'],
    56 => ['ice', 'Freezing drizzle'],
    57 => ['ice', 'Freezing drizzle'],
    61 => ['rain', 'Light rain'],
    63 => ['rain', 'Rain'],
    65 => ['rain', 'Heavy rain'],
    66 => ['ice', 'Freezing rain'],
    67 => ['ice', 'Freezing rain'],
    71 => ['snow', 'Light snow'],
    73 => ['snow', 'Snow'],
    75 => ['snow', 'Heavy snow'],
    77 => ['snow', 'Snow grains'],
    80 => ['rain', 'Light showers'],
    81 => ['rain', 'Showers'],
    82 => ['rain', 'Heavy showers'],
    85 => ['snow', 'Snow showers'],
    86 => ['snow', 'Snow showers'],
    95 => ['storm', 'Thunderstorm'],
    96 => ['storm', 'Thunderstorm'],
    99 => ['storm', 'Thunderstorm'],
  ];
  $skyIcon = function ($code, $isDay) use ($sky) {
    $name = $sky[$code][0] ?? '';
    return $isDay ? $name : ['sunny' => 'moon', 'partly' => 'partly-night'][$name] ?? $name;
  };
  $wetCodes = [51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 71, 73, 75, 77, 80, 81, 82, 85, 86, 95, 96, 99];
  $freezingCodes = [56, 57, 66, 67];
  $snowCodes = [71, 73, 75, 77, 85, 86];
  $stormCodes = [95, 96, 99];

  // ---------- Hourly forecast ----------

  // Every series shares one index. A gap stays a gap instead of shifting later hours.
  $hours = (array) Arr::get($forecast, 'hourly.time', []);
  $hourly = fn($name) => (array) Arr::get($forecast, 'hourly.' . $name, []);
  $temps = $hourly('temperature_2m');
  $feels = $hourly('apparent_temperature');
  $chances = $hourly('precipitation_probability');
  $codes = $hourly('weather_code');
  $rains = $hourly('rain');
  $showers = $hourly('showers');
  $snows = $hourly('snowfall');
  $amounts = $hourly('precipitation');
  $gusts = $hourly('wind_gusts_10m');
  $uvs = $hourly('uv_index');
  $count = count($hours);
  $number = fn($series, $k) => is_numeric($series[$k] ?? null) ? (float) $series[$k] : null;
  $timeAt = fn($k) => $localTime($hours[$k]);
  // Rain and snow are totals for the hour before.
  $fromAt = fn($k) => $timeAt($k)->subHour();
  $next = null;
  foreach ($hours as $k => $time) {
    if ($localTime($time)->gt($drawnAt)) {
      $next = $k;
      break;
    }
  }
  $chanceAt = function ($k) use ($number, $chances) {
    $v = $number($chances, $k);
    return $v !== null && $v >= 0 && $v <= 100 ? $v : null;
  };
  // Rain on frozen ground is freezing rain, whatever the code says. The ground freezes at about −0.5° and stays frozen
  // until the temperature is above zero.
  $steps = [];
  foreach (array_keys($hours) as $k) {
    if ($k === $next && $fresh) {
      $steps['now'] = [$currentCode, $number($current, 'temperature_2m')];
    }
    $steps[$k] = [(int) ($number($codes, $k) ?? -1), $number($temps, $k)];
  }
  $steps['now'] ??= [$currentCode, $number($current, 'temperature_2m')];
  $skyCodes = [];
  $frozen = true;
  $before = null;
  foreach ($steps as $k => [$code, $temp]) {
    $frozen = $temp !== null && (round($temp) < 0 || ($frozen && min($temp, $before ?? $temp) < 0));
    $before = $temp;
    $rain = in_array($code, [51, 53, 55, 61, 63, 65, 80, 81, 82], true);
    $skyCodes[$k] = $rain && $frozen ? ($code < 60 ? 56 : 66) : $code;
  }
  $currentCode = $skyCodes['now'];
  $codeAt = fn($k) => $skyCodes[$k] ?? -1;
  $rainAt = fn($k) => ($number($rains, $k) ?? 0) + ($number($showers, $k) ?? 0);
  $snowAt = fn($k) => $number($snows, $k) ?? 0;
  // The hour with the highest or lowest value.
  $extreme = function ($series, $keys, $direction) use ($number) {
    $best = null;
    foreach ($keys as $k) {
      $v = $number($series, $k);
      if ($v !== null && ($best === null || $direction * $v > $direction * $series[$best] + 1e-9)) {
        $best = $k;
      }
    }
    return $best;
  };

  // ---------- Days and sun ----------

  $dates = (array) Arr::get($forecast, 'daily.time', []);
  $dayValue = function ($name, $date) use ($forecast, $dates) {
    $i = array_search($date->format('Y-m-d'), $dates, true);
    return $i === false ? null : Arr::get($forecast, 'daily.' . $name . '.' . $i);
  };
  $sunrise = $dayValue('sunrise', $shownAt);
  $sunset = $dayValue('sunset', $shownAt);
  $sunriseTomorrow = $dayValue('sunrise', $tomorrow);
  $sun = null;
  if ($sunrise && $shownAt->lt($localTime($sunrise))) {
    $sun = 'Sunrise ' . $clockExact($localTime($sunrise));
  } elseif ($sunset && $shownAt->lt($localTime($sunset))) {
    $sun = 'Sunset ' . $clockExact($localTime($sunset));
  } elseif ($sunriseTomorrow) {
    $sun = 'Sunrise ' . $clockExact($localTime($sunriseTomorrow));
  }

  // ---------- Current conditions ----------

  $daylightNow = $sunrise && $sunset ? $shownAt->between($localTime($sunrise), $localTime($sunset)) : null;
  $now = ['temp' => null, 'feels' => null, 'gust' => null, 'icon' => '', 'word' => null];
  $dateText = $shownAt->format('D, M j');
  $stamp = null;
  if ($fresh) {
    $now = [
      'temp' => (float) $current['temperature_2m'],
      'feels' => $number($current, 'apparent_temperature'),
      'gust' => $number($current, 'wind_gusts_10m'),
      'icon' => $skyIcon($currentCode, $daylightNow ?? (int) ($current['is_day'] ?? 1)),
      'word' => null,
    ];
    $stamp = 'As of ' . $clockExact($observedAt);
  } elseif ($next !== null && $number($temps, $next) !== null) {
    // After 90 minutes, the next hour's forecast is a better guide than the last reading.
    $now = [
      'temp' => $number($temps, $next),
      'feels' => $number($feels, $next),
      'gust' => $number($gusts, $next),
      'icon' => $skyIcon($codeAt($next), $daylightNow ?? (int) ($number($hourly('is_day'), $next) ?? 1)),
      'word' => null,
    ];
    $stamp = $timeAt($next)->format('g') . $nbsp . $timeAt($next)->format('A') . ' forecast';
  }
  // Dew point is a better sign of muggy air than relative humidity, which is often high on cool days.
  $humidity = $fresh ? $number($current, 'relative_humidity_2m') : null;
  $muggy = false;
  if ($humidity > 0) {
    $g = log($humidity / 100) + (17.625 * $now['temp']) / (243.04 + $now['temp']);
    $dewPoint = (243.04 * $g) / (17.625 - $g);
    $warmer = round($now['feels'] ?? -99) - round($now['temp']);
    $muggy = ($warmer >= 2 && $dewPoint >= 18) || ($warmer >= -1 && $dewPoint >= 20);
  }
  // The icon already shows fog and smoke, so "Humid" comes first.
  $now['word'] = $muggy ? 'Humid' : ($now['icon'] === 'fog' ? 'Foggy' : null);

  // ---------- Rain, snow and ice ----------

  $isWet = function ($k) use ($count, $chanceAt, $codeAt, $rainAt, $snowAt, $number, $amounts, $wetCodes, $freezingCodes) {
    if ($k < 0 || $k >= $count) {
      return false;
    }
    $code = $codeAt($k);
    $chance = $chanceAt($k);
    $some =
      $snowAt($k) >= 0.1 ||
      $rainAt($k) >= 0.2 ||
      (in_array($code, $freezingCodes, true) && $number($amounts, $k) >= 0.1);
    $wetSky = $some || in_array($code, $wetCodes, true);
    if ($chance === null) {
      return $wetSky;
    }
    return $snowAt($k) >= 0.5 ||
      $rainAt($k) >= 1 ||
      $chance >= 60 ||
      ($chance >= 50 && $wetSky) ||
      ($chance >= 30 && $some);
  };
  $kindOf = fn($code) => match (true) {
    in_array($code, [66, 67], true) => 'freezing rain',
    in_array($code, [56, 57], true) => 'freezing drizzle',
    in_array($code, $stormCodes, true) => 'storms',
    in_array($code, $snowCodes, true) => 'snow',
    in_array($code, [51, 53, 55], true) => 'drizzle',
    in_array($code, [80, 81, 82], true) => 'showers',
    default => 'rain',
  };
  // Ice that's falling now lasts until the next hour at least.
  $icyNow = $fresh && in_array($currentCode, $freezingCodes, true);
  $kindAt = function ($k) use ($kindOf, $codeAt, $rainAt, $snowAt, $number, $temps, $wetCodes, $next, $icyNow, $currentCode) {
    $kind = $kindOf($k === $next && $icyNow ? $currentCode : $codeAt($k));
    if (in_array($kind, ['freezing rain', 'freezing drizzle', 'storms'], true)) {
      return $kind;
    }
    if ($snowAt($k) >= 0.1 && $rainAt($k) >= 0.2) {
      return 'mix';
    }
    if ($kind === 'snow' || $snowAt($k) >= 0.1) {
      return 'snow';
    }
    if ($kind !== 'rain' || $rainAt($k) >= 0.2 || in_array($codeAt($k), $wetCodes, true)) {
      return $kind;
    }
    // Only a high chance to go on, so use the temperature.
    return ($number($temps, $k) ?? 5) <= 0.5 ? 'snow' : 'rain';
  };

  // Group wet hours into events. Up to two dry hours don't split one.
  $wetNow = $fresh && in_array($currentCode, $wetCodes, true);
  $events = [];
  if ($next !== null) {
    $spell = null;
    $dryHours = 0;
    for ($k = $next; $k < $count; $k++) {
      if ($isWet($k)) {
        $spell = [$spell[0] ?? $k, $k];
        $dryHours = 0;
      } elseif ($spell && ++$dryHours > 2) {
        $events[] = $spell;
        $spell = null;
      }
    }
    if ($spell) {
      $events[] = $spell;
    }
    if ($wetNow && $events && $events[0][0] <= $next + 2) {
      $events[0][0] = $next;
    } elseif ($wetNow) {
      array_unshift($events, [$next, $next]);
    }
  }
  // Freezing rain is an event of its own, apart from the rain or snow before and after it.
  $events = array_merge(...array_map(function ($spell) use ($isWet, $kindAt) {
    $wetHours = array_values(array_filter(range(...$spell), $isWet));
    $icy = array_keys(array_filter($wetHours, fn($k) => str_starts_with($kindAt($k), 'freezing')));
    if (!$icy) {
      return [$spell];
    }
    [$start, $end] = [$icy[0], end($icy)];
    return array_values(array_filter([
      $start > 0 ? [$spell[0], $wetHours[$start - 1]] : null,
      [$start > 0 ? $wetHours[$start] : $spell[0], isset($wetHours[$end + 1]) ? $wetHours[$end] : $spell[1]],
      isset($wetHours[$end + 1]) ? [$wetHours[$end + 1], $spell[1]] : null,
    ]));
  }, $events));
  $describe = function ($spell) use (
    $isWet, $kindAt, $kindOf, $codeAt, $chanceAt, $rainAt, $snowAt, $number, $amounts, $timeAt, $fromAt,
    $next, $wetNow, $currentCode, $count,
  ) {
    [$first, $last] = $spell;
    $kinds = [];
    $turns = [];
    $chance = null;
    $snow = 0;
    $rain = 0;
    $water = 0;
    $heavy = false;
    for ($k = $first; $k <= $last; $k++) {
      if ($isWet($k)) {
        $kinds[] = $kindAt($k);
        $side = end($kinds) === 'snow' ? 'snow' : 'rain';
        if (end($kinds) !== 'mix' && $side !== (end($turns)[0] ?? null)) {
          $turns[] = [$side, $k];
        }
      } elseif ($k === $first) {
        $kinds[] = $wetNow ? $kindOf($currentCode) : $kindAt($k);
      }
      $snow += $snowAt($k);
      $rain += $rainAt($k);
      $water += $number($amounts, $k) ?? 0;
      $heavy = $heavy || in_array($codeAt($k), [65, 82], true);
      $chance = $chanceAt($k) === null ? $chance : max($chance ?? 0, $chanceAt($k));
    }
    $has = fn(...$names) => (bool) array_intersect($names, $kinds);
    $kind = match (true) {
      $has('freezing rain') => 'freezing rain',
      $has('freezing drizzle') => 'freezing drizzle',
      $has('storms') => 'storms',
      $has('mix'), $has('snow') && $has('rain', 'showers', 'drizzle') => 'mix',
      $has('snow') => 'snow',
      $has('rain') => 'rain',
      $has('showers') => 'showers',
      default => 'drizzle',
    };
    // Snow that turns to rain once, or the other way around.
    $order = $kind === 'mix' && count($turns) === 2 ? $turns : null;
    $name = match ($kind) {
      'freezing rain' => 'Freezing rain',
      'freezing drizzle' => 'Freezing drizzle',
      'storms' => 'Thunderstorms',
      'mix' => $order ? ucfirst($order[0][0]) . ', then ' . $order[1][0] : 'Rain and snow',
      'snow' => $snow < 1 ? 'Flurries' : (round($snow) >= 10 ? 'Heavy snow' : 'Snow'),
      'rain' => $rain < 1 ? 'Light rain' : ($heavy ? 'Heavy rain' : 'Rain'),
      'showers' => $heavy ? 'Heavy showers' : 'Showers',
      default => 'Drizzle',
    };
    $ice = in_array($kind, ['freezing rain', 'freezing drizzle'], true);
    $ongoing = $first === $next && ($wetNow || ($next > 0 && $isWet($next - 1)));
    return [
      'first' => $first,
      'last' => $last,
      'from' => $fromAt($first),
      'to' => $timeAt($last),
      'kind' => $kind,
      'name' => $name,
      'short' => match (true) {
        $ice => 'Ice',
        $kind === 'storms' => 'Storms',
        $kind === 'mix' => 'Rain/snow',
        $name === 'Flurries' => 'Flurries',
        default => $kind === 'snow' ? 'Snow' : 'Rain',
      },
      // What it turns to, when and how much of it.
      'turn' => $order ? [$order[1][0], $fromAt($order[1][1]), $order[1][0] === 'snow' ? [$snow, 'cm'] : [$rain, 'mm']] : null,
      'size' => match (true) {
        in_array($kind, ['snow', 'mix'], true) && $snow >= 1 => [$snow, 'cm'],
        $kind !== 'snow' && $rain >= 1 => [$rain, 'mm'],
        $ice && $water >= 1 => [$water, 'mm'],
        default => null,
      },
      'total' => in_array($kind, ['snow', 'mix'], true) ? $snow : $rain,
      'rain' => $rain,
      'chance' => $chance,
      'ice' => $ice,
      'ongoing' => $ongoing,
      // "60% chance" is still "possible".
      'likely' => $ongoing || $chance === null || $chance >= 65,
      // Runs to the edge of the forecast, so the end isn't known.
      'open' => $last >= $count - 2,
      'long' => $last >= $count - 2 || $last - $first > 20,
      'hazard' => $ice || $kind === 'storms' || $snow >= 10 || $rain >= 15,
    ];
  };
  $events = array_map($describe, $events);

  // ---------- Official alerts ----------

  // Most serious first. Statements get an outline and warnings a black background.
  $alerts = collect($alertItems)
    ->filter(
      fn($a) => !in_array(strtolower($a['status_en'] ?? ''), ['ended', 'cancelled', 'canceled'], true) &&
        !empty($a['expiration_datetime']) &&
        $toLocal($a['expiration_datetime'])->gt($drawnAt),
    )
    ->map(function ($a) use ($toLocal) {
      $type = strtolower($a['alert_type'] ?? '');
      $name = trim((string) ($a['alert_name_en'] ?? '')) ?: 'weather ' . ($type ?: 'alert');
      $rank = ['warning' => 2, 'watch' => 3, 'advisory' => 4, 'statement' => 5][$type] ?? 6;
      // "Orange Warning - Blizzard" reads better as "Orange blizzard warning". Yellow is the usual level.
      if (preg_match('/^(yellow|orange|red)\h+(warning|watch|advisory)\h*[-–—:]\h*(\S.*)$/iu', $name, $m)) {
        $colour = strtolower($m[1]);
        $name = ($colour === 'yellow' ? '' : $colour . ' ') . strtolower($m[3] . ' ' . $m[2]);
        $rank = ['red' => 0, 'orange' => 1][$colour] ?? $rank;
      }
      $end = !empty($a['event_end_datetime']) ? $toLocal($a['event_end_datetime']) : null;
      return [
        'name' => ucfirst($name),
        'text' => trim(str_replace(["\r\n", "\r"], "\n", (string) ($a['alert_text_en'] ?? ''))),
        'type' => $type,
        'warning' => $type === 'warning',
        'rank' => $rank,
        // 10:01 is how the feed writes 10:00.
        'end' => $end && $end->minute <= 5 ? $end->copy()->setTime($end->hour, 0) : $end,
      ];
    })
    // Neighbouring regions can repeat an alert. Keep the one that ends last.
    ->groupBy('name')
    ->map(fn($same) => $same->sortByDesc('end')->first())
    ->sortBy('rank')
    ->values();
  // A watch adds nothing once there's a warning for the same thing.
  $hazardName = fn($a) => strtolower(preg_replace('/^(?:orange|red) | (?:warning|watch|advisory|statement)$/i', '', $a['name']));
  $warnedFor = $alerts->where('warning', true)->map($hazardName);
  $alerts = $alerts->reject(function ($a) use ($hazardName, $warnedFor) {
    $hazard = $hazardName($a);
    return $a['type'] === 'watch' &&
      ($warnedFor->contains($hazard) || ($hazard === 'severe thunderstorm' && $warnedFor->contains('tornado')));
  })->values();
  $until = function ($end, $withDay = true) use ($shownAt, $clock, $clockExact, $dayName) {
    if (!$end || $end->lte($shownAt)) {
      return '';
    }
    // "Until midnight tomorrow" could be either night.
    if ($withDay && $end->format('G:i') === '0:00' && $dayName($end) !== '') {
      return 'through ' . $dayName($end);
    }
    return trim('until ' . ($end->minute ? $clockExact($end) : $clock($end)) . ' ' . ($withDay ? $dayName($end) : ''));
  };

  $alert = $alerts->first();
  $alertTitle = null;
  $alertOfficial = null;
  $alertRanges = [];
  // A generic name says nothing about the hazard, so lead with the opening of the bulletin.
  $generic = '/^(?:special )?(?:(?:weather )?(?:alert|statement|advisory|watch|warning)|air quality (?:alert|statement|advisory))$/i';
  if ($alert) {
    $alertTitle = $alert['name'];
    if ($alert['text'] !== '' && preg_match($generic, $alert['name'])) {
      $titles = preg_quote($alert['name'], '/') . '|(?:yellow|orange|red) \w+ - [^\n]+';
      $body = preg_replace('/^(?:' . $titles . ')[.:]?\s+/i', '', $alert['text']);
      $body = preg_replace('/^(?:What|Hazards?):\s*/i', '', $body);
      $opening = preg_split('/\n\h*\n|\n(?=(?:What|When|Where|Hazards?):)/i', $body, 2)[0];
      $opening = trim(preg_replace('/\s+/u', ' ', $opening));
      $lead = rtrim(preg_split('/(?<!\bSt\.)(?<!\bMt\.)(?<=[.!?])\s+(?=[A-Z])/u', $opening, 2)[0], '.');
      $lead = preg_replace('/^Rainy and windy conditions expected\b/i', 'Rain and wind expected', $lead);
      $days = '((?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day)';
      $lead = preg_replace_callback(
        '/\b' . $days . ' (?:through|to) ' . $days . '\b/i',
        fn($m) => substr($m[1], 0, 3) . '–' . substr($m[2], 0, 3),
        $lead,
      );
      // "Wildfire smoke is causing poor air quality and..." becomes "Wildfire smoke".
      $subject = '/^(.{4,34}?)\s+(?:is|are|will|may|has|have|continues?|expected|possible)\b/iu';
      if (mb_strlen($lead) > 40 && preg_match($subject, $lead, $m)) {
        $lead = $m[1];
      }
      if ($lead !== '' && mb_strlen($lead) <= 40 && strcasecmp($lead, $alert['name']) !== 0) {
        $alertTitle = ucfirst($lead);
        $alertOfficial = $alert['name'];
      }
      // Only use clear ranges listed under "What", never travel advice. Of the local maximums, only gusts count:
      // "60 to 70 km/h, with occasional gusts of 80 to 90 km/h possible near the Great Lakes" becomes "60–90 km/h".
      if ($alertOfficial && preg_match('/^What:\h*\n(.*?)(?:\n\h*\n|\n\w[^\n]*:|\z)/ims', $alert['text'], $section)) {
        foreach ([
          ['(?:Total )?rainfall(?: amounts)? of ', 'mm', '', ' mm rain'],
          ['(?:Total )?snowfall(?: amounts)? of ', 'cm', '', ' cm snow'],
          ['(?:Wind )?gusts of ', 'km/h', 'Gusts ', ' km/h'],
        ] as [$prefix, $unit, $before, $after]) {
          $pattern =
            '~^\h*' . $prefix . '(\d{1,3})\h*(?:to|–|-)\h*(\d{1,3})\h*' . $unit .
            '(?=\h*(?:\.$|$|, with (?:locally |occasional )))(.*)$~im';
          if (preg_match_all($pattern, $section[1], $found, PREG_SET_ORDER) === 1 && (int) $found[0][1] < (int) $found[0][2]) {
            preg_match_all('~(\d{2,3})\h*km/h~i', $found[0][3], $stronger);
            $alertRanges[] = $before . $found[0][1] . '–' . max([$found[0][2], ...$stronger[1]]) . str_replace(' ', $nbsp, $after);
          }
        }
      }
    }
  }
  // The highest figure a warning gives, like "gusts up to 90 km/h", "humidex near 40" or "ice buildup of 5 to 10 mm".
  // Statements can be about later in the week, so they don't count.
  $stated = function ($word, $unit, $from, $to) use ($alerts) {
    $figure = '(\d{1,3})(?:\s*(?:to|and|-|–)\s*(?:minus\s*|[-−])?(\d{1,3}))?';
    return $alerts->where('warning', true)->map(function ($a) use ($word, $unit, $figure) {
      preg_match('/\b(?:' . $word . ')\b[^.\d]{0,40}' . $figure . $unit . '/iu', $a['text'], $m);
      return max((int) ($m[1] ?? 0), (int) ($m[2] ?? 0));
    })->filter(fn($v) => $v >= $from && $v <= $to)->max();
  };
  $statedGusts = $stated('gusts?|gusting', '\s*km', 40, 250);
  $statedHumidex = $stated('humidex', '', 30, 60);
  $statedChill = $stated('wind chills?', '', 20, 70);
  $statedIce = $stated('ice (?:build-?up|accretion|accumulation)', '\s*mm', 1, 150);
  $about = fn($word) => $alerts->first(fn($a) => str_contains(strtolower($a['name'] . ' ' . $a['text']), $word));

  // ---------- Air quality, UV and wind ----------

  $air = null;
  if ($airReading && is_numeric($airReading['aqhi']) && !empty($airReading['observation_datetime'])) {
    $recent = $toLocal($airReading['observation_datetime'])->gte($drawnAt->copy()->subHours(3));
    $air = $recent ? max(1, (int) round($airReading['aqhi'])) : null;
  }
  $airText = 'Air quality ' . ($air > 10 ? '10+' : $air);
  $airRisk = match (true) {
    $air <= 3 => 'low risk',
    $air <= 6 => 'moderate risk',
    $air <= 10 => 'high risk',
    default => 'very high risk',
  };
  $airWarning = $alerts->first(fn($a) => $a['warning'] && stripos($a['name'], 'air quality') !== false);
  $airRank = $airWarning['rank'] ?? 9;
  // An orange warning means 10+, either already or on the way.
  $airWorsens = $airRank < 2 && $air !== null && $air <= 10;
  // An alert can start before the smoke does.
  $smoke = $about('smoke');
  $hazy = $smoke && ($air === null || $air >= 4);
  if ($hazy && in_array($now['icon'], ['sunny', 'moon', 'partly', 'partly-night', 'cloud'], true)) {
    $now['icon'] = 'smoke';
    $now['word'] ??= 'Smoky';
  }

  // The strongest UV still to come today.
  $uv = $fresh ? $number($current, 'uv_index') : null;
  for ($k = $next ?? $count; $k < $count && $timeAt($k)->isSameDay($shownAt); $k++) {
    $uv = max($uv ?? 0, $number($uvs, $k) ?? 0);
  }
  if (!$uvs && $hourNow < 16) {
    $uv = $dayValue('uv_index_max', $shownAt);
  }
  $uv = is_numeric($uv) ? (int) round($uv) : 0;
  // Sun protection is recommended from 3. The official words for 3 to 7, "moderate" and "high", don't say so.
  $uvText = 'UV ' . $uv . match (true) {
    $uv >= 11 => ' (extreme)',
    $uv >= 8 => ' (very high)',
    default => ' (wear sunscreen)',
  };

  $ahead = $next === null ? [] : range($next, min($count - 1, $next + 13));
  $gustNow = round($now['gust'] ?? 0);
  $gustiest = $extreme($gusts, $ahead, 1);
  $gustPeak = max($gustNow, $gustiest === null ? 0 : round($gusts[$gustiest]));
  $windAlert = $about('wind') !== null;

  // ---------- Temperatures to come ----------

  // "Tonight" runs to 9 AM, so it includes the coldest hours around dawn.
  $dawn = ($overnight ? $shownAt : $tomorrow)->copy()->setTime(9, 0);
  $tonight = [];
  $today = [];
  for ($k = $next ?? $count; $k < $count; $k++) {
    if ($timeAt($k)->lte($dawn)) {
      $tonight[] = $k;
    }
    if ($timeAt($k)->isSameDay($shownAt)) {
      $today[] = $k;
    }
  }
  $nightly = $hourNow >= 12 || $overnight;
  $feelsNow = $now['feels'];

  $lowest = $nightly ? $extreme($temps, $tonight, -1) : null;
  $low = $lowest === null ? null : (float) $temps[$lowest];
  if ($low !== null && $fresh && ($hourNow >= 17 || $overnight)) {
    $low = min($low, $now['temp']);
  }
  $nightText = $low === null ? null : 'low ' . $degrees($low);
  $lowText = $low === null ? null : ($overnight ? 'Overnight low ' : 'Low tonight ') . $degrees($low);
  if ($low !== null && $now['temp'] !== null && round($low) >= round($now['temp'])) {
    // The low is already here, so "low tonight" would sound like it's getting colder.
    $mildest = $extreme($temps, $tonight, 1);
    if ($overnight) {
      $lowText = null;
    } elseif ($timeAt($mildest)->isSameDay($tomorrow) && round($temps[$mildest]) - round($now['temp']) >= 3) {
      $nightText = $degrees($temps[$mildest]) . ' by morning';
      $lowText = 'Rising to ' . $nightText;
    }
  }

  $warmest = $extreme($temps, $today, 1);
  $todayByDay = array_values(array_filter($today, fn($k) => $timeAt($k)->hour <= 20));
  // The high is the day's, unless the night will be clearly warmer.
  $dayPeak = $extreme($temps, $todayByDay, 1);
  if ($dayPeak !== null && round($temps[$warmest]) - round($temps[$dayPeak]) < 2) {
    $warmest = $dayPeak;
  }
  // In the morning, the high matters even if it won't get much warmer.
  $climb = $warmest === null || $now['temp'] === null ? -99 : round($temps[$warmest]) - round($now['temp']);
  $climbs = $climb >= ($hourNow < 12 && $warmest === $dayPeak ? 0 : 2);
  $highText = null;
  $chilly = false;
  if ($climbs && !$overnight) {
    // On a windy day the high alone sounds milder than it is.
    $felt = $number($feels, $warmest);
    $chilly = $felt !== null && round($temps[$warmest]) - round($felt) >= 5;
    $highText = 'High ' . $degrees($temps[$warmest]) . ($chilly ? ', feels like ' . $degrees($felt) : '');
    if ($climb >= 2 && $timeAt($warmest)->hour >= 20) {
      $highText = 'Up to ' . $degrees($temps[$warmest]) . ' by ' . $clock($timeAt($warmest));
    }
  }

  $freezesAt = function ($keys) use ($number, $temps) {
    $found = null;
    foreach (array_reverse(array_values($keys)) as $k) {
      if (($number($temps, $k) ?? 99) >= 0) {
        break;
      }
      $found = $k;
    }
    return $found;
  };

  $coldest = $extreme($feels, $nightly ? array_unique([...$ahead, ...$tonight]) : $ahead, -1);
  $colderText = null;
  if ($coldest !== null && $feelsNow !== null) {
    $to = round($feels[$coldest]);
    if ($to <= round($feelsNow) - 3 && $to <= 2) {
      $colderText = 'Feels like ' . $degrees($to) . ' ' . $partOfDay($timeAt($coldest));
    }
  }
  // Tomorrow's row already says how cold the morning feels.
  $soonCold = str_ends_with((string) $colderText, 'by morning') ? null : $colderText;
  // A big drop before people get home changes what to wear, so it comes before the high.
  $dropText = null;
  $coolest = $overnight ? null : $extreme($feels, array_filter($today, fn($k) => $timeAt($k)->hour <= 18), -1);
  if ($coolest !== null && $feelsNow !== null && round($feelsNow) - round($feels[$coolest]) >= 5) {
    $dropText = 'Feels like ' . $degrees($feels[$coolest]) . ' by ' . $clock($timeAt($coolest));
  }
  $nextText = $dropText ?? $highText ?? ($overnight ? $lowText : $soonCold ?? $lowText);

  // ---------- What leads ----------

  // A freezing rain warning can run a little past the forecast, and it's still icy then.
  $iceAlert = $alerts->first(fn($a) => $a['type'] !== 'statement' && $a['end'] && !$a['end']->minute && stripos($a['name'], 'freezing') !== false);
  foreach ($iceAlert ? $events : [] as $i => $e) {
    $following = $events[$i + 1]['from'] ?? null;
    if ($e['ice'] && $iceAlert['end']->between($e['to'], $e['to']->copy()->addHours(3)) && (!$following || $following->gte($iceAlert['end']))) {
      $events[$i]['to'] = $iceAlert['end'];
    }
  }

  // Events that belong on this screen: the next 14 hours by day, through 9 PM tomorrow at night.
  $lastHour = $next === null ? 0 : $next + 13;
  if ($evening || $overnight) {
    $lastTime = ($evening ? $tomorrow : $shownAt)->copy()->setTime(21, 0);
    for ($k = $next ?? $count; $k < $count && $timeAt($k)->lte($lastTime); $k++) {
      $lastHour = $k;
    }
  }
  // So does ice that's likely before tomorrow's early commute, after anything likely today.
  $commute = $tomorrow->copy()->setTime(6, 0);
  $near = array_values(array_filter(
    $events,
    fn($e) => $e['first'] <= $lastHour || ($e['ice'] && $e['likely'] && $e['from']->lt($commute)),
  ));

  // An official warning for rain, snow or ice. Some are for things an hourly forecast can't show.
  $sudden = '/thunderstorm|tornado|flash freeze|squall|blizzard|hurricane|tropical/i';
  $wet = '/rain|snow|storm|hail|drizzle|tornado|flash freeze|squall|blizzard|hurricane|tropical|winter/i';
  $wetWarnings = $alerts->filter(fn($a) => $a['warning'] && preg_match($wet, $a['name']));
  // The most serious one, and of those, the kind that needs the most attention.
  $wetWarnings = $wetWarnings->filter(fn($a) => $a['rank'] === $wetWarnings->min('rank') || stripos($a['name'], 'tornado') !== false);
  $wetWarning = $wetWarnings->first(fn($a) => stripos($a['name'], 'tornado') !== false)
    ?? $wetWarnings->first(fn($a) => preg_match($sudden, $a['name']))
    ?? $wetWarnings->first();
  $wetAlert = $wetWarning
    ?? $alerts->first(fn($a) => in_array($a['type'], ['watch', 'advisory'], true) && preg_match($wet, $a['name']));
  // Whether an event is the weather an alert is about.
  $isAbout = function ($alert, $e) use ($shownAt) {
    $name = strtolower($alert['name'] ?? '');
    $end = $alert['end'] ?? null;
    return match (true) {
      $name === '' || ($end && $end->gt($shownAt) && $e['from']->gte($end)) => false,
      str_contains($name, 'freezing') => $e['ice'],
      (bool) preg_match('/snow|squall|blizzard|winter/', $name) => $e['ice'] || in_array($e['kind'], ['snow', 'mix'], true),
      default => $e['kind'] !== 'snow',
    };
  };
  $warnedOf = fn($e) => $isAbout($wetWarning, $e);
  if ($wetAlert) {
    // It belongs on this screen however far off it is.
    $expected = collect($events)->first(fn($e) => $isAbout($wetAlert, $e)) ?? ($wetWarning && !$near ? $events[0] ?? null : null);
    if ($expected && !in_array($expected['first'], array_column($near, 'first'), true)) {
      $near[] = $expected;
    }
  }
  // What a warning is about comes first, then ice. Under an alert, so does anything likely.
  $order = fn($e) => [
    match (true) {
      $warnedOf($e) => 0,
      $e['ice'] && $e['likely'] && $e['first'] <= $lastHour => 1,
      default => $wetAlert && !$e['likely'] ? 3 : 2,
    },
    $e['first'],
  ];
  usort($near, fn($a, $b) => $order($a) <=> $order($b));
  $event = $near[0] ?? null;
  // Ice, the next one that's likely, or just the next one.
  $rest = array_slice($near, 1);
  $second = collect($rest)->first(fn($e) => $e['ice'] && $e['likely'])
    ?? collect($rest)->first(fn($e) => $e['likely'])
    ?? $rest[0]
    ?? null;
  // The warning itself leads when the hourly forecast can't show it or has missed it.
  $official = $wetWarning && (preg_match($sudden, $wetWarning['name']) || !$event || !$warnedOf($event)) ? $wetWarning : null;
  $tornado = $official && stripos($official['name'], 'tornado') !== false;
  // One small, unlikely event many hours away doesn't deserve the headline.
  $minor =
    $event &&
    !$second &&
    !$isAbout($wetAlert, $event) &&
    !$event['likely'] &&
    !$event['hazard'] &&
    $event['from']->gte($shownAt->copy()->addHours(6));
  // Heat or bitter cold.
  // 'short' starts a headline when rain or snow follows. 'line' is for when something else is the headline.
  $tempStory = null;
  $throughout = match (true) {
    $hourNow >= 17 => 'all night',
    $hourNow >= 12 => 'into tonight',
    default => 'all day',
  };
  // Until the evening, tomorrow's heat is left to the bottom row.
  $beforeDawn = fn($k) => $timeAt($k)->lt($tomorrow->copy()->setTime(5, 0));
  $hotHours = $evening || $overnight ? range($next ?? 0, $lastHour) : array_filter($ahead, $beforeDawn);
  $hottest = $next === null ? null : $extreme($feels, $hotHours, 1);
  $firstHour = function ($test) use ($ahead, $feels, $number) {
    foreach ($ahead as $k) {
      if ($number($feels, $k) !== null && $test($feels[$k])) {
        return $k;
      }
    }
    return null;
  };
  // The headline uses the temperature. "Feels like" can be well off the humidex and wind chill in the news.
  if ($coldest !== null && $feels[$coldest] <= -20) {
    $already = $feelsNow !== null && $feelsNow <= -20;
    $eases = $firstHour(fn($v) => $v > -15);
    $coldNight = $timeAt($coldest)->hour >= 17 || $timeAt($coldest)->hour < 10;
    $coldHours = array_merge($ahead, $coldNight ? $tonight : []);
    $dayLow = min(array_filter(array_map(fn($k) => $number($temps, $k), $coldHours), 'is_numeric') ?: [$feels[$coldest]]);
    // The coldest hours are around dawn, so "into tonight" would end it too soon.
    $lasts = $hourNow >= 12 && $hourNow < 17 ? 'into ' . $tomorrowName : $throughout;
    $cold = $already
      ? ['Bitter cold', $eases === null ? $lasts : 'until ' . $clock($timeAt($eases))]
      : ['Bitter cold', $coldNight ? 'tonight' : 'today'];
    $peakText = 'Feels like ' . $degrees($feels[$coldest]) . ' by ' . $clock($timeAt($coldest));
    // A warning's wind chill counts when it's worse than the forecast's.
    $felt = $statedChill > -$feels[$coldest] ? 'wind chill near ' . $degrees(-$statedChill) : 'feels like ' . $degrees($feels[$coldest]);
    $tempStory = [
      'headline' => $cold,
      'detail' => $already ? $colderText : 'Low ' . $degrees($dayLow) . ', ' . $felt,
      'next' => $already ? $highText ?? $lowText : ($hourNow < 12 ? $highText : null),
      'short' => $already ? 'Bitter cold' : null,
      'line' => $already ? implode(' ', $cold) : $peakText,
    ];
  } elseif ($hottest !== null && $feels[$hottest] >= 32) {
    $isTomorrow = $evening && $timeAt($hottest)->isSameDay($tomorrow);
    $highs = array_map(fn($k) => $number($temps, $k), $isTomorrow ? range($next, $lastHour) : ($todayByDay ?: $today ?: $ahead));
    $highs = array_filter([...$highs, $isTomorrow ? null : $now['temp']], fn($v) => $v !== null);
    $dayHigh = $highs ? max($highs) : $feels[$hottest];
    $peakText = round($feels[$hottest]) - round($dayHigh) >= 2
      ? 'Feels like ' . $degrees($feels[$hottest]) . ' by ' . $clock($timeAt($hottest))
      : null;
    $rise = round($feels[$hottest]) - round($feelsNow ?? 0);
    $hotNow = $feelsNow !== null && $feelsNow >= 32;
    $hotDay = $isTomorrow ? $tomorrowName : ($hourNow >= 17 ? 'tonight' : 'today');
    $hot = ['Hot ' . $hotDay . ',', 'high ' . $degrees($dayHigh)];
    if ($hotNow && $rise < 2 && !$isTomorrow) {
      // Already about as hot as it gets, so say how long it lasts.
      $cools = $firstHour(fn($v) => $v < 32);
      $hotAgain = !$evening && array_filter(
        array_keys($hours),
        fn($k) => $timeAt($k)->isSameDay($tomorrow) && $number($feels, $k) >= 32,
      );
      $hot = $hotAgain
        ? ['Hot ' . $hotDay, 'and ' . $tomorrowName]
        : ['Hot', $cools === null ? $throughout : 'until ' . $clock($timeAt($cools))];
      $peakText = $rise > 0 ? $peakText : null;
    }
    $higher = !$isTomorrow && $now['temp'] !== null && round($dayHigh) > round($now['temp']);
    $tempStory = [
      'headline' => $hot,
      'detail' => $peakText,
      'next' => $higher || (!$nightly && !$isTomorrow) ? 'High ' . $degrees($dayHigh) : $lowText,
      'short' => 'Hot ' . ($hourNow >= 17 && $hotNow ? 'now' : $hotDay),
      'line' => str_ends_with($hot[0], ',') && !$isTomorrow ? $peakText : implode(' ', $hot),
    ];
  }
  // It comes before rain or snow that's hours away and after the hottest part of the day.
  $tempFirst =
    $tempStory &&
    $tempStory['short'] &&
    $event &&
    !$event['ongoing'] &&
    $event['first'] <= $lastHour &&
    ($event['likely'] || !$wetWarning) &&
    // The rain or snow a warning is about leads, unless there's one just as serious for the temperature.
    (!$warnedOf($event) || $alerts->contains(fn($a) => $a['warning'] && $a['rank'] <= $wetWarning['rank'] && preg_match('/heat|cold/i', $a['name']))) &&
    $event['from']->gte($shownAt->copy()->addHours(3)) &&
    ($event['first'] > $hottest || $tempStory['short'] === 'Bitter cold');

  // The first hour without fog. An advisory can last a little longer than the forecast does.
  $fogAlert = $about('fog');
  $clearOfFog = function ($keys) use ($codeAt, $timeAt, $fogAlert) {
    $end = $fogAlert['end'] ?? null;
    foreach ($keys as $k) {
      $advised = $end && $timeAt($k)->between($end->copy()->subHours(3), $end, false);
      if (!in_array($codeAt($k), [45, 48], true) && !$advised) {
        return $k;
      }
    }
    return null;
  };
  $foggy = $now['icon'] === 'fog' && $ahead && in_array($codeAt($next), [45, 48], true);
  $fogEnds = $foggy ? $clearOfFog($ahead) : null;

  // A real fall before midnight: 5 degrees or more, either through freezing or 9 degrees within 6 hours.
  $fall = null;
  if ($next !== null && $now['temp'] !== null && !$evening && !$overnight) {
    $hoursLeft = array_values(array_filter(
      range($next, $count - 1),
      fn($k) => $timeAt($k)->lte($tomorrow->copy()->startOfDay()) && ($hourNow >= 8 || $k < $next + 14),
    ));
    $bottom = $extreme($temps, $hoursLeft, -1);
    $steep = false;
    foreach ($hoursLeft as $k) {
      $steep = $steep || (in_array($k + 6, $hoursLeft, true) && $number($temps, $k) - $number($temps, $k + 6) >= 9);
    }
    $start = round($now['temp']);
    $end = $bottom === null ? $start : round($temps[$bottom]);
    if ($start - $end >= 5 && ($steep || ($start >= 1 && $end <= 0))) {
      $freezes = $start >= 1 && $end <= -2 ? $freezesAt($hoursLeft) : null;
      foreach (array_reverse($hoursLeft) as $k) {
        $bottom = round($number($temps, $k) ?? 99) <= $end ? $k : $bottom;
      }
      // Most of a big fall can be over hours before the lowest point. Then go by when it levels off.
      $peakAt = $warmest !== null && $warmest < $bottom && $temps[$warmest] > $now['temp'] ? $warmest : $next - 1;
      $drop = max($start, $peakAt < $next ? $start : round($temps[$peakAt])) - $end;
      foreach ($hoursLeft as $k) {
        $rest = array_filter(array_slice($temps, $k, 4), 'is_numeric');
        if ($drop < 8 || $k > $bottom - 3) {
          break;
        }
        if ($k > $peakAt && $rest && $temps[$k] - $end <= $drop / 4 && $temps[$k] - min($rest) < 2) {
          $bottom = $k;
          break;
        }
      }
      $fall = [
        'to' => $bottom,
        'freezes' => $freezes !== null && $freezes < $bottom ? 'Below freezing by ' . $clock($timeAt($freezes)) : null,
      ];
    }
  }

  // By day, today comes before rain or snow that starts after midnight, unless there's an alert for it.
  $midnight = $tomorrow->copy()->startOfDay();
  $todayFirst =
    $event &&
    $event === $events[0] &&
    !$event['ongoing'] &&
    !$isAbout($wetAlert, $event) &&
    $event['from']->gte($midnight) &&
    ($climbs || ($fall !== null && !$event['hazard'])) &&
    !$evening &&
    !$overnight &&
    count($todayByDay) >= 4;

  // Warnings the hourly forecast can't show, then weather to dress or plan for, then air, wind and fog.
  // Everything comes before "dry".
  // Smoke and other bad air come before heat, and the worst comes before rain too, unless there's a more serious warning.
  $badAir = ($airRank < 2 || ($air ?? ($airWarning ? 7 : 0)) >= 7) &&
    !$alerts->contains(fn($a) => $a['warning'] && $a['rank'] < $airRank);
  // A frost advisory, for example, comes before "dry tonight".
  $otherAlert = $alerts->first(fn($a) => in_array($a['type'], ['warning', 'watch', 'advisory'], true) && !preg_match($generic, $a['name']));
  $leads = match (true) {
    $official !== null => 'official',
    $next === null => 'nothing',
    $badAir && ($air > 10 || $airRank < 2 || ($tempStory && (!$event || $minor || $todayFirst || $tempFirst))) => 'air',
    $tempFirst => 'temperature',
    $event && !$minor && !$todayFirst => 'event',
    $tempStory !== null => 'temperature',
    $air >= 7 => 'air',
    $fall !== null => 'fall',
    $gustPeak >= 60, $statedGusts >= 60 => 'wind',
    $foggy => 'fog',
    $otherAlert !== null => 'alert',
    default => 'dry',
  };

  // ---------- Alert bar ----------

  // "Wind and extreme cold warnings", "Extreme cold warning and blowing snow advisory".
  $plural = ['watch' => 'watches', 'advisory' => 'advisories'];
  // "Special air quality statement" doesn't say why.
  $nameOf = fn($a) => preg_match('/air quality statement/i', $a['name']) && stripos($a['text'], 'smoke') !== false
    ? 'Wildfire smoke statement'
    : $a['name'];
  $listOf = function ($some) use ($plural, $nameOf) {
    $groups = $some->groupBy('type')->map(function ($same, $type) use ($plural, $nameOf) {
      $names = $same->map(fn($a) => trim(preg_replace('/' . preg_quote($type, '/') . '$/i', '', lcfirst($nameOf($a)))))->values();
      // "Special weather and air quality statements" says "special" once.
      $names = $names->map(fn($name, $i) => $i && str_starts_with($name, 'special ') ? substr($name, 8) : $name);
      return $names->join(', ', ' and ') . ' ' . ($same->count() > 1 ? $plural[$type] ?? $type . 's' : $type);
    });
    return ucfirst($groups->values()->join(', ', ' and '));
  };
  // Rows of text, what goes on the right, size and weight.
  $alertRows = [];
  $barHeight = 0;
  if ($alert) {
    $ends = $until($alert['end']);
    $barRoom = 752 - 6 - 15 - 61;
    // The longest-lasting of the others first. During a tornado warning, they can wait.
    $others = $tornado ? collect() : $alerts->slice(1)->sortBy([['rank', 'asc'], ['end', 'desc']])->values();
    $airAlert = $about('air quality');
    if ($air !== null && !$alert['warning'] && ($airAlert === $alert || ($airAlert && $alertOfficial))) {
      $alertRanges = [...array_slice($alertRanges, 0, 1), $airText . ' (' . $airRisk . ')'];
    }
    if ($alertRanges || $alertOfficial) {
      $alertRows[] = [$alertTitle, $alertRanges[0] ?? '', 29, 700];
      $text = trim($alertOfficial . ' ' . $ends);
      if ($others->isNotEmpty()) {
        // "Air quality statement until 6 PM tomorrow, weather statement", or a count when that's too long.
        $text = ucfirst(str_ireplace('special ', '', $text));
        $longer = $text . ', ' . lcfirst(str_ireplace('special ', '', $listOf($others)));
        $aside = $alertRanges[1] ?? '';
        $space = $barRoom - ($aside === '' ? 0 : 16 + $textWidth($aside, 21, 700));
        $text = $textWidth($longer, 21, 500) <= $space ? $longer : $text . ', plus ' . $others->count() . ' more';
      }
      $alertRows[] = [$text, $alertRanges[1] ?? '', 21, 500];
    } elseif ($others->isNotEmpty()) {
      // Every alert by name if that fits, or as many as do. One end time can't speak for alerts that end at different times.
      $names = $others->map(fn($a) => preg_replace('/^special | (?:warning|watch|advisory)$/i', '', lcfirst($nameOf($a))));
      $text = $others->count() > 2 ? ucfirst($names->join(', ')) : $listOf($others);
      for ($named = $others->count(); $textWidth($text, 24, 700, -0.012) > $barRoom && $named > 0; $named--) {
        $rest = $others->count() - $named;
        $text = ucfirst($names->take($named)->join(', ')) . ($rest ? ', plus ' . $rest . ' more' : '');
      }
      $sameEnd = $others->map(fn($a) => $until($a['end']))->unique();
      $alertRows[] = [$alertTitle, $ends, 28, 700];
      $alertRows[] = [$text, $sameEnd->count() === 1 ? $sameEnd->first() : '', 28, 700];
    } else {
      $alertRows[] = [$alertTitle, $ends, 30, 700];
    }
    $barHeight = count($alertRows) === 1 ? 56 : ($alertRows[1][2] > 21 ? 82 : 76);
    // Both rows' times are the same size, a little smaller when a long name needs the room.
    $roomy = collect($alertRows)->every(
      fn($row) => $row[1] === '' || $textWidth($row[0], $row[2], $row[3], -0.012) + 16 + $textWidth($row[1], 25, 700) <= $barRoom,
    );
    foreach ($alertRows as $i => [$text, $aside, $px, $weight]) {
      $asideSize = $px > 21 ? ($roomy ? 25 : 23) : 21;
      $asideWeight = in_array($aside, $alertRanges, true) ? 700 : 500;
      // The time itself is bold.
      $space = $barRoom - ($aside === '' ? 0 : 16 + $textWidth($aside, $asideSize, 700));
      if ($textWidth($text, 21, $weight) > $space) {
        // Shorten what can be shortened before dropping anything.
        $text = str_replace('Special ', '', $text);
        $aside = preg_replace('/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*day\b/', '$1', $aside);
        $space = $barRoom - ($aside === '' ? 0 : 16 + $textWidth($aside, $asideSize, 700));
      }
      if ($textWidth($text, 21, $weight) > $space) {
        [$aside, $space] = ['', $barRoom];
      }
      $alertRows[$i] = [
        'text' => ucfirst($text),
        'size' => $fitText([$text], $px > 21 ? [$px, 26, 24, 21] : [21, 18], $space, $weight, -0.012),
        'weight' => $weight,
        'aside' => $aside,
        'asideSize' => $asideSize,
        'asideWeight' => $asideWeight,
      ];
    }
  }
  $barSays = implode(' ', array_column($alertRows, 'aside'));
  // One block, or one for each row when they're different alerts. Warnings are solid black, everything else gets an outline.
  $alertBlocks = [];
  foreach ($barHeight > 76 ? [[$alert], $others->all()] : ($alert ? [[$alert]] : []) as $i => $covered) {
    $alertBlocks[] = [
      'solid' => collect($covered)->contains('warning', true),
      'icon' => collect($covered)->every(fn($a) => $a['type'] === 'statement') ? 'info' : 'warning',
      'rows' => $barHeight > 76 ? [$alertRows[$i]] : $alertRows,
    ];
  }

  // ---------- Headline and details ----------

  // Two lines, what and when. The lines under them go in this order: $before, $span and $key (always there), $details,
  // anything that needs a warning, then $nextText.
  $before = null;
  $span = null;
  $key = null;
  $details = [];
  $chance = null;
  // Numbers and times are bold in the smaller text, so they're measured that way.
  $timeParts = '(?:noon|midnight|\d+(?:\h[AP]M)?)–(?:noon|midnight|\d+\h[AP]M)|(?<=\h)\d+(?::\d+)?\h[AP]M|(?<=by |until |from )(?:noon|midnight)';
  $figures = 'UV \d+|(?<=umidex |umidex up to )\d+|(?<=quality )\d+(?:–10)?\+?|10\+(?= expected)';
  $boldParts = '/(−?\d+°|\d+%|' . $figures . '|\d+(?:–\d+)?\+?\h(?:mm|cm|km\/h)|' . $timeParts . ')/u';
  $fits = function ($text, $px) use ($textWidth, $boldParts, $rightWidth) {
    $width = 0;
    foreach (preg_split($boldParts, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
      $width += $textWidth($part, $px, $i % 2 ? 700 : 500, -0.008);
    }
    return $width <= $rightWidth;
  };
  $sizeFor = fn($lines, $sizes) => collect($sizes)->first(fn($px) => collect($lines)->every(fn($line) => $fits($line, $px))) ?? end($sizes);
  // "About 60 mm" is as exact as a forecast gets.
  $sizeText = fn($total) => ($total[0] < 9.5 ? round($total[0]) : round($total[0] / 5) * 5) . $nbsp . $total[1];
  $begun = fn($e) => $e['ongoing'] || $e['from']->lte($shownAt);
  $eventTime = function ($e) use (
    $begun, $clock, $range, $lastsLong, $endDay, $alert, $shownAt, $throughout, $midnight, $evening, $overnight,
  ) {
    if (!$begun($e)) {
      // By day, "3 AM–5 PM" could look like it ends today.
      $unclear = !$evening && !$overnight && $e['from']->gte($midnight) && $e['from']->lt($midnight->copy()->addHours(6)) &&
        $e['to']->gte($midnight->copy()->addHours(10));
      return $e['long'] || $unclear || $lastsLong($e['from'], $e['to'])
        ? 'from ' . $clock($e['from'])
        : $range($e['from'], $e['to']);
    }
    if ($e['long']) {
      return $e['ongoing'] ? 'continuing' : $throughout;
    }
    $day = $endDay($e['to']);
    // Say "today" under an alert that's still in effect at the same time tomorrow.
    if ($day === '' && $e['to']->isSameDay($shownAt) && $alert && $alert['end'] && $alert['end']->gt($e['to']->copy()->addDay())) {
      $day = 'today';
    }
    return trim('until ' . $clock($e['to']) . ' ' . $day);
  };
  // Something that starts at midnight belongs to the day after it.
  $eventDay = fn($e) => $begun($e) ? '' : $dayIfNeeded($e['from']->copy()->addMinute());
  // In the headline, "into tomorrow" is enough. The bar or the bottom row has the exact time.
  $intoTomorrow = fn($when, $end) => $end && $end->hour >= 6 && $end->isSameDay($tomorrow) && in_array($when, ['', $until($end)], true)
    ? 'into ' . $tomorrowName
    : $when;
  // An event on one line, in the most complete version that fits.
  $oneLine = function ($e, $again = false, $aside = '') use ($eventDay, $eventTime, $fits) {
    $maybe = $e['likely'] ? '' : ' possible';
    $name = $again ? 'More ' . lcfirst($e['name']) : $e['name'];
    $time = trim($eventDay($e) . ' ' . $eventTime($e));
    foreach ([
      [$name . $maybe . ' ' . $time . $aside, 34],
      [$name . $maybe . ' ' . $time, $aside ? 34 : 31],
      [$e['short'] . $maybe . ' ' . $time, 28],
      [$e['short'] . $maybe . ' ' . $eventDay($e), 28],
    ] as [$text, $px]) {
      if ($fits($text, $px)) {
        break;
      }
    }
    return trim($text);
  };
  // The amount in the alert: "10–20 cm", or "20+ cm" when the forecast has more.
  $officialAmount = function ($e) use ($wetAlert, $isAbout, $nbsp) {
    if (!$e['size'] || $e['ongoing'] || !$wetAlert || !$isAbout($wetAlert, $e)) {
      return null;
    }
    [$expected, $unit] = $e['size'];
    // "Snowfall amounts of 10 to 20 cm" or "total rainfall of 50 mm", but not "2 to 4 cm per hour".
    $pattern = '/\b(?:rain|snow)(?:fall)?\b[^.\d]{0,40}(\d{1,3})(?:\s*(?:to|-|–)\s*(\d{1,3}))?\s*' . $unit . '\b(?!\s*(?:per|an|\/))/iu';
    if (!preg_match($pattern, $wetAlert['text'], $m)) {
      return null;
    }
    [$least, $most] = [(int) $m[1], (int) ($m[2] ?? $m[1])];
    return match (true) {
      $most < round($expected) => $most . '+' . $nbsp . $unit,
      $least < $most => $least . '–' . $most . $nbsp . $unit,
      default => 'about ' . $most . $nbsp . $unit,
    };
  };
  // For when something else is the headline.
  $laterEvent = $event && !$event['likely'] && $second && $second['likely'] ? $second : $event;
  $laterOn = $laterEvent ? $oneLine($laterEvent) : null;
  $headSizes = [64, 60, 56, 49, 42, 36, 30];
  $headStyle = [$rightWidth - 6, 700, -0.024, 0.055];
  $headSizeOf = fn($words) => $fitText($words, $headSizes, ...$headStyle);

  // "Dry today and tomorrow", "Dry until noon tomorrow". An unknown chance isn't zero.
  $dryWords = ['Forecast', 'unavailable'];
  $slight = null;
  $slightChance = fn($keys) => round($chances[$extreme($chances, $keys, 1)], -1) . '% chance of ' .
    str_replace('mix', 'rain or snow', $kindAt($extreme($chances, $keys, 1)));
  // "40% chance of rain 3–5 PM", if it's only for part of the day.
  $slightWhen = function ($keys) use ($slightChance, $chanceAt, $fromAt, $timeAt, $next, $clock, $range, $fits) {
    $some = array_values(array_filter($keys, fn($k) => $chanceAt($k) >= 30));
    [$first, $last] = [$some[0], end($some)];
    $hoursLong = $slightChance($keys) . ' ' . ($first === $next ? 'until ' . $clock($timeAt($last)) : $range($fromAt($first), $timeAt($last)));
    return $last - $first < 8 && $fits($hoursLong, 31) ? $hoursLong : $slightChance($keys);
  };
  if ($next !== null) {
    $later = $events[0] ?? null;
    $soon = $later && $later['from']->lte($tomorrow->copy()->endOfDay());
    $dryHours = array_values(array_filter($ahead, fn($k) => !$soon || $k < $later['first']));
    $known = array_filter(array_map($chanceAt, $dryHours), fn($v) => $v !== null);
    $dry = $known && max($known) >= 30 ? 'Mostly dry' : 'Dry';
    $slight = $known && max($known) >= 30 ? $slightWhen($dryHours) : null;
    $lastTime = $timeAt($count - 1);
    $dryWords = match (true) {
      count($known) < count($dryHours) => ['Rain chance', $known ? 'incomplete' : 'unavailable'],
      $soon => [$dry . ' until', $clockDay($later['from'])],
      $lastTime->gte($tomorrow->copy()->setTime(20, 0)) => [
        $dry . ($hourNow >= 17 ? ' tonight' : ' today'),
        'and ' . $tomorrowName,
      ],
      default => [$dry, 'through ' . $clockDay($lastTime)],
    };
  }

  // "Heavy snow" for a snowfall warning, "Severe storms" for a severe thunderstorm warning.
  $hazardOf = function ($a) use ($smoke, $air, $hazardName) {
    $name = $hazardName($a);
    $storm = $a['type'] === 'watch' ? 'Storms' : 'Severe storms';
    return [
      'severe thunderstorm' => $storm,
      'thunderstorm' => $storm,
      'tornado' => $storm,
      'snow' => 'Heavy snow',
      'snowfall' => 'Heavy snow',
      'rain' => 'Heavy rain',
      'rainfall' => 'Heavy rain',
      'snow squall' => 'Snow squalls',
      'winter weather travel' => 'Winter weather',
      'wind' => 'Windy',
      'heat' => 'Hot',
      'air quality' => $smoke ? ($air !== null && $air < 7 ? 'Smoke possible' : 'Smoky') : 'Poor air quality',
    ][$name] ?? ucfirst($name);
  };

  // A watch means they could be severe.
  $severeNameOf = fn($e) => $alerts->where('type', 'watch')
    ->filter(fn($a) => !$a['end'] || $a['end']->gt($e['from']))
    ->map(fn($a) => match (true) {
      $e['kind'] === 'storms' && preg_match('/thunderstorm|tornado/i', $a['name']) === 1 => 'Severe storms',
      $e['kind'] === 'snow' && stripos($a['name'], 'squall') !== false => 'Snow squalls',
      default => null,
    })
    ->filter()
    ->first();

  // Sunny, partly sunny or cloudy: the most common sky in these hours.
  $skyIn = function ($keys) use ($codeAt) {
    $skies = array_count_values(array_map(fn($k) => min($codeAt($k), 3), $keys));
    arsort($skies);
    return array_key_first($skies);
  };
  $skyWords = [0 => 'Sunny', 1 => 'Sunny', 2 => 'Partly sunny', 3 => 'Cloudy'];

  if ($leads === 'official') {
    $name = strtolower($official['name']);
    $when = $official['end'] ? $until($official['end'], $endDay($official['end']) !== '') : '';
    $what = $hazardOf($official);
    if ($tornado) {
      // Only when it's clearly still in effect. The bar has the end time, which can be extended.
      [$what, $when] = $when ? ['Tornado:', 'take cover now'] : ['Tornado warning', ''];
    }
    $when = $when ?: 'in effect';
    $freeze = str_contains($name, 'flash freeze');
    if ($freeze && $now['temp'] > 0 && $freezesAt($ahead) !== null) {
      $when = 'by ' . $clock($timeAt($freezesAt($ahead)));
    } elseif ($what === 'Severe storms' && !($event && $event['ongoing'])) {
      // They can arrive at any time, but they may not be here yet.
      $when = str_replace('until', 'before', $when);
    }
    // The forecast's best guess at when.
    $guess = collect($near)
      ->filter($warnedOf)
      ->sortByDesc(fn($e) => $e['ongoing'] ? 101 : $e['chance'] ?? 100)
      ->first();
    if ($freeze && $fall) {
      $details[] = 'Down to ' . $degrees($temps[$fall['to']]) . ' by ' . $clock($timeAt($fall['to']));
    }
    if ($guess && !$begun($guess) && !$freeze && !$tornado) {
      $longer = $official['end'] && $guess['to']->gt($official['end']);
      $key = 'Most likely ' . trim($eventDay($guess) . ' ' . ($longer ? 'from ' . $clock($guess['from']) : $eventTime($guess)));
      $other = collect($near)->first(fn($e) => $e['likely'] && $e !== $guess);
      $details[] = $other ? $oneLine($other) : null;
    } elseif ($event) {
      $icy = $laterOn . ', then icy';
      $key = $freeze && $fits($icy, 31) ? $icy : $laterOn;
      if ($event['ongoing'] && !$event['long'] && !$freeze && $warnedOf($event)) {
        $more = $event['size'] ? 'About ' . $sizeText($event['size']) . ' more' : null;
        $sameEnd = (bool) preg_match('/(?<!\d)' . $clock($event['to']) . '/u', $when);
        $key = match (true) {
          $more && $sameEnd => $more,
          $more && in_array($event['kind'], ['snow', 'mix'], true) => $more . ' by ' . $clock($event['to']),
          $sameEnd => null,
          // Two end times need a word between them.
          !$official['end'] || $event['to']->lt($official['end']) => 'Most likely until ' . $clock($event['to']),
          default => $event['short'] . ' may last until ' . $clock($event['to']),
        };
      }
    }
    $when = $intoTomorrow($when, $official['end']);
    if ($tornado) {
      // The advice that fits a house and an apartment. Everything else can wait.
      [$span, $key, $details, $nextText] = ['Lowest floor, inside room', 'Stay away from windows', [], null];
      $now['word'] = null;
    }
  } elseif ($leads === 'event') {
    $day = $eventDay($event);
    if ($day === '' && !$begun($event) && !$overnight && $event['from']->gte($midnight)) {
      // "1–6 AM" could be this morning or the next, and "tonight" sounds like the evening.
      // "Overnight" sounds like it's over by breakfast.
      $day = $event['from']->hour < 4 && $event['to']->lte($midnight->copy()->addHours(8)) ? 'overnight' : $tomorrowName;
      // "Midnight–4 AM" can only be tonight.
      $day = $day === 'overnight' && $event['from']->eq($midnight) ? '' : $day;
      // At breakfast, today needs a line of its own as well.
      $todayLine = $hourNow < 12 && $event === $events[0] ? $dry . ' today' . ($highText ? ', ' . lcfirst($highText) : '') : null;
    }
    $byMorning = $hourNow >= 12 && $event['to']->isSameDay($tomorrow) && $event['to']->hour >= 1 && $event['to']->hour < 10;
    // Shorter names keep "possible" from shrinking the most important words. The full name is right below.
    $what = $event['likely'] ? $event['name'] : $event['short'] . ' possible';
    $when = $eventTime($event);
    // Ice outlasts the freezing rain when it stays cold.
    $after = array_filter(array_slice($temps, $event['last'], 4), 'is_numeric');
    if (!$event['ongoing'] && $event['likely'] && $begun($event)) {
      // The forecast says it has started but the reading is still dry.
      $what = $event['name'] . ' soon';
    } elseif ($event['ongoing'] && !$event['long'] && $byMorning && $event['to']->hour >= 5) {
      $what .= $headSizeOf([$what . ' all night', $when]) >= 56 ? ' all night' : '';
    } elseif (!$event['likely'] && $event['ice'] && !$event['long'] && $after && max($after) <= 0) {
      $when = 'after ' . $clock($event['from']);
    } elseif ($begun($event)) {
      $when = $intoTomorrow($when, $event['to']);
    }
    $severe = $severeNameOf($event);
    if ($day !== '' && !$event['long'] && !$lastsLong($event['from'], $event['to']) && str_starts_with($when, 'from')) {
      // With the day beside it, "2 AM–8 PM" can't look like it ends today.
      $when = $range($event['from'], $event['to']);
    }
    if ($severe) {
      $span = $day === '' ? null : $when;
      [$what, $when] = [$severe, 'possible ' . ($day === '' ? $when : $day)];
    } elseif ($day !== '') {
      // Put the day on whichever line keeps the text larger. If neither does, the hours go underneath,
      // unless two rows of alerts have taken that line.
      $dayFirst = [$what . ' ' . $day, $when];
      $dayLast = [$what, $day . ' ' . $when];
      $best = $headSizeOf($dayFirst) >= $headSizeOf($dayLast) ? $dayFirst : $dayLast;
      $span = $headSizeOf($best) >= ($barHeight > 60 ? 49 : 56) ? null : $when;
      [$what, $when] = $span ? [$what, $day] : $best;
    }

    // Under a wind warning, or with gusts of 70 or more, the wind belongs in the headline too: "Windy now, rain 4 PM–2 AM".
    $plainName = in_array($event['short'], ['Rain', 'Snow'], true) && $event['likely'] && $day === '';
    $windWarned = $alert && $alert['warning'] && preg_match('/^(?:orange |red )?wind /i', $alert['name']);
    if ($plainName && ($windWarned || ($gustPeak >= 70 && !$event['hazard'] && !$warnedOf($event)))) {
      $during = max(array_map(fn($k) => $number($gusts, $k) ?? 0, range($event['first'], $event['last'])));
      $eases = $gustNow >= 50 && !$begun($event) && $during < $gustNow;
      $windy = [$eases ? 'Windy now,' : 'Windy,', lcfirst($event['short']) . ' ' . $eventTime($event)];
      [$what, $when] = $headSizeOf($windy) >= 49 ? $windy : [$what, $when];
    }

    // How much and how likely. From 80% it's close enough to certain, and a warning already says it's coming.
    // "Severe storms possible, 70% chance" would sound like a 70% chance of severe ones.
    if (!$event['ongoing'] && $event['chance'] !== null && $event['chance'] < 80 && !$warnedOf($event) && !$severe) {
      $chance = round($event['chance'], -1) . '% chance';
    }
    $amount = null;
    if ($event['size'] && !$event['ice']) {
      $amount = ($event['open'] ? 'at least ' : 'about ') . $sizeText($event['size']);
      $amount .= $event['ongoing'] ? ' more' : '';
      $inAlert = $officialAmount($event);
      $amount = $inAlert ? $inAlert . ($wetAlert['warning'] || $chance ? '' : ' possible') : $amount;
    }
    $howMuch = $event['likely'] || $event['name'] === $event['short'] ? [$amount, $chance] : [$event['name'], $chance];
    $howMuch = ucfirst(implode(', ', array_filter($howMuch)));

    // The forecast has millimetres of rain, not of ice. Only the warning says how much ice to expect.
    $icing = function ($e) use ($statedIce, $nbsp, $temps, $begun) {
      // Barely above zero, the roads thaw later than the air does.
      $after = array_filter(array_slice($temps, $e['last'], 2), 'is_numeric');
      $lingers = $begun($e) && !$e['open'] && $after && max($after) > -0.5 && max($after) <= 1.5;
      return match (true) {
        $statedIce !== null => 'Up to ' . $statedIce . $nbsp . 'mm of ice',
        $lingers => 'Ice may linger on roads',
        $e['size'] && $e['size'][0] >= 10 => 'Heavy ice buildup',
        default => 'Icy roads and sidewalks',
      };
    };

    // Rain that ends in a freeze.
    $freeze = null;
    if (!$event['open'] && !$event['ice'] && $event['kind'] !== 'snow' && $number($temps, $event['first']) > 0) {
      $freeze = $freezesAt(range($event['first'], min($count - 1, $event['last'] + 6)));
      $coldEnough = $freeze !== null && min(array_slice($temps, $freeze, $event['last'] + 7 - $freeze)) <= -1;
      $freeze = $coldEnough ? 'Icy spots by ' . $clock($timeAt($freeze)) : null;
    }
    // Two spells of the same weather: "Rain until 10 AM, again 6–11 PM".
    $again = [];
    if ($second && $second['short'] === $event['short'] && $second['likely'] === $event['likely'] && !$second['long'] && $eventDay($second) === '') {
      $again = [($event['likely'] ? $event['short'] : $what) . ' ' . $eventTime($event) . ',', 'again ' . $eventTime($second)];
    }

    if ($again && !$event['long'] && $day === '' && $headSizeOf($again) >= 49) {
      [$what, $when] = $again;
      $total = [$event['total'] + $second['total'], $event['kind'] === 'snow' ? 'cm' : 'mm'];
      if ($event['ongoing']) {
        $details[] = $total[0] >= 1 ? 'About ' . $sizeText($total) . ' more' : null;
      } else {
        $details[] = ($total[0] >= 1 ? 'About ' . $sizeText($total) . ', dry' : 'Dry') . ' in between';
      }
      $details[] = $chance;
    } elseif ($event['turn'] && $event['likely'] && !$second) {
      // "Snow 8–11 AM, then rain" with "Rain until 4 PM, 6 mm" underneath, or "Snow, then rain" with the time it changes.
      [$to, $time, $rest] = $event['turn'];
      $from = explode(',', $event['name'])[0];
      $split = [$from . ' ' . ($begun($event) ? 'until ' . $clock($time) : $range($event['from'], $time)) . ',', 'then ' . $to];
      if ($day === '' && !$event['long'] && $headSizeOf($split) >= 49) {
        [$what, $when] = $split;
        $key = ucfirst($to) . ' until ' . $clock($event['to']) . ($rest[0] >= 1 ? ', ' . $sizeText($rest) : '');
        $before = $amount && $to === 'rain' ? ucfirst($amount) . ' of snow' : null;
      } else {
        $key = ucfirst($to) . ' by ' . $clock($time);
        $details[] = $amount ? ucfirst($amount) . ' of snow' : null;
      }
      array_push($details, $chance, $freeze);
    } elseif ($freeze && !($second && $second['likely'])) {
      [$before, $key] = [$howMuch, $freeze];
    } elseif ($second) {
      $before = $freeze ?? ($event['ice'] && $event['likely'] ? $icing($event) : $howMuch);
      $aside = $second['size'] && $second['likely'] && !$second['ice'] ? ', ' . $sizeText($second['size']) : '';
      $sooner = $second['first'] < $event['first'];
      $key = $oneLine($second, !$sooner && $second['name'] === $event['name'], $aside);
      if ($sooner && $second['likely'] && !$begun($second)) {
        // The headline skipped over it, so say that it comes first.
        $first = $second['short'] . ' first, ' . trim($eventDay($second) . ' ' . $eventTime($second));
        $key = $fits($first . $aside, 31) ? $first . $aside : $first;
      } elseif ($second['ice'] && $second['likely'] && !$event['ice'] && $event['likely']) {
        // Ice belongs in the headline even when it's still a long way off: "Rain 4–8 PM, ice overnight".
        $iceWhen = match (true) {
          $second['from']->lte($event['to']->copy()->addHours(2)) => 'then ' . lcfirst($second['name']),
          $second['from']->gte($midnight) && $second['from']->hour < 5 => 'ice overnight',
          $eventDay($second) !== '' => 'ice ' . $eventDay($second),
          default => 'ice from ' . $clock($second['from']),
        };
        $thenIce = [($event['hazard'] ? $event['name'] : $event['short']) . ' ' . $eventTime($event) . ',', $iceWhen];
        [$what, $when] = $day === '' && $headSizeOf($thenIce) >= 49 ? $thenIce : [$what, $when];
        [$before, $details] = [null, [$icing($second), $howMuch]];
      }
    } elseif ($event['ice'] && $event['likely']) {
      $key = $icing($event);
      $details[] = $chance;
    } elseif ($byMorning && $amount && $event['kind'] === 'snow' && !$event['ongoing']) {
      $details[] = ucfirst($amount) . ' by morning';
    } else {
      $details[] = $howMuch;
    }
    if ($day !== '' && $evening && $low !== null && $event['from']->hour >= 6) {
      $details[] = 'Dry overnight, ' . $nightText;
    }
    if ($span) {
      // "2 AM–8 PM, about 60 mm". When the chance and the amount don't both fit, the amount gets the next line.
      $with = $fits($span . ', ' . $howMuch, 28) ? $howMuch : $chance ?? $amount;
      $details = array_diff([$before, ...$details], [$howMuch, ucfirst((string) $amount) . ' by morning']);
      $details = $with !== $howMuch && $amount && $chance ? [ucfirst($amount), ...$details] : $details;
      [$before, $span] = [null, ucfirst($span . ($with ? ', ' . lcfirst($with) : ''))];
    }
    if (isset($todayLine)) {
      // The amount stays with the headline, and today comes after it.
      $under = array_values(array_filter([$before, $key, ...$details]));
      $before = $span ? null : array_shift($under);
      $todayLine = $fits($todayLine, 31) ? $todayLine : explode(', feels', $todayLine)[0];
      [$key, $details, $nextText] = [$todayLine, $under, null];
    }
  } elseif ($leads === 'temperature') {
    [$what, $when] = $tempStory['headline'];
    $details = [$tempStory['detail']];
    $nextText = $tempStory['next'];
    $late = $event && !$overnight && $event['from']->gte($midnight);
    if ($event && $event['likely'] && $eventDay($event) === '' && (!$late || $warnedOf($event))) {
      // "Hot today, storms 6–9 PM". Rain after midnight gets a line of its own, unless there's a warning for it.
      $soon = $late && $event['to']->lte($midnight->copy()->addHours(8)) ? 'overnight' : $tomorrowName;
      [$what, $when] = [$tempStory['short'] . ',', lcfirst($event['short']) . ' ' . ($late ? $soon : $eventTime($event))];
      $inAlert = $late ? $officialAmount($event) : null;
      $key = $late ? $oneLine($event, false, $inAlert ? ', ' . $inAlert : '') : $key;
      $chance = $event['chance'] !== null && $event['chance'] < 80 ? round($event['chance'], -1) . '% chance' : null;
      $details[] = $chance ? $chance . ' of ' . lcfirst($event['name']) : null;
    } else {
      // In the evening, the bottom row already has tomorrow's rain or snow.
      $inRow = $evening && $laterEvent && $laterEvent['likely'] && !$laterEvent['ice'] && $laterEvent['from']->gte($tomorrow->copy()->setTime(5, 0));
      $key = $inRow ? null : $laterOn;
      // "Hot today, high 34°" already has it.
      $nextText = lcfirst((string) $nextText) === $when ? ($nightly ? $lowText : null) : $nextText;
    }
  } elseif ($leads === 'air') {
    [$what, $when] = match (true) {
      // Nobody knows how smoky tomorrow will be, so that's left to the bottom row.
      $smoke !== null => [
        match (true) {
          $airWorsens && $air < 4 => 'Smoke expected',
          $air > 10, $airWorsens && $air >= 7 => 'Very smoky',
          default => 'Smoky',
        },
        match (true) {
          $hourNow < 17 && !$overnight => 'today',
          $airWarning !== null => $intoTomorrow('', $airWarning['end']) ?: 'tonight',
          default => 'tonight',
        },
      ],
      $air !== null => [$airText . ',', $airWorsens ? '10+ expected' : $airRisk . ' now'],
      default => ['Poor air quality', $intoTomorrow($until($airWarning['end'], $endDay($airWarning['end'] ?? $shownAt) !== ''), $airWarning['end']) ?: 'in effect'],
    };
    $details = [$laterOn ?? ($smoke || $tempStory ? null : implode(' ', $dryWords))];
    // Worth more than the low on a night like that. With heat on the way, staying cool matters more.
    $warm = max([-99, ...array_filter(array_slice($feels, $next, 24), 'is_numeric')]) >= 30;
    $nextText = $smoke && $airRank < 2 && !$warm && $nextText === $lowText ? 'Keep windows closed' : $nextText;
  } elseif ($leads === 'fall') {
    $bottomText = $degrees($temps[$fall['to']]);
    $by = 'by ' . $clock($timeAt($fall['to']));
    // "15° by noon, then 6° by 5 PM" on a day that warms up first.
    $rises = $climb >= 2 && $warmest < $fall['to'];
    [$what, $when] = $rises
      ? [$degrees($temps[$warmest]) . ' by ' . $clock($timeAt($warmest)) . ',', 'then ' . $bottomText . ' ' . $by]
      : ['Down to ' . $bottomText, $by];
    $details = [$laterOn, $fall['freezes']];
    $felt = $number($feels, $fall['to']);
    $nextText = $colderText;
    if ($felt !== null && ($colderText ? str_ends_with($colderText, $by) : $temps[$fall['to']] - $felt >= 5)) {
      $nextText = 'Feels like ' . $degrees($felt) . ' by then';
    }
  } elseif ($leads === 'wind') {
    [$what, $when] = ['Windy,', 'gusts ' . max($gustPeak, $statedGusts) . $nbsp . 'km/h'];
    $windy = array_values(array_filter($ahead, fn($k) => $number($gusts, $k) >= 50));
    if ($windy && str_contains($barSays, 'Gusts')) {
      // The bar already says how strong it gets, so say how long it lasts.
      $toEnd = end($windy) === end($ahead);
      [$what, $when] = ['Windy', match (true) {
        $gustNow >= 50 || $windy[0] === $next => $toEnd ? $throughout : 'until ' . $clock($timeAt(end($windy))),
        default => $toEnd ? 'from ' . $clock($fromAt($windy[0])) : $range($fromAt($windy[0]), $timeAt(end($windy))),
      }];
    }
    // Every hour close to the peak, so it doesn't sound like a single bad hour.
    $strong = array_values(array_filter($ahead, fn($k) => $number($gusts, $k) >= $gustPeak - 5));
    if ($gustPeak >= 60 && (!$strong || end($strong) - $strong[0] < 8)) {
      $details[] = 'Strongest ' . match (true) {
        !$strong => 'now',
        $gustNow >= $gustPeak - 5 => 'until ' . $clock($timeAt(end($strong))),
        default => $range($fromAt($strong[0]), $timeAt(end($strong))),
      };
    }
    $details[] = $laterOn;
  } elseif ($leads === 'fog') {
    $what = 'Foggy';
    $when = $fogEnds === null ? $throughout : 'until ' . $clock($timeAt($fogEnds));
    $details = [$laterOn];
  } elseif ($leads === 'alert') {
    $what = $hazardOf($otherAlert);
    $when = $otherAlert['end'] ? $until($otherAlert['end'], $endDay($otherAlert['end']) !== '') : '';
    $when = $when ?: 'in effect';
    if ($what === 'Frost' && $hourNow >= 12 && $low !== null) {
      [$what, $when, $nextText] = ['Frost tonight,', 'low ' . $degrees($low), null];
    } elseif ($otherAlert['type'] === 'watch') {
      [$what, $when] = $what === 'Storms' ? ['Severe storms', 'possible'] : [$what . ' possible', $when];
    }
    $when = $intoTomorrow($when, $otherAlert['end']);
    // "Dry" would sound wrong under any of the others.
    $details = [$laterOn ?? (preg_match('/^(?:Frost|Fog|Hot|Extreme cold)/', $what) ? implode(' ', $dryWords) : null)];
  } else {
    [$what, $when] = $dryWords;
    if (str_ends_with($what, 'until')) {
      $odds = $later['chance'] !== null && $later['chance'] < 80 ? round($later['chance'], -1) . '% chance' : null;
      $much = $later['size'] ? ($later['open'] ? 'at least ' : 'about ') . $sizeText($later['size']) : null;
      $then = fn($name) => implode(', ', array_filter(['Then ' . lcfirst($name), $odds ?? $much]));
      $key = $fits($then($later['name']), 31) ? $then($later['name']) : $then($later['short']);
      // The bottom row has the hours when it's tomorrow. Today, "Rain 4–10 PM, 60% chance" says when it ends.
      $whole = $later['name'] . ' ' . $eventTime($later) . ($odds ? ', ' . $odds : '');
      $short = $later['from']->isSameDay($shownAt) && !$later['long'] && !$lastsLong($later['from'], $later['to']);
      $key = $short && $fits($whole, 31) ? $whole : $key;
    }
    $details[] = $slight;
  }
  // Likely rain or storms can't be left out to make room for the notes.
  if ($event && $event['likely'] && in_array($laterOn, $details, true)) {
    $key ??= $laterOn;
    if ($second && $second['likely']) {
      $other = $oneLine($second);
      $second['first'] < $event['first'] ? ($before ??= $other) : array_unshift($details, $other);
    }
  }
  if ($now['word'] && stripos($what, $now['word']) !== false) {
    $now['word'] = null;
  }
  if ($tempStory && $leads !== 'temperature') {
    // Heat or bitter cold still gets a line: "Feels like 36° by 3 PM", with the high beside the UV.
    $details[] = $tempStory['line'];
    $nextText = $tempStory['next'];
  }
  // What kind of day it is: "Sunny, high 19°", or "Then sunny, high 17°" after fog or rain.
  $clears = match (true) {
    $leads === 'dry' && (!$key || !$later['from']->isSameDay($shownAt)) => $next,
    $leads === 'fog' => $fogEnds,
    $leads === 'event' && $event['ongoing'] && !$event['long'] && !$second && !$key => $event['last'] + 1,
    default => null,
  };
  $daylight = $clears === null ? [] : array_filter(
    $todayByDay,
    fn($k) => $k >= $clears && (!$sunset || $timeAt($k)->lte($localTime($sunset))),
  );
  // "Then cloudy" has to be true right after the fog or rain.
  $skyHours = $clears === $next ? $daylight : array_slice($daylight, 0, 4);
  $enough = $clears === $next && $hourNow < 17 ? 2 : 4;
  $todaySky = count($daylight) >= $enough && !$overnight ? $skyWords[$skyIn($skyHours)] ?? null : null;
  // "Cloudy" beside a sunny icon would look like a mistake.
  $todaySky = match (true) {
    $todaySky === 'Cloudy' && in_array($now['icon'], ['sunny', 'partly'], true) => 'Clouding over',
    $todaySky === 'Sunny' && $now['icon'] === 'cloud' => 'Clearing',
    default => $todaySky,
  };
  $night = array_filter($tonight, fn($k) => $timeAt($k)->hour >= 17 || $timeAt($k)->hour <= 6);
  $calm = $leads === 'dry' && $clears === $next && $what !== 'Rain chance' && !$overnight;
  if ($calm && $todaySky && (!$nightly || str_starts_with((string) $highText, 'High'))) {
    // Today first, then "Dry until noon tomorrow" and what comes after. A chance of rain today matters more than either.
    [$before, $key] = $slight ? [null, null] : [$what . ' ' . $when, $key];
    $dayMax = max($now['temp'], ...array_map(fn($k) => $number($temps, $k) ?? -99, $todayByDay));
    [$what, $when] = [$todaySky . ',', 'high ' . $degrees($dayMax)];
    $feltThen = $chilly ? 'Feels like ' . $degrees($feels[$warmest]) . ' at best' : null;
    $nextText = preg_match('/^(?:High|Up to ' . $degrees($dayMax) . ')/u', (string) $nextText) ? $feltThen : $nextText;
  } elseif ($calm && !$key && $lowText && ($todaySky || $night)) {
    // "Sunny, low tonight 9°" in the afternoon, "Clear tonight, low 9°" in the evening.
    $byDay = $todaySky && str_starts_with($lowText, 'Low');
    $before = $slight ? null : ($byDay ? $what : str_replace('today', 'tonight', $what)) . ' ' . $when;
    $nightSky = [0 => 'Clear', 1 => 'Clear', 2 => 'Partly cloudy', 3 => 'Cloudy'][$skyIn($night) ?? ''] ?? 'Dry';
    [$what, $when] = $byDay ? [$todaySky . ',', lcfirst($lowText)] : [$nightSky . ' tonight,', $nightText];
    $nextText = $nextText === $lowText || str_starts_with((string) $nextText, 'Up to') ? null : $nextText;
  } elseif ($todaySky && !$key && preg_match('/^(High|Low)/', (string) $nextText)) {
    $both = ($clears === $next ? $todaySky : 'Then ' . lcfirst($todaySky)) . ', ' . lcfirst($nextText);
    $details[] = $fits($both, 31) ? $both : $nextText;
    $nextText = null;
  }
  // Below something that starts after midnight, "High 17°" could look like tomorrow's.
  $upcoming = $leads === 'event' ? $event : ($leads === 'dry' && $key ? $later : null);
  if ($upcoming && !$upcoming['ongoing'] && !$upcoming['from']->isSameDay($shownAt)) {
    $nextText = preg_replace('/^High (?=−?\d)/u', 'High today ', (string) $nextText);
  }

  // ---------- Notes ----------

  // Strong gusts, high-risk air and very high UV get a line whatever the headline is about.
  // Each comes with a shorter version for sharing one.
  $gustLine = $airLine = $uvLine = null;
  $stormy = $alerts->contains(fn($a) => preg_match('/thunderstorm|tornado/i', $a['name']));
  $gusts24 = $windAlert && $next !== null ? $extreme($gusts, range($next, min($count - 1, $next + 23)), 1) : null;
  // When an official wind alert doesn't say how strong, the forecast does.
  $windiest = $windAlert ? $gusts24 : $gustiest;
  if ($leads === 'event') {
    // The wind that comes with it, even if that's tomorrow.
    $windiest = $extreme($gusts, array_filter([$windiest, ...range($event['first'], min($event['last'], $event['first'] + 23))], 'is_int'), 1);
  }
  $gustNote = max($gustNow, $windiest === null ? 0 : round($gusts[$windiest]));
  $sayGusts = $leads !== 'wind' && !str_contains($barSays, 'Gusts');
  // "Gusts 57 km/h now" would make a wind warning look like a mistake.
  $windWarning = $alerts->contains(fn($a) => $a['warning'] && stripos($a['name'], 'wind') !== false);
  if ($statedGusts >= max($gustNote, 50) && $sayGusts) {
    $gustText = 'Gusts up to ' . $statedGusts . $nbsp . 'km/h';
    $gustLine = [$gustText, lcfirst($gustText)];
  } elseif ($gustNote >= ($windAlert && !$windWarning ? 50 : 60) && $sayGusts) {
    $gustText = 'Gusts ' . $gustNote . $nbsp . 'km/h';
    // An hourly forecast can't show how strong they'll be in a severe storm, so the number is only a minimum.
    $gustText = $stormy ? 'Gusts ' . floor($gustNote / 10) * 10 . '+' . $nbsp . 'km/h' : $gustText;
    $gustLine = [
      match (true) {
        $stormy => $gustText,
        $gustNote <= $gustNow => $gustText . ' now',
        // Already strong, so a time would make it sound like it's still to come.
        $gustNow >= 60 || $gustNote - $gustNow < 10 => str_replace('Gusts', 'Gusts up to', $gustText),
        $timeAt($windiest)->isSameDay($shownAt) => $gustText . ' by ' . $clock($timeAt($windiest)),
        default => $gustText . ' ' . $partOfDay($timeAt($windiest)),
      },
      lcfirst($gustText),
    ];
  }
  if ($leads === 'event' && $windWarned && $gustLine && !$span) {
    // Under a wind warning, the gusts come before how much rain.
    [$span, $gustLine, $details, $before] = [$gustLine[0], null, [$before, ...$details], null];
  }
  if (str_contains($what . $barSays, $airText)) {
    // Already on the screen.
  } elseif ($airWorsens) {
    // The reading alone would sound milder than the warning.
    $airLine = [$airText . ' now, 10+ expected', 'air quality ' . $air . '–10+'];
  } elseif ($air >= 7 || ($airWarning && $air !== null)) {
    $airLine = [$airText . ' (' . $airRisk . ')', str_replace(' risk', '-risk air', $airRisk)];
    // "Smoky today" already says it's bad, so the number is enough. It is for moderate air too.
    $airLine[1] = $leads === 'air' || $air < 7 ? lcfirst($airText) : $airLine[1];
    $airLine[0] = $air < 7 ? $airText . ' now, worse expected' : $airLine[0];
  }
  // The humidex or wind chill in a warning, when it's worse than what the forecast says.
  $feltLine = null;
  $worst = $degrees(-($statedChill ?? 0));
  if ($statedHumidex > round(max([$feelsNow ?? 0, ...($hottest === null ? [] : [$feels[$hottest]])]))) {
    // "High 33°, humidex up to 36" saves a line.
    $high = preg_match('/^High[^,]*$/', (string) $nextText) ? $nextText . ', ' : '';
    $feltLine = [ucfirst($high . 'humidex up to ' . $statedHumidex), lcfirst($high) . 'humidex ' . $statedHumidex];
    $nextText = $high ? null : $nextText;
  } elseif ($statedChill > -round(min([$feelsNow ?? 0, ...($coldest === null ? [] : [$feels[$coldest]])])) && !str_contains(implode(' ', $details), $worst)) {
    // The warning doesn't say which hour.
    $atNight = $coldest !== null && $timeAt($coldest)->gt($shownAt->copy()->addHours(3)) && ($timeAt($coldest)->hour >= 21 || $timeAt($coldest)->hour < 10);
    $feltLine = ['Wind chill near ' . $worst . ($atNight ? ' overnight' : ''), 'wind chill near ' . $worst];
  }
  if ($feltLine) {
    // One such figure is enough.
    $milder = fn($line) => str_starts_with((string) $line, 'Feels like');
    $details = array_filter($details, fn($line) => !$milder($line));
    $nextText = $milder($nextText) ? null : preg_replace('/, feels like .+$/u', '', (string) $nextText);
    if ($leads === 'temperature') {
      // Under "Bitter cold tonight", how cold it gets comes first.
      [$span, $feltLine] = [$feltLine[0], null];
    }
  }
  $hotHour = $extreme($feels, $today, 1);
  $hotter = $leads === 'event' && $barHeight <= 60 && $hotHour !== null && $feels[$hotHour] >= 32 &&
    preg_match('/^High (\d+)°$/u', (string) $nextText, $m) && round($feels[$hotHour]) - $m[1] >= 2;
  if ($hotter) {
    // "High 34°, feels like 37°" says more than "Feels like 37° by 5 PM".
    $details = array_filter($details, fn($line) => !str_starts_with((string) $line, 'Feels like'));
    [$details[], $nextText] = [$nextText . ', feels like ' . $degrees($feels[$hotHour]), null];
  }
  $lowerUv = null;
  if ($uv >= 8) {
    // "High 27°, UV 8 (very high)" saves a line.
    $merge = $nextText && preg_match('/^High[^,]*$/', $nextText);
    $uvLine = [($merge ? $nextText . ', ' : '') . $uvText, 'UV ' . $uv];
    $nextText = $merge ? null : $nextText;
  } elseif ($uv >= 3 && !$overnight && !$wetWarning) {
    // From 3 to 7, it goes beside the high or on a line that's still free. Sunscreen isn't what matters in a storm.
    $beside = $nextText . ', ' . $uvText;
    $beside = $fits($beside, 31) ? $beside : $nextText . ', UV ' . $uv;
    [$nextText, $lowerUv] = $nextText && preg_match('/^High[^,]*$/', $nextText) ? [$beside, $beside] : [$nextText, $uvText];
  }
  // Under "Smoky today", how bad it is comes first. During a tornado warning, nothing else matters.
  $notes = $leads === 'air' ? [$airLine, $feltLine, $gustLine, $uvLine] : [$gustLine, $airLine, $feltLine, $uvLine];
  $notes = $tornado ? [] : array_values(array_filter($notes));
  $asides = $gustNote >= 50 && $gustNote < 60 && !$windAlert && !$stormy ? ['Gusts up to ' . $gustNote . $nbsp . 'km/h'] : [];

  // Two lines, or three when there's a lot to say and room for it. Any more notes share the last line.
  $most = $barHeight > 60 ? 2 : 3;
  $keys = array_values(array_filter([$span, $key]));
  $keys = array_slice($keys, 0, $notes ? $most - 1 : $most);
  $noteRoom = $most - count($keys);
  $together = $event && $windiest !== null && $windiest >= $event['first'] - 1 && $windiest <= $event['last'] + 1 && $gustNow < 60;
  if ($chance && $gustLine && $together && count($notes) > 1) {
    // "80% chance, gusts 74 km/h" saves a line, if that's when it'll be windy.
    $notes[0][0] = $chance . ', ' . $notes[0][1];
    [$before, $details] = [null, []];
  }
  $noteLines = array_column($notes, 0);
  if (count($notes) > $noteRoom) {
    $noteLines = array_slice($noteLines, 0, $noteRoom - 1);
    $shared = array_column(array_slice($notes, $noteRoom - 1), 1);
    while (count($shared) > 1 && !$fits(implode(', ', $shared), 26)) {
      array_pop($shared);
    }
    $noteLines[] = count($shared) > 1 ? ucfirst(implode(', ', $shared)) : $notes[$noteRoom - 1][0];
  }
  $must = count($noteLines) + count($keys);
  $more = array_diff(array_filter([$before, ...$details]), $keys);
  $free = $must < 2 ? 2 - $must : ($must < $most && $more ? 1 : 0);
  $extras = array_slice(array_filter([...$more, $nextText, ...$asides]), 0, $free);
  // What to wear depends on the high, so in the morning it gets a line if there's room for one. So does a big drop.
  if ($must + count($extras) < $most) {
    $wear = ($hourNow < 12 && $climb >= 2) || $hotter ? collect([...$more, $nextText])->first(fn($line) => preg_match('/\bhigh (?:today )?−?\d/iu', (string) $line)) : null;
    $extras[] = $dropText && $nextText === $dropText ? $dropText : $wear;
  }
  $extras = array_unique(array_filter($extras));
  if ($lowerUv && !in_array($lowerUv, $extras, true) && $must + count($extras) < $most) {
    $extras[] = $lowerUv;
  }
  $lines = array_filter(
    [$before, ...$keys, ...$details, ...$noteLines, $nextText, $lowerUv, ...$asides],
    fn($line) => $line && in_array($line, [...$keys, ...$noteLines, ...$extras], true),
  );
  $lines = array_values(array_unique($lines));

  // ---------- Tomorrow ----------

  // Between midnight and 5 AM, the morning people wake up to is today's.
  $rowDay = $overnight ? $shownAt : $tomorrow;
  $rowName = $overnight ? 'Today' : ucfirst($tomorrowName);
  $rowLines = [];
  $rowIcon = '';
  $onRowDay = fn($t) => $t->isSameDay($rowDay);
  $atHour = fn($hour) => $rowDay->copy()->setTime($hour, 0);
  $daytime = [];
  $restOfDay = [];
  $wetHours = [];
  for ($k = $next ?? $count; $k < $count; $k++) {
    if ($onRowDay($timeAt($k)) && $timeAt($k)->hour >= 8) {
      $restOfDay[] = $k;
      if ($timeAt($k)->hour <= 20) {
        $daytime[] = $k;
      }
    }
    if ($isWet($k) && $onRowDay($fromAt($k)) && $fromAt($k)->hour >= 5) {
      $wetHours[] = $k;
    }
  }
  // Daytime only. The warmest hour of a cooling day can be just after midnight.
  $peak = count($daytime) >= 10 ? $extreme($temps, $daytime, 1) : null;
  $rowHigh = $peak === null ? $dayValue('temperature_2m_max', $rowDay) : $temps[$peak];
  if (is_numeric($rowHigh)) {
    $highLine = 'high ' . $degrees($rowHigh);
    if ($peak !== null && $timeAt($peak)->hour <= 9) {
      $ends = $temps[$extreme($temps, $restOfDay, -1)];
      $highLine = round($rowHigh) - round($ends) >= 3 ? 'falling to ' . $degrees($ends) : $highLine;
    }

    // The most common sky, unless there's something more important. The icon shows what the words say.
    $rowCode = $daytime ? $skyIn($daytime) : (int) ($dayValue('weather_code', $rowDay) ?? -1);
    $rowIcon = $skyIcon($rowCode, 1);
    // From the most to the least complete.
    $outlooks = array_filter([$skyWords[$rowCode] ?? ($sky[$rowCode][1] ?? null)]);
    $rowGust = $extreme($gusts, $daytime, 1);
    $rowWindy = $rowGust !== null && $gusts[$rowGust] >= 60;
    if ($rowWindy && $rowCode <= 3) {
      [$outlooks, $rowIcon] = [['Windy'], 'wind'];
    }

    $eight = array_search($rowDay->format('Y-m-d') . 'T08:00', $hours, true);
    // Ice that will still be there in the morning: freezing rain, or rain that freezes within 6 hours.
    $ice = collect($events)->sortByDesc('ice')->first(function ($e) use ($atHour, $eight, $temps, $number) {
      $rain = $e['likely'] && $e['rain'] >= 1 && ($e['kind'] !== 'mix' || ($e['turn'][0] ?? '') === 'snow');
      if ($eight === false || !($e['ice'] || $rain) || $e['to']->gt($atHour(11)) || $number($temps, $eight) > 0) {
        return false;
      }
      $from = min($eight, $e['ice'] ? $e['last'] : $e['last'] + 6);
      $since = array_filter(array_slice($temps, $from, $eight - $from + 1), 'is_numeric');
      // Freezing rain can survive an hour or two around zero.
      return $since && max($since) <= ($e['ice'] ? 1.5 : 0) && ($e['ice'] || $e['to']->gt($atHour(8)->subHours(18)));
    });
    // Rain or snow during the day, likely ones first.
    $rowEvents = collect($wetHours ? $events : [])
      ->filter(fn($e) => $e['last'] >= $wetHours[0] && $e['first'] <= end($wetHours) && $e !== $ice)
      // What may fall before breakfast doesn't matter much on a windy day.
      ->reject(fn($e) => $rowWindy && !$e['likely'] && $e['to']->lte($atHour(9)));
    $rowEvent = $rowEvents->first(fn($e) => $e['likely']) ?? $rowEvents->first();
    $inForce = fn($a) => $a['end'] && $a['end']->gte($atHour(8));
    // The most serious warning that lasts until noon, or whichever lasts the longest. The temperature can speak for the heat.
    $isHeat = fn($a) => stripos($a['name'], 'heat') !== false;
    $warned = $alerts
      ->filter(fn($a) => $a['warning'] && $inForce($a))
      ->sortBy(fn($a) => [
        $isHeat($a),
        -min($a['end'], $atHour(12))->timestamp,
        $a['rank'],
        -min($a['end'], $atHour(20))->timestamp,
      ])
      ->first();
    $smoky = $smoke && $inForce($smoke);
    // Ice from the evening before that never gets to melt.
    $stays = $ice && $ice['to']->gte($atHour(0)->subHours(7)) && round($rowHigh) <= 0 && !$rowEvents->contains('likely', true) &&
      max(array_filter(array_slice($temps, $ice['last'], $eight - $ice['last'] + 1), 'is_numeric') ?: [99]) <= 0;
    if ($ice && $ice['ice'] && $ice['likely'] && ($ice['to']->gt($atHour(0)) || $stays)) {
      $outlooks = round($rowHigh) > 0 ? ['Icy morning' . ($rowWindy ? ', windy' : '')] : [$rowWindy ? 'Icy and windy' : 'Icy all day'];
      $rowIcon = $ice['to']->gt($atHour(0)) ? 'ice' : $rowIcon;
    } elseif ($rowEvent && ($rowEvent['likely'] || !$ice)) {
      [$starts, $stops] = [$rowEvent['from'], $rowEvent['to']];
      $early = !$onRowDay($starts) || $starts->hour < 5;
      $times = match (true) {
        $early && $rowEvent['long'] => ' all day',
        $early => ' until ' . $clock($stops),
        $rowEvent['long'] || $lastsLong($starts, $stops) => ' from ' . $clock($starts),
        default => ' ' . $range($starts, $stops),
      };
      $maybe = $rowEvent['likely'] ? '' : ' possible';
      $names = [$rowEvent['name'], $rowEvent['short']];
      if ($rowEvent['turn'] && $rowEvent['turn'][1]->lte($atHour(5))) {
        // Snow that has turned to rain by morning is just rain.
        $names = [ucfirst($rowEvent['turn'][0])];
      }
      // The times matter less when it may not happen at all.
      $outlooks = array_map(fn($name) => $name . $maybe . $times, array_unique($names));
      $outlooks = $maybe ? [...$outlooks, ...array_map(fn($name) => $name . $maybe, $names)] : $outlooks;
      if ($severe = $severeNameOf($rowEvent)) {
        $outlooks = [$severe . ' possible', ucfirst(explode(' ', $severe)[1]) . ' possible'];
      }
      // Several spells can make up the day, so the icon goes by the worst.
      $kinds = array_map($kindAt, array_filter(
        $wetHours,
        fn($k) => $rowEvents->contains(fn($e) => $k >= $e['first'] && $k <= $e['last']),
      ));
      $rowIcon = match (true) {
        in_array('storms', $kinds, true) => 'storm',
        (bool) preg_grep('/^freezing/', $kinds) => 'ice',
        (bool) array_intersect(['snow', 'mix'], $kinds) => 'snow',
        default => 'rain',
      };
    } elseif ($ice) {
      // Nothing's falling, so the picture stays with the sky.
      [$outlooks, $rowIcon] = [[$ice['likely'] ? 'Icy spots likely' : 'Icy spots possible'], $skyIcon($rowCode, 1)];
    } elseif ($smoky && ($air >= 7 || $airRank < 2) && (!$warned || $warned === $airWarning || $isHeat($warned))) {
      [$outlooks, $rowIcon] = [['Smoky'], 'smoke'];
    } elseif ($warned) {
      // The day shouldn't look carefree while a warning is still in force.
      $plain = preg_replace('/^(?:orange|red) /i', '', $warned['name']);
      $outlooks = array_filter([
        ucfirst($plain),
        $warned === $airWarning ? 'Poor air' : null,
        ucfirst(preg_replace('/severe |extreme /i', '', $plain)),
        'Warning ' . ($onRowDay($warned['end']) ? $until($warned['end'], false) : 'all day'),
        'Weather warning',
      ]);
      $rowIcon = match (true) {
        strtolower($plain) === 'wind warning' => 'wind',
        $warned === $airWarning && $smoky => 'smoke',
        default => $skyIcon($rowCode, 1),
      };
    } elseif ($smoky) {
      [$outlooks, $rowIcon] = [['Smoke possible'], 'smoke'];
    } elseif ($eight !== false && $clearOfFog([$eight]) === null) {
      // Fog at breakfast matters more than the sky after it.
      $clears = $clearOfFog($daytime);
      [$outlooks, $rowIcon] = [['Foggy' . ($clears === null ? '' : ' until ' . $clock($timeAt($clears)))], 'fog'];
    } elseif ($rowCode <= 3 && !$rowWindy && max([0, ...array_map($chanceAt, $daytime)]) >= 30) {
      $outlooks = [$slightChance($daytime), str_replace(['showers', 'drizzle'], 'rain', $slightChance($daytime))];
    }

    if ($eight !== false && $number($temps, $eight) !== null && $number($feels, $eight) !== null) {
      // Next to the warning's wind chill, a milder one would look like a mistake.
      $colder = $statedChill > -round($feels[$eight]) && $alerts->contains(fn($a) => $a['warning'] && $inForce($a) && stripos($a['name'], 'cold') !== false);
      $close = $colder || abs(round($temps[$eight]) - round($feels[$eight])) < 2;
      $rowLines[] = '8' . $nbsp . 'AM ' . $degrees($temps[$eight]) . ($close ? '' : ', feels like ' . $degrees($feels[$eight]));
      $fitsRow = fn($text) => $fits($text, 28);
      $withHigh = array_map(fn($text) => $text . ', ' . $highLine, $outlooks) ?: [ucfirst($highLine)];
      // Shorter words before leaving out the high, unless they'd make a heavy snowfall sound like less.
      $serious = $rowEvent && $rowEvent['hazard'] && $rowEvent['kind'] !== 'storms' && str_starts_with($outlooks[0] ?? '', $rowEvent['name']);
      $choices = $serious ? [$withHigh[0], $outlooks[0], ...$withHigh, ...$outlooks] : [...$withHigh, ...$outlooks];
      $line = collect($choices)->first($fitsRow) ?? end($choices);
      $uvNext = max([0, ...array_map(fn($k) => $number($uvs, $k) ?? 0, $daytime)]);
      $feltHigh = max([-99, ...array_filter(array_map(fn($k) => $number($feels, $k), $daytime), 'is_numeric')]);
      $feltText = str_starts_with($highLine, 'high') && round($feltHigh) - round($rowHigh) >= 3 ? ', feels like ' . $degrees($feltHigh) : '';
      // When it'll feel hot, that comes before the UV and longer words. The icon can speak for the sky.
      if ($feltHigh >= 32 && $feltText && !$serious) {
        $wordless = in_array($outlooks, array_map(fn($word) => [$word], $skyWords), true) ? [ucfirst($highLine)] : [];
        $line = collect([...$withHigh, ...$wordless])->first(fn($text) => $fitsRow($text . $feltText)) ?? $line;
      }
      $line .= match (true) {
        $feltHigh >= 32 && $feltText && $fitsRow($line . $feltText) => $feltText,
        $uvNext >= 7.5 && $fitsRow($line . ', UV 10') => ', UV ' . round($uvNext),
        $feltHigh >= 30 && $feltText && $fitsRow($line . $feltText) => $feltText,
        // Not worth smaller text.
        $uvNext >= 2.5 && $fits($line . ', UV 10', 32) => ', UV ' . round($uvNext),
        default => '',
      };
      $rowLines[] = $line;
    } else {
      $rowLines = array_filter([ucfirst($highLine), $outlooks[0] ?? null]);
    }
  }

  // ---------- Layout ----------

  $top = $alert ? 8 + $barHeight + 18 : 14;
  $divider = 368;
  $bottom = $divider - 14;
  $room = $bottom - $top;

  // The current temperature is as large as the space allows.
  [$tempMax, $tempGap, $feelsGap, $iconSize, $feelsSize] = match (true) {
    $room >= 330 => [160, 40, 24, 82, 48],
    $room >= 262 => [142, 35, 20, 74, 45],
    default => [122, 32, 15, 68, 42],
  };
  $tempDigits = $now['temp'] === null ? '' : (string) abs((int) round($now['temp']));
  $belowZero = $now['temp'] !== null && round($now['temp']) < 0;
  $tempEms = $textWidth($tempDigits, 100, 700, -0.045) / 100 + 0.3 + ($belowZero ? 0.475 : 0);
  $tempSize = (int) min($tempMax, floor(294 / $tempEms));
  $tempTop = $top + $tempGap;
  $feelsTop = $tempTop + (int) round($tempSize * 0.727) + $feelsGap;
  $feelsLeft = $left + ($now['icon'] ? $iconSize + 12 : 0);
  // "Humid, feels like 30°" under 31° would look like a mistake, so the word can stand on its own.
  $feltGap = $now['feels'] === null ? null : (int) (round($now['feels']) - round($now['temp']));
  $wordAlone = $now['word'] && ($feltGap === 0 || ($now['word'] === 'Humid' && $feltGap < 0));
  $battery = Arr::get($trmnl ?? [], 'device.percent_charged');
  $lowBattery = is_numeric($battery) && $battery > 0 && $battery < 50;

  // A few fixed sizes, and details that always start at the same height, so the eye learns where to look.
  $headSize = $headSizeOf([$what, $when]);
  $headLeading = (int) round($headSize * 1.03);
  $lineTop = $top + 113 + ($room >= 330 ? 46 : 32);
  $lineSize = $sizeFor($lines, [34, 31, 28, 25]);

  $emphasize = fn($text) => preg_replace($boldParts, '<b>$1</b>', e($text));
  $rowSize = $sizeFor($rowLines, [32, 28, 26]);
@endphp
<x-trmnl::view size="{{ $size }}">
  <x-trmnl::layout class="layout--col">
    <style>
      .wx {
        position: relative;
        flex: none;
        width: 780px;
        height: 460px;
        color: black;
        font: 500 25px/28px "Inter Variable", Inter, sans-serif;
        font-optical-sizing: auto;
        text-align: left;
        white-space: nowrap;
      }
      .wx b { font-weight: 700; }
      .wx-at { position: absolute; }
      .wx-row { display: flex; align-items: center; }
      .wx-ends { display: flex; align-items: baseline; justify-content: space-between; }
    </style>
    <div class="wx">
      {{-- Official alerts --}}
      @if($alert)
        <div class="wx-at" style="left:{{ $left }}px;top:8px;width:752px;height:{{ $barHeight }}px;box-sizing:border-box;overflow:hidden;border:3px solid black;border-radius:8px;">
          @foreach($alertBlocks as $block)
            @php $single = count($alertBlocks) === 1; @endphp
            <div class="wx-row" style="height:{{ ($barHeight - 6) / count($alertBlocks) }}px;gap:{{ $single ? 13 : 15 }}px;padding:0 15px 0 {{ $single ? 12 : 14 }}px;{{ $block['solid'] ? 'background:black;color:white;' : '' }}{{ $loop->index && $block['solid'] ? 'box-sizing:border-box;border-top:2px solid white;' : '' }}">
              {!! $icon($block['icon'], $single ? 36 : 32, $block['solid'] ? 'white' : 'black') !!}
              <div style="flex:1;">
                @foreach($block['rows'] as $row)
                  <div class="wx-ends" style="line-height:{{ $row['asideSize'] > 21 ? ($single ? 32 : 36) : 26 }}px;">
                    <span style="font-size:{{ $row['size'] }}px;font-weight:{{ $row['weight'] }};letter-spacing:-0.012em;">{{ $row['text'] }}</span>
                    <span style="font-size:{{ $row['asideSize'] }}px;font-weight:{{ $row['asideWeight'] }};">{!! $emphasize($row['aside']) !!}</span>
                  </div>
                @endforeach
              </div>
            </div>
          @endforeach
        </div>
      @endif

      {{-- Now --}}
      <div class="wx-at wx-ends" style="left:{{ $left }}px;top:{{ $top - 3 }}px;width:{{ $leftWidth }}px;font-size:21px;line-height:22px;">
        <span>{{ $dateText }}</span>
        <span style="font-weight:{{ $fresh ? 500 : 700 }};">{{ $stamp }}</span>
      </div>
      @if($tempDigits !== '')
        <div class="wx-at" style="left:{{ $belowZero ? $left : $left - $letterGap($tempDigits, $tempSize, 700) }}px;top:{{ $tempTop }}px;font-size:{{ $tempSize }}px;font-weight:600;line-height:0.727;letter-spacing:-0.045em;">
          @if($belowZero)<span style="display:inline-block;width:0.4em;height:0.1em;margin-right:0.075em;background:black;vertical-align:0.31em;"></span>@endif{{ $tempDigits }}<span style="margin-left:0.04em;font-size:0.6em;line-height:0;letter-spacing:0;vertical-align:0.475em;">°</span>
        </div>
      @endif
      @if($now['icon'])
        <div class="wx-at" style="left:{{ $left }}px;top:{{ $feelsTop - 4 }}px;">{!! $icon($now['icon'], $iconSize) !!}</div>
      @endif
      @if($wordAlone)
        <b class="wx-at" style="left:{{ $feelsLeft }}px;top:{{ $feelsTop - 24 + round($iconSize / 2) }}px;font-size:40px;line-height:1;letter-spacing:-0.02em;">{{ $now['word'] }}</b>
      @elseif($now['feels'] !== null)
        <div class="wx-at" style="left:{{ $feelsLeft }}px;top:{{ $feelsTop - 1 }}px;line-height:24px;">
          @if($now['word'])<b>{{ $now['word'] }}</b>, feels like @else Feels like @endif
        </div>
        <b class="wx-at" style="left:{{ $feelsLeft }}px;top:{{ $feelsTop + 29 }}px;font-size:{{ $feelsSize }}px;line-height:0.9;letter-spacing:-0.03em;">{{ $degrees($now['feels']) }}</b>
      @endif
      @if($sun)
        <div class="wx-at" style="left:{{ $left }}px;top:{{ $bottom - 25 }}px;">{{ $sun }}</div>
      @endif
      @if($lowBattery)
        <svg class="wx-at" style="left:{{ $left + $leftWidth - 36 }}px;top:{{ $bottom - 21 }}px;" width="36" height="20" viewBox="0 0 30 16">
          <rect x="1" y="1" width="25" height="14" rx="2" fill="none" stroke="black" stroke-width="2"/>
          <rect x="27" y="5" width="3" height="6"/>
          <rect x="4" y="4" width="5" height="8"/>
        </svg>
      @endif

      {{-- What's next --}}
      @foreach([$what, $when] as $i => $text)
        <b class="wx-at" style="left:{{ $right - $letterGap($text, $headSize, 700) }}px;top:{{ $top + $i * $headLeading - round($headSize * 0.138) }}px;font-size:{{ $headSize }}px;line-height:1;letter-spacing:-0.024em;word-spacing:0.055em;">{{ $text }}</b>
      @endforeach
      @foreach($lines as $i => $text)
        <div class="wx-at" style="left:{{ $right - $letterGap($text, $lineSize) }}px;top:{{ $lineTop + $i * 42 - round($lineSize * 0.138) }}px;font-size:{{ $lineSize }}px;line-height:1;letter-spacing:-0.008em;">{!! $emphasize($text) !!}</div>
      @endforeach
      @if($alertsMissing)
        <div class="wx-at wx-row" style="left:{{ $right }}px;top:{{ $bottom - 27 }}px;gap:9px;">{!! $icon('info', 30) !!}<b>Couldn’t check for alerts</b></div>
      @endif

      {{-- Tomorrow --}}
      @if($rowLines)
        <div class="wx-at" style="left:{{ $left }}px;top:{{ $divider }}px;width:752px;height:2px;background:black;"></div>
        <div class="wx-at wx-row" style="left:{{ $left }}px;top:{{ $divider + 2 }}px;width:{{ $leftWidth }}px;height:96px;gap:15px;font-size:23px;">
          <div style="min-width:158px;">
            <b style="display:block;font-size:33px;line-height:38px;letter-spacing:-0.012em;">{{ $rowName }}</b>
            {{ $rowDay->format('l') }}
          </div>
          {!! $icon($rowIcon, 66, 'black', 'center') !!}
        </div>
        <div class="wx-at" style="left:{{ $right }}px;top:{{ $divider + 2 }}px;height:96px;display:flex;flex-direction:column;justify-content:center;gap:1px;font-size:{{ $rowSize }}px;line-height:40px;letter-spacing:-0.008em;">
          @foreach($rowLines as $text)
            <div>{!! $emphasize($text) !!}</div>
          @endforeach
        </div>
      @endif
    </div>
  </x-trmnl::layout>
</x-trmnl::view>
