<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class SystemConfigController extends Controller
{
    public function index(): View
    {
        return view('system-config.index');
    }
}
