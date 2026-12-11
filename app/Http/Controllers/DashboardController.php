<?php

namespace App\Http\Controllers;

use App\Services\BuildDashboardPayload;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, BuildDashboardPayload $payload): View
    {
        $data = $payload->forUser($request->user());

        return view('dashboard', [
            'payload' => $data,
            'universities' => $data['universities'],
            'upcoming' => $data['upcoming'],
            'summary' => $data['summary'],
            'today' => $data['today'],
            'limit' => $data['limit'],
        ]);
    }
}
