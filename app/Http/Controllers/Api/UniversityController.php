<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\University;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $universities = University::query()
            ->with('campuses')
            ->when($request->filled('city'), fn ($query) => $query->withCampusInCity($request->string('city')->toString()))
            ->when($request->filled('tier'), fn ($query) => $query->where('tier', $request->integer('tier')))
            ->when($request->filled('sector'), fn ($query) => $query->where('sector', $request->string('sector')))
            ->orderBy('name')
            ->get();

        return response()->json($universities);
    }
}
