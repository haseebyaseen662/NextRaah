<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HelpCenterController extends Controller
{
    public function __invoke(): View
    {
        return view('help.index');
    }
}
