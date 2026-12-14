<?php

namespace Tests\Unit;

use App\Livewire\BankTransactionsTable;
use Tests\TestCase;

class BankTransactionsFiltersUxTest extends TestCase
{
    public function test_active_filter_count_and_clear_column_are_column_scoped(): void
    {
        $table = new BankTransactionsTable;
        $table->sideFilter = 'D';
        $table->currencyFilter = 'EUR';
        $table->classificationFilter = 'missing';
        $table->categoryFilter = 'transport.fuel';
        $table->search = 'orlen';

        $this->assertSame(5, $table->activeFilterCount());
        $this->assertTrue($table->columnHasActiveFilters('amount'));
        $this->assertTrue($table->columnHasActiveFilters('currency'));
        $this->assertTrue($table->columnHasActiveFilters('category'));
        $this->assertFalse($table->columnHasActiveFilters('name'));
        $this->assertSame(['side', 'amount_min', 'amount_max', 'currency'], $table->columnFilterChipKeys('amount'));
        $this->assertSame(['side', 'amount_min', 'amount_max', 'currency'], $table->columnFilterChipKeys('currency'));

        $table->clearColumnFilter('amount');
        $this->assertSame('', $table->sideFilter);
        $this->assertSame('', $table->currencyFilter);
        $this->assertSame('missing', $table->classificationFilter);

        $table->currencyFilter = 'EUR';
        $table->clearColumnFilter('category');
        $this->assertSame('', $table->classificationFilter);
        $this->assertSame('', $table->categoryFilter);
        $this->assertSame('EUR', $table->currencyFilter);
        $this->assertSame('orlen', $table->search);
        $this->assertSame(2, $table->activeFilterCount());
        $this->assertFalse($table->columnHasActiveFilters('category'));
        $this->assertTrue($table->columnHasActiveFilters('currency'));

        $table->invoiceFileFilter = 'yes';
        $table->ksefFilter = 'no';
        $table->notesFilter = 'yes';
        $table->costLinkFilter = 'no';
        $table->docsSearch = 'FV-1';
        $this->assertTrue($table->columnHasActiveFilters('docs'));
        $this->assertTrue($table->columnHasActiveFilters('cost'));
        $table->clearColumnFilter('docs');
        $this->assertSame('', $table->invoiceFileFilter);
        $this->assertSame('', $table->ksefFilter);
        $this->assertSame('', $table->notesFilter);
        $this->assertSame('', $table->docsSearch);
        $this->assertSame('no', $table->costLinkFilter);
    }

    public function test_apply_amount_filter_sets_side_currency_and_range(): void
    {
        $table = new BankTransactionsTable;

        $table->applyAmountFilter('D', 'eur', '10,00', '1000');

        $this->assertSame('D', $table->sideFilter);
        $this->assertSame('EUR', $table->currencyFilter);
        $this->assertSame('10,00', $table->amountMin);
        $this->assertSame('1000', $table->amountMax);

        $table->applyAmountFilter('X', 'EURO', '', '');

        $this->assertSame('', $table->sideFilter);
        $this->assertSame('', $table->currencyFilter);
        $this->assertSame('', $table->amountMin);
        $this->assertSame('', $table->amountMax);
    }

    public function test_detail_modal_does_not_touch_filters(): void
    {
        $table = new BankTransactionsTable;
        $table->sideFilter = 'D';
        $table->currencyFilter = 'EUR';
        $table->amountMin = '10,00';

        $table->openDetail(42);

        $this->assertSame(42, $table->detailId);
        $this->assertSame('D', $table->sideFilter);
        $this->assertSame('EUR', $table->currencyFilter);
        $this->assertSame('10,00', $table->amountMin);

        $table->closeDetail();

        $this->assertNull($table->detailId);
        $this->assertSame('D', $table->sideFilter);
    }

    public function test_title_party_and_type_filters_are_column_scoped(): void
    {
        $table = new BankTransactionsTable;
        $table->titleFilter = 'faktura';
        $table->counterpartyFilter = 'PL12';
        $table->typeFilter = 'card';
        $table->companyFilter = '4';

        $this->assertTrue($table->columnHasActiveFilters('title'));
        $this->assertTrue($table->columnHasActiveFilters('counterparty'));
        $this->assertTrue($table->columnHasActiveFilters('type'));
        $this->assertSame(['title'], $table->columnFilterChipKeys('title'));

        $table->clearColumnFilter('title');
        $this->assertSame('', $table->titleFilter);
        $this->assertSame('PL12', $table->counterpartyFilter);
        $this->assertSame('card', $table->typeFilter);
        $this->assertSame('4', $table->companyFilter);

        $table->clearColumnFilter('type');
        $this->assertSame('', $table->typeFilter);
        $this->assertSame('PL12', $table->counterpartyFilter);
    }

    public function test_source_filter_is_column_scoped(): void
    {
        $table = new BankTransactionsTable;
        $table->sourceKindFilter = 'pdf';
        $table->sourceBankFilter = 'mbank';
        $table->typeFilter = 'card';

        $this->assertTrue($table->columnHasActiveFilters('source'));
        $this->assertSame(['source_kind', 'source_bank'], $table->columnFilterChipKeys('source'));

        $table->clearColumnFilter('source');
        $this->assertSame('', $table->sourceKindFilter);
        $this->assertSame('', $table->sourceBankFilter);
        $this->assertSame('card', $table->typeFilter);
    }
}
