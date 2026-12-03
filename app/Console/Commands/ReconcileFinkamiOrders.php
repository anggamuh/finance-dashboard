<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ReconcileFinkamiOrders extends Command
{
    protected $signature = 'finkami:reconcile-orders {file : Local Shopee income XLSX} {--store= : FinKami Shopee store ID}';
    protected $description = 'Compare released Shopee orders against FinKami; write a private CSV of differences';

    public function handle(): int
    {
        $key = (string) config('finkami.key');
        if ($key === '') { $this->error('FINKAMI_API_KEY missing'); return self::FAILURE; }
        $lock = Cache::lock('finkami-order-reconciliation', 7200);
        if (!$lock->get()) { $this->error('Another reconciliation is running'); return self::FAILURE; }
        try {
            return $this->reconcile($key);
        } catch (\Throwable $e) {
            $this->error($e instanceof RuntimeException && $e::class === RuntimeException::class ? $e->getMessage() : 'Reconciliation failed; check XLSX, network and storage permissions.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function fetch(string $key, string $path, array $query = []): array
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $r = Http::withToken($key)->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->get('https://api.finkami.com'.$path, $query);
            if ($r->successful() && is_array($r->json('data'))) {
                return $r->json('data');
            }
            if (!in_array($r->status(), [429,503], true)) {
                throw new RuntimeException('FinKami HTTP '.$r->status().' on '.$path);
            }
            sleep(min(120, max(5, (int) $r->header('Retry-After'))) + 2);
        }
        throw new RuntimeException('FinKami busy; rerun later. No complete comparison was produced.');
    }

    private function cents($value): int
    {
        if (!is_numeric($value)) { throw new RuntimeException('Invalid monetary value in source'); }
        return (int) round((float) $value * 100);
    }

    private function reconcile(string $key): int
    {
        $file = $this->argument('file');
        if (!is_file($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('Provide a local XLSX file');
        }
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $sheets = array_values(array_filter($reader->listWorksheetNames($file), fn($n) => preg_match('/^Penghasilan(?:\s*-\s*\d+)?$/u', $n)));
        if (!$sheets) { throw new RuntimeException('No Penghasilan sheets found'); }
        $shopee = [];
        foreach ($sheets as $name) {
            $reader->setLoadSheetsOnly([$name]);
            $book = $reader->load($file);
            $sheet = $book->getSheet(0);
            $header = array_map(fn($v) => trim((string) $v), $sheet->rangeToArray('A3:AM3')[0]);
            $fields = ['Lihat berdasarkan','No. Pesanan','Tanggal Dana Dilepaskan','Total Penghasilan','Harga Produk','Jumlah Pengembalian Dana ke Pembeli','Diskon Produk dari Shopee'];
            $indices = [];
            foreach ($fields as $field) {
                $index = array_search($field, $header, true);
                if ($index === false) { throw new RuntimeException('Missing Shopee header: '.$field); }
                $indices[] = $index;
            }
            foreach ($sheet->getRowIterator(4) as $row) {
                $values = $sheet->rangeToArray('A'.$row->getRowIndex().':AM'.$row->getRowIndex(), null, false, false)[0];
                [$type,$id,$date,$income,$product,$refund,$subsidy] = array_map(fn($i) => $values[$i], $indices);
                if (strtolower(trim((string)$type)) !== 'order') { continue; }
                $id = trim((string)$id);
                if (!preg_match('/^[A-Za-z0-9]+$/D', $id) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$date) || isset($shopee[$id])) {
                    throw new RuntimeException('Invalid or duplicate Shopee order ID/date');
                }
                $shopee[$id] = ['date'=>$date,'income'=>$this->cents($income),'amount'=>$this->cents($product)+$this->cents($subsidy),'refund'=>$this->cents($refund),'subsidy'=>$this->cents($subsidy)];
            }
            $book->disconnectWorksheets();
            unset($book,$sheet);
        }
        if (!$shopee) { throw new RuntimeException('No Shopee order rows'); }
        $dates = array_column($shopee,'date');
        $from = min($dates); $to = max($dates);
        $start = \Carbon\CarbonImmutable::parse($from);
        $end = \Carbon\CarbonImmutable::parse($to);
        if ($start->diffInDays($end) > 31) { throw new RuntimeException('Maximum 32 days per file'); }
        $stores = array_values(array_filter($this->fetch($key,'/stores'), fn($s) => ($s['marketplace'] ?? '') === 'shopee'));
        $selected = $this->option('store');
        if ($selected) { $stores = array_values(array_filter($stores, fn($s) => ($s['id'] ?? '') === $selected)); }
        if (count($stores) !== 1) {
            foreach ($stores as $s) { $this->line($s['id'].' '.$s['name']); }
            throw new RuntimeException('Select exactly one Shopee store with --store=ID');
        }
        $store = $stores[0];
        $this->info('Store: '.$store['name'].' | '.$from.' to '.$to);
        $fin = []; $excluded = 0;
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $day = $date->toDateString();
            $seen = 0; $expected = null;
            for ($page = 1; $page <= 100; $page++) {
                sleep(4);
                $data = $this->fetch($key,'/stores/'.rawurlencode($store['id']).'/orders',[
                    'from'=>$day,'to'=>$day,'date_basis'=>'payout_date','per_page'=>50,'page'=>$page,
                    'sort'=>'order_date','order'=>'asc',
                ]);
                $p = $data['pagination'] ?? [];
                if (($data['date_basis'] ?? '') !== 'payout_date' || (int)($p['page'] ?? 0) !== $page || !is_bool($p['has_next'] ?? null) || !is_array($data['orders'] ?? null) || !is_numeric($p['total_rows'] ?? null)) {
                    throw new RuntimeException('Invalid API pagination/basis for '.$day);
                }
                $expected ??= (int)$p['total_rows'];
                if ($expected !== (int)$p['total_rows']) { throw new RuntimeException('API rows changed during scan; retry'); }
                foreach ($data['orders'] as $r) {
                    $seen++;
                    if (($r['row_type'] ?? '') !== 'order' || ($r['estimated'] ?? true) !== false) { $excluded++; continue; }
                    $id = trim((string)($r['order_id'] ?? ''));
                    if (!preg_match('/^[A-Za-z0-9]+$/D',$id) || isset($fin[$id]) || ($r['payout_date'] ?? '') !== $day) {
                        throw new RuntimeException('Duplicate or invalid FinKami order/date; comparison stopped');
                    }
                    $fin[$id] = ['date'=>$day,'income'=>$this->cents($r['income'] ?? null),'amount'=>$this->cents($r['amount'] ?? null)];
                }
                if (!$p['has_next']) { break; }
            }
            if ($seen !== $expected || $p['has_next']) { throw new RuntimeException('Incomplete API results on '.$day); }
            $this->line($day.' complete: '.$seen.' rows');
        }
        $dir = storage_path('app/private');
        if (!is_dir($dir) && !mkdir($dir,0700,true)) { throw new RuntimeException('Cannot create private output directory'); }
        $path = $dir.'/finkami-reconcile-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.csv';
        $out = fopen($path,'x');
        if (!$out) { throw new RuntimeException('Cannot create CSV'); }
        chmod($path,0600);
        fputcsv($out,['order_id','shopee_date','finkami_date','status','shopee_product_plus_subsidy','finkami_amount','amount_delta_F_minus_S','shopee_income','finkami_income','income_delta_F_minus_S','shopee_refund','shopee_subsidy'], ',', '"', '');
        $totals = ['matched'=>0,'different'=>0,'shopee_only'=>0,'finkami_only'=>0];
        $delta = 0;
        $money = fn($c) => number_format($c/100,2,'.','');
        foreach (array_unique(array_merge(array_keys($shopee),array_keys($fin))) as $id) {
            $s=$shopee[$id]??null; $f=$fin[$id]??null;
            $a=($f['amount']??0)-($s['amount']??0);
            $i=($f['income']??0)-($s['income']??0);
            $delta += $i;
            $status=!$s?'finkami_only':(!$f?'shopee_only':(($a===0 && $i===0 && $s['date']===$f['date'])?'matched':'different'));
            $totals[$status]++;
            if ($status==='matched') { continue; }
            fputcsv($out,[$id,$s['date']??'', $f['date']??'', $status,$s?$money($s['amount']):'', $f?$money($f['amount']):'', $money($a),$s?$money($s['income']):'', $f?$money($f['income']):'', $money($i),$s?$money($s['refund']):'', $s?$money($s['subsidy']):''], ',', '"', '');
        }
        fclose($out);
        foreach ($totals as $label=>$count) { $this->line($label.': '.$count); }
        $this->line('Excluded non-order/estimated rows: '.$excluded);
        $this->line('Shopee income: '.$money(array_sum(array_column($shopee,'income'))));
        $this->line('FinKami order income: '.$money(array_sum(array_column($fin,'income'))));
        $this->line('Net delta (F-S): '.$money($delta));
        $this->warn('API income may include ads withheld from payouts. Non-order adjustments excluded; compare with payout totals separately.');
        $this->info('Private CSV: '.$path);
        return self::SUCCESS;
    }
}
