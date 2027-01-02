<?php

namespace App\Livewire\Reports;

// spec: 027-reports (hub)

use App\Domain\Reports\ReportRegistry;
use Illuminate\View\View;
use Livewire\Component;

class Index extends Component
{
    public function render(ReportRegistry $reports): View
    {
        $this->authorize('report.view');

        return view('livewire.reports.index', ['groups' => $reports->visible(auth()->user())])
            ->extends('layouts.app')->layoutData(['title' => __('reports.title')]);
    }
}
