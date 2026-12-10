<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSubscriptionExpiryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionExpiryController extends Controller
{
    public function __construct(private readonly PlatformSubscriptionExpiryService $service) {}

    public function index(Request $request): View
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'scope' => ['nullable', Rule::in(['upcoming', 'overdue'])],
        ]);
        $days = (int)($data['days'] ?? 30);
        $scope = $data['scope'] ?? 'upcoming';
        return view('platform.subscription-expiry.index', [
            'subscriptions' => $this->service->report($days, $scope), 'days' => $days, 'scope' => $scope,
        ]);
    }
}
