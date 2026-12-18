<?php

namespace WebtopUs\Admin\Widgets;

use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\IconNames;

/**
 * Buttons for common tasks, such as Create post or Open reports.
 *
 * Resource buttons show only to users the resource allows, so the widget never offers what a click would refuse.
 * The widget is hidden when the user may use none of its buttons.
 */
class Actions extends Widget
{
    protected string $width = '1/2';

    /** @var array<int, array{type: 'create'|'list'|'url', target: string, label: ?string, icon: ?string}> */
    private array $items = [];

    /**
     * A button that opens the resource's create form, shown with its create ability.
     *
     * @param  class-string<AdminResource>  $resource
     *
     * @throws InvalidArgumentException When the class is not an admin resource.
     */
    public function create(string $resource, ?string $label = null): static
    {
        return $this->addResourceItem('create', $resource, $label);
    }

    /**
     * A button that opens the resource's list, shown with its viewAny ability.
     *
     * @param  class-string<AdminResource>  $resource
     *
     * @throws InvalidArgumentException When the class is not an admin resource.
     */
    public function list(string $resource, ?string $label = null): static
    {
        return $this->addResourceItem('list', $resource, $label);
    }

    /**
     * A button that opens a path starting with /, or an http or https URL.
     *
     * @throws InvalidArgumentException For any other link, or an icon that is not a Lucide icon name.
     */
    public function link(string $label, string $url, ?string $icon = null): static
    {
        $this->items[] = ['type' => 'url', 'target' => self::checkedUrl($url), 'label' => $label, 'icon' => $icon === null ? null : IconNames::checked($icon)];

        return $this;
    }

    public function component(): string
    {
        return 'actions';
    }

    public function hasData(): bool
    {
        return false;
    }

    public function data(array $parameters): array
    {
        return [];
    }

    public function isVisibleTo(Authenticatable $user): bool
    {
        return parent::isVisibleTo($user) && $this->itemsFor($user) !== [];
    }

    public function meta(): array
    {
        return ['items' => $this->viewer === null ? [] : $this->itemsFor($this->viewer)];
    }

    /**
     * The buttons the user may use, ready for the frontend.
     *
     * @return array<int, array{label: string, icon: string, to: array{type: 'create'|'list', resource: string}|array{type: 'url', url: string}}>
     */
    private function itemsFor(Authenticatable $user): array
    {
        $admin = app(Admin::class);
        $items = [];

        foreach ($this->items as $item) {
            if ($item['type'] === 'url') {
                $items[] = ['label' => (string) $item['label'], 'icon' => $item['icon'] ?? 'arrow-right', 'to' => ['type' => 'url', 'url' => $item['target']]];

                continue;
            }

            /** @var class-string<AdminResource> $resourceClass */
            $resourceClass = $item['target'];
            $resource = $admin->findResource($resourceClass::uriKey());

            if (! $resource instanceof $resourceClass || ! $resource->permits('viewAny', null, $user)) {
                continue;
            }

            if ($item['type'] === 'create' && ! $this->mayCreate($resource, $user)) {
                continue;
            }

            $items[] = [
                'label' => $item['label'] ?? ($item['type'] === 'create'
                    ? (string) __('admin::ui.create_named', ['name' => mb_strtolower($resource->singularLabel())])
                    : $resource->label()),
                'icon' => $item['icon'] ?? ($item['type'] === 'create' ? 'plus' : $resource->icon()),
                'to' => ['type' => $item['type'], 'resource' => $resourceClass::uriKey()],
            ];
        }

        return $items;
    }

    /**
     * Create needs the resource to allow it, which also checks deniedActions(), for this user.
     */
    private function mayCreate(AdminResource $resource, Authenticatable $user): bool
    {
        return ! in_array(RecordAction::Create, $resource->deniedActions(), true)
            && $resource->permits(RecordAction::Create->value, null, $user);
    }

    /**
     * @param  'create'|'list'  $type
     * @param  class-string<AdminResource>  $resource
     *
     * @throws InvalidArgumentException When the class is not an admin resource.
     */
    private function addResourceItem(string $type, string $resource, ?string $label): static
    {
        if (! is_subclass_of($resource, AdminResource::class)) {
            throw new InvalidArgumentException("[{$resource}] is not an admin resource.");
        }

        $this->items[] = ['type' => $type, 'target' => $resource, 'label' => $label, 'icon' => null];

        return $this;
    }
}
