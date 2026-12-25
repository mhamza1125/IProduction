<?php

namespace App\Support\Modules;

/**
 * One sidebar link. Items are grouped by $group and sorted by $order.
 */
final readonly class NavItem
{
    public function __construct(
        public string $label,
        public string $route,
        public string $icon = 'squares',
        public ?string $permission = null,
        public string $group = 'General',
        public int $order = 100,
        /** Route name pattern(s) used to highlight the link, e.g. "core.users.*"; several separated by commas. Defaults to $route. */
        public ?string $activePattern = null,
        /** Module the link belongs to when not the declaring module (e.g. Catalog's BOMs belong to production). */
        public ?string $module = null,
    ) {}

    public function isActive(): bool
    {
        return request()->routeIs(...explode(',', $this->activePattern ?? $this->route));
    }
}
