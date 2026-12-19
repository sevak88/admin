<?php

namespace WebtopUs\Admin\Maps;

use InvalidArgumentException;
use WebtopUs\Admin\Maps\Geocoders\GoogleGeocoder;
use WebtopUs\Admin\Maps\Geocoders\NominatimGeocoder;
use WebtopUs\Admin\Maps\Geocoders\PhotonGeocoder;

/**
 * A provider from `admin.maps.providers`: the map the browser draws and the geocoder the server asks.
 */
final readonly class MapProvider
{
    /** The geocoders a provider can name without a class. */
    public const array GEOCODERS = [
        'photon' => PhotonGeocoder::class,
        'nominatim' => NominatimGeocoder::class,
        'google' => GoogleGeocoder::class,
    ];

    /** The options of a provider the browser may see. Everything else, such as Google's server key, stays on the server. */
    private const array BROWSER_OPTIONS = ['tiles', 'attribution', 'max_zoom', 'map_id'];

    /**
     * @param  array<string, mixed>  $config
     */
    private function __construct(public string $name, private array $config) {}

    /**
     * The provider with this name, or the one in `admin.maps.provider`.
     *
     * @throws InvalidArgumentException When no provider has that name.
     */
    public static function named(?string $name = null): self
    {
        $name ??= (string) config('admin.maps.provider', 'osm');
        $config = config("admin.maps.providers.{$name}");

        if (! is_array($config)) {
            $known = implode(', ', self::names());

            throw new InvalidArgumentException("No map provider is named [{$name}] in admin.maps.providers. Known: {$known}.");
        }

        /** @var array<string, mixed> $config */
        return new self($name, $config);
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $providers = config('admin.maps.providers');

        return is_array($providers) ? array_map(strval(...), array_keys($providers)) : [];
    }

    /**
     * The browser's map driver: leaflet, google, or a name a plugin registers with window.Admin.map().
     */
    public function mapDriver(): string
    {
        return is_string($this->config['map'] ?? null) ? $this->config['map'] : 'leaflet';
    }

    /**
     * What a field sends in meta.map. Google's browser key is sent as `key`, its server key never.
     *
     * @return array<string, mixed>
     */
    public function browserOptions(): array
    {
        $options = ['driver' => $this->mapDriver()];

        foreach (self::BROWSER_OPTIONS as $option) {
            if (isset($this->config[$option])) {
                $options[$option] = $this->config[$option];
            }
        }

        if (isset($this->config['browser_key'])) {
            $options['key'] = $this->config['browser_key'];
        }

        return $options;
    }

    /**
     * The geocoder class this provider names, or null when it names none.
     *
     * @return class-string|null
     */
    public function geocoderClass(): ?string
    {
        $geocoder = $this->config['geocoder'] ?? null;

        if (! is_string($geocoder) || $geocoder === '') {
            return null;
        }

        return self::GEOCODERS[$geocoder] ?? (class_exists($geocoder) ? $geocoder : null);
    }

    /**
     * @throws InvalidArgumentException When the provider names no geocoder, or a class that is not one.
     */
    public function geocoder(): Geocoder
    {
        $class = $this->geocoderClass();

        if ($class === null || ! is_subclass_of($class, Geocoder::class)) {
            throw new InvalidArgumentException("The [{$this->name}] map provider needs a geocoder: photon, nominatim, google, or a class implementing ".Geocoder::class.'.');
        }

        /** @var Geocoder */
        return app()->make($class, ['config' => $this->config]);
    }
}
