<?php

namespace WebtopUs\Admin\Widgets;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Support\IconNames;

/**
 * One element of the dashboard, such as a metric card.
 *
 * The dashboard sends each widget's definition() with the page, and the frontend
 * then asks for each widget's data() separately, so a slow widget never holds up the others.
 *
 * @phpstan-consistent-constructor
 */
abstract class Widget
{
    /** Widths a widget can take, as a share of the dashboard's row. Phones always show one widget per row. */
    public const WIDTHS = ['1/4', '1/3', '1/2', '2/3', '3/4', 'full'];

    /** The shortest refresh interval, so a dashboard left open cannot flood the server. */
    public const MINIMUM_REFRESH_SECONDS = 10;

    public readonly string $key;

    protected string $width = 'full';

    protected ?string $helpText = null;

    protected ?string $iconName = null;

    protected ?int $cacheSeconds = null;

    protected ?int $refreshSeconds = null;

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $visibilityCallback = null;

    /** A global permission that decides who sees the widget while roles are on, from permission(). */
    protected ?string $permissionName = null;

    /** The admin user the widget is shown to, set by Dashboard::widgetsFor() before meta() and data() run. */
    protected ?Authenticatable $viewer = null;

    /**
     * @throws InvalidArgumentException When the key is empty or not a slug.
     */
    public function __construct(public readonly string $label, ?string $key = null)
    {
        $this->key = $key ?? Str::slug($label);

        if (preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $this->key) !== 1) {
            throw new InvalidArgumentException("The widget key [{$this->key}] must be lowercase letters and digits, joined by hyphens or underscores.");
        }
    }

    /**
     * Create a new widget. The key, which names it in URLs, defaults to the slugged label.
     */
    public static function make(string $label, ?string $key = null): static
    {
        return new static($label, $key);
    }

    /**
     * Get the name of the frontend component that renders this widget.
     */
    abstract public function component(): string;

    /**
     * Get the data the frontend component shows.
     *
     * @param  array<string, mixed>  $parameters  The viewer's choices, such as a range, validated by dataRules().
     * @return array<string, mixed>
     */
    abstract public function data(array $parameters): array;

    /**
     * Get extra settings the frontend component needs, which do not change with the data.
     *
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [];
    }

    /**
     * Whether the widget loads data. Widgets drawn only from meta(), such as text, return false,
     * so the dashboard makes no request for them.
     */
    public function hasData(): bool
    {
        return true;
    }

    /**
     * Get the validation rules for the query parameters data() receives.
     *
     * Only parameters listed here reach data(), and they form part of the cache key.
     *
     * @return array<string, array<int, mixed>>
     */
    public function dataRules(): array
    {
        return [];
    }

    /**
     * Set the share of a row the widget takes: 1/4, 1/3, 1/2, 2/3, 3/4 or full.
     *
     * @throws InvalidArgumentException For any other width.
     */
    public function width(string $width): static
    {
        if (! in_array($width, self::WIDTHS, true)) {
            throw new InvalidArgumentException("The widget width [{$width}] must be one of: ".implode(', ', self::WIDTHS).'.');
        }

        $this->width = $width;

        return $this;
    }

    public function help(string $helpText): static
    {
        $this->helpText = $helpText;

        return $this;
    }

    /**
     * Set the icon, by any Lucide icon name, such as `chart-bar`.
     *
     * @throws InvalidArgumentException For a name that is not a Lucide icon.
     */
    public function icon(string $iconName): static
    {
        $this->iconName = IconNames::checked($iconName);

        return $this;
    }

    /**
     * Show the widget only to the admin users the callback accepts.
     *
     * @param  Closure(Authenticatable): bool  $visibilityCallback
     */
    public function canSee(Closure $visibilityCallback): static
    {
        $this->visibilityCallback = $visibilityCallback;

        return $this;
    }

    /**
     * Show the widget to admins whose roles grant this global permission, such as one declared with
     * Admin::permission(), in place of view permission on the resource it reads.
     *
     * The data still comes through the resource's query(), so its scoping applies. While roles are
     * off, the permission is ignored and the resource's viewAny ability decides, as without it.
     *
     * @throws InvalidArgumentException When the permission is not built in or declared.
     */
    public function permission(string $permission): static
    {
        if (! Roles::isGlobalPermission($permission)) {
            throw new InvalidArgumentException("The permission [{$permission}] is not declared. Declare it with Admin::permission() first.");
        }

        $this->permissionName = $permission;

        return $this;
    }

    /**
     * Keep the data for this many seconds, per admin user and per choice such as the range.
     *
     * @throws InvalidArgumentException For less than one second.
     */
    public function cacheFor(int $seconds): static
    {
        if ($seconds < 1) {
            throw new InvalidArgumentException('A widget must be cached for at least one second.');
        }

        $this->cacheSeconds = $seconds;

        return $this;
    }

    /**
     * Load the data again every this many seconds while the dashboard is open.
     *
     * @throws InvalidArgumentException For less than MINIMUM_REFRESH_SECONDS.
     */
    public function refreshEvery(int $seconds): static
    {
        if ($seconds < self::MINIMUM_REFRESH_SECONDS) {
            throw new InvalidArgumentException('A widget can refresh at most every '.self::MINIMUM_REFRESH_SECONDS.' seconds.');
        }

        $this->refreshSeconds = $seconds;

        return $this;
    }

    /**
     * Check a colour against Select::BADGE_COLORS, the palette every widget colour comes from.
     *
     * @throws InvalidArgumentException For any other colour.
     */
    protected static function checkedColor(string $color): string
    {
        if (! in_array($color, Select::BADGE_COLORS, true)) {
            throw new InvalidArgumentException("The colour [{$color}] must be one of: ".implode(', ', Select::BADGE_COLORS).'.');
        }

        return $color;
    }

    /**
     * Check a link: a path starting with /, or an http or https URL, so a javascript: link never reaches the page.
     *
     * @throws InvalidArgumentException For anything else, including protocol-relative //host links.
     */
    protected static function checkedUrl(string $url): string
    {
        if (preg_match('#^(https?://|/(?!/))#i', $url) !== 1) {
            throw new InvalidArgumentException("The link [{$url}] must be a path starting with /, or an http or https URL.");
        }

        return $url;
    }

    /**
     * Record the admin user the widget is shown to, for widgets whose content depends on them.
     */
    public function viewedBy(Authenticatable $viewer): static
    {
        $this->viewer = $viewer;

        return $this;
    }

    /**
     * Whether the user may see this widget and its data.
     *
     * Widgets reading a resource override this to also call canReadResourceAs().
     */
    public function isVisibleTo(Authenticatable $user): bool
    {
        if ($this->permissionName !== null && ! Roles::permits($user, $this->permissionName)) {
            return false;
        }

        return $this->visibilityCallback === null || ($this->visibilityCallback)($user) === true;
    }

    /**
     * Whether the user may read the resource: through permission() while roles are on, which
     * isVisibleTo() checks, else through the resource's viewAny ability.
     *
     * @param  class-string<AdminResource>  $resourceClass
     */
    protected function canReadResourceAs(string $resourceClass, Authenticatable $user): bool
    {
        if ($this->permissionName !== null && Roles::isEnabled()) {
            return true;
        }

        return app($resourceClass)->permits('viewAny', null, $user);
    }

    /**
     * Get the data, from the cache when the widget is cached.
     *
     * @param  array<string, mixed>  $parameters  The validated query parameters from dataRules().
     * @return array<string, mixed>
     */
    public function cachedData(array $parameters, Authenticatable $user): array
    {
        if ($this->cacheSeconds === null) {
            return $this->data($parameters);
        }

        ksort($parameters);

        $cacheKey = implode('.', [
            'admin.widgets',
            $this->key,
            $user->getAuthIdentifier(),
            md5((string) json_encode($parameters)),
        ]);

        return Cache::remember($cacheKey, $this->cacheSeconds, fn (): array => $this->data($parameters));
    }

    /**
     * Get the definition the frontend renders the widget from.
     *
     * @return array{key: string, label: string, component: string, width: string, help: ?string, icon: ?string, refresh_seconds: ?int, has_data: bool, meta: array<string, mixed>}
     */
    public function definition(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'component' => $this->component(),
            'width' => $this->width,
            'help' => $this->helpText,
            'icon' => $this->iconName,
            'refresh_seconds' => $this->hasData() ? $this->refreshSeconds : null,
            'has_data' => $this->hasData(),
            'meta' => $this->meta(),
        ];
    }
}
