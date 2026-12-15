<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Models\BankTransactionSplit;
use App\Models\KsefInvoice;
use App\Models\User;
use App\Services\CostMatchingService;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class CostMatchingDefaultAmountTest extends TestCase
{
    public function test_zero_invoice_gross_falls_back_to_bank_remaining(): void
    {
        $matching = $this->matchingWithRemaining(250.0);
        $tx = (new BankTransaction)->forceFill(['id' => 1, 'amount' => '250.00']);
        $invoice = (new KsefInvoice)->forceFill(['id' => 9, 'gross_amount' => '0.00']);

        $this->assertSame(250.0, $this->invokeDefaultAmount($matching, $tx, $invoice, null));
    }

    public function test_split_caps_default_amount_to_child_remaining(): void
    {
        $matching = $this->matchingWithRemaining(250.0, 40.0);
        $tx = (new BankTransaction)->forceFill(['id' => 1, 'amount' => '250.00']);
        $split = (new BankTransactionSplit)->forceFill(['id' => 11, 'amount' => '40.00']);
        $invoice = (new KsefInvoice)->forceFill(['id' => 9, 'gross_amount' => '199.00']);

        $this->assertSame(40.0, $this->invokeDefaultAmount($matching, $tx, $invoice, $split));
    }

    public function test_link_rejects_fully_matched_bank_with_clear_message(): void
    {
        $matching = $this->matchingWithRemaining(0.0);
        $tx = (new BankTransaction)->forceFill([
            'id' => 1,
            'company_id' => 1,
            'amount' => '100.00',
            'currency' => 'PLN',
        ]);
        $invoice = (new KsefInvoice)->forceFill([
            'id' => 9,
            'company_id' => 1,
            'gross_amount' => '100.00',
        ]);
        $actor = (new User)->forceFill(['id' => 1]);

        try {
            $matching->link($tx, $invoice, null, null, $actor, confirm: true);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('w pełni powiązana', $e->validator->errors()->first('amount'));
        }
    }

    private function matchingWithRemaining(float $txRemaining, ?float $splitRemaining = null): CostMatchingService
    {
        return new class($txRemaining, $splitRemaining) extends CostMatchingService
        {
            public function __construct(
                private float $txRemaining,
                private ?float $splitRemaining,
            ) {}

            public function remainingAmount(BankTransaction $transaction): float
            {
                return $this->txRemaining;
            }

            public function remainingAmountForSplit(BankTransactionSplit $split): float
            {
                return $this->splitRemaining ?? $this->txRemaining;
            }
        };
    }

    private function invokeDefaultAmount(
        CostMatchingService $matching,
        BankTransaction $tx,
        ?KsefInvoice $invoice,
        ?BankTransactionSplit $split,
    ): float {
        $method = new ReflectionMethod(CostMatchingService::class, 'defaultAmount');
        $method->setAccessible(true);

        return (float) $method->invoke($matching, $tx, $invoice, null, $split);
    }
}
