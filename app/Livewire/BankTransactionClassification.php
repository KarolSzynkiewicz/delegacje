<?php

namespace App\Livewire;

use App\Models\Accommodation;
use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\LogisticsEvent;
use App\Models\Project;
use App\Models\Vehicle;
use App\Support\CostMpk;
use App\Support\CostTaxonomy;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Klasyfikacja cash na przelewie: istotność, kategoria, dotyczy, plik FV.
 */
class BankTransactionClassification extends Component
{
    use WithFileUploads;

    public int $transactionId;

    public bool $canUpdate = false;

    public bool $compact = false;

    public bool $categoryPickerOpen = false;

    public bool $concernablePickerOpen = false;

    public string $concernablePickerType = 'project';

    public string $concernableSearch = '';

    public $invoiceUpload = null;

    public function mount(BankTransaction $transaction, bool $compact = false): void
    {
        $this->transactionId = $transaction->id;
        $this->compact = $compact;
        $user = auth()->user();
        $this->canUpdate = $user !== null && (
            $user->hasPermission('cost-links.update')
            || $user->hasPermission('cost-registry.update')
        );
    }

    public function openCategoryPicker(): void
    {
        $this->assertCanUpdate();
        $this->concernablePickerOpen = false;
        $this->categoryPickerOpen = true;
    }

    public function closeCategoryPicker(): void
    {
        $this->categoryPickerOpen = false;
    }

    public function pickCategory(string $leaf): void
    {
        $this->assertCanUpdate();
        abort_unless(CostTaxonomy::isValid($leaf), 422);

        $tx = $this->transaction();
        $tx->update([
            'category' => $leaf,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($tx->fresh(['activeCostLinks.costEntry']));
        $this->categoryPickerOpen = false;
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'category');
    }

    public function clearCategory(): void
    {
        $this->assertCanUpdate();
        $tx = $this->transaction();
        $tx->update([
            'category' => null,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($tx->fresh(['activeCostLinks.costEntry']));
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'category');
    }

    public function openConcernablePicker(): void
    {
        $this->assertCanUpdate();
        $this->categoryPickerOpen = false;
        $tx = $this->transaction();
        $this->concernablePickerType = array_key_exists((string) $tx->concernable_type, CostEntry::concernableTypeOptions())
            ? (string) $tx->concernable_type
            : 'project';
        $this->concernableSearch = '';
        $this->concernablePickerOpen = true;
    }

    public function closeConcernablePicker(): void
    {
        $this->concernablePickerOpen = false;
        $this->concernableSearch = '';
    }

    public function setConcernablePickerType(string $type): void
    {
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $this->concernablePickerType = $type;
        $this->concernableSearch = '';
    }

    public function pickConcernable(int $id): void
    {
        $this->assertCanUpdate();
        $type = $this->concernablePickerType;
        $class = $this->concernableModelClass($type);
        abort_unless($class::query()->whereKey($id)->exists(), 404);

        $tx = $this->transaction();
        $tx->update([
            'concernable_type' => $type,
            'concernable_id' => $id,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($tx->fresh(['activeCostLinks.costEntry']));
        $this->closeConcernablePicker();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'concernable');
    }

    public function clearConcernable(): void
    {
        $this->assertCanUpdate();
        $tx = $this->transaction();
        $tx->update([
            'concernable_type' => null,
            'concernable_id' => null,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($tx->fresh(['activeCostLinks.costEntry']));
        $this->closeConcernablePicker();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'concernable');
    }

    public function toggleIrrelevant(): void
    {
        $this->assertCanUpdate();
        $tx = $this->transaction();
        $tx->update([
            'financially_irrelevant' => ! $tx->financially_irrelevant,
            'classification_manual' => true,
        ]);
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'financially_irrelevant');
    }

    public function saveInvoice(): void
    {
        $this->assertCanUpdate();
        $this->validate([
            'invoiceUpload' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $tx = $this->transaction();
        $path = $this->invoiceUpload->store('bank-invoices/'.$tx->id, BankTransaction::INVOICE_DISK);
        $original = trim(str_replace(["\r", "\n"], '', (string) $this->invoiceUpload->getClientOriginalName()));
        $tx->replaceInvoice($path, $original !== '' ? mb_substr($original, 0, 255) : 'faktura');
        $this->invoiceUpload = null;
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'invoice');
    }

    public function removeInvoice(): void
    {
        $this->assertCanUpdate();
        $this->transaction()->clearInvoice();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'invoice');
    }

    public function render()
    {
        $tx = $this->transaction()->loadMissing(['concernable', 'mpkProject', 'activeCostLinks.costEntry']);

        return view('livewire.bank-transaction-classification', [
            'transaction' => $tx,
            'categoryGroupOptions' => CostTaxonomy::groups(),
            'concernableTypeOptions' => CostEntry::concernableTypeOptions(),
            'concernableOptions' => $this->concernableOptions(),
        ]);
    }

    private function transaction(): BankTransaction
    {
        return BankTransaction::query()->findOrFail($this->transactionId);
    }

    /**
     * @return class-string
     */
    private function concernableModelClass(string $type): string
    {
        return match ($type) {
            'project' => Project::class,
            'employee' => Employee::class,
            'vehicle' => Vehicle::class,
            'accommodation' => Accommodation::class,
            'logistics_event' => LogisticsEvent::class,
            default => throw new \InvalidArgumentException('Unknown concernable type'),
        };
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    protected function concernableOptions(): Collection
    {
        if (! $this->concernablePickerOpen) {
            return collect();
        }

        $term = trim($this->concernableSearch);
        $type = $this->concernablePickerType;

        return match ($type) {
            'project' => Project::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit(25)
                ->get(['id', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => $p->name]),
            'employee' => Employee::query()
                ->when($term !== '', function ($q) use ($term) {
                    $q->where(function ($inner) use ($term) {
                        $inner->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%']);
                    });
                })
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->limit(25)
                ->get(['id', 'first_name', 'last_name'])
                ->map(fn (Employee $e) => ['id' => $e->id, 'label' => $e->full_name]),
            'vehicle' => Vehicle::query()
                ->when($term !== '', fn ($q) => $q->where('registration_number', 'like', '%'.$term.'%'))
                ->orderBy('registration_number')
                ->limit(25)
                ->get(['id', 'registration_number'])
                ->map(fn (Vehicle $v) => ['id' => $v->id, 'label' => $v->registration_number]),
            'accommodation' => Accommodation::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit(25)
                ->get(['id', 'name'])
                ->map(fn (Accommodation $a) => ['id' => $a->id, 'label' => $a->name ?: ('Mieszkanie #'.$a->id)]),
            'logistics_event' => LogisticsEvent::query()
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term);
                    } else {
                        $q->where('notes', 'like', '%'.$term.'%');
                    }
                })
                ->latest('event_date')
                ->limit(25)
                ->get(['id', 'event_date', 'type'])
                ->map(fn (LogisticsEvent $e) => [
                    'id' => $e->id,
                    'label' => 'Wyjazd #'.$e->id
                        .($e->event_date ? ' · '.$e->event_date->format('Y-m-d') : ''),
                ]),
            default => collect(),
        };
    }

    private function assertCanUpdate(): void
    {
        abort_unless($this->canUpdate, 403);
    }
}
