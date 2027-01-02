<?php

namespace App\Livewire\Audit;

// contract: 005-audit-log v1

use App\Domain\Audit\AuditQuery;
use App\Support\AuditAction;
use Illuminate\Support\Arr;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Activity extends Component
{
    use Filters;

    #[Url(except: '')]
    public string $user_id = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $action = '';

    #[Url(except: '')]
    public string $entity_type = '';

    #[Url(except: '')]
    public string $entity_id = '';

    #[Url(except: '')]
    public string $q = '';

    protected array $filterNames = ['user_id', 'from', 'to', 'action', 'entity_type', 'entity_id', 'q'];

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function render(AuditQuery $query): View
    {
        $this->authorize('audit.view');
        $filters = $this->clean();

        return view('livewire.audit.activity', [
            'logs' => $query->activity($filters, 100),
            'users' => $query->users(),
            'entityTypes' => $query->entityTypes(),
            'groups' => Arr::except(AuditAction::grouped(), auth()->user()->can('salary.view') ? [] : ['salary']),
            'filtered' => $filters !== [],
        ]);
    }
}
