<?php

namespace App\Livewire\Audit;

// contract: 005-audit-log v1

use App\Domain\Audit\AuditQuery;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Logins extends Component
{
    use Filters;

    #[Url(except: '')]
    public string $result = '';

    #[Url(except: '')]
    public string $event = '';

    #[Url(except: '')]
    public string $user_id = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $ip = '';

    protected array $filterNames = ['result', 'event', 'user_id', 'from', 'to', 'ip'];

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function render(AuditQuery $query): View
    {
        $this->authorize('audit.view');
        $filters = $this->clean();

        return view('livewire.audit.logins', [
            'logs' => $query->logins($filters, 100),
            'users' => $query->users(),
            'filtered' => $filters !== [],
        ]);
    }
}
