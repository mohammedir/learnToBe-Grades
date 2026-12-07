<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;

/** أرصدة رسوم الطلاب: المستحق (رسوم − خصومات) − المدفوع = المتبقي */
class FeeLedger
{
    /** يضيف لكل طالب: charged, discounted, paid (مجاميع من قاعدة البيانات مباشرة) */
    public static function withTotals(Builder $q): Builder
    {
        return $q->withSum(['charges as charged' => fn ($c) => $c->where('kind', 'charge')], 'amount')
            ->withSum(['charges as discounted' => fn ($c) => $c->where('kind', 'discount')], 'amount')
            ->withSum('payments as paid', 'amount');
    }

    public static function balance(Student $s): float
    {
        return round((float) $s->charged - (float) $s->discounted - (float) $s->paid, 2);
    }

    public static function due(Student $s): float
    {
        return round((float) $s->charged - (float) $s->discounted, 2);
    }

    /** كشف حساب طالب: حركات مرتبة زمنياً مع الرصيد بعد كل حركة */
    public static function statement(Student $student): array
    {
        $lines = collect();
        foreach ($student->charges()->with('creator')->get() as $c) {
            $lines->push(['date' => $c->due_date && $c->plan_id ? $c->due_date->copy() : $c->created_at, 'type' => $c->kind, 'text' => $c->description.($c->due_date && ! $c->plan_id ? ' (استحقاق '.$c->due_date->format('Y/m/d').')' : ''),
                'debit' => $c->kind === 'charge' ? $c->amount : 0, 'credit' => $c->kind === 'discount' ? $c->amount : 0, 'by' => $c->creator?->name, 'model' => $c]);
        }
        foreach ($student->payments()->with('recorder')->get() as $p) {
            $lines->push(['date' => $p->paid_at->copy()->setTimeFrom($p->created_at), 'type' => 'payment',
                'text' => 'دفعة '.$p->method_label.' – سند '.$p->receipt_no.($p->payer_name ? ' – '.$p->payer_name : ''),
                'debit' => 0, 'credit' => $p->amount, 'by' => $p->recorder?->name, 'model' => $p]);
        }
        $balance = 0;
        $rows = $lines->sortBy(fn ($l) => $l['date']->format('Y-m-d H:i:s').($l['type'] === 'payment' ? '1' : '0'))->values()
            ->map(function ($l) use (&$balance) {
                $balance = round($balance + $l['debit'] - $l['credit'], 2);

                return $l + ['balance' => $balance];
            });

        return ['rows' => $rows, 'debit' => $rows->sum('debit'), 'credit' => $rows->sum('credit'), 'balance' => $balance,
            'charged' => $lines->where('type', 'charge')->sum('debit'), 'discounted' => $lines->where('type', 'discount')->sum('credit'),
            'paid' => $lines->where('type', 'payment')->sum('credit')];
    }
}
