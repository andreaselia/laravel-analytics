<?php

namespace AndreasElia\Analytics\Models;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;

class PageView extends Model
{
    /** @var array */
    protected $fillable = [
        'session',
        'uri',
        'source',
        'country',
        'browser',
        'device',
        'host',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
    ];

    protected static Closure $timezoneResolver;

    public static function resolveTimezoneUsing(Closure $callback): void
    {
        static::$timezoneResolver = $callback;
    }

    public function setSourceAttribute($value): void
    {
        $this->attributes['source'] = $value
            ? preg_replace('/https?:\/\/(www\.)?([a-z\-\.]+)\/?.*/i', '$2', $value)
            : $value;
    }

    public function setCountryAttribute($value): void
    {
        $this->attributes['country'] = $this->countryFromLocale($value);
    }

    /**
     * Name the region of a locale such as "en-GB", or null when it has none.
     * An empty locale would make ICU fall back to the server's default locale,
     * and an unknown region comes back as its own code, so both become null.
     */
    protected function countryFromLocale(mixed $locale): ?string
    {
        if (! is_string($locale) || trim($locale) === '') {
            return null;
        }

        $region = \Locale::getDisplayRegion($locale, 'en');

        if ($region === '' || strtoupper($region) === strtoupper((string) \Locale::getRegion($locale))) {
            return null;
        }

        return $region;
    }

    public function getTypeAttribute($value): string
    {
        return ucfirst($value);
    }

    public function scopeFilter($query, $period = 'today')
    {
        $today = CarbonImmutable::today($this->getTimezone())
            ->setTimezone(config('app.timezone'));

        if (! in_array($period, ['today', 'yesterday'])) {
            [$interval, $unit] = explode('_', $period);

            return $query->where('created_at', '>=', $today->sub($unit, $interval));
        }

        if ($period === 'yesterday') {
            return $query->whereBetween('created_at', [$today->subDay(), $today]);
        }

        return $query->where('created_at', '>=', $today);
    }

    public function scopeUri($query, $uri = null)
    {
        $query->when($uri, function ($query, string $uri) {
            $query->where('uri', $uri);
        });
    }

    public function getTimezone(): string
    {
        $timezone = null;

        if (isset(static::$timezoneResolver) && is_callable(static::$timezoneResolver)) {
            $timezone = call_user_func(static::$timezoneResolver);
        }

        return empty($timezone)
            ? config('app.timezone')
            : $timezone;
    }
}
