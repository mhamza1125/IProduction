<?php

use App\Models\User;
use App\Modules\Core\Models\Attachment;
use App\Modules\Core\Models\Note;
use App\Modules\Payroll\Livewire\AttendanceGrid;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\People\Models\Employee;
use App\Modules\Reports\Services\Reports;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\FriendlyErrors;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Fixtures\TestDocument;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
});

it('validates attendance instead of failing on values the database cannot hold', function () {
    $e = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY]);

    // 1,000 days overflowed decimal(5,2); a long note overflowed varchar(500).
    Livewire::test(AttendanceGrid::class)->set('month', '2026-11')
        ->set("rows.{$e->id}.working_days", '1000')->set("rows.{$e->id}.notes", str_repeat('x', 600))
        ->call('save')->assertHasErrors(["rows.{$e->id}.working_days", "rows.{$e->id}.notes"])
        ->assertSee('This could not be saved');
    expect(AttendanceSummary::query()->count())->toBe(0);

    // More than the month allows, negative, or not a number.
    Livewire::test(AttendanceGrid::class)->set('month', '2026-02')->set("rows.{$e->id}.unpaid_leaves", '29')->call('save')->assertHasErrors();
    Livewire::test(AttendanceGrid::class)->set('month', '2026-11')->set("rows.{$e->id}.late_hours", '-1')->call('save')->assertHasErrors();

    // A row for someone not on the grid (an inactive employee) is ignored, not saved.
    $gone = Employee::factory()->create(['is_active' => false]);
    Livewire::test(AttendanceGrid::class)->set('month', '2026-11')->set("rows.{$e->id}.working_days", '26')
        ->set("rows.{$gone->id}", ['working_days' => '20'])->call('save')->assertHasNoErrors();
    expect(AttendanceSummary::query()->pluck('employee_id')->all())->toBe([$e->id]);

    // A mistyped month in the address falls back to this month instead of an error page.
    $this->get(route('payroll.attendance', ['month' => 'not-a-month']))->assertOk();
});

it('shows a business-rule or database error from any screen action as a message, not an error page', function () {
    $component = new class extends Component
    {
        public function rule(): void
        {
            throw new DocumentException('Not enough stock.');
        }

        public function tooLong(): void
        {
            DB::table('lookups')->insert(['type' => 'x', 'name' => str_repeat('x', 5000)]);
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };

    Livewire::test($component::class)->call('rule')->assertDispatched('toast', type: 'error', message: 'Not enough stock.');
    Livewire::test($component::class)->call('tooLong')->assertDispatched('toast', type: 'error');
    expect(FriendlyErrors::$last)->toBeInstanceOf(QueryException::class)
        ->and(FriendlyErrors::messageFor(FriendlyErrors::$last))->toContain('longer than its field allows');
});

it('signs out a user who is deactivated while signed in', function () {
    $user = userWith(['items.view']);
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['is_active' => false])->save();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('checks what an attachment really is, and removes attachments and notes with a deleted draft', function () {
    Storage::fake('local');
    $doc = DB::transaction(fn () => TestDocument::create(['number' => 'TD-A', 'document_date' => '2026-11-01']));

    // An executable renamed to .pdf is refused (in tests the detected type is the fake's).
    Livewire::test('core::shared.attachments', ['model' => $doc])
        ->set('files', [UploadedFile::fake()->create('invoice.pdf', 20, 'application/x-dosexec')])
        ->call('attachFiles')->assertHasErrors('files.0');

    Livewire::test('core::shared.attachments', ['model' => $doc])
        ->set('files', [UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf')])
        ->call('attachFiles')->assertHasNoErrors();
    $attachment = Attachment::query()->sole();
    $doc->notes()->create(['body' => 'Check the rate', 'user_id' => auth()->id()]);
    Storage::disk('local')->assertExists($attachment->path);

    $doc->delete();
    expect(Attachment::query()->count())->toBe(0)->and(Note::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($attachment->path);
});

it('gives each role the reports of its own area only', function () {
    $this->seed(DatabaseSeeder::class);
    $keys = fn (string $role) => app(Reports::class)->forUser(User::factory()->create()->assignRole($role))->flatten()->map->key()->all();

    expect($keys('Production'))->toContain('ptc-status', 'employee-output')->not->toContain('trial-balance', 'expenses', 'party-balances')
        ->and($keys('Sales'))->toContain('customer-sales', 'receivables')->not->toContain('trial-balance', 'expenses', 'tax-summary', 'party-balances')
        ->and($keys('Store'))->toContain('stock-summary')->not->toContain('profit-and-loss')
        ->and($keys('Accountant'))->toContain('trial-balance', 'expenses', 'party-balances', 'tax-summary');
});
