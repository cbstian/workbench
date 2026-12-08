<?php

namespace App\Http\Controllers;

use App\Support\ItemIcon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Search of the icon picker (<x-ui.icon-picker>): technology logos (Simple
 * Icons) or technical icons (Tabler) whose name contains the query, each with
 * its value and server-rendered SVG. With `value`, the one icon it names (to
 * show the current icon of a field).
 */
class SearchItemIconsController extends Controller
{
    public function __invoke(Request $request, ItemIcon $icons): JsonResponse
    {
        $validated = $request->validate([
            'value' => ['nullable', 'string', 'max:64'],
            'set' => ['required_without:value', Rule::in([ItemIcon::BRAND, ItemIcon::TECHNICAL])],
            'q' => ['nullable', 'string', 'max:60'],
        ]);

        $results = isset($validated['value'])
            ? array_values(array_filter([$icons->find($validated['value'])]))
            : $icons->search($validated['set'], $validated['q'] ?? '');

        return response()
            ->json(['icons' => $results])
            ->header('Cache-Control', 'private, max-age=3600');
    }
}
