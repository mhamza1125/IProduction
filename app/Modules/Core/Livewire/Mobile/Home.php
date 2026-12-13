<?php

namespace App\Modules\Core\Livewire\Mobile;

use App\Modules\Core\Services\OwnerDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Owner dashboard on the phone (Y3). */
#[Layout('layouts::mobile')]
#[Title('Dashboard')]
class Home extends Component
{
    public function render(OwnerDashboard $dashboard): View
    {
        return view('core::livewire.mobile.home', ['cards' => $dashboard->for(auth()->user())]);
    }
}
