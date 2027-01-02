<?php

namespace App\Domain\Reminders;

use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
use App\Models\DueReminder;
use App\Models\Retailer;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

// spec: 032-due-reminders
class ReminderService
{
    public function __construct(private RetailerService $retailers, private RetailerBalance $balance, private ReminderText $text, private SmsGateway $sms) {}

    /** Shops that owe, largest due first. Each has ->balance and ->lastReminder. */
    public function search(array $filters, User $by, int $perPage = 20): LengthAwarePaginator
    {
        $this->authorize($by);
        $page = $this->retailers->search(['has_due' => true, 'sort' => 'due', 'dir' => 'desc'] + $filters, $perPage);
        $ids = $page->getCollection()->pluck('id');
        $last = DueReminder::whereIn('id', DueReminder::whereIn('retailer_id', $ids)->where('status', '!=', 'failed')->groupBy('retailer_id')->selectRaw('max(id)'))->get()->keyBy('retailer_id');
        $page->getCollection()->each(fn (Retailer $r) => $r->setRelation('lastReminder', $last[$r->id] ?? null));

        return $page;
    }

    /** @return array{retailer:Retailer, due:string, text:string, phone_ok:bool, today:?DueReminder} */
    public function draft(int $retailerId, User $by): array
    {
        $this->authorize($by);
        $r = Retailer::findOrFail($retailerId);
        $due = $this->due($r);

        return ['retailer' => $r, 'due' => $due, 'text' => $this->text->for($r, $due), 'phone_ok' => self::mobile($r->phone), 'today' => $this->today($r->id)];
    }

    /** WhatsApp is sent by the person, so only the opening is known. */
    public function openedWhatsapp(int $retailerId, string $message, User $by): void
    {
        $this->authorize($by);
        $r = Retailer::findOrFail($retailerId);
        $due = $this->due($r);
        $message = $this->message($message);
        DB::transaction(function () use ($r, $due, $message, $by): void {
            Retailer::whereKey($r->id)->lockForUpdate()->value('id');
            if (! $this->justNow($r->id, 'whatsapp')) {
                $this->record($r, 'whatsapp', $message, $due, 'opened', $by);
            }
        });
    }

    /** $message null = from the template. $repeat = the user has seen that this shop was already reminded today. */
    public function sendSms(int $retailerId, ?string $message, bool $repeat, User $by): DueReminder
    {
        $this->authorize($by);
        if (! $this->sms->ready()) {
            throw new ReminderRuleException('reminders.errors.sms_off');
        }
        $r = Retailer::findOrFail($retailerId);
        $due = $this->due($r);
        $message = $this->message($message ?? $this->text->for($r, $due));

        // The row is there before the message leaves, so a second click or person sees it.
        $row = DB::transaction(function () use ($r, $due, $message, $repeat, $by): DueReminder {
            Retailer::whereKey($r->id)->lockForUpdate()->value('id');
            if ($this->justNow($r->id, 'sms')) {
                throw new ReminderRuleException('reminders.errors.just_sent');
            }
            if (! $repeat && $this->today($r->id)) {
                throw new ReminderRuleException('reminders.errors.already_today');
            }

            return $this->record($r, 'sms', $message, $due, 'sending', $by);
        });
        $res = $this->sms->send($r->phone, $message);
        $row->update(['status' => $res->status, 'response' => $res->response ?: null]);

        return $row;
    }

    public function history(array $filters, User $by, int $perPage = 20): LengthAwarePaginator
    {
        $this->authorize($by);
        $term = trim((string) ($filters['q'] ?? ''));
        $stale = now()->subMinutes(2);

        return DueReminder::with(['retailer:id,code,shop_name,deleted_at', 'sender:id,name'])
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $q->whereHas('retailer', fn ($w) => $w->where(fn ($x) => $x->where('shop_name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->when(in_array($filters['channel'] ?? '', ['whatsapp', 'sms'], true), fn ($q) => $q->where('channel', $filters['channel']))
            ->when(in_array($filters['status'] ?? '', DueReminder::STATES, true), fn ($q) => match ($filters['status']) {
                'unknown' => $q->where(fn ($w) => $w->where('status', 'unknown')->orWhere(fn ($x) => $x->where('status', 'sending')->where('created_at', '<', $stale))),
                'sending' => $q->where('status', 'sending')->where('created_at', '>=', $stale),
                default => $q->where('status', $filters['status']),
            })
            ->orderByDesc('id')->paginate($perPage);
    }

    public static function mobile(?string $phone): bool
    {
        return preg_match('/^01[3-9]\d{8}$/', (string) $phone) === 1;
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('reminder.send');
    }

    private function due(Retailer $r): string
    {
        $due = $this->balance->for([$r->id])[$r->id]['due'];
        if (bccomp($due, '0', 2) <= 0) {
            throw new ReminderRuleException('reminders.errors.no_due');
        }

        return $due;
    }

    private function message(string $message): string
    {
        $message = trim($message);
        Validator::make(['message' => $message], ['message' => ['required', 'string', 'max:'.ReminderText::MAX]], [], ['message' => __('reminders.message')])->validate();

        return $message;
    }

    /** The latest one of today that went out or may have. */
    private function today(int $retailerId): ?DueReminder
    {
        return DueReminder::with('sender:id,name')->where('retailer_id', $retailerId)->where('status', '!=', 'failed')->where('created_at', '>=', today())->latest('id')->first();
    }

    private function justNow(int $retailerId, string $channel): bool
    {
        return DueReminder::where('retailer_id', $retailerId)->where('channel', $channel)->where('status', '!=', 'failed')->where('created_at', '>', now()->subMinute())->exists();
    }

    private function record(Retailer $r, string $channel, string $message, string $due, string $status, User $by): DueReminder
    {
        if (! self::mobile($r->phone)) {
            throw new ReminderRuleException('reminders.errors.phone');
        }

        return DueReminder::create([
            'retailer_id' => $r->id, 'channel' => $channel, 'phone' => $r->phone, 'message' => $message, 'due_amount' => $due,
            'parts' => $channel === 'sms' ? ReminderText::parts($message) : 1, 'status' => $status, 'sent_by' => $by->id,
        ]);
    }
}
