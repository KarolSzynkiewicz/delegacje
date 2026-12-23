<?php

namespace App\Livewire;

use App\Models\BankTransaction;
use App\Models\CostEntry;
use App\Models\Department;
use App\Models\Project;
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

    public bool $mpkPickerOpen = false;

    public string $mpkPickerType = 'company';

    public string $mpkSearch = '';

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
        $this->mpkPickerOpen = false;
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
        $this->mpkPickerOpen = false;
        $tx = $this->transaction();
        $first = $tx->concernItems()[0]['type'] ?? $tx->concernable_type;
        $this->concernablePickerType = array_key_exists((string) $first, CostEntry::concernableTypeOptions())
            ? (string) $first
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
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $class = $this->concernableModelClass($type);
        abort_unless($class::query()->whereKey($id)->exists(), 404);

        $tx = $this->transaction();
        app(\App\Services\BankConcernSync::class)->toggle($tx, $type, $id);
        $tx->forceFill(['classification_manual' => true])->saveQuietly();
        CostMpk::refresh($tx->fresh(['concerns', 'activeCostLinks.costEntry']));
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'concernable');
    }

    public function removeConcernTag(string $type, int $id): void
    {
        $this->assertCanUpdate();
        abort_unless(array_key_exists($type, CostEntry::concernableTypeOptions()), 422);
        $tx = $this->transaction();
        $sync = app(\App\Services\BankConcernSync::class);
        $pairs = array_values(array_filter(
            $sync->pairs($tx),
            fn (array $pair) => ! ($pair[0] === $type && $pair[1] === $id)
        ));
        $sync->sync($tx, $pairs);
        $tx->forceFill(['classification_manual' => true])->saveQuietly();
        CostMpk::refresh($tx->fresh(['concerns', 'activeCostLinks.costEntry']));
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'concernable');
    }

    public function clearConcernable(): void
    {
        $this->assertCanUpdate();
        $tx = $this->transaction();
        app(\App\Services\BankConcernSync::class)->clear($tx);
        $tx->forceFill(['classification_manual' => true])->saveQuietly();
        CostMpk::refresh($tx->fresh(['concerns', 'activeCostLinks.costEntry']));
        $this->closeConcernablePicker();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'concernable');
    }

    public function openMpkPicker(): void
    {
        $this->assertCanUpdate();
        $this->categoryPickerOpen = false;
        $this->concernablePickerOpen = false;
        $tx = $this->transaction();
        $this->mpkPickerType = array_key_exists((string) $tx->mpk_type, CostEntry::mpkTypeOptions())
            ? (string) $tx->mpk_type
            : CostEntry::MPK_COMPANY;
        $this->mpkSearch = '';
        $this->mpkPickerOpen = true;
    }

    public function closeMpkPicker(): void
    {
        $this->mpkPickerOpen = false;
        $this->mpkSearch = '';
    }

    public function setMpkPickerType(string $type): void
    {
        abort_unless(array_key_exists($type, CostEntry::mpkTypeOptions()), 422);
        $this->mpkPickerType = $type;
        $this->mpkSearch = '';
    }

    public function pickMpk(?int $id = null): void
    {
        $this->assertCanUpdate();
        $type = $this->mpkPickerType;
        abort_unless(array_key_exists($type, CostEntry::mpkTypeOptions()), 422);

        $mpkId = null;
        if ($type === CostEntry::MPK_PROJECT) {
            abort_unless($id !== null && Project::query()->whereKey($id)->exists(), 404);
            $mpkId = $id;
        } elseif ($type === CostEntry::MPK_DEPARTMENT) {
            abort_unless($id !== null && Department::query()->whereKey($id)->exists(), 404);
            $mpkId = $id;
        }

        $tx = $this->transaction();
        $tx->update([
            'mpk_type' => $type,
            'mpk_id' => $mpkId,
            'mpk_manual' => true,
            'classification_manual' => true,
        ]);
        $this->closeMpkPicker();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'mpk');
    }

    public function clearMpk(): void
    {
        $this->assertCanUpdate();
        $tx = $this->transaction();
        $tx->update([
            'mpk_type' => null,
            'mpk_id' => null,
            'mpk_manual' => false,
            'classification_manual' => true,
        ]);
        CostMpk::refresh($tx->fresh(['activeCostLinks.costEntry']));
        $this->closeMpkPicker();
        $this->dispatch('bank-classification-saved', id: $this->transactionId, field: 'mpk');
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
        $tx = $this->transaction()->loadMissing(['concernable', 'concerns.concernable', 'mpkProject', 'activeCostLinks.costEntry.concerns.concernable']);

        return view('livewire.bank-transaction-classification', [
            'transaction' => $tx,
            'categoryGroupOptions' => CostTaxonomy::groups(),
            'concernableTypeOptions' => CostEntry::concernableTypeOptions(),
            'concernableOptions' => $this->concernableOptions(),
            'pickerSelectedConcernKeys' => collect(app(\App\Services\BankConcernSync::class)->pairs($tx))
                ->map(fn (array $pair) => $pair[0].':'.$pair[1])
                ->all(),
            'mpkTypeOptions' => CostEntry::mpkTypeOptions(),
            'mpkOptions' => $this->mpkOptions(),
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
        return \App\Support\ConcernTags::modelClass($type);
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    protected function concernableOptions(): Collection
    {
        if (! $this->concernablePickerOpen) {
            return collect();
        }

        return \App\Support\ConcernTags::options($this->concernablePickerType, trim($this->concernableSearch), 25);
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    protected function mpkOptions(): Collection
    {
        if (! $this->mpkPickerOpen) {
            return collect();
        }

        $term = trim($this->mpkSearch);

        if ($this->mpkPickerType === CostEntry::MPK_COMPANY) {
            return collect([['id' => 0, 'label' => 'Cała firma']]);
        }

        if ($this->mpkPickerType === CostEntry::MPK_DEPARTMENT) {
            return Department::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(25)
                ->get(['id', 'name'])
                ->map(fn (Department $d) => ['id' => $d->id, 'label' => $d->name]);
        }

        return Project::query()
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name'])
            ->map(fn (Project $p) => ['id' => $p->id, 'label' => $p->name]);
    }

    private function assertCanUpdate(): void
    {
        abort_unless($this->canUpdate, 403);
    }
}
