<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSubscriptionUsageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UsageController extends Controller
{
    public function __construct(private readonly PlatformSubscriptionUsageService $service) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        return view('platform.usage.index', ['usage' => $this->service->report($data['search'] ?? null)]);
    }
}
