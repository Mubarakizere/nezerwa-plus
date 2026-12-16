<?php

namespace App\Http\Controllers;

use App\Exports\LoanRepaymentLedgerExport;
use App\Services\LoanRepaymentLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class LoanTrackerController extends Controller
{
    public function __construct(
        protected LoanRepaymentLedgerService $ledgerService
    ) {
    }

    /**
     * Resolve party_type and party_id from either `party_key` ("customer:12")
     * or explicit `party_type` + `party_id` query parameters.
     */
    protected function resolvePartySelection(Request $request): array
    {
        $partyKey = trim((string) $request->input('party_key', ''));
        if ($partyKey !== '' && str_contains($partyKey, ':')) {
            [$type, $id] = explode(':', $partyKey, 2);
            if (in_array($type, ['customer', 'supplier'], true) && ctype_digit((string) $id) && (int) $id > 0) {
                return [$type, (int) $id];
            }
        }

        $partyType = trim((string) $request->input('party_type', ''));
        $partyId = $request->integer('party_id');

        if (in_array($partyType, ['customer', 'supplier'], true) && $partyId > 0) {
            return [$partyType, $partyId];
        }

        return [null, null];
    }

    /**
     * Display the one-page Loan Repayment Tracker (party directory or selected person's full ledger).
     */
    public function index(Request $request)
    {
        [$partyType, $partyId] = $this->resolvePartySelection($request);

        $selectableParties = $this->ledgerService->getSelectableParties();
        $ledger = null;
        $directory = null;

        if ($partyType && $partyId) {
            $ledger = $this->ledgerService->buildPartyLedger(
                $partyType,
                $partyId,
                $request->only(['from', 'to', 'status', 'loan_id'])
            );
        } else {
            $directory = $this->ledgerService->getPartyDirectory(
                $request->only(['dir_type', 'dir_status', 'dir_q'])
            );
        }

        return view('loans.tracker', [
            'selectableParties' => $selectableParties,
            'selectedPartyKey'  => ($partyType && $partyId) ? "{$partyType}:{$partyId}" : '',
            'ledger'            => $ledger,
            'directory'         => $directory,
        ]);
    }

    /**
     * Download the formula-driven .xlsx loan repayment workbook for the selected person.
     */
    public function exportExcel(Request $request)
    {
        [$partyType, $partyId] = $this->resolvePartySelection($request);

        if (!$partyType || !$partyId) {
            return redirect()
                ->route('loans.tracker')
                ->with('error', 'Please select a customer or supplier first to export their loan repayment Excel workbook.');
        }

        $ledger = $this->ledgerService->buildPartyLedger(
            $partyType,
            $partyId,
            $request->only(['from', 'to', 'status', 'loan_id'])
        );

        $partySlug = Str::slug($ledger['party']->name ?: 'party', '_');
        $scopeSlug = ($ledger['filters']['from'] || $ledger['filters']['to'])
            ? (($ledger['filters']['from'] ?: 'start') . '_to_' . ($ledger['filters']['to'] ?: 'today'))
            : 'all_time';

        $filename = "loan_repayments_{$partyType}_{$partySlug}_{$scopeSlug}_" . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new LoanRepaymentLedgerExport($ledger), $filename);
    }
}
