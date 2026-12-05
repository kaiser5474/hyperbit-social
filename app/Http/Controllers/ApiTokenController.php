<?php

namespace App\Http\Controllers;

use App\Models\PersonalAccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(): View
    {
        $tokens = auth()->user()->apiTokens()
            ->orderByDesc('created_at')
            ->get();

        return view('settings.api-tokens', [
            'tokens' => $tokens,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $plainToken = PersonalAccessToken::generateToken();

        auth()->user()->apiTokens()->create([
            'name' => $request->name,
            'token' => PersonalAccessToken::hashToken($plainToken),
            'expires_at' => $request->expires_at,
        ]);

        return redirect()->route('settings.api-tokens.index')
            ->with('newToken', $plainToken)
            ->with('success', __('API token created successfully. Copy it now — it won\'t be shown again.'));
    }

    public function destroy(PersonalAccessToken $token): RedirectResponse
    {
        if ($token->user_id !== auth()->id()) {
            abort(403);
        }

        $token->delete();

        return redirect()->route('settings.api-tokens.index')
            ->with('success', __('API token revoked successfully.'));
    }
}
