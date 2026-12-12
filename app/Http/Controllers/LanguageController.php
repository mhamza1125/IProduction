<?php

namespace App\Http\Controllers;

use App\Support\Localization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A user's own interface language (Profile). Empty = the company default.
 */
class LanguageController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['nullable', 'string', Rule::in(array_keys(Localization::available()))]]);
        $user = $request->user();
        abort_if($user === null, 403);
        $user->forceFill(['locale' => $data['locale'] ?: null])->save();

        return back()->with('status', 'language-updated');
    }
}
