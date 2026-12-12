<?php

namespace App\Support\Modules;

use App\Modules\Core\Services\Settings;
use App\Support\Documents\DocumentException;
use App\Support\Licensing\Licensing;
use Throwable;

/**
 * Which modules this installation runs. Required modules are always on; the
 * optional ones come from the `modules.enabled` setting (NULL = all, so an
 * existing install keeps everything). Disabling a module hides its menu,
 * routes (404), reports and permissions; its data and tables stay, so
 * enabling it again needs no migration.
 */
class Modules
{
    /** @var array<string, bool>|null */
    private ?array $cache = null;

    /** The setting value the cache was built from. */
    private mixed $cacheSource = false;

    /** @var array<string, string>|null permission name => module key */
    private ?array $permissionModules = null;

    public function __construct(private readonly ModuleRegistry $registry) {}

    public function enabled(string $key): bool
    {
        return $this->states()[$key] ?? true;
    }

    /** @return list<string> keys of every enabled module */
    public function enabledKeys(): array
    {
        return array_keys(array_filter($this->states()));
    }

    /** @return array<string, ModuleServiceProvider> key => module, for modules that can be switched off */
    public function optional(): array
    {
        $out = [];
        foreach ($this->registry->all() as $module) {
            if (! $module->required()) {
                $out[$module->key()] = $module;
            }
        }

        return $out;
    }

    /** @return list<string> enabled optional modules */
    public function enabledOptional(): array
    {
        return array_values(array_filter(array_keys($this->optional()), fn ($k) => $this->enabled($k)));
    }

    /** The edition key whose module list matches the enabled set, or null (custom). */
    public function edition(): ?string
    {
        $enabled = $this->enabledOptional();
        sort($enabled);

        foreach ((array) config('editions') as $key => $edition) {
            $modules = $edition['modules'];
            sort($modules);
            if ($modules === $enabled) {
                return (string) $key;
            }
        }

        return null;
    }

    public function editionLabel(): string
    {
        $key = $this->edition();

        return $key === null ? __('Custom') : (string) config("editions.$key.label");
    }

    /**
     * Saves the enabled optional modules. Dependencies must be enabled too.
     *
     * @param  list<string>  $keys
     */
    public function setEnabled(array $keys): void
    {
        if ($this->licensed()) {
            throw new DocumentException(__('The licence decides which modules are enabled.'));
        }
        $optional = $this->optional();
        $keys = array_values(array_unique(array_intersect($keys, array_keys($optional))));

        foreach ($keys as $key) {
            foreach ($optional[$key]->dependencies() as $dependency) {
                if (isset($optional[$dependency]) && ! in_array($dependency, $keys, true)) {
                    throw new DocumentException(__(':module needs :dependency.', ['module' => $optional[$key]->name(), 'dependency' => $optional[$dependency]->name()]));
                }
            }
        }
        sort($keys);

        app(Settings::class)->set('modules.enabled', $keys);
        $this->flush();
    }

    /** True when a valid licence sets the modules (the Modules screen is then read-only). */
    public function licensed(): bool
    {
        return app(Licensing::class)->current() !== null;
    }

    /** The module that owns a permission, or null when no module declares it. */
    public function permissionModule(string $permission): ?string
    {
        if ($this->permissionModules === null) {
            $this->permissionModules = [];
            foreach ($this->registry->all() as $module) {
                foreach ($module->permissions() as $set) {
                    foreach (array_keys($set->permissions()) as $name) {
                        $this->permissionModules[$name] = $set->module ?? $module->key();
                    }
                }
            }
        }

        return $this->permissionModules[$permission] ?? null;
    }

    /** False when the permission belongs to a disabled module. */
    public function allowsPermission(string $permission): bool
    {
        $module = $this->permissionModule($permission);

        return $module === null || $this->enabled($module);
    }

    public function flush(): void
    {
        $this->cache = null;
    }

    /** @return array<string, bool> */
    private function states(): array
    {
        try {
            $setting = app(Settings::class)->get('modules.enabled');
        } catch (Throwable) {
            $setting = null; // no settings table yet (fresh install)
        }

        if ($this->cache !== null && $this->cacheSource === $setting) {
            return $this->cache;
        }
        $this->cacheSource = $setting;
        $chosen = is_array($setting) ? array_map('strval', $setting) : null;
        // A valid licence decides the modules (P4); the setting applies only without one.
        $license = app(Licensing::class)->current();
        if ($license !== null) {
            $chosen = $license->modules;
            $setting = ['license', $license->licenseId, $chosen];
        }

        $states = [];
        foreach ($this->registry->all() as $module) {
            $states[$module->key()] = $module->required() || $chosen === null || in_array($module->key(), $chosen, true);
        }

        // A module whose dependency is off is off too.
        do {
            $changed = false;
            foreach ($this->registry->all() as $module) {
                if ($states[$module->key()] && ! $module->required()) {
                    foreach ($module->dependencies() as $dependency) {
                        if (($states[$dependency] ?? true) === false) {
                            $states[$module->key()] = false;
                            $changed = true;
                        }
                    }
                }
            }
        } while ($changed);

        return $this->cache = $states;
    }
}
