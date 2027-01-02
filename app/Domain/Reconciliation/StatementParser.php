<?php

namespace App\Domain\Reconciliation;

// spec: 034-bank-reconciliation

/** Turns the raw rows of any bank's file into dated lines, using the column roles the user picked. */
final class StatementParser
{
    /** What a column can hold. "amount" is one column for both directions: signed, or told apart by "type" (Dr/Cr). */
    public const ROLES = ['date', 'description', 'reference', 'in', 'out', 'amount', 'type', 'balance'];

    /** Lower-case beginnings or parts of common header texts, most specific first. */
    private const WORDS = [
        'balance' => ['balance', 'ব্যালেন্স', 'ব্যালান্স', 'স্থিতি'],
        'in' => ['credit', 'deposit', 'money in', 'received', 'cr amount', 'cr.', 'জমা'],
        'out' => ['debit', 'withdraw', 'money out', 'paid out', 'sent', 'dr amount', 'dr.', 'উত্তোলন', 'খরচ'],
        'type' => ['dr/cr', 'cr/dr', 'type', 'ধরন'],
        'reference' => ['reference', 'ref', 'cheque', 'chq', 'trx', 'transaction id', 'instrument', 'রেফারেন্স'],
        'date' => ['date', 'তারিখ', 'time'],
        'description' => ['description', 'particular', 'narration', 'detail', 'remark', 'বিবরণ'],
        'amount' => ['amount', 'পরিমাণ', 'টাকা'],
    ];

    /**
     * The header row and a first guess of the roles. A saved format wins when its header texts are in the file.
     *
     * @param  array<int, list<string>>  $rows  file row number => cells
     * @param  ?array{headers: list<string>, roles: array<int, string>, order: string}  $saved
     * @return array{header: int, roles: array<int, string>, order: string, remembered: bool}
     */
    public static function guess(array $rows, ?array $saved = null): array
    {
        $best = ['header' => 0, 'roles' => [], 'order' => 'dmy', 'remembered' => false];
        foreach (array_slice($rows, 0, 60, true) as $no => $cells) {
            $texts = array_map(self::norm(...), $cells);
            if ($saved && $texts === $saved['headers']) {
                return ['header' => $no, 'roles' => $saved['roles'], 'order' => $saved['order'], 'remembered' => true];
            }
            $roles = self::rolesOf($texts);
            if (count($roles) > count($best['roles']) && in_array('date', $roles, true) && array_intersect(['in', 'out', 'amount'], $roles)) {
                $best = ['header' => $no, 'roles' => $roles] + $best;
            }
        }

        return $best;
    }

    public static function norm(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * @param  list<string>  $texts
     * @return array<int, string>
     */
    private static function rolesOf(array $texts): array
    {
        $roles = [];
        foreach ($texts as $i => $text) {
            if ($text === '' || mb_strlen($text) > 40) {
                continue;
            }
            foreach (self::WORDS as $role => $words) {
                $hit = array_filter($words, fn (string $w) => str_contains($text, $w));
                if ($hit && ! in_array($role, $roles, true)) {
                    $roles[$i] = $role;

                    continue 2;
                }
            }
        }
        if (array_intersect(['in', 'out'], $roles)) { // "Debit amount" and "Credit amount" need no third column
            $roles = array_filter($roles, fn (string $r) => $r !== 'amount' && $r !== 'type');
        }

        return $roles;
    }

    /** Lang key of what is still missing in the choice of columns, or null. @param array<int, string> $roles */
    public static function missing(array $roles): ?string
    {
        $n = array_count_values($roles);

        return match (true) {
            max([1, ...array_values($n)]) > 1 => 'reconciliation.errors.role_twice',
            ! isset($n['date']) => 'reconciliation.errors.need_date',
            isset($n['amount']) && (isset($n['in']) || isset($n['out'])) => 'reconciliation.errors.amount_or_both',
            ! isset($n['amount']) && (! isset($n['in']) || ! isset($n['out'])) => 'reconciliation.errors.need_amount',
            default => null,
        };
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @param  array<int, string>  $roles
     * @return array{lines: list<array{date:string, description:string, reference:string, in:string, out:string, balance:?string, fingerprint:string}>, skipped: list<int>, balance: string}
     *                                                                                                                                                                                       lines oldest first; skipped = rows that look like money but could not be read; balance = ok | wrong | none
     */
    public static function parse(array $rows, int $header, array $roles, string $order): array
    {
        $at = array_flip($roles);
        $lines = $skipped = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $header) {
                continue;
            }
            $cell = fn (string $role): string => trim((string) ($cells[$at[$role] ?? -1] ?? ''));
            $date = self::date($cell('date'), $order);
            if (isset($at['amount'])) {
                $v = self::money($cell('amount'));
                $type = self::norm($cell('type'));
                if ($v !== null && $type !== '') {
                    $v = ltrim($v, '-');
                    $v = match (true) {
                        (bool) preg_match('/^(d|debit|withdraw|out|sent|payment)/', $type) => '-'.$v,
                        (bool) preg_match('/^(c|credit|deposit|in|receive)/', $type) => $v,
                        default => null,
                    };
                }
                [$in, $out] = $v === null ? [null, null] : (str_starts_with($v, '-') ? ['0.00', substr($v, 1)] : [$v, '0.00']);
                $typed = $cell('amount') !== '';
            } else {
                // Some banks print a minus or "Dr" inside the debit column; the column already says the direction.
                [$in, $out] = array_map(fn (?string $v) => $v === null ? null : ltrim($v, '-'), [self::money($cell('in')), self::money($cell('out'))]);
                $typed = $cell('in').$cell('out') !== '';
            }
            $none = $in !== null && bccomp($in, '0', 2) === 0 && bccomp((string) $out, '0', 2) === 0;
            if ($none && ($date === null || $cell('balance') !== '' || ! $typed)) {
                continue; // an opening balance, a page title or a remark
            }
            $first = self::norm((string) (array_values(array_filter($cells, fn ($c) => trim((string) $c) !== ''))[0] ?? ''));
            if ($date === null && preg_match('/^(grand |sub ?)?(total|closing|opening|মোট|সর্বমোট)/u', $first)) {
                continue; // the sums under the table
            }
            if ($date === null || $in === null || $out === null || $none || (bccomp($in, '0', 2) > 0 && bccomp($out, '0', 2) > 0) || max(strlen($in), strlen($out)) > 15) {
                $skipped[] = $no;

                continue;
            }
            $lines[] = [
                'date' => $date, 'description' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $cell('description'))), 0, 255), 'reference' => mb_substr($cell('reference'), 0, 100),
                'in' => $in, 'out' => $out, 'balance' => $cell('balance') === '' ? null : self::money($cell('balance')),
            ];
        }

        $state = 'none';
        if (isset($at['balance']) && count($lines) > 1) {
            $down = self::broken($lines);
            $up = self::broken(array_reverse($lines));
            if ($up < $down || ($up === $down && $lines[0]['date'] > end($lines)['date'])) {
                $lines = array_reverse($lines); // newest first in the file
            }
            $state = min($down, $up) === 0 ? 'ok' : 'wrong';
        } elseif (count($lines) > 1 && $lines[0]['date'] > end($lines)['date']) {
            $lines = array_reverse($lines);
        }

        $seen = [];
        foreach ($lines as &$l) {
            $base = implode('|', [$l['date'], $l['in'], $l['out'], self::norm($l['description']), self::norm($l['reference'])]);
            $seen[$base] = ($seen[$base] ?? 0) + 1; // two equal lines on one day are two real movements
            $l['fingerprint'] = hash('sha256', $base.'|'.$seen[$base]);
        }

        return ['lines' => $lines, 'skipped' => $skipped, 'balance' => $state];
    }

    /** How many lines do not follow from the balance before them. */
    private static function broken(array $lines): int
    {
        $bad = 0;
        $before = null;
        foreach ($lines as $l) {
            if ($l['balance'] !== null && $before !== null && bccomp(bcsub(bcadd($before, $l['in'], 2), $l['out'], 2), $l['balance'], 2) !== 0) {
                $bad++;
            }
            $before = $l['balance'] ?? $before;
        }

        return $bad;
    }

    /** '' and '-' are zero, unreadable text is null. Negative for brackets, a minus sign or a trailing Dr. */
    public static function money(string $v): ?string
    {
        $v = self::digits($v);
        $v = (string) preg_replace('/(bdt|tk\.?|৳|,|\s|\x{00A0})/iu', '', $v);
        if ($v === '' || preg_match('/^[-–—]+$/u', $v)) {
            return '0.00';
        }
        if (! preg_match('/^(\()?([-–−+])?(\d+)(?:\.(\d+))?(\))?(-)?(cr|dr)?\.?$/iu', $v, $m)) {
            return null;
        }
        $n = bcadd($m[3].'.'.substr(($m[4] ?? '').'000', 0, 3), '0.005', 2); // round half up at two places
        $minus = ($m[1] ?? '') !== '' || in_array($m[2] ?? '', ['-', '–', '−'], true) || ($m[6] ?? '') !== '' || strtolower($m[7] ?? '') === 'dr';

        return $minus && bccomp($n, '0', 2) > 0 ? '-'.$n : $n;
    }

    /** Y-m-d, or null. Reads 02/01/2027, 2-Jan-27, 2027-01-02, Jan 2, 2027, an Excel day number, and ignores a time behind it. */
    public static function date(string $v, string $order): ?string
    {
        $v = trim(self::digits($v));
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) { // Excel stores a date as days since 1899-12-30
            $d = (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $v.' days');

            return $d->format('Y') >= 2000 && $d->format('Y') < 2100 ? $d->format('Y-m-d') : null;
        }
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        if (preg_match('/^(\d{4})[\/\-. ](\d{1,2})[\/\-. ](\d{1,2})(?=\D|$)/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-. ]*([a-z]{3})[a-z]*[\/\-., ]*(\d{4}|\d{2})(?=\D|$)/i', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[3], $months[strtolower($m[2])] ?? 0, (int) $m[1]];
        } elseif (preg_match('/^([a-z]{3})[a-z]*[\/\-. ]*(\d{1,2})[\/\-., ]+(\d{4}|\d{2})(?=\D|$)/i', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[3], $months[strtolower($m[1])] ?? 0, (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})[\/\-. ](\d{1,2})[\/\-. ](\d{4}|\d{2})(?=\D|$)/', $v, $m)) {
            [$y, $mo, $d] = $order === 'mdy' ? [(int) $m[3], (int) $m[1], (int) $m[2]] : [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return null;
        }
        $y += $y < 100 ? 2000 : 0;

        return $y >= 2000 && $y < 2100 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    private static function digits(string $v): string
    {
        return strtr($v, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
