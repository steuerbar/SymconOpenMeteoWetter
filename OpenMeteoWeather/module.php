<?php

declare(strict_types=1);

class OpenMeteoWetterKachel extends IPSModule
{
    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyFloat('Latitude', 53.277255);
        $this->RegisterPropertyFloat('Longitude', 7.960581);
        $this->RegisterPropertyString('Timezone', 'Europe/Berlin');
        $this->RegisterPropertyInteger('UpdateInterval', 900);
        $this->RegisterPropertyInteger('ForecastHours', 6);
        $this->RegisterAttributeInteger('LastSuccess', 0);

        $this->RegisterVariableFloat('Temperature', 'Außentemperatur', '~Temperature', 10);
        $this->RegisterVariableFloat('ApparentTemperature', 'Gefühlte Temperatur', '~Temperature', 20);
        $this->RegisterVariableInteger('Humidity', 'Relative Luftfeuchte', '~Humidity', 30);
        $this->RegisterVariableFloat('WindSpeed', 'Windgeschwindigkeit', '', 40);
        $this->RegisterVariableFloat('WindDirection', 'Windrichtung', '', 50);
        $this->RegisterVariableInteger('WeatherCode', 'Wettercode', '', 60);
        $this->RegisterVariableString('Condition', 'Wetterlage', '', 70);
        $this->RegisterVariableBoolean('IsDay', 'Tag', '~Switch', 80);
        $this->RegisterVariableInteger('CloudCover', 'Bewölkungsgrad', '~Intensity.100', 90);
        $this->RegisterVariableFloat('Precipitation', 'Niederschlag', '', 100);
        $this->RegisterVariableFloat('Rain', 'Regen', '', 110);
        $this->RegisterVariableFloat('ShortwaveRadiation', 'Globalstrahlung horizontal', '', 120);
        $this->RegisterVariableFloat('DirectRadiation', 'Direktstrahlung', '', 130);
        $this->RegisterVariableFloat('DiffuseRadiation', 'Diffusstrahlung', '', 140);
        $this->RegisterVariableInteger('SourceTime', 'Quellenzeit', '~UnixTimestamp', 150);
        $this->RegisterVariableBoolean('DataValid', 'Wetterdaten gültig', '~Switch', 160);
        $this->RegisterVariableInteger('LastUpdate', 'Letzte Aktualisierung', '~UnixTimestamp', 170);
        $this->RegisterVariableString('LastError', 'Fehlermeldung', '', 180);
        $this->RegisterVariableString('ForecastJSON', 'Stündliche Prognose JSON', '', 190);

        $this->RegisterTimer('DataUpdate', 0, 'OMW_UpdateData($_IPS["TARGET"]);');
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('DataUpdate', max(300, $this->ReadPropertyInteger('UpdateInterval')) * 1000);
        $this->SetStatus(102);

        if ($this->GetValue('ForecastJSON') === '') {
            $this->UpdateData();
        } else {
            $this->UpdateTile();
        }
    }

    public function GetVisualizationTile()
    {
        return str_replace('__INITIAL_STATE__', $this->StateJSON(), file_get_contents(__DIR__ . '/module.html'));
    }

    public function UpdateData()
    {
        $lastError = '';
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $weather = $this->FetchWeather();
                $current = $weather['current'];
                $this->SetValue('Temperature', (float) $current['temperature']);
                $this->SetValue('ApparentTemperature', (float) $current['apparentTemperature']);
                $this->SetValue('Humidity', (int) $current['humidity']);
                $this->SetValue('WindSpeed', (float) $current['windSpeed']);
                $this->SetValue('WindDirection', (float) $current['windDirection']);
                $this->SetValue('WeatherCode', (int) $current['weatherCode']);
                $this->SetValue('Condition', (string) $current['condition']);
                $this->SetValue('IsDay', (bool) $current['isDay']);
                $this->SetValue('CloudCover', (int) $current['cloudCover']);
                $this->SetValue('Precipitation', (float) $current['precipitation']);
                $this->SetValue('Rain', (float) $current['rain']);
                $this->SetValue('ShortwaveRadiation', (float) $current['shortwaveRadiation']);
                $this->SetValue('DirectRadiation', (float) $current['directRadiation']);
                $this->SetValue('DiffuseRadiation', (float) $current['diffuseRadiation']);
                $this->SetValue('SourceTime', (int) $current['timestamp']);
                $this->SetValue('ForecastJSON', (string) json_encode(
                    $weather['forecast'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ));
                $this->SetValue('LastUpdate', time());
                $this->SetValue('LastError', '');
                $this->SetValue('DataValid', true);
                $this->WriteAttributeInteger('LastSuccess', time());
                $this->SetStatus(102);
                $this->UpdateTile();
                return;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
                $this->SendDebug('Open-Meteo Versuch ' . $attempt, $lastError, 0);
                if ($attempt < 3) {
                    IPS_Sleep($attempt * 1000);
                }
            }
        }

        $this->SetValue('LastError', $lastError);
        $valid = $this->ReadAttributeInteger('LastSuccess') > 0
            && time() - $this->ReadAttributeInteger('LastSuccess') <= 3600;
        $this->SetValue('DataValid', $valid);
        $this->SetStatus($valid ? 102 : 201);
        $this->UpdateTile();
    }

    public function UpdateTile()
    {
        $valid = (bool) $this->GetValue('DataValid')
            && time() - $this->ReadAttributeInteger('LastSuccess') <= 3600;
        $this->SetValue('DataValid', $valid);
        $this->SetStatus($valid ? 102 : 201);
        $this->UpdateVisualizationValue($this->StateJSON());
    }

    private function FetchWeather(): array
    {
        $timezone = $this->ValidTimezone();
        $currentFields = implode(',', [
            'temperature_2m', 'relative_humidity_2m', 'apparent_temperature',
            'weather_code', 'wind_speed_10m', 'wind_direction_10m', 'is_day',
            'cloud_cover', 'precipitation', 'rain', 'shortwave_radiation',
            'direct_radiation', 'diffuse_radiation'
        ]);
        $hourlyFields = implode(',', [
            'temperature_2m', 'apparent_temperature', 'relative_humidity_2m',
            'weather_code', 'is_day', 'cloud_cover', 'precipitation_probability',
            'precipitation', 'rain', 'wind_speed_10m', 'wind_direction_10m',
            'shortwave_radiation', 'direct_radiation', 'diffuse_radiation'
        ]);
        $url = 'https://api.open-meteo.com/v1/forecast'
            . '?latitude=' . rawurlencode((string) $this->ReadPropertyFloat('Latitude'))
            . '&longitude=' . rawurlencode((string) $this->ReadPropertyFloat('Longitude'))
            . '&current=' . rawurlencode($currentFields)
            . '&hourly=' . rawurlencode($hourlyFields)
            . '&forecast_days=2'
            . '&timezone=' . rawurlencode($timezone);

        $json = json_decode($this->HttpGet($url), true, 512, JSON_THROW_ON_ERROR);
        $current = $json['current'] ?? null;
        $hourly = $json['hourly'] ?? null;
        if (!is_array($current) || !is_array($hourly) || !is_array($hourly['time'] ?? null)) {
            throw new RuntimeException('Open-Meteo liefert keine vollständigen Wetterdaten');
        }

        $currentCode = (int) ($current['weather_code'] ?? -1);
        $currentTime = strtotime((string) ($current['time'] ?? ''));
        if (!$currentTime) {
            throw new RuntimeException('Open-Meteo liefert keine gültige Quellenzeit');
        }
        $resultCurrent = [
            'timestamp'           => $currentTime,
            'temperature'         => (float) ($current['temperature_2m'] ?? 0),
            'apparentTemperature' => (float) ($current['apparent_temperature'] ?? 0),
            'humidity'            => (int) round((float) ($current['relative_humidity_2m'] ?? 0)),
            'weatherCode'         => $currentCode,
            'condition'           => $this->WeatherLabel($currentCode),
            'isDay'               => ((int) ($current['is_day'] ?? 0)) === 1,
            'cloudCover'          => (int) round((float) ($current['cloud_cover'] ?? 0)),
            'precipitation'       => (float) ($current['precipitation'] ?? 0),
            'rain'                => (float) ($current['rain'] ?? 0),
            'windSpeed'           => (float) ($current['wind_speed_10m'] ?? 0),
            'windDirection'       => (float) ($current['wind_direction_10m'] ?? 0),
            'shortwaveRadiation'  => max(0.0, (float) ($current['shortwave_radiation'] ?? 0)),
            'directRadiation'     => max(0.0, (float) ($current['direct_radiation'] ?? 0)),
            'diffuseRadiation'    => max(0.0, (float) ($current['diffuse_radiation'] ?? 0))
        ];
        if ($resultCurrent['temperature'] < -50 || $resultCurrent['temperature'] > 65) {
            throw new RuntimeException('Open-Meteo liefert eine unplausible Temperatur');
        }

        $zone = new DateTimeZone($timezone);
        $now = new DateTimeImmutable('now', $zone);
        $nowHour = $now->setTime((int) $now->format('H'), 0)->getTimestamp();
        $forecast = [];
        foreach ($hourly['time'] as $index => $timeText) {
            $date = new DateTimeImmutable((string) $timeText, $zone);
            if ($date->getTimestamp() < $nowHour) {
                continue;
            }
            $code = (int) ($hourly['weather_code'][$index] ?? -1);
            $forecast[] = [
                'timestamp'              => $date->getTimestamp(),
                'time'                   => $date->format(DateTimeInterface::ATOM),
                'temperature'            => (float) ($hourly['temperature_2m'][$index] ?? 0),
                'apparentTemperature'    => (float) ($hourly['apparent_temperature'][$index] ?? 0),
                'humidity'               => (int) round((float) ($hourly['relative_humidity_2m'][$index] ?? 0)),
                'weatherCode'            => $code,
                'condition'              => $this->WeatherLabel($code),
                'isDay'                  => ((int) ($hourly['is_day'][$index] ?? 0)) === 1,
                'cloudCover'             => (int) round((float) ($hourly['cloud_cover'][$index] ?? 0)),
                'precipitationProbability' => (int) round((float) ($hourly['precipitation_probability'][$index] ?? 0)),
                'precipitation'          => (float) ($hourly['precipitation'][$index] ?? 0),
                'rain'                   => (float) ($hourly['rain'][$index] ?? 0),
                'windSpeed'              => (float) ($hourly['wind_speed_10m'][$index] ?? 0),
                'windDirection'          => (float) ($hourly['wind_direction_10m'][$index] ?? 0),
                'shortwaveRadiation'     => max(0.0, (float) ($hourly['shortwave_radiation'][$index] ?? 0)),
                'directRadiation'        => max(0.0, (float) ($hourly['direct_radiation'][$index] ?? 0)),
                'diffuseRadiation'       => max(0.0, (float) ($hourly['diffuse_radiation'][$index] ?? 0))
            ];
        }
        if (count($forecast) < 12) {
            throw new RuntimeException('Open-Meteo liefert zu wenige Prognosestunden');
        }
        return ['current' => $resultCurrent, 'forecast' => $forecast];
    }

    private function HttpGet(string $url): string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('HTTP-Verbindung konnte nicht initialisiert werden');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => 'Symcon-OpenMeteo-Wetter/1.1',
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: de']
        ]);
        $data = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($data === false || trim((string) $data) === '' || $status < 200 || $status >= 300) {
            throw new RuntimeException('Open-Meteo HTTP ' . $status . ($error !== '' ? ': ' . $error : ''));
        }
        return (string) $data;
    }

    private function StateJSON(): string
    {
        $forecast = json_decode((string) $this->GetValue('ForecastJSON'), true);
        if (!is_array($forecast)) {
            $forecast = [];
        }
        $hours = max(3, min(12, $this->ReadPropertyInteger('ForecastHours')));
        return (string) json_encode([
            'valid'       => (bool) $this->GetValue('DataValid'),
            'error'       => (string) $this->GetValue('LastError'),
            'sourceTime'  => (int) $this->GetValue('SourceTime'),
            'temperature' => (float) $this->GetValue('Temperature'),
            'feels'       => (float) $this->GetValue('ApparentTemperature'),
            'humidity'    => (int) $this->GetValue('Humidity'),
            'wind'        => (float) $this->GetValue('WindSpeed'),
            'condition'   => (string) $this->GetValue('Condition'),
            'weatherCode' => (int) $this->GetValue('WeatherCode'),
            'isDay'       => (bool) $this->GetValue('IsDay'),
            'forecast'    => array_slice($forecast, 0, $hours)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private function ValidTimezone(): string
    {
        $timezone = trim($this->ReadPropertyString('Timezone'));
        try {
            new DateTimeZone($timezone);
            return $timezone;
        } catch (Throwable $e) {
            return 'Europe/Berlin';
        }
    }

    private function WeatherLabel(int $code): string
    {
        $labels = [
            0 => 'Klar', 1 => 'Überwiegend klar', 2 => 'Teilweise bewölkt', 3 => 'Bedeckt',
            45 => 'Nebel', 48 => 'Reifnebel', 51 => 'Leichter Nieselregen', 53 => 'Nieselregen',
            55 => 'Starker Nieselregen', 56 => 'Gefrierender Nieselregen', 57 => 'Starker gefrierender Nieselregen',
            61 => 'Leichter Regen', 63 => 'Regen', 65 => 'Starker Regen',
            66 => 'Gefrierender Regen', 67 => 'Starker gefrierender Regen',
            71 => 'Leichter Schneefall', 73 => 'Schneefall', 75 => 'Starker Schneefall',
            77 => 'Schneegriesel', 80 => 'Leichte Regenschauer', 81 => 'Regenschauer',
            82 => 'Starke Regenschauer', 85 => 'Leichte Schneeschauer', 86 => 'Starke Schneeschauer',
            95 => 'Gewitter', 96 => 'Gewitter mit Hagel', 99 => 'Starkes Gewitter mit Hagel'
        ];
        return $labels[$code] ?? ('WMO-Code ' . $code);
    }
}
