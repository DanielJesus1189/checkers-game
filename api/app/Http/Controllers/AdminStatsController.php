<?php

namespace App\Http\Controllers;

use App\Services\StatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStatsController extends Controller
{
    public function __construct(private readonly StatsService $stats) {}

    public function index(Request $request): JsonResponse
    {
        $data = $this->stats->overview(
            $request->input('from'),
            $request->input('to')
        );

        return response()->json(['data' => $data]);
    }
}
