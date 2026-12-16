<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PaymentChannel;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LoanRepaymentTrackerTest extends TestCase
{
    use RefreshDatabase;

    protected User $authorizedUser;
    protected User $unauthorizedUser;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'loans.view', 'guard_name' => 'web']);

        $this->authorizedUser = User::factory()->create(['name' => 'Finance Cashier']);
        $this->authorizedUser->givePermissionTo('loans.view');

        $this->unauthorizedUser = User::factory()->create(['name' => 'Regular Viewer']);

        PaymentChannel::firstOrCreate(['slug' => 'cash'], ['name' => 'Cash', 'is_active' => true]);
        PaymentChannel::firstOrCreate(['slug' => 'momo'], ['name' => 'Mobile Money (MoMo)', 'is_active' => true]);
        PaymentChannel::firstOrCreate(['slug' => 'bank'], ['name' => 'Bank Transfer', 'is_active' => true]);
    }

    public function test_tracker_requires_loans_view_permission_and_shows_all_time_directory(): void
    {
        $customer = Customer::create([
            'name'  => 'Alice Mukamana',
            'phone' => '0788111222',
        ]);
        $supplier = Supplier::create([
            'name'  => 'Rwanda Drinks Ltd',
            'phone' => '0788333444',
        ]);

        Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 50000,
            'loan_date'   => '2024-03-10',
            'status'      => 'pending',
        ]);

        Loan::create([
            'type'        => 'taken',
            'supplier_id' => $supplier->id,
            'amount'      => 80000,
            'loan_date'   => '2025-07-01',
            'status'      => 'pending',
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('loans.tracker'))
            ->assertForbidden();

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('loans.tracker'));

        $response->assertOk();
        $response->assertSee('All-Time Directory');
        $response->assertSee('Alice Mukamana');
        $response->assertSee('Rwanda Drinks Ltd');
        $response->assertSee('50,000');
        $response->assertSee('80,000');
    }

    public function test_customer_one_page_tracker_displays_all_time_loans_payments_running_balance_and_methods(): void
    {
        $customer = Customer::create([
            'name'    => 'Jean Paul Habimana',
            'phone'   => '0788999000',
            'email'   => 'jp@example.com',
            'address' => 'Kigali',
        ]);

        $loan1 = Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 30000,
            'loan_date'   => '2025-01-10',
            'due_date'    => '2025-02-10',
            'status'      => 'pending',
            'notes'       => 'First batch credit',
        ]);

        $loan2 = Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 70000,
            'loan_date'   => '2026-06-15',
            'due_date'    => Carbon::today()->addDays(15)->toDateString(),
            'status'      => 'pending',
            'notes'       => 'Second batch credit',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan1->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 30000,
            'payment_date' => '2025-01-20',
            'method'       => 'cash',
            'notes'        => 'Cleared first loan',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan2->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 25000,
            'payment_date' => '2026-06-25',
            'method'       => 'momo',
            'notes'        => 'MoMo partial installment',
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('loans.tracker', [
                'party_type' => 'customer',
                'party_id'   => $customer->id,
            ]));

        $response->assertOk();
        $response->assertSee('All Time');
        $response->assertSee('Jean Paul Habimana');
        $response->assertSee('100,000'); // Total Principal
        $response->assertSee('55,000');  // Total Paid
        $response->assertSee('45,000');  // Remaining
        $response->assertSee('55%');     // Progress
        $response->assertSee('Cash');
        $response->assertSee('Mobile Money (MoMo)');
        $response->assertSee('Cleared first loan');
        $response->assertSee('MoMo partial installment');
    }

    public function test_supplier_tracker_shows_taken_loans_and_goods_exchange_offsets(): void
    {
        $supplier = Supplier::create([
            'name'  => 'Kigali Wines Depot',
            'phone' => '0788555666',
        ]);

        $category = Category::create(['name' => 'Wines', 'kind' => 'product']);
        $product = Product::create([
            'name'        => 'Merlot Reserve',
            'sku'         => 'MER-01',
            'quantity'    => 20,
            'price'       => 10000,
            'cost_price'  => 7000,
            'category_id' => $category->id,
        ]);
        StockMovement::create([
            'product_id'  => $product->id,
            'type'        => 'in',
            'quantity'    => 20,
            'unit_cost'   => 7000,
            'total_cost'  => 140000,
            'source_type' => Product::class,
            'source_id'   => $product->id,
            'reason'      => 'Opening stock',
            'date'        => Carbon::today(),
        ]);

        $loan = Loan::create([
            'type'        => 'taken',
            'supplier_id' => $supplier->id,
            'amount'      => 60000,
            'loan_date'   => '2026-04-01',
            'status'      => 'pending',
        ]);

        $sale = Sale::create([
            'supplier_id'     => $supplier->id,
            'user_id'         => $this->authorizedUser->id,
            'sale_date'       => '2026-04-10',
            'total_amount'    => 20000,
            'amount_paid'     => 20000,
            'payment_channel' => 'supplier_offset',
            'status'          => 'completed',
            'is_gift'         => false,
        ]);

        LoanPayment::create([
            'loan_id'      => $loan->id,
            'sale_id'      => $sale->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 20000,
            'payment_date' => '2026-04-10',
            'method'       => 'supplier_offset',
            'notes'        => "Goods exchange: Sale #{$sale->id}",
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('loans.tracker', ['party_key' => "supplier:{$supplier->id}"]));

        $response->assertOk();
        $response->assertSee('Kigali Wines Depot');
        $response->assertSee('Supplier (Loans Taken)');
        $response->assertSee('Goods Exchange / Offset');
        $response->assertSee("Sale #{$sale->id}");
        $response->assertSee('40,000'); // Remaining
    }

    public function test_date_filter_computes_opening_balance_and_reconciles(): void
    {
        $customer = Customer::create(['name' => 'Filter Client']);

        $loan = Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 100000,
            'loan_date'   => '2026-01-10',
            'status'      => 'pending',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 40000,
            'payment_date' => '2026-01-20',
            'method'       => 'cash',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 25000,
            'payment_date' => '2026-03-05',
            'method'       => 'bank',
            'notes'        => 'March transfer',
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('loans.tracker', [
                'party_type' => 'customer',
                'party_id'   => $customer->id,
                'from'       => '2026-03-01',
                'to'         => '2026-03-31',
            ]));

        $response->assertOk();
        $response->assertSee('Opening Balance');
        $response->assertSee('Opening balance: 60,000 RWF');
        $response->assertSee('March transfer');
        $response->assertSee('35,000'); // Final remaining: 100,000 - 40,000 - 25,000
    }

    public function test_quick_payment_from_tracker_redirects_back_to_tracker(): void
    {
        $customer = Customer::create(['name' => 'Quick Pay Customer']);
        Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 20000,
            'loan_date'   => '2026-05-01',
            'status'      => 'pending',
        ]);

        $this->actingAs($this->authorizedUser)
            ->post(route('customers.pay-loans', $customer), [
                'amount'       => 8000,
                'payment_date' => '2026-05-10',
                'method'       => 'cash',
                'notes'        => 'Paid on tracker',
                'redirect_to'  => 'loans.tracker',
            ])
            ->assertRedirect(route('loans.tracker', ['party_type' => 'customer', 'party_id' => $customer->id]));

        $supplier = Supplier::create(['name' => 'Quick Pay Supplier']);
        $supLoan = Loan::create([
            'type'        => 'taken',
            'supplier_id' => $supplier->id,
            'amount'      => 30000,
            'loan_date'   => '2026-05-01',
            'status'      => 'pending',
        ]);

        $this->actingAs($this->authorizedUser)
            ->post(route('loan-payments.store', $supLoan), [
                'amount'       => 12000,
                'payment_date' => '2026-05-12',
                'method'       => 'momo',
                'notes'        => 'Supplier installment',
                'redirect_to'  => 'loans.tracker',
            ])
            ->assertRedirect(route('loans.tracker', ['party_type' => 'supplier', 'party_id' => $supplier->id]));
    }

    public function test_excel_export_generates_valid_xlsx_with_live_formulas_and_calculated_values(): void
    {
        // Include '=' prefix in customer name & notes to also test Excel formula-injection protection!
        $customer = Customer::create([
            'name'  => '=FormulaSafe Client',
            'phone' => '0788000111',
        ]);

        // Loan 1: 40,000, fully paid by 2 payments (25,000 Cash + 15,000 MoMo)
        $loan1 = Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 40000,
            'loan_date'   => Carbon::today()->subDays(30)->toDateString(),
            'due_date'    => Carbon::today()->subDays(10)->toDateString(),
            'status'      => 'pending',
            'notes'       => '+Safe text note',
        ]);

        // Loan 2: 60,000, overdue pending with 10,000 Cash paid (50,000 overdue balance)
        $loan2 = Loan::create([
            'type'        => 'given',
            'customer_id' => $customer->id,
            'amount'      => 60000,
            'loan_date'   => Carbon::today()->subDays(20)->toDateString(),
            'due_date'    => Carbon::today()->subDays(5)->toDateString(),
            'status'      => 'pending',
            'notes'       => 'Overdue invoice',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan1->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 25000,
            'payment_date' => Carbon::today()->subDays(25)->toDateString(),
            'method'       => 'cash',
            'notes'        => '=SUM(1,2) text note',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan1->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 15000,
            'payment_date' => Carbon::today()->subDays(18)->toDateString(),
            'method'       => 'momo',
            'notes'        => 'MoMo final for loan 1',
        ]);

        LoanPayment::create([
            'loan_id'      => $loan2->id,
            'user_id'      => $this->authorizedUser->id,
            'amount'       => 10000,
            'payment_date' => Carbon::today()->subDays(8)->toDateString(),
            'method'       => 'cash',
            'notes'        => 'Partial on loan 2',
        ]);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('loans.tracker.export-excel', [
                'party_type' => 'customer',
                'party_id'   => $customer->id,
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            '.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $filePath = $response->getFile()->getPathname();
        $spreadsheet = IOFactory::load($filePath);

        // 1. Verify all 3 sheets exist
        $this->assertSame(['Summary', 'Repayment Ledger', 'Loans Breakdown'], $spreadsheet->getSheetNames());

        $summarySheet = $spreadsheet->getSheetByName('Summary');
        $ledgerSheet  = $spreadsheet->getSheetByName('Repayment Ledger');
        $loansSheet   = $spreadsheet->getSheetByName('Loans Breakdown');

        // 2. Verify formula-injection protection on user text cells
        $this->assertSame(DataType::TYPE_STRING, $summarySheet->getCell('B4')->getDataType());
        $this->assertSame('=FormulaSafe Client', $summarySheet->getCell('B4')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $ledgerSheet->getCell('K6')->getDataType());

        // 3. Verify real Excel formulas exist in Repayment Ledger (2 loans + 3 payments = 5 rows -> rows 5..9, total row 10)
        $this->assertSame('=E5-F5', $ledgerSheet->getCell('H5')->getValue());
        $this->assertSame('=H5+E6-F6', $ledgerSheet->getCell('H6')->getValue());
        $this->assertSame('=SUM(E5:E9)', $ledgerSheet->getCell('E10')->getValue());
        $this->assertSame('=SUM(F5:F9)', $ledgerSheet->getCell('F10')->getValue());
        $this->assertEqualsWithDelta(100000, (float) $ledgerSheet->getCell('E10')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $ledgerSheet->getCell('F10')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $ledgerSheet->getCell('H10')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(0.5, (float) $ledgerSheet->getCell('I10')->getCalculatedValue(), 0.001);

        // 4. Verify cross-sheet formulas in Loans Breakdown (rows 5..6, total row 7)
        $this->assertMatchesRegularExpression("/^=(?:_xlfn\.)?SUMIFS\('Repayment Ledger'!/", (string) $loansSheet->getCell('G5')->getValue());
        $this->assertSame('=MAX(0, E5-F5-G5-H5)', $loansSheet->getCell('I5')->getValue());
        $this->assertSame('=IF(I5<=0.01, "Paid", "Pending")', $loansSheet->getCell('K5')->getValue());

        $this->assertEqualsWithDelta(40000, (float) $loansSheet->getCell('G5')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(0, (float) $loansSheet->getCell('I5')->getCalculatedValue(), 0.01);
        $this->assertSame('Paid', $loansSheet->getCell('K5')->getCalculatedValue());

        $this->assertEqualsWithDelta(10000, (float) $loansSheet->getCell('G6')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $loansSheet->getCell('I6')->getCalculatedValue(), 0.01);
        $this->assertSame('Pending', $loansSheet->getCell('K6')->getCalculatedValue());
        $this->assertStringStartsWith('Overdue', (string) $loansSheet->getCell('L6')->getCalculatedValue());

        // 5. Verify Summary KPI formulas & calculated values (rows 11..23)
        $this->assertStringStartsWith('=SUM(', (string) $summarySheet->getCell('C11')->getValue());
        $this->assertMatchesRegularExpression('/^=(?:_xlfn\.)?SUMIFS\(/', (string) $summarySheet->getCell('C13')->getValue());
        $this->assertSame('=MAX(0, C11-C15)', $summarySheet->getCell('C16')->getValue());
        $this->assertEqualsWithDelta(100000, (float) $summarySheet->getCell('C11')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $summarySheet->getCell('C13')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $summarySheet->getCell('C16')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(0.5, (float) $summarySheet->getCell('C17')->getCalculatedValue(), 0.001);
        $this->assertSame(2, (int) $summarySheet->getCell('C18')->getCalculatedValue()); // Total loans
        $this->assertSame(1, (int) $summarySheet->getCell('C19')->getCalculatedValue()); // Pending loans
        $this->assertSame(1, (int) $summarySheet->getCell('C20')->getCalculatedValue()); // Paid loans
        $this->assertEqualsWithDelta(50000, (float) $summarySheet->getCell('C21')->getCalculatedValue(), 0.01); // Overdue balance
        $this->assertSame(3, (int) $summarySheet->getCell('C22')->getCalculatedValue()); // Payments count

        // 6. Verify Payment Method Breakdown formulas on Summary (Cash = 35,000, MoMo = 15,000)
        $this->assertMatchesRegularExpression('/^=(?:_xlfn\.)?COUNTIFS\(/', (string) $summarySheet->getCell('B27')->getValue());
        $this->assertMatchesRegularExpression('/^=(?:_xlfn\.)?SUMIFS\(/', (string) $summarySheet->getCell('C27')->getValue());
        $this->assertEqualsWithDelta(35000, (float) $summarySheet->getCell('C27')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(15000, (float) $summarySheet->getCell('C28')->getCalculatedValue(), 0.01);
        $this->assertEqualsWithDelta(50000, (float) $summarySheet->getCell('C29')->getCalculatedValue(), 0.01);

        // 7. Ensure zero Excel error tokens across all sheets
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $val = $cell->getValue();
                    if (is_string($val) && str_starts_with($val, '=')) {
                        $calc = (string) $cell->getCalculatedValue();
                        $this->assertDoesNotMatchRegularExpression(
                            '/^#(REF!|NAME\?|VALUE!|DIV\/0!|N\/A|NUM!)$/',
                            $calc,
                            "Formula error in {$sheet->getTitle()}!{$cell->getCoordinate()} ({$val}) => {$calc}"
                        );
                    }
                }
            }
        }
    }
}
