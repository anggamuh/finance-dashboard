<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class OutboundController extends Controller
{
    private const CODE = 'regex:/^[A-Z0-9][A-Z0-9._-]{4,59}$/D';

    private const NAMES = ['SS', 'Shopee Niia', 'MR Shopee', 'TikTok Grosir'];

    public function sync(Request $request)
    {
        $payload = $request->validate([
            'date' => ['required', 'date_format:dmY'],
            'action' => ['required', 'in:read,create,add,undo'],
            'tickets' => ['sometimes', 'array', 'list', 'min:1', 'max:30'],
            'tickets.*' => ['uuid', 'distinct:ignore_case'],
            'monitor' => ['sometimes', 'boolean'],
            'items' => ['required_if:action,add,undo', 'array', 'max:30'],
            'items.*' => ['array:shop,folder,code'],
            'items.*.shop' => ['required', 'integer', 'between:0,3'],
            'items.*.code' => ['required', 'string', self::CODE],
            'items.*.folder' => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9 ._-]{0,39}$/D'],
        ]);
        foreach ($payload['items'] ?? [] as $i => $item) {
            $payload['items'][$i]['shop'] = (int) $item['shop'];
        }

        if (isset($payload['tickets'])) {
            return $this->receive($payload, $request->user()->id);
        }

        return $this->process($payload, $request->user()->id);
    }

    public function import(Request $request)
    {
        $payload = $request->validate([
            'date' => ['required', 'date_format:dmY'],
            'shop' => ['required', 'integer', 'between:0,3'],
            'codes' => ['present', 'array', 'max:10000'],
            'codes.*' => ['string', self::CODE],
        ]);

        return $this->process(['action' => 'import'] + $payload, $request->user()->id);
    }

    private function process(array $payload, int $user)
    {
        $date = CarbonImmutable::createFromFormat('dmY', $payload['date'])->toDateString();
        $monitor = $payload['action'] === 'read' && ! empty($payload['monitor']);
        unset($payload['monitor']);
        $remote = config('outbound.url') || config('outbound.key');
        $fresh = 'outbound:refreshed:'.$date;
        // Dashboard polling can read a committed snapshot while a phone writes.
        // Manual refresh still asks Sheets directly.
        if ($monitor && (! $remote || Cache::has($fresh))) {
            if ($cached = $this->snapshot($date, $remote)) {
                return $cached;
            }
        }
        $lock = Cache::lock('outbound:'.$date, 70);
        if (! $lock->get()) {
            if ($monitor && ($cached = $this->snapshot($date, $remote))) {
                return $cached;
            }

            return response()->json(['code' => 'sync_busy', 'error' => 'Sedang sinkronisasi. Coba lagi sebentar.'], 409)
                ->header('Retry-After', '1');
        }
        try {
            return $this->commitDay($payload, $user, $date, $remote);
        } finally {
            $lock->release();
        }
    }

    // The unique ticket belongs to an individual scan, not to a resi. A lost
    // acknowledgement can be retried even if the original item has since been undone.
    private function receive(array $payload, int $user)
    {
        $day = CarbonImmutable::createFromFormat('dmY', $payload['date'])->toDateString();
        $remote = config('outbound.url') || config('outbound.key');
        $tickets = $payload['tickets'];
        $items = array_values($payload['items']);
        abort_unless($payload['action'] === 'add' && count($items) === count($tickets), 422);
        $rows = DB::transaction(function () use ($items, $tickets, $day, $user, $remote) {
            $query = DB::table('outbound_receipts')->where('operator', $user)->whereIn('ticket', $tickets);
            $existing = $query->pluck('ticket')->all();
            $new = [];
            foreach ($items as $i => $item) {
                if (! in_array($tickets[$i], $existing, true)) {
                    $new[] = $item + [
                        'ticket' => $tickets[$i], 'day' => $day, 'operator' => $user,
                        'uses_sheets' => $remote, 'available_at' => now(),
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
            if ($new) {
                DB::table('outbound_receipts')->insertOrIgnore($new);
            }
            $rows = $query->useWritePdo()->get()->keyBy('ticket');
            foreach ($items as $i => $item) {
                $row = $rows->get($tickets[$i]);
                if (! $row || $row->day !== $day || $row->code !== $item['code']
                    || (int) $row->shop !== $item['shop'] || $row->folder !== $item['folder']
                    || (bool) $row->uses_sheets !== $remote) {
                    throw ValidationException::withMessages(['items' => 'Data antrean berbeda. Periksa resi dan sumber penyimpanan.']);
                }
            }

            return $rows;
        }, 3);

        $pending = $rows->whereNull('result');
        if ($pending->isNotEmpty() && ! app()->runningInConsole()) {
            app()->terminating(fn () => $this->drain($day));
        }
        $snapshot = $this->snapshot($day, $remote);

        // A lost Sheets reply can leave our own write visible on retry.
        // Keep "exists" and ownership intact, but flag uncertain attribution.
        $uncertain = $rows->filter(fn ($row) => $remote && $row->result === 'exists' && $row->attempts > 0);
        if ($uncertain->isNotEmpty()) {
            $confirmed = DB::table('outbound_receipts')->where('day', $day)
                ->where('uses_sheets', true)->where('result', 'ok')
                ->whereIn('code', $uncertain->pluck('code'))->pluck('code');
            $uncertain = $uncertain->reject(fn ($row) => $confirmed->containsStrict($row->code));
        }

        return response()->json([
            'ok' => true,
            'data' => $snapshot?->getData(true)['data'],
            'result' => array_map(fn ($ticket) => $rows[$ticket]->result ?? 'queued', $tickets),
            'rechecked' => array_map(fn ($ticket) => $uncertain->has($ticket), $tickets),
            'retrying' => $pending->contains(fn ($row) => $row->attempts > 0),
        ]);
    }

    // Only the forwarder needs the date lock. Intake and receipt polling never wait on Sheets.
    public function drain(string $day): int
    {
        $lock = Cache::lock('outbound:'.$day, 70);
        if (! $lock->get()) {
            return 0;
        }
        try {
            $remote = config('outbound.url') || config('outbound.key');
            $ready = DB::table('outbound_receipts')->where('day', $day)->whereNull('result')
                ->where('uses_sheets', $remote)->where('available_at', '<=', now())
                ->orderBy('available_at')->orderBy('id')->limit(30)->get();
            if ($ready->isEmpty()) {
                return 0;
            }
            // Isolate failed items on retry. Never send a code twice in one Sheets call.
            $batch = $ready->first()->attempts > 0 ? $ready->take(1) : $ready->where('attempts', 0);
            $batch = $batch->uniqueStrict('code')->values();
            $items = $batch->map(fn ($row) => [
                'shop' => (int) $row->shop, 'code' => $row->code, 'folder' => $row->folder,
            ])->all();
            try {
                $this->commitDay([
                    'date' => CarbonImmutable::parse($day)->format('dmY'), 'items' => $items, 'action' => 'add',
                ], (int) $batch->first()->operator, $day, $remote, $batch);

                return $batch->count();
            } catch (\Throwable $error) {
                DB::table('outbound_receipts')->whereIn('id', $batch->pluck('id'))->whereNull('result')->update([
                    'attempts' => DB::raw('attempts + 1'),
                    'available_at' => now()->addSeconds(min(300, 5 * 2 ** min(6, $batch->first()->attempts))),
                    'updated_at' => now(),
                ]);
                report($error);

                return 0;
            }
        } finally {
            $lock->release();
        }
    }

    private function commitDay(array $payload, int $user, string $date, bool $remote, $batch = [])
    {
        $record = DB::table('outbound_days')->where('day', $date)->first();
        $data = $record ? json_decode($record->stores, true) : array_fill(0, 4, ['scan' => [], 'online' => []]);
        $owners = json_decode($record->operators ?? '{}', true);
        $imports = json_decode($record->imports ?? '{}', true);
        $action = $payload['action'];
        $items = $payload['items'] ?? [];
        $result = [];

        // Never replace local scans with a Sheets snapshot (or vice versa) after a configuration change.
        if ($record && (bool) $record->uses_sheets !== $remote && collect($data)->contains(fn ($store) => ! empty($store['scan']))) {
            throw ValidationException::withMessages(['source' => 'Sumber scan berubah. Periksa data hari ini sebelum beralih.']);
        }

        if ($action === 'undo') {
            abort_unless(count($items) === 1, 422);
            $item = $items[0];
            $owner = $owners[$item['code']] ?? null;
            abort_unless($owner && $owner['user'] === $user && $owner['shop'] === $item['shop']
                && $owner['folder'] === $item['folder'], 403);
        }

        if ($action === 'import') {
            if ($payload['codes']) {
                $imports[$payload['shop']] = array_values(array_unique($payload['codes']));
            } else {
                unset($imports[$payload['shop']]);
            }
        } elseif ($remote) {
            $reply = $this->sheets($payload);
            $data = $reply['data'];
            $result = $reply['result'];
        } elseif ($action === 'add') {
            foreach ($items as $item) {
                $shop = $item['shop'];
                $existing = collect($data)->search(fn ($store) => in_array($item['code'], $store['scan'], true));
                if ($existing === false) {
                    $data[$shop]['scan'][] = $item['code'];
                    $result[] = 'ok';
                } else {
                    $result[] = $existing === $shop ? 'exists' : 'other';
                }
            }
        } elseif ($action === 'undo') {
            $shop = $item['shop'];
            $data[$shop]['scan'] = array_values(array_diff($data[$shop]['scan'], [$item['code']]));
        }

        if ($action === 'add') {
            foreach ($items as $i => $item) {
                if (($result[$i] ?? null) === 'ok') {
                    $owners[$item['code']] = ['user' => (int) ($batch[$i]->operator ?? $user), 'shop' => $item['shop'], 'folder' => $item['folder'], 'time' => now('Asia/Jakarta')->format('H:i:s')];
                }
            }
        }
        foreach ($owners as $code => $owner) {
            if (! in_array((string) $code, $data[$owner['shop']]['scan'], true)) {
                unset($owners[$code]);
            }
        }

        $snapshot = ['uses_sheets' => $remote, 'stores' => json_encode($data, JSON_THROW_ON_ERROR), 'operators' => json_encode($owners, JSON_THROW_ON_ERROR), 'imports' => json_encode($imports, JSON_THROW_ON_ERROR)];
        DB::transaction(function () use ($date, $record, $action, $data, $owners, $snapshot, $batch, $result) {
            if (! $record || $action !== 'read' || $data !== json_decode($record->stores, true) || $owners !== json_decode($record->operators, true)) {
                DB::table('outbound_days')->updateOrInsert(['day' => $date], $snapshot + ['updated_at' => now()]);
            }
            foreach ($batch as $i => $row) {
                $status = $result[$i] ?? null;
                $found = collect($data)->search(fn ($store) => in_array($row->code, $store['scan'], true));
                if (! in_array($status, ['ok', 'exists', 'other'], true) || $found === false
                    || (($status === 'other') === ((int) $found === (int) $row->shop))) {
                    throw ValidationException::withMessages(['sheets' => 'Konfirmasi resi belum lengkap.']);
                }
                DB::table('outbound_receipts')->where('id', $row->id)->update(['result' => $status, 'updated_at' => now()]);
            }
        });
        if ($remote && $action !== 'import') {
            Cache::put('outbound:refreshed:'.$date, true, 45);
        }

        return $this->syncResponse($data, $owners, $imports, $result);
    }

    private function snapshot(string $date, bool $remote)
    {
        $record = DB::table('outbound_days')->where('day', $date)->first();
        if (! $record || (bool) $record->uses_sheets !== $remote) {
            return null;
        }

        return $this->syncResponse(
            json_decode($record->stores, true),
            json_decode($record->operators ?? '{}', true),
            json_decode($record->imports ?? '{}', true),
            [],
        );
    }

    private function syncResponse(array $data, array $owners, array $imports, array $result)
    {
        foreach ($data as $i => &$store) {
            $store['imported'] = isset($imports[$i]);
            $store['online'] = $imports[$i] ?? $store['online'];
            $store['times'] = array_map(fn ($code) => $owners[$code]['time'] ?? null, $store['scan']);
        }

        return response()->json(['ok' => true, 'data' => $data, 'result' => $result]);
    }

    private function sheets(array $payload): array
    {
        $url = config('outbound.url');
        $key = config('outbound.key');
        if (! $key || ! preg_match('~^https://script\.google\.com/macros/s/[\w-]+/exec$~D', (string) $url)) {
            throw ValidationException::withMessages(['sheets' => 'Periksa konfigurasi Sheets di server.']);
        }
        try {
            $reply = Http::timeout(35)->connectTimeout(6)->post($url, $payload + ['key' => $key])->json();
        } catch (ConnectionException) {
            $reply = null;
        }
        if (empty($reply['ok']) || ! is_array($reply['data'] ?? null) || count($reply['data']) !== 4 || ! is_array($reply['result'] ?? null)) {
            throw ValidationException::withMessages(['sheets' => $reply['error'] ?? 'Gagal menghubungi Sheets. Coba lagi.']);
        }
        foreach ($reply['data'] as $store) {
            if (! is_array($store['scan'] ?? null) || ! is_array($store['online'] ?? null)) {
                throw ValidationException::withMessages(['sheets' => 'Respons Sheets tidak lengkap.']);
            }
        }

        return $reply;
    }

    public function report(string $month)
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month), 404);
        $start = CarbonImmutable::parse($month.'-01');

        return response()->streamDownload(function () use ($start) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tanggal', 'Toko', 'Scan', 'Online', 'Cocok', 'Belum scan', 'Di luar daftar'], ',', '"', '');
            $days = DB::table('outbound_days')->whereBetween('day', [$start->toDateString(), $start->endOfMonth()->toDateString()])->orderBy('day')->cursor();
            foreach ($days as $day) {
                $imports = json_decode($day->imports, true);
                foreach (json_decode($day->stores, true) as $i => $store) {
                    $online = array_unique($imports[$i] ?? $store['online']);
                    $scan = array_unique($store['scan']);
                    $matches = count(array_intersect($scan, $online));
                    fputcsv($out, [$day->day, self::NAMES[$i], count($scan), count($online), $online ? $matches : '', $online ? count($online) - $matches : '', $online ? count($scan) - $matches : ''], ',', '"', '');
                }
            }
            fclose($out);
        }, "outbound-{$month}.csv", ['Content-Type' => 'text/csv']);
    }
}
