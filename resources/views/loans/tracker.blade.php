@extends('layouts.app')

@php
    $party = $ledger['party'] ?? null;
    $partyType = $ledger['party_type'] ?? null;
    $summary = $ledger['summary'] ?? null;
    $filters = $ledger['filters'] ?? ['from' => null, 'to' => null, 'status' => 'all', 'loan_id' => null];
    $pageTitle = $party ? "Loan Repayments — {$party->name}" : 'Loan Repayment Tracker';
    $fmt0 = fn ($n) => number_format((float) ($n ?? 0), 0);
    $fmt2 = fn ($n) => number_format((float) ($n ?? 0), 2);
@endphp

@section('title', $pageTitle)

@section('content')
<style>[x-cloak]{display:none!important}</style>

<div class="max-w-7xl mx-auto space-y-6"
     @if($ledger)
     x-data="{
         ledgerFilter: 'all',
         ledgerSearch: '',
         expandedLoans: {},
         payModalOpen: false,
         partyType: @js($partyType),
         payableLoans: @js($ledger['payable_loans']),
         totalAccountDebt: {{ (float) $ledger['total_account_debt'] }},
         selectedLoanId: @js(optional($ledger['payable_loans']->first())['id'] ?? ''),
         payAmount: '{{ number_format((float) ($ledger['total_account_debt']), 2, '.', '') }}',
         payDate: '{{ now()->toDateString() }}',
         payMethod: 'cash',
         payNotes: '',
         openPayModal(loanId = '', maxAmount = null) {
             if (this.partyType === 'customer') {
                 this.selectedLoanId = loanId ? String(loanId) : '';
                 const amt = maxAmount !== null ? parseFloat(maxAmount) : parseFloat(this.totalAccountDebt);
                 this.payAmount = (amt || 0).toFixed(2);
             } else {
                 const firstLoan = this.payableLoans[0] || null;
                 const targetId = loanId ? String(loanId) : (firstLoan ? String(firstLoan.id) : '');
                 this.selectedLoanId = targetId;
                 const match = this.payableLoans.find(l => String(l.id) === targetId);
                 const amt = maxAmount !== null ? parseFloat(maxAmount) : (match ? parseFloat(match.remaining) : 0);
                 this.payAmount = (amt || 0).toFixed(2);
             }
             this.payModalOpen = true;
         },
         onSupplierLoanChange() {
             const match = this.payableLoans.find(l => String(l.id) === String(this.selectedLoanId));
             if (match) {
                 this.payAmount = parseFloat(match.remaining).toFixed(2);
             }
         },
         currentMaxDebt() {
             if (this.partyType === 'customer') {
                 return this.totalAccountDebt;
             }
             const match = this.payableLoans.find(l => String(l.id) === String(this.selectedLoanId));
             return match ? parseFloat(match.remaining) : 0;
         },
         remainingAfterPay() {
             const max = this.currentMaxDebt();
             const amt = parseFloat(this.payAmount) || 0;
             return Math.max(0, max - amt).toFixed(2);
         },
         formAction() {
             if (this.partyType === 'customer') {
                 return @js(route('customers.pay-loans', $party->id));
             }
             const base = @js(url('/loans'));
             return `${base}/${this.selectedLoanId}/payments`;
         },
         toggleLoan(id) {
             this.expandedLoans[id] = !this.expandedLoans[id];
         },
         matchesLedgerRow(kind, methodKey, text) {
             if (this.ledgerFilter === 'loans' && kind !== 'loan' && kind !== 'opening') return false;
             if (this.ledgerFilter === 'payments' && kind !== 'payment' && kind !== 'manual') return false;
             if (this.ledgerFilter.startsWith('method:')) {
                 const wanted = this.ledgerFilter.replace('method:', '');
                 if (methodKey !== wanted) return false;
             }
             if (this.ledgerSearch.trim() !== '') {
                 const q = this.ledgerSearch.trim().toLowerCase();
                 if (!String(text).toLowerCase().includes(q)) return false;
             }
             return true;
         }
     }"
     @endif
>

    {{-- Top Header & Action Bar --}}
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-slate-100 tracking-tight flex items-center gap-2">
                    <i data-lucide="file-spreadsheet" class="w-6 h-6 text-indigo-600 dark:text-indigo-400"></i>
                    <span>Loan Repayment Tracker</span>
                </h1>
                @if($ledger)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $summary['is_all_time'] ? 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/60' : 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60' }}">
                        <i data-lucide="calendar" class="w-3 h-3"></i>
                        @if($summary['is_all_time'])
                            <span>All Time</span>
                        @else
                            <span>{{ $filters['from'] ?: 'Start' }} &rarr; {{ $filters['to'] ?: 'Today' }}</span>
                        @endif
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/60">
                        All-Time Directory
                    </span>
                @endif
            </div>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                See how any customer or supplier took and repaid their loans on one page, starting from all-time history, with live-formula Excel exports.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('loans.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-lg shadow-2xs hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 text-slate-400"></i>
                <span>All Loans</span>
            </a>

            @if($ledger)
                <a href="{{ route('loans.tracker') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-lg shadow-2xs hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                    <i data-lucide="users" class="w-3.5 h-3.5 text-slate-400"></i>
                    <span>All Parties</span>
                </a>

                @if($ledger['total_account_debt'] > 0.01)
                    <button type="button"
                            @click="openPayModal('', null)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow-sm transition-colors">
                        <i data-lucide="hand-coins" class="w-3.5 h-3.5"></i>
                        <span>{{ $partyType === 'customer' ? 'Receive Payment' : 'Record Repayment' }}</span>
                    </button>
                @endif

                <a href="{{ route('loans.tracker.export-excel', array_filter([
                        'party_type' => $partyType,
                        'party_id'   => $party->id,
                        'from'       => $filters['from'],
                        'to'         => $filters['to'],
                        'status'     => $filters['status'] !== 'all' ? $filters['status'] : null,
                        'loan_id'    => $filters['loan_id'],
                    ])) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-sm transition-colors">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    <span>Download Excel (Formulas)</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-800 dark:text-emerald-300 px-4 py-3 text-xs font-medium flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 flex-shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-800 dark:text-rose-300 px-4 py-3 text-xs font-medium flex items-center gap-2">
            <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 dark:text-rose-400 flex-shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-800 dark:text-rose-300 px-4 py-3 text-xs font-medium space-y-1">
            @foreach($errors->all() as $err)
                <div class="flex items-center gap-2">
                    <i data-lucide="alert-circle" class="w-3.5 h-3.5 flex-shrink-0"></i>
                    <span>{{ $err }}</span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Party Selector & Optional Date / Loan Scope Bar --}}
    <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-4 shadow-2xs">
        <form method="GET"
              action="{{ route('loans.tracker') }}"
              x-ref="trackerFilterForm"
              @tracker-party-selected.window="
                  const inp = $el.querySelector('input[name=party_key]');
                  if (inp && $event.detail && $event.detail.key) inp.value = $event.detail.key;
                  const loanSel = $el.querySelector('select[name=loan_id]');
                  if (loanSel) loanSel.value = '';
                  $nextTick(() => $el.submit());
              "
              class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">

            <div class="lg:col-span-4">
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                    Select Person (Customer or Supplier)
                </label>
                <x-searchable-select
                    name="party_key"
                    :options="$selectableParties"
                    value="{{ $selectedPartyKey }}"
                    label="label"
                    track="key"
                    placeholder="Choose Customer or Supplier..."
                    emit="tracker-party-selected"
                />
            </div>

            @if($ledger)
                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        From Date (Optional)
                    </label>
                    <input type="date" name="from" value="{{ $filters['from'] }}"
                           class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 rounded-lg text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        To Date (Optional)
                    </label>
                    <input type="date" name="to" value="{{ $filters['to'] }}"
                           class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 rounded-lg text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                        Loan Scope
                    </label>
                    <select name="loan_id"
                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 rounded-lg text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                        <option value="">All Loans ({{ $ledger['all_party_loans']->count() }})</option>
                        @foreach($ledger['all_party_loans'] as $optLoan)
                            <option value="{{ $optLoan->id }}" @selected((int) $filters['loan_id'] === (int) $optLoan->id)>
                                Loan #{{ $optLoan->id }} &bull; {{ $fmt0($optLoan->amount) }} RWF ({{ ucfirst($optLoan->status) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2 flex items-center gap-2">
                    <button type="submit"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-white bg-slate-900 dark:bg-slate-100 dark:text-slate-900 rounded-lg hover:bg-slate-800 dark:hover:bg-white transition-colors">
                        <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                        <span>Apply</span>
                    </button>
                    <a href="{{ route('loans.tracker', ['party_type' => $partyType, 'party_id' => $party->id]) }}"
                       class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-medium text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg transition-colors"
                       title="Reset to All Time">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            @else
                <div class="sm:col-span-1 lg:col-span-8 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400 pb-1">
                    <span>Pick any person above to open their full all-time loan &amp; repayment timeline, or click someone from the directory below.</span>
                </div>
            @endif
        </form>
    </div>

    @if(!$ledger)
        {{-- ===================================================================== --}}
        {{-- LANDING MODE: ALL-TIME PARTY DIRECTORY                                --}}
        {{-- ===================================================================== --}}
        @php
            $ov = $directory['overview'];
            $dirRows = $directory['rows'];
            $dirType = request('dir_type', 'all');
            $dirStatus = request('dir_status', 'all');
            $dirQ = request('dir_q', '');
        @endphp

        {{-- All-Time Global KPIs --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Parties with Loans</div>
                <div class="mt-1.5 text-xl font-bold font-mono tabular-nums text-slate-900 dark:text-slate-100">{{ $fmt0($ov['parties_count']) }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $fmt0($ov['active_debt_parties']) }} with active balance</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">All-Time Principal</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums text-slate-900 dark:text-slate-100">
                    <span>{{ $fmt0($ov['total_principal']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Customers &amp; suppliers combined</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">All-Time Repayments</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                    <span>{{ $fmt0($ov['total_paid']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Recorded loan installments</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Outstanding</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums text-rose-600 dark:text-rose-400">
                    <span>{{ $fmt0($ov['total_remaining']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Remaining across all parties</div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Overdue Parties</div>
                <div class="mt-1.5 text-xl font-bold font-mono tabular-nums {{ $ov['overdue_parties'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    {{ $fmt0($ov['overdue_parties']) }}
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Accounts past due date</div>
            </div>
        </div>

        {{-- Directory Filter + Table --}}
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl shadow-2xs overflow-hidden">
            <div class="p-4 border-b border-slate-200/80 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-slate-50/50 dark:bg-slate-800/30">
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach(['all' => 'All Parties', 'customer' => 'Customers (Given)', 'supplier' => 'Suppliers (Taken)'] as $tVal => $tLabel)
                        <a href="{{ route('loans.tracker', array_merge(request()->query(), ['dir_type' => $tVal])) }}"
                           class="px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $dirType === $tVal ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                            {{ $tLabel }}
                        </a>
                    @endforeach

                    <div class="h-4 w-px bg-slate-200 dark:bg-slate-700 mx-1"></div>

                    @foreach(['all' => 'All Balances', 'pending' => 'Has Balance', 'overdue' => 'Overdue', 'paid' => 'Settled'] as $sVal => $sLabel)
                        <a href="{{ route('loans.tracker', array_merge(request()->query(), ['dir_status' => $sVal])) }}"
                           class="px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $dirStatus === $sVal ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-2xs' : 'text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                            {{ $sLabel }}
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('loans.tracker') }}" class="flex items-center gap-2">
                    <input type="hidden" name="dir_type" value="{{ $dirType }}">
                    <input type="hidden" name="dir_status" value="{{ $dirStatus }}">
                    <div class="relative">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" name="dir_q" value="{{ $dirQ }}" placeholder="Filter name or phone..."
                               class="pl-8 pr-3 py-1.5 text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                    </div>
                    <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg">Search</button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] font-semibold uppercase tracking-wider whitespace-nowrap">
                            <th class="py-2.5 px-4">Counterparty</th>
                            <th class="py-2.5 px-3">Type</th>
                            <th class="py-2.5 px-3 text-center">Loans / Payments</th>
                            <th class="py-2.5 px-3 text-right">All-Time Principal</th>
                            <th class="py-2.5 px-3 text-right">All-Time Settled</th>
                            <th class="py-2.5 px-3 text-right">Remaining</th>
                            <th class="py-2.5 px-3">Last Payment</th>
                            <th class="py-2.5 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @forelse($dirRows as $row)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                                <td class="py-3 px-4">
                                    <a href="{{ route('loans.tracker', ['party_type' => $row['party_type'], 'party_id' => $row['party_id']]) }}"
                                       class="font-semibold text-slate-900 dark:text-slate-100 hover:text-indigo-600 dark:hover:text-indigo-400">
                                        {{ $row['name'] }}
                                    </a>
                                    @if($row['phone'])
                                        <div class="text-[11px] text-slate-400">{{ $row['phone'] }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    @if($row['party_type'] === 'customer')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60">
                                            Customer
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800/60">
                                            Supplier
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-200">
                                        {{ $row['loans_count'] }} loan{{ $row['loans_count'] === 1 ? '' : 's' }} &bull; {{ $row['payments_count'] }} pay
                                    </div>
                                    @if($row['overdue_count'] > 0)
                                        <span class="inline-flex items-center gap-1 mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400">
                                            {{ $row['overdue_count'] }} overdue
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                    {{ $fmt0($row['total_principal']) }} <span class="text-[10px] text-slate-400 font-sans">RWF</span>
                                </td>
                                <td class="py-3 px-3 text-right whitespace-nowrap">
                                    <div class="font-mono font-semibold text-emerald-600 dark:text-emerald-400">
                                        {{ $fmt0($row['total_settled']) }} <span class="text-[10px] text-slate-400 font-sans">({{ $row['progress_pct'] }}%)</span>
                                    </div>
                                    <div class="mt-1 w-20 ml-auto bg-slate-200 dark:bg-slate-800 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-emerald-500 h-1.5 rounded-full" style="width: {{ $row['progress_pct'] }}%"></div>
                                    </div>
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold whitespace-nowrap {{ $row['remaining_balance'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $fmt0($row['remaining_balance']) }} <span class="text-[10px] text-slate-400 font-sans">RWF</span>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-slate-600 dark:text-slate-400">
                                    {{ $row['last_payment_date'] ?: 'No payments yet' }}
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('loans.tracker', ['party_type' => $row['party_type'], 'party_id' => $row['party_id']]) }}"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-md transition-colors">
                                            <i data-lucide="eye" class="w-3 h-3"></i>
                                            <span>Open Page</span>
                                        </a>
                                        <a href="{{ route('loans.tracker.export-excel', ['party_type' => $row['party_type'], 'party_id' => $row['party_id']]) }}"
                                           class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-100 rounded-md transition-colors"
                                           title="Download All-Time Excel with Formulas">
                                            <i data-lucide="file-spreadsheet" class="w-3 h-3"></i>
                                            <span>Excel</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12 text-center text-slate-500 dark:text-slate-400">
                                    No loan parties match the current filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        {{-- ===================================================================== --}}
        {{-- SELECTED PARTY MODE: EVERYTHING ON ONE PAGE                           --}}
        {{-- ===================================================================== --}}

        {{-- 1. Party Profile Header Card --}}
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-5 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-start gap-3.5">
                <div class="w-12 h-12 rounded-xl {{ $partyType === 'customer' ? 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20' : 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border border-purple-500/20' }} flex items-center justify-center flex-shrink-0">
                    <i data-lucide="{{ $partyType === 'customer' ? 'user' : 'truck' }}" class="w-6 h-6"></i>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ $party->name }}</h2>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $partyType === 'customer' ? 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60' : 'bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800/60' }}">
                            {{ $partyType === 'customer' ? 'Customer (Loans Given)' : 'Supplier (Loans Taken)' }}
                        </span>

                        @if($summary['remaining_balance'] <= 0.01)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60">
                                Fully Settled
                            </span>
                        @elseif($summary['overdue_loans_count'] > 0)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60">
                                {{ $summary['overdue_loans_count'] }} Overdue ({{ $fmt0($summary['overdue_amount']) }} RWF)
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60">
                                Active Repayments
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400 mt-1.5">
                        <span class="inline-flex items-center gap-1"><i data-lucide="phone" class="w-3.5 h-3.5"></i> {{ $party->phone ?: 'No phone' }}</span>
                        <span class="inline-flex items-center gap-1"><i data-lucide="mail" class="w-3.5 h-3.5"></i> {{ $party->email ?: 'No email' }}</span>
                        <span class="inline-flex items-center gap-1"><i data-lucide="map-pin" class="w-3.5 h-3.5"></i> {{ $party->address ?: 'No address' }}</span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if($partyType === 'customer')
                    <a href="{{ route('customers.show', $party) }}"
                       class="inline-flex items-center gap-1 px-2.5 py-1.5 font-medium text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/60 rounded-lg hover:bg-indigo-100 transition-colors">
                        <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                        <span>Customer Profile</span>
                    </a>
                @endif
            </div>
        </div>

        {{-- Manual Mark-Paid Transparency Notice --}}
        @if($summary['total_manual_adjustment'] > 0)
            <div class="rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2">
                <i data-lucide="info" class="w-4 h-4 mt-0.5 flex-shrink-0"></i>
                <div>
                    <strong>Manual Settlement Note:</strong>
                    {{ $fmt0($summary['total_manual_adjustment']) }} RWF across closed loan(s) was marked as paid manually without individual payment records. Both recorded payments ({{ $fmt0($summary['total_recorded_paid']) }} RWF) and manual adjustments are shown separately in the ledger and Excel workbook so totals reconcile cleanly.
                </div>
            </div>
        @endif

        {{-- 2. 5 Executive KPI Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Principal</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums text-slate-900 dark:text-slate-100">
                    <span>{{ $fmt0($summary['total_principal']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    @if(!$summary['is_all_time'] && $summary['opening_balance'] > 0)
                        Opening balance: {{ $fmt0($summary['opening_balance']) }} RWF
                    @else
                        Across {{ $summary['loans_count'] }} loan{{ $summary['loans_count'] === 1 ? '' : 's' }}
                    @endif
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Paid</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                    <span>{{ $fmt0($summary['total_recorded_paid']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    {{ $summary['payments_count'] }} installment{{ $summary['payments_count'] === 1 ? '' : 's' }} (avg {{ $fmt0($summary['average_payment']) }})
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Remaining Balance</div>
                <div class="mt-1.5 flex items-baseline gap-1 text-lg font-bold font-mono tabular-nums {{ $summary['remaining_balance'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    <span>{{ $fmt0($summary['remaining_balance']) }}</span>
                    <span class="text-[11px] font-sans font-medium text-slate-400">RWF</span>
                </div>
                <div class="text-[11px] {{ $summary['overdue_amount'] > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400' }} mt-0.5">
                    {{ $summary['overdue_amount'] > 0 ? 'Overdue: ' . $fmt0($summary['overdue_amount']) . ' RWF' : $summary['pending_loans_count'] . ' pending loan(s)' }}
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Repayment Progress</div>
                <div class="mt-1.5 text-lg font-bold font-mono tabular-nums text-indigo-600 dark:text-indigo-400">
                    {{ $summary['progress_pct'] }}%
                </div>
                <div class="mt-1.5 w-full bg-slate-200 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                    <div class="bg-emerald-500 h-1.5 rounded-full transition-all" style="width: {{ $summary['progress_pct'] }}%"></div>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                    {{ $summary['paid_loans_count'] }}/{{ $summary['loans_count'] }} loans closed
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-3.5 shadow-2xs">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Repayment Activity</div>
                <div class="mt-1.5 text-base font-bold font-mono text-slate-900 dark:text-slate-100">
                    {{ $summary['last_payment_date'] ?: 'No payments yet' }}
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    @if($summary['days_since_last_payment'] !== null)
                        {{ $summary['days_since_last_payment'] === 0 ? 'Paid today' : $summary['days_since_last_payment'] . ' day(s) ago' }}
                    @else
                        First loan: {{ $summary['first_loan_date'] ?: '—' }}
                    @endif
                </div>
            </div>
        </div>

        {{-- 3. How They Paid — Payment Channel Mix + Context --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                        <i data-lucide="pie-chart" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                            How They Paid (By Method / Channel)
                        </h3>
                    </div>
                    <span class="text-xs text-slate-400">{{ $summary['payments_count'] }} payment(s)</span>
                </div>

                @if(count($ledger['method_breakdown']) > 0)
                    <div class="space-y-3">
                        @foreach($ledger['method_breakdown'] as $m)
                            <div>
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $m['label'] }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-500 text-[10px] font-mono">
                                            {{ $m['count'] }}x
                                        </span>
                                    </div>
                                    <div class="font-mono">
                                        <strong class="text-slate-900 dark:text-slate-100">{{ $fmt0($m['total_amount']) }} RWF</strong>
                                        <span class="text-slate-400 ml-1">({{ $m['share_pct'] }}%)</span>
                                    </div>
                                </div>
                                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2 overflow-hidden">
                                    <div class="bg-indigo-600 dark:bg-indigo-500 h-2 rounded-full" style="width: {{ $m['share_pct'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                        No installment payments have been recorded in this scope yet.
                    </div>
                @endif
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl p-5 shadow-2xs flex flex-col justify-between space-y-4">
                <div>
                    <div class="flex items-center gap-2 mb-3">
                        <i data-lucide="calculator" class="w-4 h-4 text-emerald-600 dark:text-emerald-400"></i>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                            Account Summary &amp; Excel
                        </h3>
                    </div>
                    <dl class="space-y-2 text-xs">
                        <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">First Loan Date</dt>
                            <dd class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $summary['first_loan_date'] ?: '—' }}</dd>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">Last Payment Date</dt>
                            <dd class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $summary['last_payment_date'] ?: '—' }}</dd>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-100 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">Loans Paid / Pending</dt>
                            <dd class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $summary['paid_loans_count'] }} Paid / {{ $summary['pending_loans_count'] }} Pending</dd>
                        </div>
                        <div class="flex justify-between py-1">
                            <dt class="text-slate-500 dark:text-slate-400">Excel Workbook</dt>
                            <dd class="font-semibold text-emerald-600 dark:text-emerald-400">3 Sheets + Live Formulas</dd>
                        </div>
                    </dl>
                </div>

                <a href="{{ route('loans.tracker.export-excel', array_filter([
                        'party_type' => $partyType,
                        'party_id'   => $party->id,
                        'from'       => $filters['from'],
                        'to'         => $filters['to'],
                        'status'     => $filters['status'] !== 'all' ? $filters['status'] : null,
                        'loan_id'    => $filters['loan_id'],
                    ])) }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-100 rounded-lg transition-colors">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                    <span>Export .xlsx (SUM, SUMIFS, Running Balance)</span>
                </a>
            </div>
        </div>

        {{-- 4. Chronological Repayment Ledger (All-in-One Timeline) --}}
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl shadow-2xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200/80 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-slate-50/50 dark:bg-slate-800/30">
                <div class="flex items-center gap-2">
                    <i data-lucide="history" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                        Chronological Loan &amp; Repayment Ledger
                    </h3>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-slate-200/70 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                        {{ count($ledger['ledger_events']) }} entries
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex flex-wrap items-center gap-1">
                        <button type="button" @click="ledgerFilter = 'all'"
                                :class="ledgerFilter === 'all' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                                class="px-2 py-1 rounded text-[11px] font-medium transition-colors">All</button>
                        <button type="button" @click="ledgerFilter = 'loans'"
                                :class="ledgerFilter === 'loans' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                                class="px-2 py-1 rounded text-[11px] font-medium transition-colors">Loans Only</button>
                        <button type="button" @click="ledgerFilter = 'payments'"
                                :class="ledgerFilter === 'payments' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                                class="px-2 py-1 rounded text-[11px] font-medium transition-colors">Payments Only</button>
                        @foreach($ledger['method_breakdown'] as $mChip)
                            <button type="button" @click="ledgerFilter = 'method:{{ $mChip['key'] }}'"
                                    :class="ledgerFilter === 'method:{{ $mChip['key'] }}' ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                                    class="px-2 py-1 rounded text-[11px] font-medium transition-colors">
                                {{ $mChip['label'] }}
                            </button>
                        @endforeach
                    </div>

                    <div class="relative">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2"></i>
                        <input type="text" x-model="ledgerSearch" placeholder="Search loan #, sale #, notes..."
                               class="pl-7 pr-2.5 py-1 text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] font-semibold uppercase tracking-wider whitespace-nowrap">
                            <th class="py-2.5 px-3">Date</th>
                            <th class="py-2.5 px-3">Loan &amp; Reference</th>
                            <th class="py-2.5 px-3">Entry Type</th>
                            <th class="py-2.5 px-3">Method / Channel</th>
                            <th class="py-2.5 px-3 text-right">Loan Principal (+)</th>
                            <th class="py-2.5 px-3 text-right">Paid (-)</th>
                            <th class="py-2.5 px-3 text-right">Running Balance</th>
                            <th class="py-2.5 px-3 text-right">Cum. %</th>
                            <th class="py-2.5 px-3">Recorded By &amp; Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @forelse($ledger['ledger_events'] as $ev)
                            @php
                                $searchHaystack = implode(' ', array_filter([
                                    $ev['sort_date'],
                                    $ev['loan_label'],
                                    $ev['origin_label'],
                                    $ev['entry_type'],
                                    $ev['method_label'],
                                    $ev['recorded_by'],
                                    $ev['notes'],
                                    $ev['payment_sale_id'] ? "Sale #{$ev['payment_sale_id']}" : '',
                                ]));
                            @endphp
                            <tr x-show="matchesLedgerRow(@js($ev['event_kind']), @js($ev['method_key']), @js($searchHaystack))"
                                class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors {{ $ev['event_kind'] === 'opening' ? 'bg-amber-50/60 dark:bg-amber-950/20' : '' }}">
                                <td class="py-2.5 px-3 font-mono whitespace-nowrap text-slate-700 dark:text-slate-300">
                                    {{ $ev['sort_date'] }}
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($ev['loan_id'])
                                        <a href="{{ route('loans.show', $ev['loan_id']) }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                            {{ $ev['loan_label'] }}
                                        </a>
                                    @else
                                        <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $ev['loan_label'] }}</span>
                                    @endif

                                    @if($ev['origin_url'])
                                        <a href="{{ $ev['origin_url'] }}" class="ml-1 text-[11px] text-slate-500 hover:text-indigo-600 hover:underline">
                                            ({{ $ev['origin_label'] }})
                                        </a>
                                    @else
                                        <span class="ml-1 text-[11px] text-slate-400">({{ $ev['origin_label'] }})</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($ev['event_kind'] === 'payment')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60">
                                            <i data-lucide="arrow-down-left" class="w-3 h-3"></i> Payment
                                        </span>
                                    @elseif($ev['event_kind'] === 'loan')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60">
                                            <i data-lucide="arrow-up-right" class="w-3 h-3"></i> Loan Issued
                                        </span>
                                    @elseif($ev['event_kind'] === 'opening')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300">
                                            Opening Balance
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60">
                                            Manual Mark-Paid
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($ev['event_kind'] === 'payment')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                            {{ $ev['method_label'] }}
                                        </span>
                                        @if($ev['payment_sale_id'])
                                            <a href="{{ $ev['payment_sale_url'] }}" class="ml-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                                Sale #{{ $ev['payment_sale_id'] }} &rarr;
                                            </a>
                                        @endif
                                    @else
                                        <span class="text-slate-400">{{ $ev['method_label'] }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono whitespace-nowrap {{ $ev['principal_amount'] > 0 ? 'font-bold text-slate-900 dark:text-slate-100' : 'text-slate-400' }}">
                                    {{ $ev['principal_amount'] > 0 ? '+' . $fmt0($ev['principal_amount']) : '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono whitespace-nowrap {{ $ev['payment_amount'] > 0 ? 'font-bold text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                                    {{ $ev['payment_amount'] > 0 ? '-' . $fmt0($ev['payment_amount']) : '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold whitespace-nowrap {{ $ev['running_balance'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $fmt0($ev['running_balance']) }} <span class="text-[10px] font-sans text-slate-400">RWF</span>
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono whitespace-nowrap text-slate-600 dark:text-slate-300">
                                    {{ $ev['cumulative_pct'] }}%
                                </td>
                                <td class="py-2.5 px-3 text-slate-600 dark:text-slate-400">
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ $ev['recorded_by'] }}</span>
                                    @if($ev['notes'])
                                        <span class="text-slate-400"> &bull; {{ $ev['notes'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-slate-500 dark:text-slate-400">
                                    No loans or repayments recorded for this filter scope.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if(count($ledger['ledger_events']) > 0)
                        <tfoot class="bg-slate-50 dark:bg-slate-800/60 border-t border-slate-200/80 dark:border-slate-800 font-semibold text-xs">
                            <tr>
                                <td colspan="4" class="py-2.5 px-3 uppercase tracking-wider text-[11px] text-slate-500 dark:text-slate-400">
                                    Ledger Totals
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                    {{ $fmt0($summary['ledger_principal']) }} RWF
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                    {{ $fmt0($summary['period_paid'] + $summary['total_manual_adjustment']) }} RWF
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold whitespace-nowrap {{ $summary['remaining_balance'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $fmt0($summary['remaining_balance']) }} RWF
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                    {{ $summary['progress_pct'] }}%
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- 5. Loan-by-Loan Breakdown (Expandable on Same Page) --}}
        <div class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl shadow-2xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/30">
                <div class="flex items-center gap-2">
                    <i data-lucide="layers" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                        Loan-by-Loan Breakdown (Click any loan to inspect its installments)
                    </h3>
                </div>
                <span class="text-xs text-slate-400">{{ count($ledger['loans_breakdown']) }} loan(s)</span>
            </div>

            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($ledger['loans_breakdown'] as $loanItem)
                    <div class="p-4 hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <button type="button"
                                        @click="toggleLoan({{ $loanItem['id'] }})"
                                        class="mt-0.5 p-1 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors"
                                        title="Expand installments">
                                    <i data-lucide="chevron-down" class="w-4 h-4 transition-transform duration-150" :class="expandedLoans[{{ $loanItem['id'] }}] ? 'rotate-180' : ''"></i>
                                </button>

                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('loans.show', $loanItem['id']) }}" class="font-mono font-bold text-sm text-indigo-600 dark:text-indigo-400 hover:underline">
                                            {{ $loanItem['loan_label'] }}
                                        </a>
                                        @if($loanItem['origin_url'])
                                            <a href="{{ $loanItem['origin_url'] }}" class="text-xs font-medium text-slate-600 dark:text-slate-300 hover:underline">
                                                {{ $loanItem['origin_label'] }}
                                                @if($loanItem['origin_total'] !== null)
                                                    <span class="text-slate-400">(Total {{ $fmt0($loanItem['origin_total']) }} &bull; Upfront {{ $fmt0($loanItem['upfront_paid']) }})</span>
                                                @endif
                                            </a>
                                        @else
                                            <span class="text-xs text-slate-500">{{ $loanItem['origin_label'] }}</span>
                                        @endif

                                        @if($loanItem['status'] === 'paid')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60">Paid</span>
                                        @elseif($loanItem['is_overdue'])
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60">Overdue {{ $loanItem['overdue_days'] }}d</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60">Pending</span>
                                        @endif
                                    </div>

                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
                                        <span>Loan Date: <strong class="font-mono text-slate-700 dark:text-slate-300">{{ $loanItem['loan_date'] }}</strong></span>
                                        <span>Due Date: <strong class="font-mono text-slate-700 dark:text-slate-300">{{ $loanItem['due_date'] ?: '—' }}</strong></span>
                                        <span>{{ $loanItem['payments_count'] }} installment(s)</span>
                                        @if($loanItem['notes'])
                                            <span>&bull; {{ $loanItem['notes'] }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-4 text-xs">
                                <div class="text-right">
                                    <div class="text-[10px] uppercase text-slate-400">Principal</div>
                                    <div class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ $fmt0($loanItem['principal']) }} RWF</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] uppercase text-slate-400">Settled</div>
                                    <div class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ $fmt0($loanItem['settled_total']) }} RWF ({{ $loanItem['progress_pct'] }}%)</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] uppercase text-slate-400">Remaining</div>
                                    <div class="font-mono font-bold {{ $loanItem['remaining'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                        {{ $fmt0($loanItem['remaining']) }} RWF
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    @if($loanItem['status'] !== 'paid' && $loanItem['remaining'] > 0.01)
                                        <button type="button"
                                                @click="openPayModal({{ $loanItem['id'] }}, {{ $loanItem['remaining'] }})"
                                                class="px-2.5 py-1 text-[11px] font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-md transition-colors">
                                            Pay
                                        </button>
                                    @endif
                                    <a href="{{ route('loans.show', $loanItem['id']) }}"
                                       class="px-2 py-1 text-[11px] font-medium text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-md">
                                        Details
                                    </a>
                                </div>
                            </div>
                        </div>

                        {{-- Expandable Installments for This Loan --}}
                        <div x-show="expandedLoans[{{ $loanItem['id'] }}]" x-cloak class="mt-3 pl-9">
                            @if(count($loanItem['payments']) > 0)
                                <div class="overflow-x-auto rounded-lg border border-slate-200/80 dark:border-slate-800">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-[10px] uppercase">
                                            <tr>
                                                <th class="py-2 px-3">Date</th>
                                                <th class="py-2 px-3">Method</th>
                                                <th class="py-2 px-3 text-right">Amount</th>
                                                <th class="py-2 px-3 text-right">Loan Paid</th>
                                                <th class="py-2 px-3 text-right">Loan Remaining</th>
                                                <th class="py-2 px-3">By &amp; Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                            @foreach($loanItem['payments'] as $lp)
                                                <tr>
                                                    <td class="py-2 px-3 font-mono">{{ $lp['date'] }}</td>
                                                    <td class="py-2 px-3">
                                                        <span>{{ $lp['method_label'] }}</span>
                                                        @if($lp['sale_id'])
                                                            <a href="{{ $lp['sale_url'] }}" class="ml-1 text-indigo-600 dark:text-indigo-400 hover:underline">Sale #{{ $lp['sale_id'] }}</a>
                                                        @endif
                                                    </td>
                                                    <td class="py-2 px-3 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">+{{ $fmt0($lp['amount']) }}</td>
                                                    <td class="py-2 px-3 text-right font-mono">{{ $fmt0($lp['running_paid']) }}</td>
                                                    <td class="py-2 px-3 text-right font-mono {{ $lp['running_remaining'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                                        {{ $fmt0($lp['running_remaining']) }}
                                                    </td>
                                                    <td class="py-2 px-3 text-slate-500 dark:text-slate-400">
                                                        {{ $lp['recorded_by'] }} @if($lp['notes']) &bull; {{ $lp['notes'] }} @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <p class="text-xs text-slate-400 italic">No installment records for this loan in the selected date window.</p>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                        No loans found for this party with the active filters.
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Quick Record Payment Modal (Works for Both Customers & Suppliers) --}}
        @if($ledger['total_account_debt'] > 0.01)
            <div x-cloak
                 x-show="payModalOpen"
                 x-transition.opacity
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
                 @keydown.escape.window="payModalOpen = false">
                <div @click.outside="payModalOpen = false"
                     class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-800/40">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                <i data-lucide="hand-coins" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                                    {{ $partyType === 'customer' ? 'Receive Customer Loan Payment' : 'Record Supplier Loan Payment' }}
                                </h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ $party->name }} &bull; Total Pending: <strong class="text-rose-600 dark:text-rose-400">{{ $fmt0($ledger['total_account_debt']) }} RWF</strong>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="payModalOpen = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>

                    <form method="POST" :action="formAction()" class="p-6 space-y-4">
                        @csrf
                        <input type="hidden" name="redirect_to" value="loans.tracker">

                        @if($partyType === 'customer')
                            <input type="hidden" name="loan_id" :value="selectedLoanId">
                            <div x-show="selectedLoanId" class="p-3 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/60 text-xs text-indigo-700 dark:text-indigo-300 flex items-center justify-between">
                                <span>Targeting <strong>Loan #<span x-text="selectedLoanId"></span></strong> first (overflow rolls FIFO)</span>
                                <button type="button" @click="selectedLoanId = ''; payAmount = parseFloat(totalAccountDebt).toFixed(2)" class="underline">
                                    Apply to full account
                                </button>
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Select Pending Supplier Loan <span class="text-rose-500">*</span>
                                </label>
                                <select x-model="selectedLoanId" @change="onSupplierLoanChange()"
                                        class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200" required>
                                    <template x-for="pl in payableLoans" :key="pl.id">
                                        <option :value="String(pl.id)" x-text="pl.label + ' — ' + parseFloat(pl.remaining).toLocaleString() + ' RWF left'"></option>
                                    </template>
                                </select>
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Payment Amount <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="number" step="0.01" min="0.01" :max="currentMaxDebt() + 0.01"
                                       name="amount" x-model="payAmount"
                                       class="w-full px-3 py-2 pr-14 text-sm font-bold font-mono bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-900 dark:text-slate-100"
                                       required>
                                <span class="absolute inset-y-0 right-3 flex items-center text-xs font-semibold text-slate-400">RWF</span>
                            </div>
                            <div class="mt-1.5 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                                <span>Remaining after payment:</span>
                                <strong class="font-mono" :class="parseFloat(remainingAfterPay()) > 0 ? 'text-amber-600' : 'text-emerald-600'" x-text="parseFloat(remainingAfterPay()).toLocaleString() + ' RWF'"></strong>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Payment Date <span class="text-rose-500">*</span>
                                </label>
                                <input type="date" name="payment_date" x-model="payDate"
                                       class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200"
                                       required>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                    Payment Channel <span class="text-rose-500">*</span>
                                </label>
                                <select name="method" x-model="payMethod"
                                        class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200"
                                        required>
                                    @foreach($ledger['payment_channels'] as $ch)
                                        <option value="{{ $ch->slug ?? strtolower($ch->name) }}">{{ $ch->name ?? strtoupper($ch->slug) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Notes / Reference
                            </label>
                            <textarea name="notes" x-model="payNotes" rows="2" placeholder="MoMo Ref, Receipt #, or note..."
                                      class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-200"></textarea>
                        </div>

                        <div class="pt-3 flex justify-end gap-2 border-t border-slate-100 dark:border-slate-800">
                            <button type="button" @click="payModalOpen = false"
                                    class="px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg">
                                Cancel
                            </button>
                            <button type="submit"
                                    :disabled="!payAmount || parseFloat(payAmount) <= 0 || parseFloat(payAmount) > (currentMaxDebt() + 0.01)"
                                    class="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-lg shadow-sm">
                                Confirm Payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif

</div>
@endsection
