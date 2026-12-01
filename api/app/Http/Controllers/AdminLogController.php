<?php

namespace App\Http\Controllers;

use App\Http\Resources\AdminLogResource;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = AdminLog::query()->with('admin');

        if ($request->filled('admin_id')) {
            $query->where('admin_id', (int) $request->input('admin_id'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }
        if ($request->filled('target_type')) {
            $query->where('target_type', $request->string('target_type')->toString());
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $query->orderByDesc('created_at');

        return AdminLogResource::collection($query->paginate((int) $request->integer('per_page', 15)));
    }
}
