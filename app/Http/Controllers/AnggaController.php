<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AnggaController extends Controller
{
    public function show(Request $request)
    {
        $row = DB::table('personal_ledgers')->where('user_id', $request->user()->getKey())->first();

        return response()->view('angga', [
            'ledger' => $row ? Crypt::decryptString($row->payload) : null,
            'revision' => (int) ($row->revision ?? 0),
        ])->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'DENY');
    }

    public function save(Request $request)
    {
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'data' => ['required', 'string', 'max:2000000', 'json'],
        ]);
        $data = json_decode($input['data'], true);
        foreach (['log', 'wallets', 'rules', 'goals', 'budget'] as $key) {
            abort_unless(is_array($data[$key] ?? null), 422);
        }
        abort_unless(count($data['wallets']) > 0, 422);

        $id = $request->user()->getKey();
        $revision = (int) $input['revision'];
        $changes = [
            'revision' => $revision + 1,
            'payload' => Crypt::encryptString($input['data']),
        ];
        $table = DB::table('personal_ledgers');
        $written = $revision === 0
            ? $table->insertOrIgnore(['user_id' => $id] + $changes)
            : $table->where('user_id', $id)->where('revision', $revision)->update($changes);
        abort_unless($written === 1, 409);

        return response()->json(['revision' => $revision + 1]);
    }
}
