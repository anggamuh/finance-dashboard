<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class InspectFinkamiOrders extends Command
{
    protected $signature = 'finkami:inspect-missing {file : Previous reconciliation CSV} {--store= : Shopee store ID} {--limit=20 : Maximum orders to inspect, 1-50}';
    protected $description = 'Inspect previously missing Shopee orders directly without triggering a sync';

    public function handle(): int
    {
        $key = (string) config('finkami.key');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>50]]);
        $file = $this->argument('file');
        if (!$limit || !$key || !is_file($file) || filesize($file)>10*1024*1024) {
            $this->error('Check CSV, API configuration and limit (1-50).');
            return self::FAILURE;
        }
        $in = fopen($file,'r');
        if (!$in) { $this->error('Cannot read CSV'); return self::FAILURE; }
        $targets = [];
        try {
            $header = fgetcsv($in,0,',','"','');
            if (!$header) { throw new \InvalidArgumentException('Empty CSV'); }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            if (count(array_unique($header))!==count($header) || array_diff(['order_id','status','shopee_date','shopee_income'],$header)) {
                throw new \InvalidArgumentException('Invalid reconciliation CSV header');
            }
            while (($row = fgetcsv($in,0,',','"','')) !== false) {
                if ($row === [null]) { continue; }
                if (count($row)!==count($header)) { throw new \InvalidArgumentException('Invalid CSV row'); }
                $r = array_combine($header,$row);
                if ($r['status'] !== 'shopee_only') { continue; }
                $id = $r['order_id'];
                if (!preg_match('/^[A-Za-z0-9]{1,100}$/D',$id) || !is_numeric($r['shopee_income']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$r['shopee_date']) || isset($targets[$id])) {
                    throw new \InvalidArgumentException('Invalid or duplicate missing order');
                }
                $targets[$id] = $r;
            }
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage()); return self::FAILURE;
        } finally { fclose($in); }
        if (!$targets) { $this->info('No shopee_only orders; no API calls made.'); return self::SUCCESS; }
        if (count($targets)>$limit) {
            $this->error('CSV has '.count($targets).' missing orders; exceeds limit. No API calls made.');
            return self::FAILURE;
        }
        $lock = \Illuminate\Support\Facades\Cache::lock('finkami-order-reconciliation',3600);
        if (!$lock->get()) { $this->error('Another inspection or reconciliation is running.'); return self::FAILURE; }
        $out = null;
        $calls = 0;
        try {
            $get = function(string $path) use ($key,&$calls) {
                $calls++;
                return Http::withToken($key)->acceptJson()->withoutRedirecting()
                    ->connectTimeout(5)->timeout(25)->get('https://api.finkami.com'.$path);
            };
            $response = $get('/stores');
            if (!$response->successful() || !is_array($response->json('data'))) {
                $this->error('Cannot list stores: HTTP '.$response->status()); return self::FAILURE;
            }
            $selected = $this->option('store');
            $stores = array_values(array_filter($response->json('data'),fn($s)=>($s['marketplace']??null)==='shopee' && (!$selected || ($s['id']??null)===$selected)));
            if (count($stores)!==1) {
                foreach ($stores as $store) { $this->line(($store['id']??'').' '.($store['name']??'')); }
                $this->error('Select exactly one Shopee store via --store=ID'); return self::FAILURE;
            }
            $store = $stores[0];
            $dir = storage_path('app/private');
            if (!is_dir($dir) && !mkdir($dir,0700,true)) { throw new \RuntimeException('Storage unavailable'); }
            $path = $dir.'/finkami-inspection-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.csv';
            $out = fopen($path,'x');
            if (!$out) { throw new \RuntimeException('Output unavailable'); }
            chmod($path,0600);
            fputcsv($out,['order_id','shopee_payout_date','shopee_income','result','finkami_order_date','finkami_payout_date','estimated','status','amount','fees','income','income_delta_F_minus_S','adjustments','fee_breakdown_json','adjustment_details_json','request_id'],',','"','');
            $done=0;
            $results=[];
            $safe = static function($v) {
                if (!is_scalar($v)) { return ''; }
                if (is_string($v) && preg_match('/^[\s]*[=+@\x09\x0D-]/',$v) && !is_numeric($v)) { return "'".$v; }
                return $v;
            };
            foreach ($targets as $id=>$target) {
                $r = $get('/stores/'.rawurlencode($store['id']).'/orders/'.rawurlencode($id));
                $requestId = $r->header('X-Request-Id') ?: $r->json('meta.request_id');
                $result = '';
                $order = [];
                if ($r->status()===404 && $r->json('error.code')==='ORDER_NOT_FOUND') {
                    $result='not_found';
                } elseif (!$r->successful()) {
                    $this->error('Stopped on HTTP '.$r->status().' at '.$id.'; request ID: '.$safe($requestId));
                    break;
                } else {
                    $rows = $r->json('data.rows');
                    if ($r->json('data.order_id')!==$id || !is_array($rows)) {
                        $result='unexpected_response';
                    } else {
                        $orders = array_values(array_filter($rows,fn($x)=>($x['row_type']??null)==='order' && ($x['order_id']??null)===$id));
                        if (count($orders)!==1) { $result='ambiguous_rows'; }
                        else {
                            $order=$orders[0];
                            $payout=$order['payout_date']??null;
                            $estimated=$order['estimated']??null;
                            $result = $estimated===true ? 'estimated' : (!$payout ? 'missing_payout_date' : ($payout!==$target['shopee_date'] ? 'different_payout_date' : ($estimated===false ? 'same_payout_date' : 'unknown_estimate_status')));
                        }
                    }
                }
                $income=$order['income']??null;
                $delta=is_numeric($income)?number_format(round((float)$income-(float)$target['shopee_income'],2),2,'.',''):'';
                $row=[$id,$target['shopee_date'],$target['shopee_income'],$result,$order['order_date']??'',$order['payout_date']??'',array_key_exists('estimated',$order)&&is_bool($order['estimated'])?($order['estimated']?'true':'false'):'',$order['status']??'',$order['amount']??'',$order['fees']??'',$income??'',$delta,$order['adjustments']??'',json_encode($order['fee_breakdown']??[],JSON_UNESCAPED_UNICODE),json_encode($order['adjustment_details']??[],JSON_UNESCAPED_UNICODE),$requestId??''];
                fputcsv($out,array_map($safe,$row),',','"','');
                fflush($out);
                $done++;
                $results[$result]=($results[$result]??0)+1;
                $this->line($id.' '.$result);
                if ($done<count($targets)) { usleep(600000); }
            }
            foreach ($results as $name=>$count) { $this->line($name.': '.$count); }
            $this->info('Private CSV: '.$path);
            $this->line('Inspected '.$done.'/'.count($targets).' orders');
            return $done===count($targets)?self::SUCCESS:self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Inspection stopped due to network or storage error. Any written CSV is partial.');
            return self::FAILURE;
        } finally {
            if (is_resource($out)) { fclose($out); }
            $this->line('API requests attempted: '.$calls);
            $lock->release();
        }
    }
}
