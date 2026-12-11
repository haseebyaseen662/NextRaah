<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('pricing', [
            'plans' => SubscriptionPlan::query()
                ->where('is_active', true)
                ->orderBy('price_pkr')
                ->get(),
            'hasPaidPlan' => $request->user()->activeWebSubscriptions()->exists(),
        ]);
    }
}
