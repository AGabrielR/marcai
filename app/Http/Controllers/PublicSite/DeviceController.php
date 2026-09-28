<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\CustomerDeviceService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public const CLAIM_KEY = 'shortcut_claim';

    public function __construct(
        protected TenantContext $context,
        protected CustomerDeviceService $devices,
    ) {}

    public function forget(Request $request): RedirectResponse
    {
        $this->devices->forget($this->context->currentOrFail(), $request->cookie(CustomerDeviceService::COOKIE));

        return back()->withCookie($this->devices->forgetCookie());
    }

    public function link(Request $request, int $customer): RedirectResponse
    {
        $this->context->currentOrFail();

        if ($request->hasValidSignature(false)) {
            $request->session()->put(self::CLAIM_KEY, [
                'customer' => $customer,
                'version' => $request->integer('v'),
            ]);
        }

        return redirect('/');
    }

    public function claim(Request $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();
        $claim = $request->session()->pull(self::CLAIM_KEY);

        if (! is_array($claim)) {
            return redirect('/');
        }

        $cookie = $this->devices->claim(
            $tenant,
            (int) ($claim['customer'] ?? 0),
            (int) ($claim['version'] ?? -1),
            $request->cookie(CustomerDeviceService::COOKIE)
        );

        return $cookie ? redirect('/')->withCookie($cookie) : redirect('/');
    }
}
