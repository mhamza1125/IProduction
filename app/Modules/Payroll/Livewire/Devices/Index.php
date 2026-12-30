<?php

namespace App\Modules\Payroll\Livewire\Devices;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\AttendanceDevice;
use App\Modules\Payroll\Models\AttendanceDeviceUser;
use App\Modules\Payroll\Models\AttendanceImport;
use App\Modules\Payroll\Models\Shift;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Attendance devices (Y4): sources, user mapping, import now and the import log; shift settings. */
#[Title('Attendance devices')]
class Index extends Component
{
    use WithFileUploads;

    #[Url]
    public ?int $deviceId = null;

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $device = [];

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array<int|string, int|string|null> device user id => employee id */
    public array $mapping = [];

    /** @var array<string, string> */
    public array $shift = [];

    public function mount(AttendanceDevices $devices): void
    {
        $this->deviceId ??= AttendanceDevice::query()->orderBy('id')->value('id');
        foreach (AttendanceDevices::SHIFT as $key => $default) {
            $this->shift[str_replace('attendance.', '', $key)] = $devices->setting($key);
        }
        $this->loadMapping();
    }

    private function loadMapping(): void
    {
        $this->mapping = $this->deviceId ? AttendanceDeviceUser::query()->where('attendance_device_id', $this->deviceId)->pluck('employee_id', 'id')->all() : [];
    }

    public function updatedDeviceId(): void
    {
        $this->loadMapping();
    }

    public function create(): void
    {
        $this->editingId = null;
        $this->device = ['name' => '', 'driver' => 'spreadsheet', 'import_path' => '', 'is_active' => true, 'settings' => []];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $d = AttendanceDevice::query()->findOrFail($id);
        $this->editingId = $d->id;
        $this->device = ['name' => $d->name, 'driver' => $d->driver, 'import_path' => (string) $d->import_path, 'is_active' => $d->is_active, 'settings' => $d->settings ?? []];
        $this->showForm = true;
    }

    public function saveDevice(AttendanceDevices $devices): void
    {
        $this->authorize($this->editingId ? 'attendance_devices.edit' : 'attendance_devices.create');
        $data = $this->validate([
            'device.name' => ['required', 'string', 'max:100'],
            'device.driver' => ['required', Rule::in(array_keys($devices->drivers()))],
            'device.import_path' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'device.is_active' => ['boolean'],
            'device.settings' => ['array'],
            'device.settings.*' => ['nullable', 'string', 'max:100'],
        ], ['device.import_path.regex' => __('A folder name only: letters, numbers, dashes and underscores.')], ['device.name' => 'name', 'device.import_path' => 'folder'])['device'];
        $allowed = array_keys($devices->drivers()[$data['driver']]->settings());
        $values = ['name' => trim($data['name']), 'driver' => $data['driver'], 'import_path' => trim((string) $data['import_path']) ?: null,
            'is_active' => (bool) $data['is_active'], 'settings' => array_intersect_key($data['settings'] ?? [], array_flip($allowed))];
        $device = ($this->editingId ? AttendanceDevice::query()->findOrFail($this->editingId) : new AttendanceDevice)->fill($values);
        $device->save();
        $this->deviceId = $device->id;
        $this->showForm = false;
        $this->loadMapping();
        $this->dispatch('toast', message: __('Device saved.'));
    }

    public function importNow(AttendanceDevices $devices): void
    {
        $this->authorize('attendance_devices.create');
        $this->validate(['file' => ['required', 'file', 'max:20480']]);
        $device = AttendanceDevice::query()->findOrFail($this->deviceId);
        try {
            $log = $devices->import($device, $this->file->getRealPath(), $this->file->getClientOriginalName());
        } catch (DocumentException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->file = null;
        $this->loadMapping();
        $this->dispatch('toast', message: __(':added punches added, :dup already imported, :unmapped not mapped, :err errors.', ['added' => $log->added, 'dup' => $log->duplicates, 'unmapped' => $log->unmapped, 'err' => count($log->errors ?? [])]));
    }

    public function importFolder(AttendanceDevices $devices): void
    {
        $this->authorize('attendance_devices.create');
        $this->dispatch('toast', message: __(':n file(s) imported from the folders.', ['n' => $devices->importFolders()]));
    }

    public function saveMapping(AttendanceDevices $devices): void
    {
        $this->authorize('attendance_devices.edit');
        $this->validate(['mapping.*' => ['nullable', 'integer', Rule::exists('employees', 'id')]]);
        foreach ($this->mapping as $id => $employeeId) {
            $user = AttendanceDeviceUser::query()->where('attendance_device_id', $this->deviceId)->find((int) $id);
            $employeeId = $employeeId ? (int) $employeeId : null;
            if ($user && $user->employee_id !== $employeeId) {
                $devices->map($user, $employeeId);
            }
        }
        $this->dispatch('toast', message: __('Mapping saved.'));
    }

    public function saveShift(Settings $settings): void
    {
        $this->authorize('attendance_devices.edit');
        $this->validate([
            'shift.shift_start' => ['required', 'date_format:H:i'], 'shift.shift_end' => ['required', 'date_format:H:i', 'after:shift.shift_start'],
            'shift.early_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'], 'shift.overtime_after_minutes' => ['required', 'integer', 'min:1', 'max:600'],
        ], [], ['shift.shift_end' => 'shift end']);
        $values = [];
        foreach ($this->shift as $k => $v) {
            $values['attendance.'.$k] = in_array($k, ['early_grace_minutes', 'overtime_after_minutes'], true) ? (int) $v : (string) $v;
        }
        $settings->setMany($values);
        // The company default shift (Pay setup) is the same shift: keep it in step.
        Shift::query()->where('is_default', true)->update(['start_time' => $this->shift['shift_start'], 'end_time' => $this->shift['shift_end'],
            'early_grace_minutes' => (int) $this->shift['early_grace_minutes'], 'overtime_after_minutes' => (int) $this->shift['overtime_after_minutes']]);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed shift times');
        $this->dispatch('toast', message: __('Shift saved. Days are worked out with it from the next import or correction.'));
    }

    public function render(AttendanceDevices $devices): View
    {
        $device = $this->deviceId ? AttendanceDevice::query()->find($this->deviceId) : null;

        return view('payroll::livewire.devices.index', [
            'devices' => AttendanceDevice::query()->orderBy('name')->get(),
            'current' => $device,
            'drivers' => array_map(fn ($d) => $d->label(), $devices->drivers()),
            'driverSettings' => isset($this->device['driver'], $devices->drivers()[$this->device['driver']]) ? $devices->drivers()[$this->device['driver']]->settings() : [],
            'users' => $device ? $device->users()->orderByRaw('employee_id is not null')->orderBy('device_user_id')->get() : collect(),
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->code.' · '.$e->name]),
            'imports' => $device ? AttendanceImport::query()->with('creator')->where('attendance_device_id', $device->id)->latest('id')->limit(20)->get() : collect(),
        ]);
    }
}
