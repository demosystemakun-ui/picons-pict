<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user()->loadMissing('department');

        return view('profile.edit', [
            'user' => $user,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'email'               => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone_number'        => ['nullable', 'string', 'max:30'],
            'bank_name'           => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:50', 'regex:/^[0-9\-\s]+$/'],
            'bank_account_name'   => ['nullable', 'string', 'max:150'],
        ], [
            'bank_account_number.regex' => 'Nomor rekening bank hanya boleh berisi angka, spasi, atau tanda hubung (-).',
        ]);

        if (array_key_exists('bank_account_number', $validated) && $validated['bank_account_number'] !== null) {
            $validated['bank_account_number'] = preg_replace('/\s+/', '', trim((string) $validated['bank_account_number']));
        }

        $payload = [];
        foreach ($validated as $key => $val) {
            if (Schema::hasColumn('users', $key)) {
                $payload[$key] = $val;
            }
        }

        $user->update($payload);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Profil dan informasi rekening bank berhasil diperbarui.');
    }
}