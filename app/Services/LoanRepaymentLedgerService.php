<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PaymentChannel;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LoanRepaymentLedgerService
{
    /**
     * Normalize a payment method / channel slug into a display label and canonical key.
     */
    public function resolveMethodMeta(?string $rawMethod, Collection $channelsBySlug): array
    {
        $slug = strtolower(trim((string) $rawMethod));

        if ($slug === '' || $slug === 'manual_settlement') {
            return [
                'key'   => 'manual_settlement',
                'label' => 'Manual Mark-Paid',
            ];
        }

        if ($channelsBySlug->has($slug)) {
            $ch = $channelsBySlug->get($slug);
            return [
                'key'   => $slug,
                'label' => $ch->name ?: strtoupper($slug),
            ];
        }

        $label = match ($slug) {
            'cash'                           => 'Cash',
            'momo', 'mobile_money', 'mobile' => 'Mobile Money (MoMo)',
            'bank'                           => 'Bank Transfer',
            'supplier_offset', 'goods_exchange' => 'Goods Exchange / Offset',
            default                          => ucwords(str_replace(['_', '-'], ' ', $slug)),
        };

        $key = match ($slug) {
            'mobile_money', 'mobile' => 'momo',
            'goods_exchange'         => 'supplier_offset',
            default                  => $slug,
        };

        return [
            'key'   => $key,
            'label' => $label,
        ];
    }

    /**
     * Fetch active payment channels indexed by lowercase slug.
     */
    public function getChannelsBySlug(): Collection
    {
        return PaymentChannel::query()
            ->get(['name', 'slug', 'is_active'])
            ->keyBy(fn ($c) => strtolower((string) $c->slug));
    }

    /**
     * Return selectable customers and suppliers for the top party picker.
     */
    public function getSelectableParties(): array
    {
        $loansByCustomer = Loan::query()
            ->whereNotNull('customer_id')
            ->selectRaw('customer_id, COUNT(*) as loans_count, SUM(amount) as total_amount')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $loansBySupplier = Loan::query()
            ->whereNotNull('supplier_id')
            ->selectRaw('supplier_id, COUNT(*) as loans_count, SUM(amount) as total_amount')
            ->groupBy('supplier_id')
            ->get()
            ->keyBy('supplier_id');

        $options = [];

        foreach (Customer::orderBy('name')->get(['id', 'name', 'phone']) as $c) {
            $meta = $loansByCustomer->get($c->id);
            $count = (int) ($meta->loans_count ?? 0);
            $options[] = [
                'key'         => "customer:{$c->id}",
                'party_type'  => 'customer',
                'party_id'    => (int) $c->id,
                'name'        => $c->name,
                'phone'       => $c->phone,
                'loans_count' => $count,
                'label'       => $c->name . ' (Customer' . ($count > 0 ? " • {$count} loan" . ($count === 1 ? '' : 's') : '') . ')',
            ];
        }

        foreach (Supplier::orderBy('name')->get(['id', 'name', 'phone']) as $s) {
            $meta = $loansBySupplier->get($s->id);
            $count = (int) ($meta->loans_count ?? 0);
            $options[] = [
                'key'         => "supplier:{$s->id}",
                'party_type'  => 'supplier',
                'party_id'    => (int) $s->id,
                'name'        => $s->name,
                'phone'       => $s->phone,
                'loans_count' => $count,
                'label'       => $s->name . ' (Supplier' . ($count > 0 ? " • {$count} loan" . ($count === 1 ? '' : 's') : '') . ')',
            ];
        }

        // Prioritize parties who actually have loans, then alphabetical
        usort($options, function ($a, $b) {
            if (($a['loans_count'] > 0) !== ($b['loans_count'] > 0)) {
                return $b['loans_count'] <=> $a['loans_count'];
            }
            return strcasecmp($a['name'], $b['name']);
        });

        return $options;
    }

    /**
     * Build the all-time directory of every customer/supplier who has loans.
     */
    public function getPartyDirectory(array $filters = []): array
    {
        $typeFilter   = strtolower(trim((string) ($filters['dir_type'] ?? 'all')));
        $statusFilter = strtolower(trim((string) ($filters['dir_status'] ?? 'all')));
        $search       = strtolower(trim((string) ($filters['dir_q'] ?? '')));

        $loans = Loan::query()
            ->with(['customer:id,name,phone,email', 'supplier:id,name,phone,email'])
            ->withSum('payments', 'amount')
            ->orderBy('loan_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $paymentStats = LoanPayment::query()
            ->selectRaw('loan_id, COUNT(*) as payments_count, MAX(payment_date) as last_payment_date')
            ->groupBy('loan_id')
            ->get()
            ->keyBy('loan_id');

        $today = Carbon::today();
        $buckets = [];

        foreach ($loans as $loan) {
            $partyType = null;
            $partyModel = null;

            if ($loan->customer_id && ($loan->type === 'given' || !$loan->supplier_id)) {
                $partyType = 'customer';
                $partyModel = $loan->customer;
            } elseif ($loan->supplier_id) {
                $partyType = 'supplier';
                $partyModel = $loan->supplier;
            }

            if (!$partyType || !$partyModel) {
                continue;
            }

            $key = "{$partyType}:{$partyModel->id}";
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'key'                    => $key,
                    'party_type'             => $partyType,
                    'party_id'               => (int) $partyModel->id,
                    'name'                   => $partyModel->name,
                    'phone'                  => $partyModel->phone,
                    'email'                  => $partyModel->email,
                    'loan_type'              => $partyType === 'customer' ? 'given' : 'taken',
                    'loans_count'            => 0,
                    'pending_count'          => 0,
                    'paid_count'             => 0,
                    'overdue_count'          => 0,
                    'payments_count'         => 0,
                    'total_principal'        => 0.0,
                    'total_recorded_paid'    => 0.0,
                    'total_manual_adjusted'  => 0.0,
                    'total_settled'          => 0.0,
                    'remaining_balance'      => 0.0,
                    'overdue_balance'        => 0.0,
                    'progress_pct'           => 0.0,
                    'last_loan_date'         => null,
                    'last_payment_date'      => null,
                    'last_activity_date'     => null,
                ];
            }

            $principal = (float) ($loan->amount ?? 0);
            $recordedPaid = (float) ($loan->payments_sum_amount ?? 0);
            $manualAdj = ($loan->status === 'paid' && ($principal - $recordedPaid) > Loan::TOLERANCE)
                ? round($principal - $recordedPaid, 2)
                : 0.0;
            $settled = min($principal, round($recordedPaid + $manualAdj, 2));
            $remaining = max(0.0, round($principal - $recordedPaid - $manualAdj, 2));
            $isPaid = $loan->status === 'paid' || $remaining <= Loan::TOLERANCE;
            $isOverdue = !$isPaid && $loan->due_date && Carbon::parse($loan->due_date)->lt($today);

            $pMeta = $paymentStats->get($loan->id);
            $loanDateStr = optional($loan->loan_date)->toDateString();
            $lastPayStr = $pMeta && $pMeta->last_payment_date
                ? Carbon::parse($pMeta->last_payment_date)->toDateString()
                : null;

            $b = &$buckets[$key];
            $b['loans_count']++;
            $b['pending_count'] += $isPaid ? 0 : 1;
            $b['paid_count'] += $isPaid ? 1 : 0;
            $b['overdue_count'] += $isOverdue ? 1 : 0;
            $b['payments_count'] += (int) ($pMeta->payments_count ?? 0);
            $b['total_principal'] = round($b['total_principal'] + $principal, 2);
            $b['total_recorded_paid'] = round($b['total_recorded_paid'] + $recordedPaid, 2);
            $b['total_manual_adjusted'] = round($b['total_manual_adjusted'] + $manualAdj, 2);
            $b['total_settled'] = round($b['total_settled'] + $settled, 2);
            $b['remaining_balance'] = round($b['remaining_balance'] + $remaining, 2);
            if ($isOverdue) {
                $b['overdue_balance'] = round($b['overdue_balance'] + $remaining, 2);
            }

            if ($loanDateStr && (!$b['last_loan_date'] || $loanDateStr > $b['last_loan_date'])) {
                $b['last_loan_date'] = $loanDateStr;
            }
            if ($lastPayStr && (!$b['last_payment_date'] || $lastPayStr > $b['last_payment_date'])) {
                $b['last_payment_date'] = $lastPayStr;
            }
            $latestHere = max(array_filter([$loanDateStr, $lastPayStr]) ?: ['']);
            if ($latestHere && (!$b['last_activity_date'] || $latestHere > $b['last_activity_date'])) {
                $b['last_activity_date'] = $latestHere;
            }
            unset($b);
        }

        $allRows = collect($buckets)->map(function (array $row) {
            $row['progress_pct'] = $row['total_principal'] > 0
                ? min(100.0, round(($row['total_settled'] / $row['total_principal']) * 100, 1))
                : 0.0;
            return $row;
        });

        // Global all-time KPIs across all parties
        $overview = [
            'parties_count'       => $allRows->count(),
            'active_debt_parties' => $allRows->where('remaining_balance', '>', Loan::TOLERANCE)->count(),
            'overdue_parties'     => $allRows->where('overdue_count', '>', 0)->count(),
            'total_principal'     => round((float) $allRows->sum('total_principal'), 2),
            'total_paid'          => round((float) $allRows->sum('total_recorded_paid'), 2),
            'total_remaining'     => round((float) $allRows->sum('remaining_balance'), 2),
        ];

        $filtered = $allRows->filter(function (array $row) use ($typeFilter, $statusFilter, $search) {
            if ($typeFilter !== 'all' && $typeFilter !== '' && $row['party_type'] !== $typeFilter) {
                return false;
            }
            if ($statusFilter === 'pending' && $row['remaining_balance'] <= Loan::TOLERANCE) {
                return false;
            }
            if ($statusFilter === 'paid' && $row['remaining_balance'] > Loan::TOLERANCE) {
                return false;
            }
            if ($statusFilter === 'overdue' && $row['overdue_count'] <= 0) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(trim(($row['name'] ?? '') . ' ' . ($row['phone'] ?? '') . ' ' . ($row['email'] ?? '')));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }
            return true;
        })->sort(function ($a, $b) {
            // Active outstanding balance first, then recent activity, then name
            $cmpRem = $b['remaining_balance'] <=> $a['remaining_balance'];
            if ($cmpRem !== 0) {
                return $cmpRem;
            }
            $cmpAct = strcmp((string) ($b['last_activity_date'] ?? ''), (string) ($a['last_activity_date'] ?? ''));
            if ($cmpAct !== 0) {
                return $cmpAct;
            }
            return strcasecmp($a['name'], $b['name']);
        })->values();

        return [
            'overview' => $overview,
            'rows'     => $filtered,
        ];
    }

    /**
     * Build the full single-page loan & repayment ledger for one customer or supplier.
     * Defaults to all-time history when $filters['from'] and $filters['to'] are omitted.
     */
    public function buildPartyLedger(string $partyType, int $partyId, array $filters = []): array
    {
        $partyType = $partyType === 'supplier' ? 'supplier' : 'customer';
        $party = $partyType === 'customer'
            ? Customer::findOrFail($partyId)
            : Supplier::findOrFail($partyId);

        $from   = !empty($filters['from']) ? Carbon::parse($filters['from'])->toDateString() : null;
        $to     = !empty($filters['to']) ? Carbon::parse($filters['to'])->toDateString() : null;
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $statusFilter = in_array($filters['status'] ?? 'all', ['pending', 'paid'], true)
            ? $filters['status']
            : 'all';
        $loanIdFilter = !empty($filters['loan_id']) ? (int) $filters['loan_id'] : null;

        $channelsBySlug = $this->getChannelsBySlug();

        $baseQuery = Loan::query()
            ->when(
                $partyType === 'customer',
                fn ($q) => $q->where('customer_id', $partyId),
                fn ($q) => $q->where('supplier_id', $partyId)
            )
            ->with([
                'payments' => fn ($q) => $q->with(['user:id,name', 'sale:id,total_amount,sale_date'])->orderBy('payment_date')->orderBy('id'),
                'sale:id,total_amount,amount_paid,sale_date,payment_channel',
                'purchase:id,total_amount,amount_paid,purchase_date,payment_channel',
            ])
            ->orderBy('loan_date', 'asc')
            ->orderBy('id', 'asc');

        $allPartyLoans = $baseQuery->get();

        // Filter loans by status and specific loan_id (for dropdown focus)
        $scopedLoans = $allPartyLoans->filter(function (Loan $loan) use ($statusFilter, $loanIdFilter) {
            if ($loanIdFilter && (int) $loan->id !== $loanIdFilter) {
                return false;
            }
            if ($statusFilter !== 'all' && $loan->status !== $statusFilter) {
                return false;
            }
            return true;
        })->values();

        $today = Carbon::today();
        $isDateFiltered = $from !== null || $to !== null;

        $openingPrincipal = 0.0;
        $openingPaid = 0.0;
        $openingManualAdj = 0.0;

        $rawEvents = [];
        $loansBreakdown = [];
        $methodTotals = [];

        foreach ($scopedLoans as $loan) {
            $principal = round((float) ($loan->amount ?? 0), 2);
            $loanDateStr = optional($loan->loan_date)->toDateString() ?? now()->toDateString();
            $dueDateStr = optional($loan->due_date)->toDateString();

            // Origin context (Sale / Purchase / Manual)
            $originLabel = 'Manual Loan';
            $originUrl = null;
            $originTotal = null;
            $upfrontPaid = null;

            if ($loan->sale) {
                $originLabel = 'Sale #' . $loan->sale->id;
                $originUrl = route('sales.show', $loan->sale->id);
                $originTotal = round((float) ($loan->sale->total_amount ?? 0), 2);
                $upfrontPaid = max(0.0, round($originTotal - $principal, 2));
            } elseif ($loan->purchase) {
                $originLabel = 'Purchase #' . $loan->purchase->id;
                $originUrl = route('purchases.show', $loan->purchase->id);
                $originTotal = round((float) ($loan->purchase->total_amount ?? 0), 2);
                $upfrontPaid = max(0.0, round($originTotal - $principal, 2));
            }

            // Include loan if within upper date bound (or all-time)
            $loanAfterTo = $to && $loanDateStr > $to;
            $loanBeforeFrom = $from && $loanDateStr < $from;

            if (!$loanAfterTo) {
                if ($loanBeforeFrom) {
                    $openingPrincipal = round($openingPrincipal + $principal, 2);
                } else {
                    $rawEvents[] = [
                        'sort_date'        => $loanDateStr,
                        'sort_order'       => 2,
                        'model_id'         => (int) $loan->id,
                        'entry_type'       => 'Loan Issued',
                        'event_kind'       => 'loan',
                        'loan_id'          => (int) $loan->id,
                        'loan_label'       => 'Loan #' . $loan->id,
                        'origin_label'     => $originLabel,
                        'origin_url'       => $originUrl,
                        'principal_amount' => $principal,
                        'payment_amount'   => 0.0,
                        'method_key'       => 'loan',
                        'method_label'     => '—',
                        'recorded_by'      => 'System',
                        'notes'            => trim((string) ($loan->notes ?? '')),
                        'payment_sale_id'  => null,
                        'payment_sale_url' => null,
                    ];
                }
            }

            $allPaymentsOnLoan = 0.0;
            $priorPaidOnLoan = 0.0;
            $periodPaidOnLoan = 0.0;
            $loanRunningPaid = 0.0;
            $loanPaymentsDetail = [];

            foreach ($loan->payments as $payment) {
                $payAmt = round((float) ($payment->amount ?? 0), 2);
                $payDateStr = optional($payment->payment_date)->toDateString() ?? $loanDateStr;
                $allPaymentsOnLoan = round($allPaymentsOnLoan + $payAmt, 2);
                $loanRunningPaid = round($loanRunningPaid + $payAmt, 2);

                $methodMeta = $this->resolveMethodMeta($payment->method, $channelsBySlug);

                $payAfterTo = $to && $payDateStr > $to;
                $payBeforeFrom = $from && $payDateStr < $from;

                if (!$payAfterTo) {
                    if ($payBeforeFrom) {
                        $openingPaid = round($openingPaid + $payAmt, 2);
                        $priorPaidOnLoan = round($priorPaidOnLoan + $payAmt, 2);
                    } else {
                        $periodPaidOnLoan = round($periodPaidOnLoan + $payAmt, 2);

                        // Accumulate method breakdown for in-scope payments
                        $mKey = $methodMeta['key'];
                        if (!isset($methodTotals[$mKey])) {
                            $methodTotals[$mKey] = [
                                'key'          => $mKey,
                                'label'        => $methodMeta['label'],
                                'count'        => 0,
                                'total_amount' => 0.0,
                                'share_pct'    => 0.0,
                            ];
                        }
                        $methodTotals[$mKey]['count']++;
                        $methodTotals[$mKey]['total_amount'] = round($methodTotals[$mKey]['total_amount'] + $payAmt, 2);

                        $rawEvents[] = [
                            'sort_date'        => $payDateStr,
                            'sort_order'       => 3,
                            'model_id'         => (int) $payment->id,
                            'entry_type'       => 'Payment',
                            'event_kind'       => 'payment',
                            'loan_id'          => (int) $loan->id,
                            'loan_label'       => 'Loan #' . $loan->id,
                            'origin_label'     => $originLabel,
                            'origin_url'       => $originUrl,
                            'principal_amount' => 0.0,
                            'payment_amount'   => $payAmt,
                            'method_key'       => $methodMeta['key'],
                            'method_label'     => $methodMeta['label'],
                            'recorded_by'      => $payment->user->name ?? 'System',
                            'notes'            => trim((string) ($payment->notes ?? '')),
                            'payment_sale_id'  => $payment->sale_id ? (int) $payment->sale_id : null,
                            'payment_sale_url' => $payment->sale_id ? route('sales.show', $payment->sale_id) : null,
                        ];
                    }
                }

                // Store per-loan payment list (show in-scope payments inside the loan card)
                if (!$payAfterTo && !$payBeforeFrom) {
                    $loanPaymentsDetail[] = [
                        'id'               => (int) $payment->id,
                        'date'             => $payDateStr,
                        'amount'           => $payAmt,
                        'method_key'       => $methodMeta['key'],
                        'method_label'     => $methodMeta['label'],
                        'recorded_by'      => $payment->user->name ?? 'System',
                        'notes'            => trim((string) ($payment->notes ?? '')),
                        'sale_id'          => $payment->sale_id ? (int) $payment->sale_id : null,
                        'sale_url'         => $payment->sale_id ? route('sales.show', $payment->sale_id) : null,
                        'running_paid'     => $loanRunningPaid,
                        'running_remaining'=> max(0.0, round($principal - $loanRunningPaid, 2)),
                    ];
                }
            }

            // Handle loans manually closed via markPaid() with no corresponding LoanPayment row
            $manualAdjAll = ($loan->status === 'paid' && ($principal - $allPaymentsOnLoan) > Loan::TOLERANCE)
                ? round($principal - $allPaymentsOnLoan, 2)
                : 0.0;

            $priorManualAdjOnLoan = 0.0;
            $manualAdjInPeriod = 0.0;
            if ($manualAdjAll > 0 && !$loanAfterTo) {
                $manualDateStr = optional($loan->updated_at)->toDateString() ?: $loanDateStr;
                if ($to && $manualDateStr > $to) {
                    $manualDateStr = $loanDateStr;
                }
                if ($from && $manualDateStr < $from) {
                    $openingManualAdj = round($openingManualAdj + $manualAdjAll, 2);
                    $priorManualAdjOnLoan = $manualAdjAll;
                } else {
                    $manualAdjInPeriod = $manualAdjAll;
                    $rawEvents[] = [
                        'sort_date'        => $manualDateStr,
                        'sort_order'       => 4,
                        'model_id'         => (int) $loan->id,
                        'entry_type'       => 'Manual Settlement',
                        'event_kind'       => 'manual',
                        'loan_id'          => (int) $loan->id,
                        'loan_label'       => 'Loan #' . $loan->id,
                        'origin_label'     => $originLabel,
                        'origin_url'       => $originUrl,
                        'principal_amount' => 0.0,
                        'payment_amount'   => $manualAdjAll,
                        'method_key'       => 'manual_settlement',
                        'method_label'     => 'Manual Mark-Paid',
                        'recorded_by'      => 'Admin',
                        'notes'            => 'Marked as paid manually without payment record',
                        'payment_sale_id'  => null,
                        'payment_sale_url' => null,
                    ];
                }
            }

            // Include loan in breakdown unless it happened strictly after $to
            if (!$loanAfterTo) {
                $settledAll = min($principal, round($allPaymentsOnLoan + $manualAdjAll, 2));
                $remainingAll = max(0.0, round($principal - $allPaymentsOnLoan - $manualAdjAll, 2));
                $isPaid = $loan->status === 'paid' || $remainingAll <= Loan::TOLERANCE;
                $dueCarbon = $loan->due_date ? Carbon::parse($loan->due_date) : null;
                $dueDiff = $dueCarbon ? $today->diffInDays($dueCarbon, false) : null;
                $isOverdue = !$isPaid && $dueCarbon && $dueCarbon->lt($today);

                $loansBreakdown[] = [
                    'id'                => (int) $loan->id,
                    'loan_label'        => 'Loan #' . $loan->id,
                    'type'              => $loan->type,
                    'loan_date'         => $loanDateStr,
                    'due_date'          => $dueDateStr,
                    'origin_label'      => $originLabel,
                    'origin_url'        => $originUrl,
                    'origin_total'      => $originTotal,
                    'upfront_paid'      => $upfrontPaid,
                    'principal'         => $principal,
                    'prior_paid'        => $priorPaidOnLoan,
                    'prior_manual_adj'  => $priorManualAdjOnLoan,
                    'prior_settled'     => round($priorPaidOnLoan + $priorManualAdjOnLoan, 2),
                    'period_paid'       => $periodPaidOnLoan,
                    'recorded_paid'     => $allPaymentsOnLoan,
                    'manual_adjustment' => $manualAdjInPeriod,
                    'manual_adj_total'  => $manualAdjAll,
                    'settled_total'     => $settledAll,
                    'remaining'         => $remainingAll,
                    'progress_pct'      => $principal > 0 ? min(100.0, round(($settledAll / $principal) * 100, 1)) : 0.0,
                    'status'            => $isPaid ? 'paid' : 'pending',
                    'is_overdue'        => $isOverdue,
                    'due_diff'          => $dueDiff,
                    'overdue_days'      => $isOverdue && $dueDiff !== null ? abs($dueDiff) : 0,
                    'notes'             => trim((string) ($loan->notes ?? '')),
                    'payments_count'    => count($loanPaymentsDetail),
                    'payments'          => $loanPaymentsDetail,
                ];
            }
        }

        // Prepend Opening Balance row if date-filtered and prior balance/activity exists
        $openingBalance = round($openingPrincipal - $openingPaid - $openingManualAdj, 2);
        if ($from && abs($openingBalance) > Loan::TOLERANCE) {
            array_unshift($rawEvents, [
                'sort_date'        => $from,
                'sort_order'       => 1,
                'model_id'         => 0,
                'entry_type'       => 'Opening Balance',
                'event_kind'       => 'opening',
                'loan_id'          => null,
                'loan_label'       => 'Prior Balance',
                'origin_label'     => 'Before ' . $from,
                'origin_url'       => null,
                'principal_amount' => $openingBalance > 0 ? $openingBalance : 0.0,
                'payment_amount'   => $openingBalance < 0 ? abs($openingBalance) : 0.0,
                'method_key'       => 'opening',
                'method_label'     => 'Carried Forward',
                'recorded_by'      => 'System',
                'notes'            => 'Net unpaid balance carried forward prior to ' . $from,
                'payment_sale_id'  => null,
                'payment_sale_url' => null,
            ]);
        }

        // Sort ledger chronologically: date ASC, sort_order ASC, model_id ASC
        usort($rawEvents, function ($a, $b) {
            $d = strcmp($a['sort_date'], $b['sort_date']);
            if ($d !== 0) {
                return $d;
            }
            $s = $a['sort_order'] <=> $b['sort_order'];
            if ($s !== 0) {
                return $s;
            }
            return $a['model_id'] <=> $b['model_id'];
        });

        // Compute running balance and cumulative paid %
        $runningPrincipal = 0.0;
        $runningPaid = 0.0;
        $runningBalance = 0.0;
        $ledgerEvents = [];

        foreach ($rawEvents as $ev) {
            $runningPrincipal = round($runningPrincipal + $ev['principal_amount'], 2);
            $runningPaid = round($runningPaid + $ev['payment_amount'], 2);
            $runningBalance = round($runningBalance + $ev['principal_amount'] - $ev['payment_amount'], 2);

            $ev['running_principal'] = $runningPrincipal;
            $ev['running_paid']      = $runningPaid;
            $ev['running_balance']   = max(0.0, $runningBalance);
            $ev['raw_balance']       = $runningBalance;
            $ev['cumulative_pct']    = $runningPrincipal > 0
                ? min(100.0, round(($runningPaid / $runningPrincipal) * 100, 1))
                : 0.0;

            $ledgerEvents[] = $ev;
        }

        // Finalize method breakdown percentages
        $totalPaymentsOnly = (float) collect($methodTotals)->sum('total_amount');
        $methodBreakdown = collect($methodTotals)
            ->map(function (array $item) use ($totalPaymentsOnly) {
                $item['share_pct'] = $totalPaymentsOnly > 0
                    ? round(($item['total_amount'] / $totalPaymentsOnly) * 100, 1)
                    : 0.0;
                return $item;
            })
            ->sortByDesc('total_amount')
            ->values()
            ->all();

        // Compute summary KPIs
        $loansCollection = collect($loansBreakdown);
        $eventsCollection = collect($ledgerEvents);
        $paymentEvents = $eventsCollection->where('event_kind', 'payment');

        $totalPrincipalInScope = round((float) $loansCollection->sum('principal'), 2);
        $totalPriorPaid = round((float) $loansCollection->sum('prior_paid'), 2);
        $totalPeriodPaid = round((float) $loansCollection->sum('period_paid'), 2);
        $totalRecordedPaidAll = round((float) $loansCollection->sum('recorded_paid'), 2);
        $totalManualAdjAll = round((float) $loansCollection->sum('manual_adj_total'), 2);
        $totalSettledAll = round((float) $loansCollection->sum('settled_total'), 2);
        $totalRemaining = round((float) $loansCollection->sum('remaining'), 2);

        $firstLoanDate = $loansCollection->min('loan_date');
        $lastPaymentDate = $paymentEvents->max('sort_date');
        $daysSinceLastPayment = $lastPaymentDate
            ? Carbon::parse($lastPaymentDate)->diffInDays($today)
            : null;

        $paymentsCount = $paymentEvents->count();
        $averagePayment = $paymentsCount > 0
            ? round($totalPeriodPaid / $paymentsCount, 2)
            : 0.0;

        $pendingLoans = $loansCollection->where('status', 'pending');
        $paidLoans = $loansCollection->where('status', 'paid');
        $overdueLoans = $loansCollection->where('is_overdue', true);

        $summary = [
            'is_all_time'             => !$isDateFiltered,
            'opening_balance'         => $openingBalance,
            'total_principal'         => $totalPrincipalInScope,
            'ledger_principal'        => round((float) $eventsCollection->sum('principal_amount'), 2),
            'prior_paid'              => $totalPriorPaid,
            'period_paid'             => $totalPeriodPaid,
            'total_recorded_paid'     => $totalRecordedPaidAll,
            'total_manual_adjustment' => $totalManualAdjAll,
            'total_settled'           => $totalSettledAll,
            'remaining_balance'       => $totalRemaining,
            'progress_pct'            => $totalPrincipalInScope > 0
                ? min(100.0, round(($totalSettledAll / $totalPrincipalInScope) * 100, 1))
                : 0.0,
            'loans_count'             => $loansCollection->count(),
            'pending_loans_count'     => $pendingLoans->count(),
            'paid_loans_count'        => $paidLoans->count(),
            'overdue_loans_count'     => $overdueLoans->count(),
            'overdue_amount'          => round((float) $overdueLoans->sum('remaining'), 2),
            'payments_count'          => $paymentsCount,
            'average_payment'         => $averagePayment,
            'first_loan_date'         => $firstLoanDate,
            'last_payment_date'       => $lastPaymentDate,
            'days_since_last_payment' => $daysSinceLastPayment,
        ];

        $paymentChannels = PaymentChannel::where('is_active', true)->orderBy('name')->get();
        if ($paymentChannels->isEmpty()) {
            $paymentChannels = collect([
                (object) ['slug' => 'cash', 'name' => 'Cash'],
                (object) ['slug' => 'momo', 'name' => 'Mobile Money (MoMo)'],
                (object) ['slug' => 'bank', 'name' => 'Bank Transfer'],
            ]);
        }

        // Unfiltered pending loans for quick-pay modal (in case user is viewing filtered scope)
        $payableLoans = $allPartyLoans
            ->filter(fn (Loan $l) => $l->status === 'pending' && $l->remaining > Loan::TOLERANCE)
            ->map(fn (Loan $l) => [
                'id'        => (int) $l->id,
                'label'     => 'Loan #' . $l->id . ($l->sale_id ? " (Sale #{$l->sale_id})" : ($l->purchase_id ? " (Purchase #{$l->purchase_id})" : '')),
                'loan_date' => optional($l->loan_date)->toDateString(),
                'amount'    => round((float) $l->amount, 2),
                'paid'      => round((float) $l->payments->sum('amount'), 2),
                'remaining' => round((float) $l->remaining, 2),
            ])
            ->values();

        return [
            'party_type'        => $partyType,
            'party'             => $party,
            'filters'           => [
                'from'    => $from,
                'to'      => $to,
                'status'  => $statusFilter,
                'loan_id' => $loanIdFilter,
            ],
            'summary'           => $summary,
            'method_breakdown'  => $methodBreakdown,
            'ledger_events'     => $ledgerEvents,
            'loans_breakdown'   => $loansBreakdown,
            'all_party_loans'   => $allPartyLoans,
            'payable_loans'     => $payableLoans,
            'total_account_debt'=> round((float) $payableLoans->sum('remaining'), 2),
            'payment_channels'  => $paymentChannels,
        ];
    }
}
