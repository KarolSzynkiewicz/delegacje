<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function index(): View
    {
        return view('organization.index');
    }

    public function costs(): View
    {
        return view('organization.costs');
    }

    public function update(): RedirectResponse
    {
        return redirect()->route('organization.index');
    }
}
