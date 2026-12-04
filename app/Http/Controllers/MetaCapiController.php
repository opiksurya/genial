<?php

namespace App\Http\Controllers;

use App\Services\MetaCapiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class MetaCapiController extends Controller
{
    /**
     * Events the public site may report from the browser. Value-bearing events such as
     * Purchase must only come from trusted server-side code, never from this endpoint.
     *
     * @var list<string>
     */
    public const ALLOWED_EVENTS = ['Lead', 'Contact'];

    /**
     * custom_data keys accepted from the browser. Value and currency are always set server-side.
     *
     * @var list<string>
     */
    public const ALLOWED_CUSTOM_DATA_KEYS = ['content_name'];

    /**
     * Track a client-side CAPI event (e.g. WhatsApp Lead click).
     */
    public function track(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_name' => ['required', 'string', Rule::in(self::ALLOWED_EVENTS)],
            'event_id' => ['required', 'string', 'max:100'],
            'source_url' => ['nullable', 'string', 'max:2048'],
            'custom_data' => ['nullable', 'array'],
            'custom_data.content_name' => ['nullable', 'string', 'max:100'],
        ]);

        $customData = array_filter(
            Arr::only($validated['custom_data'] ?? [], self::ALLOWED_CUSTOM_DATA_KEYS),
            fn (mixed $value): bool => $value !== null && $value !== '',
        );

        $userData = [
            'client_ip_address' => $request->ip(),
            'client_user_agent' => $request->userAgent(),
            'fbp' => $request->cookie('_fbp'),
            'fbc' => $request->cookie('_fbc'),
        ];

        $success = MetaCapiService::sendEvent(
            $validated['event_name'],
            $userData,
            $customData ?: ['content_name' => 'WhatsApp Contact Click'],
            $validated['event_id'],
            $validated['source_url'] ?? $request->header('referer')
        );

        return response()->json([
            'success' => $success,
        ]);
    }
}
