<?php

use App\Models\User;
use App\Modules\Core\Console\SyncPermissions;
use App\Support\Livewire\FriendlyErrors;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Submits every public action of every screen of the demo company three ways:
 * as the screen loads, with every field the user can change cleared, with junk,
 * a number with too many digits, and a very long text typed into every field
 * (including line-item grids). Whatever happens,
 * the user must get the screen back with a message (validation error or
 * toast), never a server error. Each attempt is rolled back.
 *
 * Slow (a few minutes): run on its own with --group=forms.
 */
it('submits every form and action of every screen without a server error', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);
    $admin = User::role(SyncPermissions::ADMIN)->orderBy('id')->firstOrFail();
    $this->actingAs($admin);

    $failures = [];
    $calls = 0;
    foreach (screensToSubmit() as [$class, $params, $label]) {
        foreach (actionsOf($class) as $method => $arguments) {
            foreach (['as loaded', 'cleared', 'junk', 'huge number', 'long text'] as $scenario) {
                DB::beginTransaction();
                FriendlyErrors::$last = null;
                try {
                    $calls++;
                    $test = Livewire::test($class, $params);
                    if ($scenario !== 'as loaded') {
                        foreach (editableProperties($class) as $name => $type) {
                            $value = data_get($test->instance(), $name);
                            $test->set($name, match ($scenario) {
                                'cleared' => clearedValue($type, $value),
                                'huge number' => junkValue($type, $value, '99999999999999999999'),
                                'long text' => junkValue($type, $value, str_repeat('Long text ', 120)),
                                default => junkValue($type, $value),
                            });
                        }
                    }
                    $test->call($method, ...$arguments);
                    // A database error turned into a message still means a missing check.
                    if (FriendlyErrors::$last instanceof QueryException) {
                        throw FriendlyErrors::$last;
                    }
                } catch (Throwable $e) {
                    if (! acceptableFailure($e)) {
                        $failures[] = "{$label} {$method}() [{$scenario}]: ".class_basename($e).': '.str($e->getMessage())->limit(160)
                            .' @ '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine();
                    }
                } finally {
                    DB::rollBack();
                    auth()->setUser($admin);
                }
            }
        }
    }

    expect($calls)->toBeGreaterThan(1000)
        ->and(array_values(array_unique($failures)))->toBe([]);
})->group('forms');

/**
 * Every routed Livewire screen, once per bound record (the first demo record).
 *
 * @return list<array{0: class-string<Component>, 1: array<string, mixed>, 2: string}>
 */
function screensToSubmit(): array
{
    $screens = [];
    foreach (Router::getRoutes()->getRoutes() as $route) {
        $class = $route->getControllerClass();
        if (! in_array('GET', $route->methods(), true) || ! $class || ! is_subclass_of($class, Component::class)) {
            continue;
        }
        $params = [];
        $mount = method_exists($class, 'mount') ? new ReflectionMethod($class, 'mount') : null;
        foreach ($route->parameterNames() as $name) {
            $parameter = collect($mount?->getParameters() ?? [])->first(fn (ReflectionParameter $p) => $p->getName() === $name);
            $type = $parameter?->getType();
            if (! $type instanceof ReflectionNamedType || ! is_subclass_of($type->getName(), Model::class)) {
                continue 2;
            }
            $instance = new ($type->getName());
            // Prefer a draft, so edit forms (which refuse posted documents) are really submitted.
            $model = $type->getName()::query()
                ->when(Schema::hasColumn($instance->getTable(), 'status'), fn ($q) => $q->orderByRaw("status = 'draft' desc"))
                ->orderBy($instance->getKeyName())->first();
            if ($model === null) {
                continue 2;
            }
            $params[$name] = $model;
        }
        $screens[] = [$class, $params, '/'.$route->uri()];
    }

    return $screens;
}

/**
 * Public actions declared by the application (not Livewire's own), with arguments.
 *
 * @return array<string, list<mixed>>
 */
function actionsOf(string $class): array
{
    $skip = '/^(mount|render|boot|booted|hydrate|dehydrate|updated|updating|rendering|rendered|exception|placeholder)/';
    $actions = [];
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isStatic() || ! str_starts_with($method->getDeclaringClass()->getName(), 'App\\') || preg_match($skip, $method->getName())
            || str_starts_with($method->getName(), '_')) { // Livewire's own (file uploads) from traits
            continue;
        }
        $arguments = [];
        foreach ($method->getParameters() as $p) {
            $type = $p->getType();
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                if ($p->isOptional()) {
                    break;
                }

                continue; // a service: Livewire injects it
            }
            if ($p->isOptional()) {
                break;
            }
            $arguments[] = match (true) {
                $p->getName() === 'format' => 'csv',
                $type instanceof ReflectionNamedType && in_array($type->getName(), ['int', 'float'], true) => 1,
                default => '1',
            };
        }
        $actions[$method->getName()] = $arguments;
    }

    return $actions;
}

/**
 * Public properties the browser can change (not #[Locked], not models).
 *
 * @return array<string, string> name => type
 */
function editableProperties(string $class): array
{
    $props = [];
    foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $p) {
        if ($p->isStatic() || $p->getAttributes(Locked::class) !== [] || ! str_starts_with($p->getDeclaringClass()->getName(), 'App\\')) {
            continue;
        }
        $type = $p->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';
        if (! in_array($name, ['string', 'int', 'float', 'bool', 'array', 'mixed'], true)) {
            continue;
        }
        if (in_array($p->getName(), ['paginators', 'perPage', 'sortField', 'sortDirection', 'view'], true)) {
            continue;
        }
        $props[$p->getName()] = ($type?->allowsNull() ? '?' : '').$name;
    }

    return $props;
}

function clearedValue(string $type, mixed $current): mixed
{
    return match (ltrim($type, '?')) {
        'string', 'mixed' => '',
        'array' => is_array($current) ? array_map(fn ($row) => is_array($row) ? array_map(fn ($v) => is_bool($v) ? $v : (is_array($v) ? $v : ''), $row) : '', $current) : [],
        'bool' => false,
        default => str_starts_with($type, '?') ? null : $current, // a cleared number box sends null
    };
}

function junkValue(string $type, mixed $current, string $junkText = 'abc'): mixed
{
    $junk = fn ($v) => is_bool($v) ? $v : (is_array($v) ? $v : $junkText);

    return match (ltrim($type, '?')) {
        'string', 'mixed' => $junkText,
        'array' => is_array($current) ? array_map(fn ($row) => is_array($row) ? array_map($junk, $row) : $junkText, $current) : [],
        default => $current,
    };
}

function acceptableFailure(Throwable $e): bool
{
    // The screen refused to open for this record (an edit screen for a posted document).
    if ($e instanceof InvalidArgumentException && str_contains($e->getMessage(), 'Invalid Livewire snapshot')) {
        return true;
    }

    return $e instanceof ValidationException
        || $e instanceof AuthorizationException
        || $e instanceof ModelNotFoundException
        || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);
}
