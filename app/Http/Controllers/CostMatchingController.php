<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CostMatchingController extends Controller
{
    public function index(): View
    {
        return view('cost-matching.index');
    }

    /**
     * Stub pod uprawnienie cost-links.update — właściwe akcje są w Livewire.
     */
    public function linkPermissionStub(): RedirectResponse
    {
        return redirect()->route('cost-matching.index');
    }
}
