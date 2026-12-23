@props(['size' => 'full'])
@php
  // Open-Meteo WMO codes. Nighttime variants are only needed for icons with a sun.
  $conditions = [
    0 => ['wi-day-sunny', 'Clear'],
    1 => ['wi-day-sunny', 'Mainly Clear'],
    2 => ['wi-day-cloudy', 'Partly Cloudy'],
    3 => ['wi-cloudy', 'Overcast'],
    45 => ['wi-fog', 'Fog'],
    48 => ['wi-fog', 'Rime Fog'],
    51 => ['wi-sprinkle', 'Light Drizzle'],
    53 => ['wi-sprinkle', 'Drizzle'],
    55 => ['wi-sprinkle', 'Dense Drizzle'],
    56 => ['wi-sleet', 'Freezing Drizzle'],
    57 => ['wi-sleet', 'Freezing Drizzle'],
    61 => ['wi-rain', 'Light Rain'],
    63 => ['wi-rain', 'Rain'],
    65 => ['wi-rain', 'Heavy Rain'],
    66 => ['wi-sleet', 'Freezing Rain'],
    67 => ['wi-sleet', 'Freezing Rain'],
    71 => ['wi-snow', 'Light Snow'],
    73 => ['wi-snow', 'Snow'],
    75 => ['wi-snow', 'Heavy Snow'],
    77 => ['wi-snow', 'Snow Grains'],
    80 => ['wi-showers', 'Light Showers'],
    81 => ['wi-showers', 'Showers'],
    82 => ['wi-showers', 'Heavy Showers'],
    85 => ['wi-snow', 'Snow Showers'],
    86 => ['wi-snow', 'Snow Showers'],
    95 => ['wi-thunderstorm', 'Thunderstorm'],
    96 => ['wi-thunderstorm', 'Thunderstorm'],
    99 => ['wi-thunderstorm', 'Thunderstorm'],
  ];
  $nightSwap = [
    'wi-day-sunny' => 'wi-night-clear',
    'wi-day-cloudy' => 'wi-night-alt-cloudy',
  ];
  $iconFor = function ($code, $isDay) use ($conditions, $nightSwap) {
    $icon = $conditions[$code][0] ?? 'wi-na';
    return $isDay ? $icon : $nightSwap[$icon] ?? $icon;
  };
  $uvCategory = function ($v) {
    if ($v === null) {
      return '';
    }
    if ($v <= 2) {
      return 'Low';
    }
    if ($v <= 5) {
      return 'Moderate';
    }
    if ($v <= 7) {
      return 'High';
    }
    if ($v <= 10) {
      return 'Very High';
    }
    return 'Extreme';
  };
  $aqhiCategory = function ($v) {
    if ($v === null) {
      return '';
    }
    if ($v <= 3) {
      return 'Low risk';
    }
    if ($v <= 6) {
      return 'Moderate risk';
    }
    if ($v <= 10) {
      return 'High risk';
    }
    return 'Very high risk';
  };
  $roundInt = fn($v) => (int) round((float) $v);
  $degrees = fn($v) => str_replace('-', '−', (string) $roundInt($v));
  $temperatureHtml = fn($v) => is_numeric($v) ? $degrees($v) . '&deg;' : '&mdash;';
  $nbsp = "\u{00A0}";
  // Multiple polling URLs produce IDX_n entries. A single URL returns the forecast itself.
  $forecast = Arr::get($data, 'IDX_0', $data);
  $timezone = $forecast['timezone'] ?? 'UTC';
  if (!in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
    $timezone = 'UTC';
  }
  // Allow 2 min to wake; keep freshness and hourly boundaries on render time.
  $renderedAt = now($timezone);
  $displayAt = $renderedAt->copy()->addMinutes(2);
  $tomorrow = $displayAt->copy()->addDay();
  // An hourly frame first shown during the 11 PM hour spans two calendar days.
  $overnight = $displayAt->hour === 23;
  $nextName = $overnight ? $tomorrow->format('D') : 'tomorrow';
  $nextDayLabel = $overnight ? $tomorrow->format('l') : 'Tomorrow';
  $localTime = fn($t) => \Carbon\Carbon::parse($t, $timezone);
  $current = Arr::get($forecast, 'current', []);
  $daily = Arr::get($forecast, 'daily', []);
  $dates = (array) Arr::get($daily, 'time', []);
  $dayKeys = [];
  foreach ([$displayAt, $tomorrow] as $offset => $date) {
    $dayKeys[$offset] = $dates
      ? array_search($date->format('Y-m-d'), $dates, true)
      : ($renderedAt->isSameDay($displayAt)
        ? $offset
        : $offset + 1);
  }
  $dayValue = fn($key, $offset) => $dayKeys[$offset] === false ? null : $daily[$key][$dayKeys[$offset]] ?? null;
  $rawCode = Arr::get($current, 'weather_code');
  $currentCode = is_numeric($rawCode) ? (int) $rawCode : -1;
  $isDayCur = (int) Arr::get($current, 'is_day', 1);
  $curIcon = $iconFor($currentCode, $isDayCur);
  $curLabel = $conditions[$currentCode][1] ?? '—';

  // All hourly series use the same index. Keep gaps instead of shifting later values.
  $hours = (array) Arr::get($forecast, 'hourly.time', []);
  $hourlyTemp = (array) Arr::get($forecast, 'hourly.temperature_2m', []);
  $hourlyCode = (array) Arr::get($forecast, 'hourly.weather_code', []);
  $hourlyFeels = (array) Arr::get($forecast, 'hourly.apparent_temperature', []);
  $hourlySnow = (array) Arr::get($forecast, 'hourly.snowfall', []);
  $hourlyRain = (array) Arr::get($forecast, 'hourly.rain', []);
  $hourlyShowers = (array) Arr::get($forecast, 'hourly.showers', []);
  $hourlyPrecip = (array) Arr::get($forecast, 'hourly.precipitation', []);
  $hourlyGusts = (array) Arr::get($forecast, 'hourly.wind_gusts_10m', []);
  $hourlyUv = (array) Arr::get($forecast, 'hourly.uv_index', []);
  $hourlyDaylight = (array) Arr::get($forecast, 'hourly.is_day', []);
  $hourlyChance = (array) Arr::get($forecast, 'hourly.precipitation_probability', []);
  $start = null;
  foreach ($hours as $k => $t) {
    if ($localTime($t)->gt($renderedAt)) {
      $start = $k;
      break;
    }
  }
  // Unknown is not zero.
  $chanceAt = static function ($k) use ($hourlyChance) {
    $v = $hourlyChance[$k] ?? null;
    return is_numeric($v) && $v >= 0 && $v <= 100 ? (float) $v : null;
  };
  $peakBetween = static function ($values, $a, $b) {
    $peak = null;
    for ($i = $a; $i <= $b; $i++) {
      $v = $values($i);
      if ($v === null) {
        return null;
      }
      if ($peak === null || $v > $peak) {
        $peak = $v;
      }
    }
    return $peak;
  };
  $uvAt = fn($k) => is_numeric($hourlyUv[$k] ?? null) ? (float) $hourlyUv[$k] : null;
  $formatAmount = fn($v) => $v < 1 ? number_format($v, 1) : (string) (int) round($v);
  $rainAt = fn($k) => (float) ($hourlyRain[$k] ?? 0) + (float) ($hourlyShowers[$k] ?? 0);
  $snowAt = fn($k) => (float) ($hourlySnow[$k] ?? 0);
  $precAt = fn($k) => (float) ($hourlyPrecip[$k] ?? 0);
  $codeAt = fn($k) => is_numeric($hourlyCode[$k] ?? null) ? (int) $hourlyCode[$k] : -1;
  $wetCodes = [51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 71, 73, 75, 77, 80, 81, 82, 85, 86, 95, 96, 99];
  $freezingCodes = [56, 57, 66, 67];
  $snowCodes = [71, 73, 75, 77, 85, 86];
  $severity = function ($c) use ($wetCodes, $freezingCodes, $snowCodes) {
    if (!in_array($c, $wetCodes, true)) {
      return 0;
    }
    if (in_array($c, [95, 96, 99], true)) {
      $g = 6;
    } elseif (in_array($c, $freezingCodes, true)) {
      $g = 5;
    } elseif (in_array($c, $snowCodes, true)) {
      $g = 4;
    } elseif (in_array($c, [61, 63, 65], true)) {
      $g = 3;
    } elseif (in_array($c, [80, 81, 82], true)) {
      $g = 2;
    } else {
      $g = 1;
    }
    return $g * 100 + $c;
  };

  // Observation time is independent of the time this screen was rendered.
  $rawTimestamp = Arr::get($forecast, 'current.time');
  $observationTime = null;
  if ($rawTimestamp) {
    try {
      $observationTime = $localTime($rawTimestamp);
    } catch (\Exception $e) {
      /* unavailable */
    }
  }
  $staleText = $observationTime ? null : 'DATA TIME UNKNOWN';
  if ($observationTime && $observationTime->lt($renderedAt->copy()->subMinutes(90))) {
    $staleText =
      'OLD DATA · AS OF ' .
      strtoupper($observationTime->format($observationTime->isSameDay($displayAt) ? 'g:i A' : 'D g:i A'));
  }
  $dateLabel = strtoupper(
    $overnight ? $displayAt->format('D j') . ' / ' . $tomorrow->format('D j') : $displayAt->format('D M j'),
  );
  $overnightEnd = $displayAt->copy()->addDay()->setTime(10, 0);
  $overnightLow = null;
  if ($start !== null) {
    for ($k = $start; isset($hours[$k]); $k++) {
      if ($localTime($hours[$k])->gt($overnightEnd)) {
        break;
      }
      if (!isset($hourlyTemp[$k])) {
        continue;
      }
      if ($overnightLow === null || (float) $hourlyTemp[$k] < $overnightLow) {
        $overnightLow = (float) $hourlyTemp[$k];
      }
    }
  }

  // Include a fresh observation in the remaining overnight low. Never infer a forecast from it alone.
  $currentTemp = Arr::get($current, 'temperature_2m');
  if ($overnightLow !== null && !$staleText && $observationTime->lte($renderedAt) && is_numeric($currentTemp)) {
    $overnightLow = min($overnightLow, (float) $currentTemp);
  }

  // Headline: group nearby wet hours, then choose the timing, amounts and second line.
  $tomorrowNote = null;
  $headline = null;
  $detail = null;
  $headSnow = null;
  $dayTxt = fn($t) => $t->isSameDay($tomorrow) ? $nextName : $t->format('D');
  $partOf = function ($t) use ($displayAt, $dayTxt) {
    $h = $t->hour;
    $part = $h < 12 ? 'morning' : ($h < 18 ? 'afternoon' : 'evening');
    if ($t->isSameDay($displayAt)) {
      return 'this ' . $part;
    }
    return $h < 6 ? 'early ' . $dayTxt($t) : $dayTxt($t) . ' ' . $part;
  };
  $isWet = function ($k) use ($hours, $chanceAt, $codeAt, $snowAt, $rainAt, $precAt, $wetCodes, $freezingCodes) {
    if (!isset($hours[$k])) {
      return false;
    }
    $pop = $chanceAt($k);
    $c = $codeAt($k);
    $amt = $snowAt($k) >= 0.1 || $rainAt($k) >= 0.2 || (in_array($c, $freezingCodes, true) && $precAt($k) >= 0.1);
    $strong = $snowAt($k) >= 0.5 || $rainAt($k) >= 1;
    if ($pop === null) {
      return $amt || in_array($c, $wetCodes, true);
    }
    return $strong || $pop >= 60 || ($pop >= 50 && ($amt || in_array($c, $wetCodes, true))) || ($pop >= 30 && $amt);
  };
  $precipType = function ($k) use ($codeAt, $snowAt, $rainAt, $hourlyTemp, $freezingCodes, $snowCodes, $wetCodes) {
    $c = $codeAt($k);
    if (in_array($c, $freezingCodes, true)) {
      return in_array($c, [66, 67], true) ? 'frz' : 'frzdz';
    }
    if (in_array($c, [95, 96, 99], true)) {
      return 'ts';
    }
    $sn = $snowAt($k);
    $rn = $rainAt($k);
    if ($sn >= 0.1 && $rn >= 0.2) {
      return 'mix';
    }
    if (in_array($c, $snowCodes, true) || $sn >= 0.1) {
      return 'snow';
    }
    if (in_array($c, [51, 53, 55], true)) {
      return 'drizzle';
    }
    if (in_array($c, [80, 81, 82], true)) {
      return 'showers';
    }
    if ($rn >= 0.2 || in_array($c, $wetCodes, true)) {
      return 'rain';
    }
    return ((float) ($hourlyTemp[$k] ?? 5)) <= 0.5 ? 'snow' : 'rain';
  };
  $tAt = function ($k) use ($hours, $localTime) {
    if (isset($hours[$k])) {
      return $localTime($hours[$k]);
    }
    $lastK = array_key_last($hours);
    return $localTime($hours[$lastK])->addHours($k - $lastK);
  };
  $from = fn($k) => $tAt($k)->subHour();
  $clockLabel = fn($t) => $t->format('g') . $nbsp . $t->format('A');
  // Keep row times compact; spell out ambiguous 12s in prose.
  $periodLabel = fn($a, $b) => ($a->format('A') === $b->format('A') ? $a->format('g') : $clockLabel($a)) .
    '–' .
    $clockLabel($b);
  $hourLabel = fn($t) => match ($t->hour) {
    0 => 'midnight',
    12 => 'noon',
    default => $clockLabel($t),
  };
  $timeRange = fn($a, $b) => ($a->hour % 12 && $b->hour % 12 && $a->format('A') === $b->format('A')
    ? $a->format('g')
    : $hourLabel($a)) .
    '–' .
    $hourLabel($b);
  $headlineLimit = 31;
  $detailLimit = 40;
  $events = [];
  $quietLead = null;
  $dryLead = false;
  $firstFit = function (array $cands, int $n) {
    foreach ($cands as $c) {
      if (mb_strlen($c) <= $n) {
        return $c;
      }
    }
    return end($cands);
  };
  $join = fn(...$parts) => implode(' · ', array_values(array_filter($parts, fn($x) => $x !== null && $x !== '')));
  $split = fn($title, $det) => mb_strlen($title . ' · ' . $det) <= $headlineLimit
    ? [$title . ' · ' . $det, null]
    : [$title, ucfirst($det)];
  if ($start !== null) {
    $last = min($start + 13, array_key_last($hours));
    $currentEvent = null;
    $gap = 0;
    for ($k = $start; $k <= $last; $k++) {
      if ($isWet($k)) {
        if ($currentEvent === null) {
          $currentEvent = ['a' => $k, 'b' => $k];
        } else {
          $currentEvent['b'] = $k;
        }
        $gap = 0;
      } elseif ($currentEvent !== null && ++$gap > 2) {
        $events[] = $currentEvent;
        $currentEvent = null;
        $gap = 0;
      }
    }
    if ($currentEvent !== null) {
      $events[] = $currentEvent;
    }
    $ongoing = in_array($currentCode, $wetCodes, true) || ($start > 0 && $isWet($start - 1) && $isWet($start));
    if ($ongoing) {
      if (!empty($events) && $events[0]['a'] <= $start + 2) {
        $events[0]['a'] = $start;
      } else {
        array_unshift($events, ['a' => $start, 'b' => $start]);
      }
    }
    $curK = $ongoing && !$isWet($start) ? $start : null;
    $curType = match ($currentCode) {
      66, 67 => 'frz',
      56, 57 => 'frzdz',
      95, 96, 99 => 'ts',
      51, 53, 55 => 'drizzle',
      80, 81, 82 => 'showers',
      default => in_array($currentCode, $snowCodes, true) ? 'snow' : 'rain',
    };
    $describe = function ($event) use (
      $isWet,
      $precipType,
      $snowAt,
      $rainAt,
      $precAt,
      $chanceAt,
      $peakBetween,
      $curK,
      $curType,
    ) {
      $types = [];
      $snow = 0.0;
      $rain = 0.0;
      $prec = 0.0;
      $maxPop = $peakBetween($chanceAt, $event['a'], $event['b']);
      for ($k = $event['a']; $k <= $event['b']; $k++) {
        if ($isWet($k) || $k === $event['a']) {
          $t = $k === $curK ? $curType : $precipType($k);
          $types[$t] = ($types[$t] ?? 0) + 1;
        }
        $snow += $snowAt($k);
        $rain += $rainAt($k);
        $prec += $precAt($k);
      }
      $hasSnow = isset($types['snow']) || isset($types['mix']);
      $hasRain =
        isset($types['rain']) || isset($types['showers']) || isset($types['drizzle']) || isset($types['mix']);
      if (isset($types['frz'])) {
        $kind = 'frz';
      } elseif (isset($types['frzdz'])) {
        $kind = 'frzdz';
      } elseif (isset($types['ts'])) {
        $kind = 'ts';
      } elseif ($hasSnow && $hasRain) {
        $kind = 'mix';
      } elseif ($hasSnow) {
        $kind = 'snow';
      } elseif (isset($types['rain'])) {
        $kind = 'rain';
      } elseif (isset($types['showers'])) {
        $kind = 'showers';
      } else {
        $kind = 'drizzle';
      }
      return compact('kind', 'snow', 'rain', 'prec', 'maxPop');
    };
    $nameOf = function ($summary) {
      switch ($summary['kind']) {
        case 'frz':
          return 'Freezing rain';
        case 'frzdz':
          return 'Freezing drizzle';
        case 'ts':
          return 'Thunderstorms';
        case 'mix':
          return 'Rain and snow';
        case 'snow':
          if ($summary['snow'] < 1) {
            return 'Flurries';
          }
          return round($summary['snow']) >= 10 ? 'Heavy snow' : 'Snow';
        case 'rain':
          if (round($summary['rain']) >= 15) {
            return 'Heavy rain';
          }
          return $summary['rain'] < 1 ? 'Light rain' : 'Rain';
        case 'showers':
          return 'Showers';
        default:
          return 'Drizzle';
      }
    };
    $eventType = fn($kind) => match ($kind) {
      'snow' => 'snow',
      'frz', 'frzdz' => 'freezing rain',
      'mix' => 'rain and snow',
      'ts' => 'storms',
      default => 'rain',
    };
    $extreme = null;
    $forecastWindow = range($start, $last);
    $maxGust = 0;
    $gustIndex = null;
    foreach ($forecastWindow as $k) {
      if (isset($hourlyGusts[$k]) && (float) $hourlyGusts[$k] > $maxGust) {
        $maxGust = (float) $hourlyGusts[$k];
        $gustIndex = $k;
      }
    }
    $minFeels = null;
    $minFeelsIndex = null;
    $maxFeels = null;
    $maxFeelsIndex = null;
    foreach ($forecastWindow as $k) {
      if (!isset($hourlyFeels[$k])) {
        continue;
      }
      $f = (float) $hourlyFeels[$k];
      if ($minFeels === null || $f < $minFeels) {
        $minFeels = $f;
        $minFeelsIndex = $k;
      }
      if ($maxFeels === null || $f > $maxFeels) {
        $maxFeels = $f;
        $maxFeelsIndex = $k;
      }
    }
    $currentGust = Arr::get($current, 'wind_gusts_10m');
    $currentFeels = Arr::get($current, 'apparent_temperature');
    if (!$staleText && is_numeric($currentGust) && (float) $currentGust >= $maxGust) {
      $maxGust = (float) $currentGust;
      $gustIndex = 'now';
    }
    if (!$staleText && is_numeric($currentFeels)) {
      if ($minFeels === null || (float) $currentFeels <= $minFeels) {
        $minFeels = (float) $currentFeels;
        $minFeelsIndex = 'now';
      }
      if ($maxFeels === null || (float) $currentFeels >= $maxFeels) {
        $maxFeels = (float) $currentFeels;
        $maxFeelsIndex = 'now';
      }
    }
    $atTxt = fn($k) => $k === 'now' ? 'now' : 'at ' . $hourLabel($tAt($k));
    if ($maxGust >= 60) {
      $gustTime = $gustIndex === 'now' ? 'now' : $timeRange($from($gustIndex), $tAt($gustIndex));
      $extreme = $split('Windy', 'gusts to ' . $roundInt($maxGust) . $nbsp . 'km/h ' . $gustTime);
    } elseif ($minFeels !== null && $minFeels <= -20) {
      $extreme =
        $minFeelsIndex === 'now'
          ? ['Bitter cold now', null]
          : $split('Bitter cold', 'feels like' . $nbsp . $degrees($minFeels) . '° ' . $atTxt($minFeelsIndex));
    } elseif ($maxFeels !== null && $maxFeels >= 32) {
      $extreme =
        $maxFeelsIndex === 'now'
          ? ['Hot now', null]
          : $split('Hot', 'feels like' . $nbsp . $degrees($maxFeels) . '° ' . $atTxt($maxFeelsIndex));
    }
    if (!empty($events)) {
      $event = $events[0];
      $isOngoing = $ongoing && $event['a'] === $start;
      $runsOn = $event['b'] >= $last && $isWet($event['b'] + 1);
      if ($runsOn) {
        $gap = 0;
        for ($k = $event['b'] + 1; isset($hours[$k]); $k++) {
          if ($isWet($k)) {
            $event['b'] = $k;
            $gap = 0;
          } elseif (++$gap > 2) {
            break;
          }
        }
      }
      $open = $runsOn && $event['b'] >= array_key_last($hours) - 2;
      $continuing = $open || ($runsOn && $event['b'] - $event['a'] > 20);
      $summary = $describe($event);
      $name = $nameOf($summary);
      $possible = !$isOngoing && ($summary['maxPop'] === null || $summary['maxPop'] < 60);
      $title = $possible ? $name . ' possible' : $name;
      $startT = $from($event['a']);
      $endT = $tAt($event['b']);
      // '3–8 AM' is already unambiguous overnight; daytime events still get a day.
      $dayWord = !$isOngoing && $startT->isSameDay($tomorrow) && $startT->hour >= 6 ? $nextName : '';
      if ($isOngoing && $continuing) {
        $when = 'continuing';
      } elseif ($isOngoing) {
        $when = 'until ' . $hourLabel($endT);
      } elseif ($continuing) {
        $when = 'from ' . $hourLabel($startT);
      } else {
        $when = $timeRange($startT, $endT);
      }
      $amount = null;
      $plus = $open ? '+' : '';
      if (in_array($summary['kind'], ['snow', 'mix'], true) && $summary['snow'] >= 1) {
        $amount = ($plus ? '' : '~') . $formatAmount($summary['snow']) . $plus . $nbsp . 'cm';
      } elseif (in_array($summary['kind'], ['rain', 'showers', 'ts'], true) && $summary['rain'] >= 1) {
        $amount = ($plus ? '' : '~') . $formatAmount($summary['rain']) . $plus . $nbsp . 'mm';
      } elseif ($summary['kind'] === 'mix' && $summary['rain'] >= 1) {
        $amount = '~' . $formatAmount($summary['rain']) . $nbsp . 'mm';
      } elseif (in_array($summary['kind'], ['frz', 'frzdz'], true) && $summary['prec'] >= 0.5) {
        $amount = ($plus ? '' : '~') . $formatAmount($summary['prec']) . $plus . $nbsp . 'mm';
      }
      $extra = null;
      if (in_array($summary['kind'], ['rain', 'showers', 'drizzle', 'ts'], true) && $summary['rain'] >= 0.5) {
        for ($k = $event['b'] + 1; $k <= $event['b'] + 6 && isset($hourlyTemp[$k]); $k++) {
          if ((float) $hourlyTemp[$k] <= -1) {
            $extra = 'Below 0° by ' . $hourLabel($tAt($k));
            break;
          }
        }
      }
      if ($extra === null && count($events) > 1) {
        $second = $events[1];
        $secondType = $eventType($describe($second)['kind']);
        $secondStart = $from($second['a']);
        $same = $secondType === $eventType($summary['kind']);
        $extra =
          $same && $second['b'] < $last
            ? 'More ' . $secondType . ' ' . $timeRange($secondStart, $tAt($second['b']))
            : ($same ? 'More ' . $secondType : ucfirst($secondType)) . ' from ' . $hourLabel($secondStart);
      }
      // Lead with the first event's time. Never drop uncertainty to make an amount fit.
      $timedTitle = trim($title . ' ' . $dayWord) . ' ' . $when;
      if (mb_strlen($timedTitle) > $headlineLimit && $dayWord !== '') {
        $dayWord = $startT->format('D');
        $timedTitle = $title . ' ' . $dayWord . ' ' . $when;
      }
      $ice = in_array($summary['kind'], ['frz', 'frzdz'], true);
      if (
        mb_strlen($timedTitle) <= $headlineLimit ||
        (mb_strlen($timedTitle) <= 33 && str_contains($timedTitle, 'midnight'))
      ) {
        $headline = $timedTitle;
        if ($amount && !$ice && mb_strlen($join($timedTitle, $amount)) <= $headlineLimit) {
          $headline = $join($timedTitle, $amount);
          $detail = $extra;
        } elseif ($amount && !$extra && !$possible) {
          $detail = $amount . ' expected';
        } else {
          $detail = $join($amount, $extra) ?: null;
        }
      } else {
        $headline = $title;
        $w = trim($dayWord . ' ' . $when);
        $detail = ucfirst(
          $firstFit([$join($w, $amount, $extra), $join($w, $extra), $join($w, $amount), $w], $detailLimit),
        );
      }
      if (!$detail && !$isOngoing && !$continuing && $summary['maxPop'] !== null) {
        $detail = round($summary['maxPop']) . '% peak chance';
      }
      // A single small, unlikely event at least six hours away can be secondary.
      if (
        !$staleText &&
        !$isOngoing &&
        !$continuing &&
        count($events) === 1 &&
        !$amount &&
        !$extra &&
        $summary['maxPop'] !== null &&
        $summary['maxPop'] < 50 &&
        $startT->gte($displayAt->copy()->addHours(6)) &&
        in_array($name, ['Flurries', 'Light rain', 'Showers', 'Drizzle'], true) &&
        $summary['snow'] < 1 &&
        $summary['rain'] < 1 &&
        $summary['prec'] < 1
      ) {
        $through = null;
        for ($k = $start; $k < $event['a']; $k++) {
          if (
            $chanceAt($k) === null ||
            $chanceAt($k) >= 10 ||
            $severity($codeAt($k)) > 0 ||
            $precAt($k) > 0 ||
            $rainAt($k) > 0 ||
            $snowAt($k) > 0
          ) {
            break;
          }
          // End on a complete table period where possible, not partway into the next row.
          if ($k > $start && ($k - $start) % 2 === 0 && $k <= $start + 10) {
            $through = $tAt($k);
          }
        }
        $clear =
          $through &&
          $through->gte($displayAt->copy()->addHours(4)) &&
          $currentCode >= 0 &&
          !in_array($currentCode, [45, 48], true);
        $details = $join($timedTitle, round($summary['maxPop']) . '%');
        for ($k = $start; $clear && $k <= $last; $k++) {
          $clear =
            $codeAt($k) >= 0 &&
            $chanceAt($k) !== null &&
            is_numeric($hourlyGusts[$k] ?? null) &&
            is_numeric($hourlyFeels[$k] ?? null) &&
            !in_array($codeAt($k), [45, 48, 56, 57, 65, 66, 67, 75, 82, 86, 95, 96, 99], true);
        }
        if (mb_strlen($details) <= $detailLimit) {
          if ($extreme) {
            $headline = $extreme[0];
            $detail = $extreme[1] ?? $details;
          } elseif ($clear) {
            $quietLead = ['Mostly dry through ' . $hourLabel($through), $details];
          }
        }
      }
      if ($amount !== null && str_ends_with($amount, 'cm') && str_contains($headline . ' ' . $detail, $amount)) {
        $headSnow = $summary['snow'];
      }
    } else {
      if ($extreme) {
        [$headline, $detail] = $extreme;
      } elseif ($peakBetween($chanceAt, $start, $last) === null) {
        $headline = count(array_filter($forecastWindow, fn($k) => $chanceAt($k) !== null))
          ? 'Precip chance incomplete'
          : 'Precip chance unavailable';
      } else {
        $dryLead = true;
        $anyChance = false;
        foreach ($forecastWindow as $k) {
          if ($chanceAt($k) >= 30) {
            $anyChance = true;
            break;
          }
        }
        $lead = $anyChance ? 'Mostly dry' : 'Dry';
        $nextWet = null;
        for ($k = $last + 1; isset($hours[$k]); $k++) {
          if ($isWet($k)) {
            $nextWet = $k;
            break;
          }
        }
        if ($nextWet === null) {
          $remaining = count($hours) - $start;
          $allKnown = $peakBetween($chanceAt, $start, array_key_last($hours));
          if ($remaining >= 46 && $allKnown !== null) {
            $headline = ($allKnown >= 30 ? 'Mostly dry' : 'Dry') . ' for the next 2 days';
          } else {
            $headline = $lead . ' through ' . $hourLabel($tAt($last));
          }
        } else {
          $nextWetEnd = $nextWet;
          $gap = 0;
          for ($k = $nextWet + 1; isset($hours[$k]); $k++) {
            if ($isWet($k)) {
              $nextWetEnd = $k;
              $gap = 0;
            } elseif (++$gap > 2) {
              break;
            }
          }
          $summary = $describe(['a' => $nextWet, 'b' => $nextWetEnd]);
          $nextStart = $from($nextWet);
          $eve = $displayAt->hour >= 17;
          if ($nextStart->isSameDay($displayAt)) {
            $span = $nextStart->hour >= 17 ? 'today' : 'this morning';
          } elseif ($nextStart->isSameDay($tomorrow)) {
            $span = $nextStart->hour < 6 ? 'today' : ($eve ? 'tonight' : 'today and tonight');
          } else {
            $span = $eve ? 'tonight and tomorrow' : 'today and tomorrow';
          }
          if ($overnight && !$nextStart->isSameDay($tomorrow)) {
            $span = 'through ' . $nextName;
          }
          $headline =
            $peakBetween($chanceAt, $start, $nextWet - 1) !== null
              ? $lead . ' ' . $span
              : 'Precip chance incomplete';
          $nm = $nameOf($summary) . ($summary['maxPop'] === null || $summary['maxPop'] < 60 ? ' possible' : '');
          // Only move a separate next-day outlook. Keep imminent event timing in the headline.
          if ($nextStart->isSameDay($tomorrow)) {
            $part = match (true) {
              $nextStart->hour < 6 => 'early in the morning',
              $nextStart->hour < 12 => 'in the morning',
              $nextStart->hour < 18 => 'in the afternoon',
              default => 'in the evening',
            };
            $tomorrowNote = $nm . ' ' . $part;
          } else {
            $detail = $firstFit([$nm . ' ' . $partOf($nextStart), $nm . ' ' . $dayTxt($nextStart)], $detailLimit);
          }
        }
      }
    }
  }

  // Show the temperature curve only on days with a meaningful swing.
  $showChart = false;
  if ($start === null) {
    $headline = 'Hourly forecast unavailable';
  } else {
    // Never draw across missing values.
    $chartVals = array_slice($hourlyTemp, $start, 24);
    $chartOK = isset($hours[$start + 23]) && count(array_filter($chartVals, 'is_numeric')) === 24;
    if ($chartOK && !$events && !$staleText) {
      $low = min($chartVals);
      $high = max($chartVals);
      $lowK = array_search($low, $chartVals);
      $highK = array_search($high, $chartVals);
      $showChart = $high - $low >= 8;
      if ($dryLead && !$detail && !$tomorrowNote) {
        // Require a sustained crossing, not a momentary wobble around zero.
        $previous = Arr::get($current, 'temperature_2m');
        for ($i = 0; $i < 14; $i++) {
          $v = $chartVals[$i];
          if (
            is_numeric($previous) &&
            $previous >= 0 &&
            $v < 0 &&
            $chartVals[$i + 1] < 0 &&
            $low <= -1 &&
            max($high, $previous) >= 1
          ) {
            $detail = $headline;
            $headline = 'Below 0° by ' . $hourLabel($tAt($start + $i));
            break;
          }
          $previous = $v;
        }
        if (!$detail && $high - $low < 2) {
          $detail = 'Steady near ' . $degrees(($low + $high) / 2) . '° for 24 hours';
        }
      }
    }
  }

  $sunAt = fn($i, $key) => ($v = $dayValue($key, $i)) ? $localTime($v) : null;
  $sr0 = $sunAt(0, 'sunrise');
  $ss0 = $sunAt(0, 'sunset');
  $sr1 = $sunAt(1, 'sunrise');
  $sunNext = null;
  if ($sr0 && $ss0) {
    if ($displayAt->lt($sr0)) {
      $sunNext = 'Sunrise ' . $sr0->format('g:i A');
    } elseif ($displayAt->lt($ss0)) {
      $sunNext = 'Sunset ' . $ss0->format('g:i A');
    }
  }

  $alertRank = ['warning' => 0, 'watch' => 1, 'advisory' => 2, 'statement' => 3];
  // With no AQHI station, alerts are the second (and last) response.
  $alertFeed = filled($config['aqhi_station'] ?? null) ? 'IDX_2' : 'IDX_1';
  $alerts = collect(Arr::get($data, $alertFeed . '.features', []))
    ->pluck('properties')
    ->filter(
      fn($a) => is_array($a) &&
        !in_array(strtolower($a['status_en'] ?? ''), ['ended', 'cancelled', 'canceled'], true) &&
        !empty($a['expiration_datetime']) &&
        \Carbon\Carbon::parse($a['expiration_datetime'])->isFuture(),
    )
    ->unique('alert_name_en')
    ->sortBy(fn($a) => $alertRank[$a['alert_type'] ?? ''] ?? 9)
    ->values();
  $alertText = null;
  $alertWarn = false;
  $alertSub = null;
  $alertSummary = null;
  $alertAmounts = null;
  if ($alerts->isNotEmpty()) {
    $a = $alerts->first();
    $alertWarn = ($a['alert_type'] ?? '') === 'warning';
    // Generic titles identify a category, not the hazard. Only summarize the official
    // bulletin, never the separate hourly forecast. Keep named warnings as they are.
    $officialName = trim((string) ($a['alert_name_en'] ?? ''));
    $officialName = $officialName !== '' ? $officialName : 'Weather ' . ($a['alert_type'] ?? 'alert');
    $alertText = strtoupper($officialName);
    $bulletin = $a['alert_text_en'] ?? null;
    $genericName = preg_match(
      '/^(?:special )?(?:weather |air quality )?(?:alert|statement|advisory|watch|warning)$/i',
      $officialName
    );
    if ($genericName && is_string($bulletin) && trim($bulletin) !== '') {
      $bulletin = trim(str_replace(["\r\n", "\r"], "\n", $bulletin));
      $body = preg_replace('/^' . preg_quote($officialName, '/') . '[.:]?\s+/i', '', $bulletin);
      $body = preg_replace('/^(?:What|Hazards?):\s*/i', '', $body);
      $paragraphs = preg_split('/\n\h*\n|\n(?=(?:What|When|Where|Hazards?):)/i', $body, 2);
      $opening = trim(preg_replace('/\s+/u', ' ', $paragraphs[0]));
      $lead = preg_split('/(?<!\bSt\.)(?<!\bMt\.)(?<=[.!?])\s+(?=[A-Z])/u', $opening, 2)[0];
      $lead = rtrim($lead, '.');
      if ($lead !== '' && strcasecmp($lead, $officialName) !== 0) {
        $alertText = ucfirst($officialName);
        $days = '(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)';
        $alertSummary = preg_replace_callback(
          '/\b' . $days . ' (?:through|to) ' . $days . '\b/i',
          fn($m) => substr($m[1], 0, 3) . '–' . substr($m[2], 0, 3),
          $lead
        );
        $alertSummary = preg_replace('/^Rainy and windy conditions expected\b/i', 'Rain and wind expected', $alertSummary);
        // Only show unambiguous ranges from "What". Don't mix in local maxima,
        // conditional estimates or numbers from the travel advice.
        if (
          mb_strlen($alertSummary) <= 32 &&
          preg_match('/^What:\h*\n(.*?)(?:\n\h*\n|\n\w[^\n]*:|\z)/ims', $bulletin, $section)
        ) {
          $ranges = [];
          $range = '(\d{1,3})\h*(?:to|–|-)\h*(\d{1,3})\h*';
          foreach ([
            ['(?:Total )?rainfall(?: amounts)? of ', 'mm', '', ' mm rain'],
            ['(?:Total )?snowfall(?: amounts)? of ', 'cm', '', ' cm snow'],
            ['(?:Wind )?gusts of ', 'km/h', 'Gusts ', ' km/h'],
          ] as [$prefix, $unit, $before, $after]) {
            $pattern = '~^\h*' . $prefix . $range . $unit . '(?=\h*(?:\.$|$|, with (?:locally |occasional )))~im';
            if (preg_match_all($pattern, $section[1], $matches, PREG_SET_ORDER) !== 1) {
              continue;
            }
            $match = $matches[0];
            if ((int) $match[1] < (int) $match[2]) {
              $ranges[] = $before . $match[1] . '–' . $match[2] . $after;
            }
          }
          $measurements = implode(' · ', $ranges);
          if ($measurements !== '' && mb_strlen($measurements) <= 36) {
            $alertAmounts = $measurements;
          }
        }
      }
    }
    $alertEnd = null;
    if (!empty($a['event_end_datetime'])) {
      $e = \Carbon\Carbon::parse($a['event_end_datetime'])->setTimezone($timezone);
      if ($e->gt($displayAt)) {
        $eT = $e->minute ? $e->format('g:i') . $nbsp . $e->format('A') : $hourLabel($e);
        $alertEnd = 'Until ' . ($e->isSameDay($displayAt) ? '' : $dayTxt($e) . ' ') . $eT;
      }
    }
    $nMore = $alerts
      ->slice(1)
      ->filter(fn($x) => in_array($x['alert_type'] ?? '', ['warning', 'watch'], true))
      ->count();
    $alertSub = $join($alertEnd, $nMore > 0 ? '+' . $nMore . ' more' : null) ?: null;
  }
  if ($quietLead && !$alertText) {
    [$headline, $detail] = $quietLead;
  }
  // Leave space for the official alert and the full five forecast rows.
  $showChart = $showChart && !$alertText;
  if ($showChart) {
    $x = fn($i) => 44 + (int) round((320 * $i) / 23);
    $y = fn($v) => 6 + (int) round((40 * ($high - $v)) / ($high - $low));
    $zeroY = $low < 0 && $high > 0 ? $y(0) : null;
    $points = implode(' ', array_map(fn($i) => $x($i) . ',' . $y($chartVals[$i]), range(0, 23)));
    // Keep the start and end. Add the most pronounced interior turns only when labels fit.
    $anchors = [0, 23];
    $turns = [$lowK, $highK];
    $bend = fn($i) => abs($chartVals[$i] - ($chartVals[0] + (($chartVals[23] - $chartVals[0]) * $i) / 23));
    usort($turns, fn($a, $b) => $bend($b) <=> $bend($a));
    foreach ($turns as $i) {
      $fits = true;
      foreach ($anchors as $j) {
        $gap = $tAt($start + $i)->isSameDay($tAt($start + $j)) ? 60 : 80;
        if (abs($x($i) - $x($j)) < $gap) {
          $fits = false;
        }
      }
      if ($fits) {
        $anchors[] = $i;
      }
    }
    if (count($anchors) === 2) {
      $anchors[] = 12;
    }
    sort($anchors);
    $chartLabels = [];
    $prev = $displayAt;
    foreach ($anchors as $i) {
      $tt = $tAt($start + $i);
      $label = ($tt->isSameDay($prev) ? '' : $tt->format('D') . ' ') . $tt->format('g A');
      $prev = $tt;
      $chartLabels[] = [$x($i), $y($chartVals[$i]), $label, $degrees($chartVals[$i])];
    }
  }

  // Precip is hour-ending: k to k+2 uses k+1 and k+2.
  $rows = [];
  $peakUV = false;
  $pointMode = true;
  if ($start !== null) {
    for ($k = $start; $k <= $start + 8 && isset($hours[$k]); $k += 2) {
      $rows[] = $k;
    }
    $lastRow = end($rows);
    $usePrecip = false;
    $knownChances = 0;
    $maxUV = 0;
    for ($k = $start + 1; $k <= $lastRow + 2 && isset($hours[$k]); $k++) {
      $chance = $chanceAt($k);
      if ($chance !== null) {
        $knownChances++;
      }
      if ($chance >= 10 || $isWet($k)) {
        $usePrecip = true;
      }
      // The UV samples of [k, k+2) are the values at k and k+1.
      $maxUV = max($maxUV, $uvAt($k - 1) ?? 0);
    }
    $available = min(2 * count($rows), array_key_last($hours) - $start);
    $complete = $knownChances === count($rows) * 2;
    $peakUV = $complete && !$usePrecip && $maxUV >= 3;
    $pointMode = !$peakUV && (!$knownChances || (!$usePrecip && $knownChances === $available));
    if (!$pointMode) {
      // Never display an incomplete block as if its peak covered the whole interval.
      $rows = array_values(array_filter($rows, fn($k) => isset($hours[$k + 2])));
    }
    if (!$knownChances && $available > 0 && !str_starts_with($headline, 'Precip chance')) {
      if (!$detail) {
        $detail = 'Precip chance unavailable';
      } elseif (mb_strlen($detail) <= 25) {
        $detail .= ' · Chance N/A';
      }
    }
  }
  $gridCols = $pointMode ? '116px 96px 96px 100px' : '134px 72px 72px 130px';

  // Current conditions and daily summary (left column).
  $battPct = Arr::get($trmnl ?? [], 'device.percent_charged');
  $battLow = is_numeric($battPct) && $battPct > 0 && $battPct < 50;
  $todayHi = $dayValue('temperature_2m_max', 0);
  $todayLo = $dayValue('temperature_2m_min', 0);
  $uvDay = $displayAt->hour >= 17 ? 1 : 0;
  $uvMaxRaw = $dayValue('uv_index_max', $uvDay);
  $uvMaxD = is_numeric($uvMaxRaw) ? (int) round($uvMaxRaw) : null;
  if ($uvMaxD !== null && $uvMaxD >= 3) {
    $uvRow = [$uvDay ? 'UV ' . $nextDayLabel : 'UV Max', $uvMaxD . ' ' . $uvCategory($uvMaxD), $uvMaxD >= 6];
  } else {
    $snow24 = $start === null ? 0 : array_sum(array_map('floatval', array_slice($hourlySnow, $start, 24)));
    $uvRow =
      $snow24 >= 1 && !($headSnow !== null && $snow24 - $headSnow < 1)
        ? ['Snow 24h', $formatAmount($snow24) . ' cm']
        : null;
  }
  $aqhiRaw = Arr::get($data, 'IDX_1.features.0.properties.aqhi');
  $aqhi = is_numeric($aqhiRaw) ? max(1, (int) round($aqhiRaw)) : null;
  $aqhiObs = Arr::get($data, 'IDX_1.features.0.properties.observation_datetime');
  if ($aqhi !== null && (!$aqhiObs || \Carbon\Carbon::parse($aqhiObs)->lt(now()->subHours(3)))) {
    $aqhi = null;
  }
  $asOf = $observationTime?->format('g:i A');
  $night = $displayAt->hour >= 12;
  $snowHint = null;
  $tomorrowHigh = $dayValue('temperature_2m_max', 1);
  if (is_numeric($tomorrowHigh)) {
    $tomorrowDate = $displayAt->copy()->addDay()->format('Y-m-d');
    $daylightHours = [];
    $tomorrowTemps = [];
    foreach ($hours as $k => $t) {
      if (!str_starts_with($t, $tomorrowDate) || !isset($hourlyTemp[$k])) {
        continue;
      }
      $tomorrowTemps[] = (float) $hourlyTemp[$k];
      if ((int) substr($t, 11, 2) >= 9 && (int) substr($t, 11, 2) <= 20) {
        $daylightHours[] = $k;
      }
    }
    if (count($tomorrowTemps) >= 20) {
      $tomorrowHigh = max($tomorrowTemps);
    }
    $tomorrowCode = (int) ($dayValue('weather_code', 1) ?? -1);
    if (count($daylightHours) >= 6) {
      $dayChance = $peakBetween($chanceAt, $daylightHours[0], end($daylightHours));
      $daySnow = array_sum(array_map($snowAt, $daylightHours));
      $wettestIndex = null;
      foreach ($daylightHours as $k) {
        if ($severity($codeAt($k)) > ($wettestIndex === null ? 0 : $severity($codeAt($wettestIndex)))) {
          $wettestIndex = $k;
        }
      }
      if (($dayChance === null || $dayChance >= 40) && $wettestIndex !== null) {
        $tomorrowCode = $codeAt($wettestIndex);
        if ($daySnow >= 1 && !($headSnow !== null && abs($daySnow - $headSnow) < 1)) {
          $snowHint = $formatAmount($daySnow) . ' cm snow';
        }
      } else {
        $counts = array_count_values(
          array_map(fn($k) => $severity($codeAt($k)) > 0 ? 3 : $codeAt($k), $daylightHours),
        );
        krsort($counts);
        arsort($counts);
        $tomorrowCode = (int) array_key_first($counts);
      }
    }
  }
  $gustNow = Arr::get($current, 'wind_gusts_10m');
  $windNow = Arr::get($current, 'wind_speed_10m');
  $windHtml = is_numeric($windNow) ? $roundInt($windNow) . ' km/h' : '&mdash;';
  if (is_numeric($windNow) && is_numeric($gustNow) && $gustNow >= 40) {
    $windHtml .= ' · gusts ' . $roundInt($gustNow);
  }
  $humNow = Arr::get($current, 'relative_humidity_2m');
  $humHtml = is_numeric($humNow) ? $roundInt($humNow) . '%' : '&mdash;';
  $aqiCat = $aqhiCategory($aqhi);
  $aqiNum = $aqhi === null ? 'N/A' : ($aqhi > 10 ? '10+' : (string) $aqhi);
  $aqiHtml = $aqiNum . ' ' . e($aqiCat);
  if (strlen($aqiCat) > 13) {
    $aqiHtml =
      $aqiNum .
      ' <span class="label" style="display:inline-block;white-space:nowrap;font-size:17px;font-weight:700;vertical-align:2px;">' .
      e($aqiCat) .
      '</span>';
  }
  $aqAlert = $alerts->contains(fn($a) => str_contains(strtolower($a['alert_name_en'] ?? ''), 'air quality'));
  // Current conditions and exposure stay together. Keep the next day's UV in the strip.
  $observed = [['Wind', $windHtml], ['Humidity', $humHtml]];
  if ($aqhi >= 4 || $aqAlert) {
    $observed[] = ['Air quality', $aqiHtml, $aqhi >= 7];
  }
  $tomorrowUV = null;
  if ($uvRow && $uvDay && $uvMaxD >= 3) {
    $tomorrowUV = 'UV ' . $uvRow[1];
  } elseif ($uvRow) {
    $observed[] = $uvMaxD >= 3 ? ['UV max today', $uvRow[1], $uvRow[2]] : $uvRow;
  }
  $tight = $staleText || ($alertText && count($observed) > 2);
  $stamp = $asOf ? 'As of ' . $asOf : '';
  $alertTitle = $alertSummary ?: $alertText;
  $alertMeta = $alertSummary ? $join($alertText, $alertSub) : '';
  $alertSide = $alertSummary ? $alertAmounts : $alertSub;

  // The low shares the headline only when both fit without wrapping.
  $dailyTitle = '';
  $dayNumbers = '';
  if ($night && $overnightLow !== null) {
    $lowText = $degrees($overnightLow) . '°';
    if (mb_strlen($headline) < 22) {
      $dailyTitle = ($headline === 'Dry tonight' ? 'Overnight low ' : 'Low ') . $lowText;
    } else {
      $dayNumbers = 'Low tonight ' . $lowText;
    }
  } elseif (!$night && is_numeric($todayHi) && is_numeric($todayLo)) {
    $dayNumbers = 'Today ' . $degrees($todayHi) . '° / ' . $degrees($todayLo) . '°';
  }
  $moreToday = $join($dayNumbers, $sunNext);
  if ($showChart && $detail && !$dayNumbers && mb_strlen($join($detail, $sunNext)) <= 40) {
    $moreToday = $join($detail, $sunNext);
    $detail = null;
  }
  $timeHeading = $pointMode ? 'Time' : 'Period';
  if ($rows && !$tAt($rows[0])->isSameDay($displayAt)) {
    $timeHeading = $tAt($rows[0])->format('D') . ' · ' . $timeHeading;
  }
  $compactForecast = ($showChart || $alertText) && $moreToday && $detail;
  $rowIconSize = $showChart ? 38 : ($alertText ? 42 : 48);

  // Match the 8 AM sample by local date, not by index. Don't repeat a time already in the table.
  $am = array_search($tomorrow->format('Y-m-d') . 'T08:00', $hours, true);
  $showTomorrowAM = !$staleText && $am !== false && $rows && $am > end($rows)
    && is_numeric($hourlyTemp[$am] ?? null) && is_numeric($hourlyFeels[$am] ?? null);
  $tomorrowLabel = strtoupper($overnight ? $nextDayLabel : $nextDayLabel . ' · ' . $tomorrow->format('D'));
  $tomorrowSun = $sr1 ? 'Sunrise ' . $sr1->format('g:i A') : null;
  $tomorrowExtra = $join($snowHint, $tomorrowUV);
  if (!is_numeric($tomorrowHigh) && $tomorrowExtra) {
    $tomorrowNote = $join($tomorrowNote, $tomorrowExtra);
  }
  $showStrip = is_numeric($tomorrowHigh) || $tomorrowNote || $showTomorrowAM || $tomorrowSun || $tomorrowExtra;
@endphp
<x-trmnl::view size="{{ $size }}">
  <x-trmnl::layout class="layout--col">
    <div style="display:flex;width:780px;height:460px;flex:none;flex-direction:column;align-items:stretch;">
      @if($alertText)
        @php $fg = $alertWarn ? 'white' : 'black'; $bg = $alertWarn ? 'black' : 'white'; @endphp
        <div style="display:flex;flex:none;align-items:center;gap:11px;background:{{ $bg }};border:2px solid black;padding:5px 10px;margin-bottom:10px;">
          <svg width="24" height="22" viewBox="0 0 24 22" style="flex:none;">
            <path d="M12 1 L23 21 H1 Z" fill="{{ $fg }}"/>
            <rect x="11" y="8" width="2" height="7" fill="{{ $bg }}"/>
            <rect x="11" y="17" width="2" height="2" fill="{{ $bg }}"/>
          </svg>
          <div style="display:flex;flex:1;min-width:0;justify-content:space-between;align-items:center;gap:14px;">
            <div style="display:flex;flex-direction:column;min-width:0;gap:1px;">
              <span class="label" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;max-height:44px;overflow:hidden;overflow-wrap:anywhere;white-space:normal;color:{{ $fg }};font-size:19px;line-height:22px;font-weight:700;">{{ $alertTitle }}</span>
              @if($alertMeta)
                <span class="label" style="display:block;line-height:18px;color:{{ $fg }};white-space:normal;font-size:{{ mb_strlen($alertMeta) > 44 ? 13 : 16 }}px;">{{ $alertMeta }}</span>
              @endif
            </div>
            @if($alertSide)
              <span class="label" style="font-size:{{ mb_strlen($alertSide) > 33 ? 16 : 18 }}px;white-space:nowrap;color:{{ $fg }};">{{ $alertSide }}</span>
            @endif
          </div>
        </div>
      @endif

      <div style="display:flex;flex-direction:row;flex:1;min-height:0;gap:26px;align-items:stretch;">
        <div style="display:flex;flex-direction:column;width:318px;flex:none;min-height:0;">
          <div style="display:flex;align-items:center;justify-content:space-between;flex:none;margin-bottom:3px;">
            <span class="label" style="letter-spacing:{{ $battLow ? 1 : 2 }}px;white-space:nowrap;">{{ $dateLabel }}</span>
            @if($battLow)
              <svg width="28" height="16" viewBox="0 0 28 16" style="display:block;flex:none;">
                <rect x="1" y="1" width="23" height="14" fill="none" stroke="black" stroke-width="2"/>
                <rect x="26" y="5" width="2" height="6"/><rect x="4" y="4" width="4" height="8"/>
              </svg>
            @endif
            @if(!$staleText && $stamp)
              <span class="label" style="white-space:nowrap;font-weight:700;">{{ $stamp }}</span>
            @endif
          </div>
          @if($staleText)
            <span class="label" style="align-self:flex-start;background:black;color:white;padding:2px 6px;">{{ $staleText }}</span>
          @endif
          <div style="flex:none;display:flex;align-items:center;justify-content:flex-start;margin:{{ $tight ? 2 : 8 }}px 0;gap:12px;">
            {!! $weatherIcon($curIcon, 112) !!}
            <div style="display:flex;flex-direction:column;align-items:flex-start;">
              <span class="value value--xxlarge" data-fit-value="true" style="white-space:nowrap;line-height:1;{{ $tight ? 'font-size:72px!important;' : '' }}">{!! $temperatureHtml($currentTemp) !!}</span>
              <span class="label" style="white-space:nowrap;">{{ $curLabel }}</span>
              <div style="display:flex;align-items:baseline;gap:6px;margin-top:2px;">
                <span class="label" style="white-space:nowrap;">Feels like</span>
                <span class="value value--small" style="font-size:{{ $tight ? 28 : 34 }}px;line-height:1;white-space:nowrap;">{!! $temperatureHtml(Arr::get($current, 'apparent_temperature')) !!}</span>
              </div>
            </div>
          </div>
          <div style="display:flex;flex:1;flex-direction:column;justify-content:space-evenly;min-height:0;">
            @foreach($observed as $stat)
              <div style="display:flex;align-items:baseline;justify-content:space-between;white-space:nowrap;">
                <span class="label">{{ $stat[0] }}</span>
                <span class="value value--small" style="white-space:nowrap;line-height:{{ $tight ? 24 : 29 }}px;font-size:{{ $tight || mb_strlen($stat[1]) > 20 ? 21 : 25 }}px;{{ ($stat[2] ?? false) ? 'font-weight:700;' : '' }}">{!! $stat[1] !!}</span>
              </div>
            @endforeach
          </div>
        </div>

        <div style="width:2px;background:black;"></div>
        <div style="display:flex;flex-direction:column;width:408px;flex:none;min-width:0;min-height:0;">
          <div style="display:flex;flex:none;justify-content:space-between;align-items:baseline;gap:6px;margin-bottom:6px;">
            <span class="value value--small" style="min-width:0;overflow:hidden;text-overflow:ellipsis;font-size:{{ mb_strlen($headline) > 30 ? 21 : (mb_strlen($headline) > 25 ? 23 : 27) }}px;white-space:nowrap;font-weight:700;line-height:1.1;">{{ $headline }}</span>
            @if($dailyTitle)
              <span class="value value--small" style="white-space:nowrap;font-size:20px;">{{ $dailyTitle }}</span>
            @endif
          </div>
          @if($detail)
            <span class="label" style="display:block;flex:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:{{ mb_strlen($detail) > 38 ? 16 : 18 }}px;margin-bottom:{{ $compactForecast ? 1 : 6 }}px;">{{ $detail }}</span>
          @endif
          @if($moreToday)
            <span class="label" style="display:block;flex:none;font-size:{{ mb_strlen($moreToday) > 40 ? 14 : 16 }}px;white-space:nowrap;line-height:20px;margin-bottom:4px;">{{ $moreToday }}</span>
          @endif
          @if($showChart)
            <div style="position:relative; height:110px; flex:none;">
              <div class="label" style="display:block;white-space:nowrap;line-height:18px;">Air temp · 24h</div>
              <svg width="408" height="54" viewBox="0 0 408 54" style="position:absolute;top:16px;left:0;display:block;">
                @if($zeroY !== null)
                  <line x1="{{ $x(0) }}" y1="{{ $zeroY }}" x2="{{ $x(23) }}" y2="{{ $zeroY }}" stroke="black" stroke-dasharray="4 5" stroke-width="2"/>
                @endif
                <polyline points="{{ $points }}" fill="none" stroke="black" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                @foreach($chartLabels as $marker)
                  <circle cx="{{ $marker[0] }}" cy="{{ $marker[1] }}" r="5" fill="black"/>
                @endforeach
              </svg>
              @if($zeroY !== null)
                <span class="label" style="position:absolute;top:{{ $zeroY + 6 }}px;left:10px;">0°</span>
              @endif
              @foreach($chartLabels as $marker)
                <div style="display:block;position:absolute;top:69px;left:{{ $marker[0] - 43 }}px;width:86px;text-align:center;white-space:nowrap;">
                  <span class="label" style="display:block;line-height:18px;-webkit-text-stroke:0.35px;">{{ $marker[2] }}</span>
                  <span class="value value--small" style="display:block;font-size:20px;line-height:22px;">{{ $marker[3] }}°</span>
                </div>
              @endforeach
            </div>
          @endif
          @if(count($rows))
            <div style="display:grid; grid-template-columns:{{ $gridCols }}; align-items:end; border-bottom:2px solid black; padding:3px 0 4px; flex:none;">
              <span class="label" style="display:block; text-align:left; grid-column:1;">{{ $timeHeading }}</span>
              <span class="label" style="display:block; text-align:center; grid-column:2; -webkit-text-stroke:0.4px;">Temp</span>
              <span class="label" style="display:block; text-align:center; grid-column:3; -webkit-text-stroke:0.4px;">Feels</span>
              <span class="label" style="display:block; text-align:center; grid-column:4; white-space:nowrap; -webkit-text-stroke:0.4px;">{{ $pointMode ? 'Sky' : ($peakUV ? 'Peak UV' : 'Precip chance') }}</span>
            </div>
            @php $prevDay = $tAt($rows[0]); @endphp
            @foreach($rows as $k)
              @php
                $rowTime = $tAt($k);
                $newDay = !$rowTime->isSameDay($prevDay);
                $prevDay = $rowTime;
                $period = $rowTime->format('g A');
                $rowIcon = $iconFor($codeAt($k), $hourlyDaylight[$k] ?? 1);
                $peakText = 'N/A';
                $peak = null;
                if (!$pointMode && isset($hours[$k + 2])) {
                  $period = $periodLabel($rowTime, $tAt($k + 2));
                  if ($peakUV) {
                    $peak = $peakBetween($uvAt, $k, $k + 1);
                    if ($peak !== null) {
                      $peakText = $roundInt($peak);
                    }
                  } else {
                    $peak = $peakBetween($chanceAt, $k + 1, $k + 2);
                    if ($peak !== null) {
                      $peakText = $peak < 10 ? '<10%' : $roundInt($peak) . '%';
                    }
                    $ix = $severity($codeAt($k + 2)) > $severity($codeAt($k + 1)) ? $k + 2 : $k + 1;
                    $rowCode = $codeAt($ix);
                    if ($peak !== null && $peak < 30 && $severity($rowCode) > 0 && !$isWet($ix)) {
                      $rowCode = 3;
                    }
                    $rowIcon = $iconFor($rowCode, $hourlyDaylight[$ix] ?? 1);
                  }
                }
                $long = mb_strlen($period) > 8;
                $peakStyle = '';
                if ($peakText === '<10%' || $peakText === 'N/A') {
                  $peakStyle = 'font-size:18px;font-weight:400;';
                } elseif (!$peakUV && $peak >= 80) {
                  $peakStyle = 'font-weight:700;-webkit-text-stroke:0.65px;';
                } elseif (!$peakUV && $peak >= 50) {
                  $peakStyle = '-webkit-text-stroke:0.45px;';
                }
              @endphp
              <div style="position:relative; display:grid; grid-template-columns:{{ $gridCols }}; flex:1; min-height:0; align-items:center; {{ $loop->last ? '' : 'border-bottom:1px solid black;' }}{{ $newDay ? 'border-top:1px solid black;' : '' }}">
                @if($newDay)
                  <span class="label" style="position:absolute; top:-8px; left:0; background:white; padding-right:6px; letter-spacing:1px; line-height:1;">{{ strtoupper($rowTime->format('D')) }}</span>
                @endif
                <span class="value value--small" style="grid-column:1; text-align:left; white-space:nowrap; font-size:{{ $long ? 20 : 24 }}px; line-height:1.05;">{{ $period }}</span>
                <span class="value value--small" style="grid-column:2; text-align:center; white-space:nowrap;">{!! $temperatureHtml($hourlyTemp[$k] ?? null) !!}</span>
                <span class="value value--small" style="grid-column:3; text-align:center; white-space:nowrap;">{!! $temperatureHtml($hourlyFeels[$k] ?? null) !!}</span>
                <div style="grid-column:4;display:grid; grid-template-columns:{{ $pointMode ? '100px' : '52px 78px' }}; align-items:center;">
                  <div style="display:flex; justify-content:center;">{!! $weatherIcon($rowIcon, $rowIconSize) !!}</div>
                  @if(!$pointMode)
                    <span class="value value--small" style="display:block;text-align:center;white-space:nowrap;{{ $peakStyle }}">{{ $peakText }}</span>
                  @endif
                </div>
              </div>
            @endforeach
          @endif
        </div>
      </div>

      @if($showStrip)
        <div style="display:flex;align-items:center;justify-content:space-between;flex:none;gap:10px;border-top:3px solid black;padding-top:6px;margin-top:6px;min-height:59px;">
          <div style="display:flex;flex:none;flex-direction:column;gap:5px;">
            <span class="label" style="letter-spacing:2px;line-height:18px;white-space:nowrap;">{{ $tomorrowLabel }}</span>
            @if($tomorrowSun)
              <span class="label" style="line-height:20px;white-space:nowrap;">{{ $tomorrowSun }}</span>
            @endif
          </div>
          @if(is_numeric($tomorrowHigh))
            <div style="display:flex;align-items:center;gap:8px;flex:none;">
              {!! $weatherIcon($iconFor($tomorrowCode, 1), 50) !!}
              <div style="display:flex;flex-direction:column;">
                <span class="value value--small" style="font-size:25px;white-space:nowrap;">High {!! $temperatureHtml($tomorrowHigh) !!}</span>
                @if($tomorrowExtra)
                  <span class="label" style="white-space:nowrap;line-height:18px;">{{ $tomorrowExtra }}</span>
                @endif
              </div>
            </div>
          @endif
          @if($tomorrowNote)
            <div style="display:flex;flex-direction:column;gap:2px;min-width:0;">
              <span class="value value--small" style="font-size:{{ mb_strlen($tomorrowNote) > 36 ? 15 : (mb_strlen($tomorrowNote) > 29 ? 17 : 21) }}px;line-height:26px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $tomorrowNote }}</span>
              @if($showTomorrowAM)
                <span class="label" style="white-space:nowrap;">8 AM &nbsp; {!! $temperatureHtml($hourlyTemp[$am]) !!} &nbsp; · &nbsp; Feels like {!! $temperatureHtml($hourlyFeels[$am]) !!}</span>
              @endif
            </div>
          @elseif($showTomorrowAM)
            <div style="display:flex;align-items:baseline;gap:10px;white-space:nowrap;">
              <span class="label">8 AM</span>
              <span class="value value--small" style="font-size:24px;">{!! $temperatureHtml($hourlyTemp[$am]) !!}</span>
              <span class="label" style="margin-left:18px;">Feels like</span>
              <span class="value value--small" style="font-size:24px;font-weight:700;">{!! $temperatureHtml($hourlyFeels[$am]) !!}</span>
            </div>
          @endif
        </div>
      @endif
    </div>
  </x-trmnl::layout>
</x-trmnl::view>
