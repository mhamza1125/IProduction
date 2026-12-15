<?php

namespace App\Modules\People\Livewire;

use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Support\Profiles\ProfileHistory;
use App\Support\Profiles\ProfileSections;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Overview, activity and per-module records on a customer, vendor, employee
 * or contractor page. Loaded after the page itself; each section comes from
 * the module that owns the records and needs its permission.
 */
#[Lazy]
class ProfileTabs extends Component
{
    /** Profile types and their models. */
    public const TYPES = ['customer' => Customer::class, 'vendor' => Vendor::class, 'employee' => Employee::class, 'contractor' => Contractor::class];

    /** Period choices: months back, 0 = all. */
    public const PERIODS = ['3' => 'Last 3 months', '12' => 'Last 12 months', '36' => 'Last 3 years', '0' => 'All time'];

    private const PAGE = 25;

    #[Locked]
    public string $type = '';

    #[Locked]
    public int $profileId = 0;

    public string $tab = 'overview';

    public string $period = '12';

    public int $shown = self::PAGE;

    public function mount(string $type, int $profileId): void
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $this->type = $type;
        $this->profileId = $profileId;
    }

    public function placeholder(): View
    {
        return view('people::livewire.profile-tabs-loading');
    }

    private function profile(): Model
    {
        $class = self::TYPES[$this->type] ?? abort(404);

        return $class::query()->withTrashed()->findOrFail($this->profileId);
    }

    public function updatedTab(): void
    {
        $this->shown = self::PAGE;
    }

    public function updatedPeriod(): void
    {
        $this->shown = self::PAGE;
    }

    public function showMore(): void
    {
        $this->shown = min($this->shown + self::PAGE, 1000);
    }

    /** @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} */
    private function range(): array
    {
        $months = array_key_exists($this->period, self::PERIODS) ? (int) $this->period : 12;

        return [$months > 0 ? CarbonImmutable::today()->subMonthsNoOverflow($months)->addDay() : null, null];
    }

    public function render(ProfileHistory $history): View
    {
        $profile = $this->profile();
        $user = auth()->user();
        $sections = ProfileSections::for($profile, $user);
        $keys = array_map(fn ($s) => $s->key, $sections);
        if (! in_array($this->tab, ['overview', 'activity', ...$keys], true)) {
            $this->tab = 'overview';
        }
        [$from, $to] = $this->range();
        $rows = [];
        if ($this->tab === 'activity') {
            $rows = $history->timeline($profile, $user, $from, $to, $this->shown + 1);
        } elseif ($this->tab !== 'overview') {
            $rows = $history->rows(ProfileSections::find($this->tab), $profile, $user, $from, $to, $this->shown + 1);
        }

        return view('people::livewire.profile-tabs', [
            'sections' => $sections,
            'overview' => $this->tab === 'overview' ? $history->overview($profile, $user, $from, $to) : [],
            'rows' => array_slice($rows, 0, $this->shown),
            'more' => count($rows) > $this->shown,
            'roles' => $this->otherRoles($profile),
        ]);
    }

    /**
     * The same business or person in its other roles (same party).
     *
     * @return list<array{label: string, name: string, url: string|null}>
     */
    private function otherRoles(Model $profile): array
    {
        $party = $profile->getAttribute('party_id');
        if (! $party) {
            return [];
        }
        $out = [];
        $routes = ['customer' => ['Customer', 'people.customers.show', 'customers.view'], 'vendor' => ['Vendor', 'people.vendors.show', 'vendors.view'],
            'employee' => ['Employee', 'people.employees.show', 'employees.view'], 'contractor' => ['Contractor', 'people.contractors.show', 'contractors.view']];
        foreach (self::TYPES as $key => $class) {
            foreach ($class::query()->where('party_id', $party)->get() as $other) {
                if ($other instanceof $profile && $other->getKey() === $profile->getKey()) {
                    continue;
                }
                [$label, $route, $permission] = $routes[$key];
                $out[] = ['label' => $label, 'name' => $other->getAttribute('code').' · '.$other->getAttribute('name'),
                    'url' => auth()->user()?->can($permission) ? route($route, $other) : null];
            }
        }

        return $out;
    }
}
