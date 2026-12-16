<?php

namespace App\Livewire;

use App\Models\CostLink;
use Illuminate\View\View;
use Livewire\Component;

class BankLinkPreview extends Component
{
    public ?string $src = null;

    public ?string $href = null;

    public string $title = 'Podgląd';

    public function open(int $linkId, string $axis): void
    {
        $this->resetErrorBag('preview');
        $this->src = null;
        $this->href = null;
        $this->title = 'Podgląd';

        abort_unless(in_array($axis, ['cost', 'ksef'], true), 404);
        $user = auth()->user();
        abort_unless($user?->hasPermission('bank-transactions.view'), 403);

        $document = $axis === 'ksef';
        $permission = $document ? 'ksef-invoices.view' : 'cost-registry.view';
        if (! $user->hasPermission($permission)) {
            $this->addError('preview', 'Nie masz uprawnień do podglądu tej pozycji.');

            return;
        }

        $link = CostLink::query()
            ->whereHas('bankTransaction')
            ->whereHas($document ? 'ksefInvoice' : 'costEntry')
            ->with($document
                ? 'ksefInvoice:id,invoice_number'
                : 'costEntry:id,name,source_type,source_id')
            ->find($linkId);

        if (! $link) {
            $this->addError('preview', 'Nie znaleziono powiązania. Odśwież wyciąg.');

            return;
        }

        // Ten sam ekran co po wejściu w koszt / FV — tylko w ramce z ?embed=1.
        if ($document) {
            $this->href = route('ksef-invoices.show', $link->ksef_invoice_id);
            $this->title = 'Faktura '.$link->ksefInvoice->invoice_number;
        } else {
            $this->href = $link->costEntry->detailUrl();
            $this->title = $link->costEntry->name;
        }

        $this->src = $this->href.(str_contains($this->href, '?') ? '&' : '?').'embed=1';
    }

    public function render(): View
    {
        return view('livewire.bank-link-preview');
    }
}
